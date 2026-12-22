<?php

declare(strict_types=1);

use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/*
 * A6: reglas de tenancy (02-arquitectura.md §4.6).
 */

arch('Shared no depende de los módulos')
    ->expect('App\Shared')
    ->not->toUse('App\Modules');

arch('Shared usa strict_types')
    ->expect('App\Shared')
    ->toUseStrictTypes();

it('todo modelo de módulo con condominium_id usa BelongsToCondominium', function () {
    // Membership se consulta antes de fijar el condominio activo: excepción deliberada. Los cobros pueden
    // ser de la plataforma: usan HasPaymentOwner, que falla cerrado igual (PaymentsTest).
    $exempt = [Membership::class, PaymentAccount::class, PaymentIntent::class];

    $classes = collect(glob(app_path('Modules/*/Models/*.php')) ?: [])
        ->map(fn (string $file) => 'App\\Modules\\'.basename(dirname($file, 2)).'\\Models\\'.basename($file, '.php'));

    expect($classes)->not->toBeEmpty();

    $checked = 0;
    $missing = [];

    foreach ($classes as $class) {
        $model = new $class;

        if (! $model instanceof Model || in_array($class, $exempt, true)) {
            continue;
        }

        if (! Schema::hasColumn($model->getTable(), 'condominium_id')) {
            continue;
        }

        $checked++;

        if (! in_array(BelongsToCondominium::class, class_uses_recursive($class), true)) {
            $missing[] = $class;
        }
    }

    // Que la regla no pase vacía: hoy hay al menos Unit, UnitResident y UserInvitation.
    expect($checked)->toBeGreaterThanOrEqual(3)
        ->and($missing)->toBe([]);
});

it('condominium_id no es asignable en masa en ningún modelo con el trait', function () {
    $classes = collect(glob(app_path('Modules/*/Models/*.php')) ?: [])
        ->map(fn (string $file) => 'App\\Modules\\'.basename(dirname($file, 2)).'\\Models\\'.basename($file, '.php'))
        ->filter(fn (string $class) => in_array(BelongsToCondominium::class, class_uses_recursive($class), true));

    $fillable = $classes->filter(fn (string $class) => (new $class)->isFillable('condominium_id'))->values()->all();

    expect($classes)->not->toBeEmpty()
        ->and($fillable)->toBe([]);
});
