<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\DeleteAccount;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\PostLedgerEntry;
use App\Modules\Billing\Actions\ReverseLedgerEntry;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Exceptions\AccountInUse;
use App\Modules\Billing\Exceptions\LedgerEntryImmutable;
use App\Modules\Billing\Exceptions\LedgerEntryNotReversible;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Support\LedgerBalance;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * F1: libro de cobranza de solo inserción. Los errores se corrigen con contra-asiento.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    [$this->condominium, $this->other] = Condominium::factory()->count(2)->create();
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    app(EnsureSystemAccounts::class)->handle($this->other->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->unit, $this->expen, $this->water] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'AGUA']),
    ]);

    $this->post = fn (LedgerDirection $direction, int $amount, ?Account $account = null, ?int $unitId = null) => ($this->inCondo)(
        fn () => app(PostLedgerEntry::class)->handle($unitId ?? $this->unit->id, $account ?? $this->expen, $direction, $amount, LedgerSource::Charge, 1),
    );
});

it('asienta débitos y créditos y el saldo es débitos menos créditos', function () {
    $charge = ($this->post)(LedgerDirection::Debit, 50_000);
    ($this->post)(LedgerDirection::Debit, 8_000, $this->water);
    ($this->post)(LedgerDirection::Credit, 20_000);

    expect($charge->condominium_id)->toBe($this->condominium->id)
        ->and($charge->direction)->toBe(LedgerDirection::Debit)
        ->and($charge->source_type)->toBe(LedgerSource::Charge)
        ->and($charge->occurred_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->unit->id)))->toBe(38_000)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->unit->id, $this->expen->id)))->toBe(30_000)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->unit->id, $this->water->id)))->toBe(8_000);
});

it('el monto es siempre positivo: el sentido lo da direction', function () {
    expect(fn () => ($this->post)(LedgerDirection::Credit, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ($this->post)(LedgerDirection::Credit, -500))->toThrow(InvalidArgumentException::class);

    // La base lo exige igual, aunque se salte la Action.
    $row = ['condominium_id' => $this->condominium->id, 'unit_id' => $this->unit->id, 'account_id' => $this->expen->id,
        'direction' => 'debit', 'amount' => -1, 'source_type' => 'charge', 'source_id' => 1, 'occurred_at' => now()];
    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert($row)))->toThrow(QueryException::class, 'ledger_entries_amount_check')
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert([...$row, 'amount' => 1, 'direction' => 'otro'])))->toThrow(QueryException::class, 'ledger_entries_direction_check')
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert([...$row, 'amount' => 1, 'source_type' => 'otro'])))->toThrow(QueryException::class, 'ledger_entries_source_check');
});

it('el trigger rechaza UPDATE, DELETE y TRUNCATE en la base', function () {
    $entry = ($this->post)(LedgerDirection::Debit, 50_000);

    // Cada intento va en su propio savepoint: el error de la base no corta el resto del test.
    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->where('id', $entry->id)->update(['amount' => 1])))
        ->toThrow(QueryException::class, 'solo inserción: UPDATE')
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->where('id', $entry->id)->delete()))
        ->toThrow(QueryException::class, 'solo inserción: DELETE')
        ->and(fn () => DB::transaction(fn () => DB::statement('TRUNCATE ledger_entries CASCADE')))
        ->toThrow(QueryException::class, 'solo inserción: TRUNCATE');

    expect(DB::table('ledger_entries')->where('id', $entry->id)->value('amount'))->toBe(50_000);
});

it('el modelo no deja editar ni borrar un asiento', function () {
    $entry = ($this->post)(LedgerDirection::Debit, 50_000);

    expect(fn () => ($this->inCondo)(fn () => $entry->update(['amount' => 1])))->toThrow(LedgerEntryImmutable::class)
        ->and(fn () => ($this->inCondo)(fn () => $entry->delete()))->toThrow(LedgerEntryImmutable::class);
});

it('anular inserta un contra-asiento y deja el original como estaba', function () {
    $entry = ($this->post)(LedgerDirection::Debit, 50_000);
    $reversal = ($this->inCondo)(fn () => app(ReverseLedgerEntry::class)->handle($entry, 'Cargo duplicado'));

    expect($reversal->direction)->toBe(LedgerDirection::Credit)
        ->and($reversal->amount)->toBe(50_000)
        ->and($reversal->unit_id)->toBe($entry->unit_id)
        ->and($reversal->account_id)->toBe($entry->account_id)
        ->and($reversal->source_type)->toBe($entry->source_type)
        ->and($reversal->source_id)->toBe($entry->source_id)
        ->and($reversal->reversal_of)->toBe($entry->id)
        ->and($reversal->description)->toBe('Cargo duplicado')
        ->and(($this->inCondo)(fn () => $entry->fresh()?->reversal?->id))->toBe($reversal->id)
        ->and(($this->inCondo)(fn () => LedgerEntry::query()->count()))->toBe(2)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->unit->id)))->toBe(0);
});

it('un asiento se anula una sola vez y un contra-asiento no se anula', function () {
    $entry = ($this->post)(LedgerDirection::Debit, 50_000);
    $reversal = ($this->inCondo)(fn () => app(ReverseLedgerEntry::class)->handle($entry));

    expect(fn () => ($this->inCondo)(fn () => app(ReverseLedgerEntry::class)->handle($entry)))
        ->toThrow(LedgerEntryNotReversible::class, 'ya fue anulado')
        ->and(fn () => ($this->inCondo)(fn () => app(ReverseLedgerEntry::class)->handle($reversal)))
        ->toThrow(LedgerEntryNotReversible::class, 'contra-asiento no se anula');

    // Aunque dos pedidos pasen el control a la vez, la base no deja un segundo contra-asiento.
    $row = ['condominium_id' => $this->condominium->id, 'unit_id' => $this->unit->id, 'account_id' => $this->expen->id,
        'direction' => 'credit', 'amount' => 50_000, 'source_type' => 'charge', 'source_id' => 1, 'reversal_of' => $entry->id, 'occurred_at' => now()];
    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert($row)))->toThrow(QueryException::class, 'reversal_of')
        ->and(($this->inCondo)(fn () => LedgerEntry::query()->count()))->toBe(2);
});

it('no ve asientos de otro condominio ni asienta en sus viviendas o cuentas', function () {
    ($this->post)(LedgerDirection::Debit, 50_000);
    [$otherUnit, $otherExpen] = $this->tenant->run($this->other->id, fn () => [
        Unit::factory()->create(),
        Account::query()->where('code', 'EXPEN')->sole(),
    ]);
    $this->tenant->run($this->other->id, fn () => app(PostLedgerEntry::class)->handle($otherUnit->id, $otherExpen, LedgerDirection::Debit, 99_000, LedgerSource::Charge, 7));

    expect(($this->inCondo)(fn () => LedgerEntry::query()->pluck('amount')->all()))->toBe([50_000])
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($otherUnit->id)))->toBe(0)
        ->and(fn () => DB::transaction(fn () => ($this->post)(LedgerDirection::Debit, 1_000, null, $otherUnit->id)))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => ($this->post)(LedgerDirection::Debit, 1_000, $otherExpen)))->toThrow(QueryException::class);
});

it('una cuenta o una vivienda con movimientos no se borran', function () {
    ($this->post)(LedgerDirection::Debit, 8_000, $this->water);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $admin, CondominiumRole::Admin);

    expect(fn () => ($this->inCondo)(fn () => app(DeleteAccount::class)->handle($this->water)))->toThrow(AccountInUse::class, 'movimientos')
        ->and($admin->can('delete', $this->water))->toBeFalse();

    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->from("/condominio/viviendas/{$this->unit->id}")
        ->delete("/condominio/viviendas/{$this->unit->id}")
        ->assertSessionHasErrors(['unit' => __('Tiene movimientos de cobranza: desactivá la unidad en lugar de borrarla.')]);

    // Una vivienda sin movimientos se sigue borrando.
    $empty = ($this->inCondo)(fn () => Unit::factory()->create());
    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->delete("/condominio/viviendas/{$empty->id}")
        ->assertSessionHasNoErrors();

    expect(($this->inCondo)(fn () => Unit::query()->whereKey([$this->unit->id, $empty->id])->pluck('id')->all()))->toBe([$this->unit->id])
        ->and(Account::withoutGlobalScopes()->whereKey($this->water->id)->exists())->toBeTrue()
        // Las claves foráneas lo impiden igual, también para el condominio.
        ->and(fn () => DB::transaction(fn () => DB::table('units')->where('id', $this->unit->id)->delete()))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('condominiums')->where('id', $this->condominium->id)->delete()))->toThrow(QueryException::class);
});
