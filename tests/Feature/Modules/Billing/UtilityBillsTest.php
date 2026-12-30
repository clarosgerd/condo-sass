<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\Bills\ClaudeBillReader;
use App\Modules\Billing\Support\Bills\PdfText;
use App\Modules\Billing\Support\Bills\ProviderDetector;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SP6 (doc 22): facturas de servicios leídas solas. Capa 1: el texto del PDF y la empresa por NIT
 * o nombre. Capa 2: Claude con salida estructurada (simulado con un transporte de Guzzle, sin red).
 * Nada se cobra hasta confirmar; al confirmar se crean la lectura y el cargo de SP5.
 */

/** Un PDF de una página con el texto dado, como una factura del SIAT. */
function billPdf(string $text): string
{
    $content = 'BT /F1 11 Tf 50 750 Td ('.$text.') Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 5 0 R /Resources << /Font << /F1 4 0 R >> >> >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];

    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
}

/**
 * Lo que respondería la API de mensajes con esos datos (o con otro motivo de parada).
 *
 * @param  array<string, mixed>  $data
 */
function claudeReply(array $data, string $stop = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
        'id' => 'msg_test',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-6',
        'content' => [['type' => 'text', 'text' => json_encode($data)]],
        'stop_reason' => $stop,
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 1200, 'output_tokens' => 90],
    ]));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    Storage::fake('local');
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz', 'currency' => 'BOB']);
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);
    $this->delapaz = UtilityProvider::query()->where('slug', 'delapaz')->sole();

    [$this->a101, $this->a102, $this->light] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Account::factory()->create(['code' => 'LUZ', 'name' => 'Luz', 'due_day' => 20, 'service_type' => ServiceType::Electricity]),
    ]);
    ($this->inCondo)(fn () => UtilityMeter::query()->create(['account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'utility_provider_id' => $this->delapaz->id, 'supply_number' => '1234567-8']));

    $this->accountant = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->accountant, CondominiumRole::Accountant);
    $this->as = fn () => $this->actingAs($this->accountant)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);

    // La IA simulada: cada respuesta de la cola se usa en orden y se guarda cada pedido.
    $this->requests = [];
    $this->ai = function (Response ...$responses): void {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->requests));
        app()->instance(BillReader::class, new ClaudeBillReader('sk-test', 'claude-opus-5-6', new GuzzleClient(['handler' => $stack])));
    };
    app()->instance(BillReader::class, new ClaudeBillReader(null, 'claude-opus-5-6'));
});

it('lee el texto del PDF y reconoce la empresa por NIT o por nombre', function () {
    $path = tempnam(sys_get_temp_dir(), 'bill');
    file_put_contents($path, billPdf('Factura NIT 1020613020 Consumidor 1234567-8 Total Bs 60.00'));

    expect(PdfText::of($path))->toContain('1020613020')
        ->and(ProviderDetector::detect(PdfText::of($path))?->slug)->toBe('delapaz')
        ->and(ProviderDetector::detect('Aviso de cobranza SEMAPA Cochabamba')?->slug)->toBe('semapa')
        ->and(ProviderDetector::detect('Cooperativa de CREDITO Jesús Nazareno'))->toBeNull()
        ->and(PdfText::of(__FILE__))->toBe('');

    unlink($path);
});

it('sin la IA configurada sube el PDF, reconoce la empresa y queda para cargar a mano', function () {
    ($this->as)()->post('/condominio/cobranza/servicios/facturas', [
        'files' => [UploadedFile::fake()->createWithContent('factura-delapaz.pdf', billPdf('DELAPAZ NIT 1020613020 Consumidor 1234567-8 Total Bs 60.00'))],
    ])->assertRedirect();

    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    expect($bill->status)->toBe(UtilityBillStatus::Failed)
        ->and($bill->method)->toBe('native_pdf')
        ->and($bill->utility_provider_id)->toBe($this->delapaz->id)
        ->and($bill->error)->toContain('no está configurada')
        ->and($bill->path)->toStartWith("condominiums/{$this->condominium->id}/utility-bills/");
    Storage::disk('local')->assertExists($bill->path);

    ($this->as)()->get('/condominio/cobranza/servicios/facturas')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/utilities/bills/index')
        ->where('ai_enabled', false)
        ->where('bills.data.0.status', 'failed')
        ->where('bills.data.0.provider', 'DELAPAZ'));
});

it('una foto la lee Claude con el esquema estricto y encuentra el medidor por el suministro', function () {
    ($this->ai)(claudeReply([
        'provider' => 'DELAPAZ', 'service_type' => 'electricity', 'account_number' => '1234567 8', 'billing_period' => '2026-12',
        'previous_reading' => 100, 'current_reading' => 150.5, 'consumption' => 50.5, 'unit' => 'kWh', 'total_amount_bs' => 60.6, 'due_date' => '2027-01-10',
    ]));

    ($this->as)()->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.jpg', 600, 800)]])
        ->assertRedirectContains('/condominio/cobranza/servicios/facturas/');

    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    expect($bill->status)->toBe(UtilityBillStatus::Extracted)
        ->and($bill->method)->toBe('ai')
        ->and($bill->unit_id)->toBe($this->a101->id)
        ->and($bill->account_id)->toBe($this->light->id)
        ->and($bill->period?->toDateString())->toBe('2026-12-01')
        ->and($bill->previous)->toBe('100.000')
        ->and($bill->current)->toBe('150.500')
        ->and($bill->amount)->toBe(6_060)
        ->and($bill->due_date?->toDateString())->toBe('2027-01-10');

    // El pedido: modelo, respaldo si se niega, salida estructurada y la foto como imagen.
    expect($this->requests)->toHaveCount(1);
    $request = $this->requests[0]['request'];
    $body = json_decode((string) $request->getBody(), true);

    expect($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer sk-test')
        ->and($body['model'])->toBe('claude-opus-5-6')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('medium')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema']['additionalProperties'])->toBeFalse()
        ->and($body['output_config']['format']['schema']['required'])->toContain('total_amount_bs')
        ->and($body['messages'][0]['content'][0]['type'])->toBe('image')
        ->and($body['messages'][0]['content'][0]['source']['media_type'])->toBe('image/jpeg')
        ->and($body['messages'][0]['content'][1]['text'])->toContain('DELAPAZ');

    ($this->as)()->get("/condominio/cobranza/servicios/facturas/{$bill->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/billing/utilities/bills/show')
        ->where('bill.unit_id', $this->a101->id)
        ->where('bill.current', '150.5')
        ->where('bill.amount_input', '60.60'));
});

it('un PDF con texto se manda como texto, no como archivo', function () {
    ($this->ai)(claudeReply(['provider' => 'DELAPAZ', 'service_type' => 'electricity', 'account_number' => null, 'billing_period' => null,
        'previous_reading' => null, 'current_reading' => null, 'consumption' => null, 'unit' => null, 'total_amount_bs' => null, 'due_date' => null]));

    ($this->as)()->post('/condominio/cobranza/servicios/facturas', [
        'files' => [UploadedFile::fake()->createWithContent('f.pdf', billPdf('DELAPAZ NIT 1020613020 Consumidor 999 Total Bs 60.00'))],
    ])->assertRedirect();

    $body = json_decode((string) $this->requests[0]['request']->getBody(), true);
    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    expect($body['messages'][0]['content'][0]['type'])->toBe('text')
        ->and($body['messages'][0]['content'][0]['text'])->toContain('1020613020')
        ->and($bill->status)->toBe(UtilityBillStatus::Extracted)
        ->and($bill->unit_id)->toBeNull()
        // Sin medidor, la única cuenta de luz.
        ->and($bill->account_id)->toBe($this->light->id);
});

it('si la IA se niega o la API rechaza el archivo, queda para cargar a mano', function (Response $response) {
    ($this->ai)($response);

    ($this->as)()->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.png')]])->assertRedirect();

    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    expect($bill->status)->toBe(UtilityBillStatus::Failed)
        ->and($bill->error)->toContain('No se pudo leer')
        ->and($this->requests)->toHaveCount(1);
})->with([
    'se niega' => fn () => claudeReply([], 'refusal'),
    'sin el esquema' => fn () => claudeReply([], 'schema_enforcement_failed'),
    'archivo rechazado' => fn () => new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"Could not process image"}}'),
]);

it('al confirmar se crean la lectura y el cargo; no se cobra dos veces', function () {
    ($this->ai)(claudeReply(['provider' => 'DELAPAZ', 'service_type' => 'electricity', 'account_number' => '1234567-8', 'billing_period' => '2026-12',
        'previous_reading' => 100, 'current_reading' => 150, 'consumption' => 50, 'unit' => 'kWh', 'total_amount_bs' => 60, 'due_date' => null]));
    ($this->as)()->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.jpg')]]);
    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0);

    $confirm = fn (array $changes = []) => ($this->as)()->post("/condominio/cobranza/servicios/facturas/{$bill->id}/confirmar", [
        'account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'period' => '2026-12',
        'supply_number' => '1234567-8', 'previous' => '100', 'current' => '150', 'amount' => '60,50', ...$changes,
    ]);

    $confirm()->assertRedirect('/condominio/cobranza/servicios/facturas')->assertSessionHasNoErrors();

    ($this->inCondo)(function () use ($bill) {
        $charge = Charge::query()->sole();
        $bill->refresh();

        expect($charge->amount)->toBe(6_050)
            ->and($charge->unit_id)->toBe($this->a101->id)
            ->and(MeterReading::query()->sole()->current)->toBe('150.000')
            ->and($bill->status)->toBe(UtilityBillStatus::Verified)
            ->and($bill->charge_id)->toBe($charge->id)
            ->and($bill->amount)->toBe(6_050)
            ->and($bill->verified_by)->toBe($this->accountant->id);
    });

    $confirm()->assertSessionHasErrors('bill');

    // Otra factura de la misma vivienda y mes: ya tiene el cargo.
    $other = ($this->inCondo)(fn () => UtilityBill::query()->create(['path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 1, 'status' => 'failed']));
    ($this->as)()->post("/condominio/cobranza/servicios/facturas/{$other->id}/confirmar", [
        'account_id' => $this->light->id, 'unit_id' => $this->a101->id, 'period' => '2026-12', 'amount' => '60',
    ])->assertSessionHasErrors('bill');
    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(1);

    ($this->as)()->post("/condominio/cobranza/servicios/facturas/{$other->id}/descartar")->assertRedirect();
    expect(($this->inCondo)(fn () => $other->refresh()->status))->toBe(UtilityBillStatus::Discarded);
});

it('el archivo se ve solo desde su condominio', function () {
    ($this->as)()->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.jpg')]]);
    $bill = ($this->inCondo)(fn () => UtilityBill::query()->sole());

    ($this->as)()->get("/condominio/cobranza/servicios/facturas/{$bill->id}/archivo")
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');

    $other = Condominium::factory()->create(['organization_id' => $this->condominium->organization_id]);
    app(EnsureSystemAccounts::class)->handle($other->id);
    app(AddMember::class)->handle($other, $this->accountant, CondominiumRole::Accountant);

    $this->actingAs($this->accountant)->withSession([ResolveCondominium::SESSION_KEY => $other->id])
        ->get("/condominio/cobranza/servicios/facturas/{$bill->id}/archivo")->assertNotFound();
});

it('sin el plan Profesional no hay facturas', function () {
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Premium')->value('id')]);

    ($this->as)()->get('/condominio/cobranza/servicios/facturas')->assertForbidden();
    ($this->as)()->post('/condominio/cobranza/servicios/facturas', ['files' => [UploadedFile::fake()->image('aviso.jpg')]])->assertForbidden();
    expect(($this->inCondo)(fn () => UtilityBill::query()->count()))->toBe(0);
});
