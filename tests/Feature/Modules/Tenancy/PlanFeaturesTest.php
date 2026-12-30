<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\PlanFeatures;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/*
 * SP4 (doc 22): las funciones del plan. Servicios (`utilities`) es de Profesional y de la Demo;
 * Básico, Premium y una administradora sin plan no lo tienen.
 */

beforeEach(function () {
    $this->condominium = Condominium::factory()->create();
    $this->user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->user, CondominiumRole::Admin);
    $this->onPlan = function (?string $name): bool {
        $this->condominium->organization->update(['plan_id' => $name === null ? null : Plan::query()->where('name', $name)->value('id')]);

        return app(TenantContext::class)->run($this->condominium->id, fn (): bool => Gate::forUser($this->user)->allows('plan.utilities'));
    };
});

it('da servicios a Profesional y a la Demo, no a Básico, Premium ni sin plan', function () {
    expect(($this->onPlan)('Profesional'))->toBeTrue()
        ->and(($this->onPlan)('Demo'))->toBeTrue()
        ->and(($this->onPlan)('Básico'))->toBeFalse()
        ->and(($this->onPlan)('Premium'))->toBeFalse()
        ->and(($this->onPlan)(null))->toBeFalse();
});

it('fuera de un condominio no hay funciones del plan', function () {
    $this->condominium->organization->update(['plan_id' => Plan::query()->where('name', 'Profesional')->value('id')]);

    expect(Gate::forUser($this->user)->allows('plan.utilities'))->toBeFalse()
        ->and(PlanFeatures::ofCondominium($this->condominium->id))->toBe(['utilities'])
        ->and(PlanFeatures::ability(Plan::UTILITIES))->toBe('plan.utilities');
});
