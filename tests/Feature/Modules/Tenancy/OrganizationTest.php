<?php

use App\Models\User;
use App\Modules\Tenancy\Actions\ActivateOrganization;
use App\Modules\Tenancy\Actions\CreateOrganization;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;

it('crea una administradora activa, con país por defecto y correo normalizado', function () {
    $org = app(CreateOrganization::class)->handle([
        'name' => '  Administraciones Andinas  ',
        'contact_email' => ' Contacto@Andinas.BO ',
    ]);

    expect($org->exists)->toBeTrue()
        ->and($org->name)->toBe('Administraciones Andinas')
        ->and($org->country)->toBe('BO')
        ->and($org->status)->toBe(OrganizationStatus::Active)
        ->and($org->contact_email)->toBe('contacto@andinas.bo');
});

it('no deja fijar el estado por asignación masiva', function () {
    $org = Organization::query()->create(['name' => 'X', 'status' => 'suspended']);

    expect($org->refresh()->status)->toBe(OrganizationStatus::Active);
});

it('suspende y reactiva, y repetir no cambia nada', function () {
    $org = Organization::factory()->create();

    app(SuspendOrganization::class)->handle($org);
    app(SuspendOrganization::class)->handle($org);
    expect($org->refresh()->status)->toBe(OrganizationStatus::Suspended)
        ->and($org->isActive())->toBeFalse();

    app(ActivateOrganization::class)->handle($org);
    expect($org->refresh()->isActive())->toBeTrue();
});

it('solo el superadmin gestiona administradoras', function () {
    $org = Organization::factory()->create();
    $superadmin = User::factory()->superadmin()->create();
    $usuario = User::factory()->create();

    foreach (['viewAny', 'create'] as $permiso) {
        expect($superadmin->can($permiso, Organization::class))->toBeTrue()
            ->and($usuario->can($permiso, Organization::class))->toBeFalse();
    }
    foreach (['view', 'update'] as $permiso) {
        expect($superadmin->can($permiso, $org))->toBeTrue()
            ->and($usuario->can($permiso, $org))->toBeFalse();
    }
});

it('un usuario nuevo no es superadmin ni puede volverse uno por asignación masiva', function () {
    $usuario = User::query()->create([
        'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secreto-largo', 'is_superadmin' => true,
    ]);

    expect($usuario->refresh()->is_superadmin)->toBeFalse();
});

it('las fechas de la administradora se guardan con zona horaria', function () {
    $tipo = DB::selectOne(
        "select data_type from information_schema.columns where table_name = 'organizations' and column_name = 'created_at'"
    );

    expect($tipo->data_type)->toBe('timestamp with time zone');
});
