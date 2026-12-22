<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\ApprovePaymentRequest;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\SaveCollectionQr;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Notifications\CollectionQrExpiring;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Bloque U: el condominio sube el QR que generó en su banco; el residente lo ve, paga y sube el
 * comprobante; la administración aprueba.
 */

beforeEach(function () {
    // En La Paz todavía es 16; en UTC ya es 17.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/La_Paz')->utc());
    Storage::fake('local');
    Notification::fake();
    [$this->a, $this->b] = Condominium::factory()->count(2)->sequence(['name' => 'Torres del Sol'], ['name' => 'Otro'])->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);

    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test']);
    foreach ([$this->a, $this->b] as $condominium) {
        app(EnsureSystemAccounts::class)->handle($condominium->id);
        ($this->in)(fn () => BankAccount::query()->create(['bank_name' => 'BNB', 'account_number' => '300', 'holder_name' => 'Condominio']), $condominium);
    }
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));
    ($this->in)(fn () => app(AddResident::class)->handle($this->unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true]));

    $this->login = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->a)->id]);
    $this->as = function (CondominiumRole $role, ?Condominium $condominium = null) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium ?? $this->a, $user, $role);

        return ($this->login)($user, $condominium);
    };
    $this->saveQr = fn (?string $expiresOn = null, ?Condominium $condominium = null) => ($this->in)(
        fn () => app(SaveCollectionQr::class)->handle(BankAccount::query()->sole(), UploadedFile::fake()->image('qr.png'), 'png', $expiresOn === null ? null : CarbonImmutable::parse($expiresOn)),
        $condominium,
    );
    $this->account = fn () => ($this->in)(fn () => BankAccount::query()->sole());
    $this->url = '/condominio/cobranza/abonos/cuenta-bancaria/qr';
});

it('la administración sube el QR y cambiarlo borra la imagen anterior', function () {
    $accountant = ($this->as)(CondominiumRole::Accountant);
    $accountant->post($this->url, ['image' => UploadedFile::fake()->image('mi qr.png'), 'expires_on' => '2027-06-30'])
        ->assertRedirect('/condominio/cobranza/abonos/cuenta-bancaria')->assertSessionHasNoErrors();

    $first = ($this->account)();
    expect($first->qr_path)->toStartWith('collection-qr/'.$this->a->id.'/')->toEndWith('.png')
        ->and($first->qr_expires_on?->toDateString())->toBe('2027-06-30');
    $accountant->get($this->url)->assertOk()->assertHeader('content-type', 'image/png');
    $accountant->get('/condominio/cobranza/abonos/cuenta-bancaria')->assertInertia(fn (Assert $page) => $page
        ->where('qr.expires_on', '2027-06-30')->where('qr.expired', false)->where('today', '2026-12-16'));

    // Solo el vencimiento: la imagen queda.
    $accountant->post($this->url, ['expires_on' => ''])->assertSessionHasNoErrors();
    expect(($this->account)()->qr_path)->toBe($first->qr_path)->and(($this->account)()->qr_expires_on)->toBeNull();

    $accountant->post($this->url, ['image' => UploadedFile::fake()->image('otro.jpg')])->assertSessionHasNoErrors();
    expect(Storage::disk('local')->allFiles())->toBe([($this->account)()->qr_path]);

    $accountant->delete($this->url)->assertRedirect();
    expect(($this->account)()->qr_path)->toBeNull()->and(Storage::disk('local')->allFiles())->toBe([]);
    $accountant->get($this->url)->assertNotFound();
});

it('valida la imagen y el vencimiento', function (array $data, string $field) {
    ($this->as)(CondominiumRole::Admin)->post($this->url, $data)->assertSessionHasErrors($field);

    expect(($this->account)()->qr_path)->toBeNull()->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'sin imagen' => [[], 'image'],
    'pdf' => [fn () => ['image' => UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf')], 'image'],
    'svg' => [fn () => ['image' => UploadedFile::fake()->createWithContent('qr.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')], 'image'],
    'muy pesada' => [fn () => ['image' => UploadedFile::fake()->image('qr.png')->size(2_049)], 'image'],
    'ya vencido' => [fn () => ['image' => UploadedFile::fake()->image('qr.png'), 'expires_on' => '2026-12-15'], 'expires_on'],
]);

it('el residente lo ve hasta el último día y después no', function () {
    ($this->saveQr)('2026-12-16');
    $mine = fn () => ($this->login)($this->rosa);

    $mine()->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page
        ->where('qr.expires_on', '2026-12-16')->where('methods.2.value', 'qr'));
    $mine()->get('/condominio/cobranza/mis-pagos/qr')->assertOk()->assertHeader('content-type', 'image/png');

    $this->travelTo(CarbonImmutable::parse('2026-12-17 00:01', 'America/La_Paz')->utc());
    // Puede avisar lo que pagó ayer con ese QR.
    $mine()->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page
        ->where('qr', null)->where('bank_account.bank_name', 'BNB')->where('methods.2.value', 'qr'));
    $mine()->get('/condominio/cobranza/mis-pagos/qr')->assertNotFound();
    ($this->as)(CondominiumRole::Admin)->get('/condominio/cobranza/abonos/cuenta-bancaria')
        ->assertInertia(fn (Assert $page) => $page->where('qr.expired', true));
});

it('paga con QR, sube el comprobante y la administración lo aprueba', function () {
    ($this->saveQr)();
    ($this->login)($this->rosa)->post('/condominio/cobranza/mis-pagos', [
        'unit_id' => $this->unit->id, 'method' => 'qr', 'amount' => '350', 'paid_on' => '2026-12-16', 'receipt' => UploadedFile::fake()->image('pago.jpg'),
    ])->assertSessionHasNoErrors();

    $request = ($this->in)(fn () => PaymentRequest::query()->sole());
    expect(($this->in)(fn () => Payment::query()->exists()))->toBeFalse();
    ($this->in)(fn () => app(ApprovePaymentRequest::class)->handle($request, null));

    expect(($this->in)(fn () => Payment::query()->sole())->method)->toBe(PaymentMethod::Qr);
});

it('cada condominio ve solo su QR, y solo quien cobra lo cambia', function () {
    ($this->saveQr)(null, $this->b);

    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos')->assertInertia(fn (Assert $page) => $page->where('qr', null)->has('methods', 2));
    ($this->login)($this->rosa)->get('/condominio/cobranza/mis-pagos/qr')->assertNotFound();
    ($this->as)(CondominiumRole::Admin)->get($this->url)->assertNotFound();

    foreach ([CondominiumRole::Board, CondominiumRole::Guard] as $role) {
        $user = ($this->as)($role);
        $user->get($this->url)->assertForbidden();
        $user->post($this->url, ['image' => UploadedFile::fake()->image('qr.png')])->assertForbidden();
        $user->delete($this->url)->assertForbidden();
    }
    ($this->login)($this->rosa)->post($this->url, ['image' => UploadedFile::fake()->image('qr.png')])->assertForbidden();
});

it('la API da la imagen por una URL firmada', function () {
    ($this->saveQr)('2026-12-20');
    $headers = ['Authorization' => 'Bearer '.$this->rosa->createToken('app')->plainTextToken, 'X-Condominium-Id' => (string) $this->a->id];

    $qr = $this->getJson('/api/v1/bank-account', $headers)->assertOk()
        ->assertJsonPath('data.bank_name', 'BNB')->assertJsonPath('data.qr.valid_until', '2026-12-20')->json('data.qr.image');

    $this->get($qr['url'])->assertOk()->assertHeader('content-type', 'image/png');
    $this->get(str_replace('/qr/'.$this->a->id, '/qr/'.$this->b->id, $qr['url']))->assertForbidden();
    $this->travel(11)->minutes();
    $this->get($qr['url'])->assertForbidden();

    $this->travelTo(CarbonImmutable::parse('2026-12-21 08:00', 'America/La_Paz')->utc());
    $this->getJson('/api/v1/bank-account', $headers)->assertOk()->assertJsonPath('data.qr', null);
});

it('avisa una sola vez, una semana antes, a quienes cobran', function () {
    $admin = User::factory()->create();
    $board = User::factory()->create();
    app(AddMember::class)->handle($this->a, $admin, CondominiumRole::Admin);
    app(AddMember::class)->handle($this->a, $board, CondominiumRole::Board);
    ($this->saveQr)('2026-12-24');
    ($this->saveQr)(null, $this->b);

    $this->artisan('cobranza:avisar-qr')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(1)->days();
    $this->artisan('cobranza:avisar-qr')->assertSuccessful();
    $this->artisan('cobranza:avisar-qr')->assertSuccessful();
    Notification::assertSentToTimes($admin, CollectionQrExpiring::class, 1);
    Notification::assertNotSentTo($board, CollectionQrExpiring::class);
    Notification::assertSentTo($admin, CollectionQrExpiring::class, fn (CollectionQrExpiring $notice) => ! $notice->expired
        && $notice->toMail($admin)->subject === 'Torres del Sol: el QR de cobro está por vencer'
        && str_contains($notice->toPush($admin)->body, '24/12/2026'));

    // Con un vencimiento nuevo, vuelve a avisar.
    ($this->saveQr)('2026-12-20');
    $this->artisan('cobranza:avisar-qr')->assertSuccessful();
    Notification::assertSentToTimes($admin, CollectionQrExpiring::class, 2);
});
