<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\PaymentReminder;
use App\Modules\Community\Actions\EnsureDefaultMessageTemplates;
use App\Modules\Community\Actions\ListMessageTemplates;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Support\DefaultMessageTemplates;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Phone\PhoneNumber;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * WP1 (BIL-16): recordatorio de deuda por WhatsApp, uno por uno desde el estado de deudas. Mensaje
 * privado al responsable de pago, con el detalle de la deuda; el sistema anota cuándo se abrió.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Jardines del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    app(EnsureDefaultMessageTemplates::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
        Unit::factory()->create(['code' => 'A-103']),
    ]);
    [$this->expen, $this->fees] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'MULTA', 'name' => 'Multas por mora']),
    ]);

    $this->charge = fn (Unit $unit, string $month, int $amount, ?string $due = null, ?Account $account = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $unit->id, 'concept' => 'Cargo '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($due ?? $month.'-10'),
        ]),
    );
    $this->resident = fn (Unit $unit, string $name, ?string $phone, bool $billing = true) => ($this->inCondo)(
        fn () => app(AddResident::class)->handle($unit, [
            'name' => $name, 'email' => mb_strtolower(str_replace(' ', '.', $name)).'@ejemplo.bo', 'relation' => 'owner',
            'is_billing_contact' => $billing, 'phone' => $phone,
        ]),
    );
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);
        $this->member = $user;

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->rows = fn () => (function () {
        $rows = [];
        ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/abonos/estado-de-deudas')->assertOk()
            ->assertInertia(function (Assert $page) use (&$rows) {
                $rows = $page->toArray()['props']['rows']['data'];
            });

        return collect($rows)->keyBy('code');
    })();
    $this->text = function (string $url): string {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return (string) $query['text'];
    };

    // A-101 debe octubre, noviembre y diciembre (vencidos) y una multa de 50 Bs.
    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        ($this->charge)($this->a101, $month, 35_000);
    }
    $overdue = ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->orderBy('period')->firstOrFail());
    $fee = ($this->charge)($this->a101, '2026-12', 5_000, '2026-12-16', $this->fees);
    DB::table('late_fees')->insert([
        'condominium_id' => $this->condominium->id, 'charge_id' => $overdue->id, 'fee_charge_id' => $fee->id,
        'applied_on' => '2026-12-16', 'created_at' => now(), 'updated_at' => now(),
    ]);
    ($this->resident)($this->a101, 'Ana Pérez', '+59171234567');

    // A-102 debe noviembre, pero su responsable no tiene celular.
    ($this->charge)($this->a102, '2026-11', 35_000);
    ($this->resident)($this->a102, 'Luis Rojas', null);

    // A-103 debe diciembre pero vence el 20: no tiene nada vencido.
    ($this->charge)($this->a103, '2026-12', 35_000, '2026-12-20');
    ($this->resident)($this->a103, 'Eva Soto', '71112222');
});

it('normaliza el celular con el código de país', function (?string $input, ?string $expected) {
    expect(PhoneNumber::normalize($input))->toBe($expected);
})->with([
    'ocho dígitos de Bolivia' => ['71234567', '+59171234567'],
    'con espacios y guiones' => ['712-345 67', '+59171234567'],
    'con el +591' => ['+591 71234567', '+59171234567'],
    'con 00' => ['00 54 9 11 1234 5678', '+5491112345678'],
    'otro país con +' => ['+54 9 11 1234-5678', '+5491112345678'],
    'vacío' => ['', null],
    'muy corto' => ['12345', null],
    'con letras' => ['7123abcd', null],
    'muy largo' => ['+1234567890123456', null],
]);

it('arma el enlace de WhatsApp al responsable con el detalle de la deuda', function () {
    $rows = ($this->rows)();
    $reminder = $rows['A-101']['reminder'];

    expect($reminder['phone'])->toBe('+59171234567')
        ->and($reminder['missing'])->toBeNull()
        ->and($reminder['last_at'])->toBeNull()
        ->and($reminder['url'])->toStartWith('https://api.whatsapp.com/send?phone=59171234567&text=');

    $text = ($this->text)($reminder['url']);

    expect($text)->toContain('Hola, *Ana Pérez*.')
        ->toContain('*Jardines del Sur*')
        ->toContain('la vivienda *A-101*')
        ->toContain('*Vencido:* Bs. 1.050,00 (3 meses: octubre, noviembre y diciembre de 2026)')
        ->toContain('*Multas impagas:* Bs. 50,00')
        ->toContain('*Deuda total:* Bs. 1.100,00')
        ->toContain('/condominio/cobranza/mis-pagos');
});

it('sin celular no hay enlace, y sin nada vencido no hay recordatorio', function () {
    $rows = ($this->rows)();

    expect($rows['A-102']['reminder'])->toMatchArray(['url' => null, 'phone' => null, 'missing' => 'phone'])
        ->and($rows['A-103']['reminder'])->toBeNull();
});

it('usa el texto que editó la administración', function () {
    ($this->inCondo)(fn () => MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->sole()
        ->update(['body' => '[Nombre], la [vivienda] debe [deuda total]. Dato libre: [otro].']));

    $text = ($this->text)(($this->rows)()['A-101']['reminder']['url']);

    expect($text)->toBe('Ana Pérez, la A-101 debe Bs. 1.100,00. Dato libre: [otro].');
});

it('anota cuándo se abrió WhatsApp y lo muestra como el último recordatorio', function () {
    ($this->as)(CondominiumRole::Accountant)
        ->post("/condominio/cobranza/abonos/estado-de-deudas/{$this->a101->id}/recordatorio")
        ->assertRedirect()->assertSessionHasNoErrors();

    $reminder = ($this->inCondo)(fn () => PaymentReminder::query()->sole());

    expect($reminder->unit_id)->toBe($this->a101->id)
        ->and($reminder->sent_by)->toBe($this->member->id)
        ->and($reminder->phone)->toBe('+59171234567')
        ->and($reminder->overdue)->toBe(105_000)
        ->and($reminder->debt)->toBe(110_000)
        ->and(($this->rows)()['A-101']['reminder']['last_at'])->toStartWith('2026-12-16');
});

it('no anota si falta el celular o no hay nada vencido', function () {
    foreach ([$this->a102, $this->a103] as $unit) {
        ($this->as)(CondominiumRole::Accountant)
            ->post("/condominio/cobranza/abonos/estado-de-deudas/{$unit->id}/recordatorio")
            ->assertSessionHasErrors('reminder');
    }

    expect(($this->inCondo)(fn () => PaymentReminder::query()->count()))->toBe(0);
});

it('un residente no puede anotar recordatorios', function () {
    ($this->as)(CondominiumRole::Owner)
        ->post("/condominio/cobranza/abonos/estado-de-deudas/{$this->a101->id}/recordatorio")
        ->assertForbidden();
});

it('el estado de cuenta de la vivienda también trae el recordatorio', function () {
    ($this->as)(CondominiumRole::Accountant)->get("/condominio/cobranza/estado-de-cuenta/{$this->a101->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reminder.phone', '+59171234567')
            ->where('reminder.url', fn (string $url) => str_starts_with($url, 'https://api.whatsapp.com/send?phone=59171234567')));
});

it('el recordatorio está en Mensajes para WhatsApp: se edita pero no se borra, y no se ofrece para tareas', function () {
    $template = ($this->inCondo)(fn () => MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->sole());

    ($this->as)(CondominiumRole::Admin)->get('/condominio/mensajes')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('templates', fn ($templates) => collect($templates)->contains('key', DefaultMessageTemplates::DEBT_REMINDER)));

    ($this->as)(CondominiumRole::Admin)->delete("/condominio/mensajes/{$template->id}")->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->put("/condominio/mensajes/{$template->id}", ['topic' => 'Pagos', 'title' => 'Recordatorio', 'body' => 'Hola [nombre]'])
        ->assertRedirect();

    expect(($this->inCondo)(fn () => $template->fresh()?->body))->toBe('Hola [nombre]')
        ->and(($this->inCondo)(fn () => collect(app(ListMessageTemplates::class)->handle())->pluck('key')->filter()->all()))->toBe([]);
});

it('un condominio que ya tenía mensajes recibe el recordatorio una sola vez', function () {
    ($this->inCondo)(fn () => MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->delete());

    app(EnsureDefaultMessageTemplates::class)->handle($this->condominium->id);
    app(EnsureDefaultMessageTemplates::class)->handle($this->condominium->id);

    expect(($this->inCondo)(fn () => MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->count()))->toBe(1)
        ->and(($this->inCondo)(fn () => MessageTemplate::query()->whereNull('key')->count()))->toBe(count(DefaultMessageTemplates::all()));
});

it('la administración carga y cambia el celular del residente', function () {
    $resident = ($this->inCondo)(fn () => UnitResident::query()->where('unit_id', $this->a102->id)->sole());

    ($this->as)(CondominiumRole::Admin)
        ->put("/condominio/viviendas/{$this->a102->id}/residentes/{$resident->id}", ['relation' => 'owner', 'is_billing_contact' => '1', 'phone' => '7654 3210'])
        ->assertSessionHasNoErrors();

    expect($resident->user->fresh()?->phone)->toBe('+59176543210');

    ($this->as)(CondominiumRole::Admin)
        ->put("/condominio/viviendas/{$this->a102->id}/residentes/{$resident->id}", ['relation' => 'owner', 'phone' => 'no sé'])
        ->assertSessionHasErrors('phone');

    ($this->as)(CondominiumRole::Admin)
        ->post("/condominio/viviendas/{$this->a103->id}/residentes", ['name' => 'Iris Vaca', 'email' => 'iris@ejemplo.bo', 'relation' => 'tenant', 'phone' => '+54 9 11 1234 5678'])
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'iris@ejemplo.bo')->value('phone'))->toBe('+5491112345678');
});

it('el residente carga su celular en el perfil', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/settings/profile', ['name' => $user->name, 'email' => $user->email, 'phone' => '71234567'])
        ->assertSessionHasNoErrors();
    expect($user->fresh()?->phone)->toBe('+59171234567');

    $this->actingAs($user)->patch('/settings/profile', ['name' => $user->name, 'email' => $user->email, 'phone' => ''])
        ->assertSessionHasNoErrors();
    expect($user->fresh()?->phone)->toBeNull();

    $this->actingAs($user)->patch('/settings/profile', ['name' => $user->name, 'email' => $user->email, 'phone' => '123'])
        ->assertSessionHasErrors('phone');
});
