<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * X3: una administradora se registra sola. Nace en revisión, con su responsable y el cobro del primer
 * mes, que vence a los 7 días. Recién con el alta del superadmin se puede entrar a sus condominios.
 */
final class RegisterOrganization
{
    public const int DAYS_TO_PAY = 7;

    public function __construct(private readonly CreateSubscriptionCharge $charge) {}

    /**
     * @param  array{organization: string, tax_id?: string|null, phone: string, plan_id: int, name: string, email: string, password: string}  $data
     * @return array{organization: Organization, user: User}
     */
    public function handle(array $data): array
    {
        $plan = Plan::query()->where('is_active', true)->where('monthly_price', '>', 0)->find($data['plan_id'])
            ?? throw ValidationException::withMessages(['plan_id' => __('Elegí uno de los planes.')]);

        $result = DB::transaction(function () use ($data, $plan): array {
            $user = User::query()->create(['name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])), 'password' => $data['password']]);
            $organization = new Organization([
                'name' => trim($data['organization']),
                'country' => 'BO',
                'plan_id' => $plan->id,
                'contact_email' => $user->email,
                'phone' => trim($data['phone']),
                'tax_id' => isset($data['tax_id']) ? trim($data['tax_id']) : null,
            ]);
            $organization->status = OrganizationStatus::Pending;
            $organization->requested_at = now();
            $organization->save();
            OrganizationManager::query()->create(['organization_id' => $organization->id, 'user_id' => $user->id]);

            $today = SubscriptionAccount::today();
            $this->charge->handle($organization, [
                'period' => $today->startOfMonth(),
                'amount' => (int) $plan->monthly_price,
                'due_date' => $today->addDays(self::DAYS_TO_PAY),
            ]);

            return ['organization' => $organization, 'user' => $user];
        });

        // El correo para verificar la cuenta.
        event(new Registered($result['user']));
        Notification::send(User::query()->where('is_superadmin', true)->get(), new SubscriptionNotice(
            __('Nueva administradora: :organization', ['organization' => $result['organization']->name]),
            [
                __('Se registró con el plan :plan y tiene que pagar el primer mes.', ['plan' => $plan->name]),
                __('Responsable: :name, :email, :phone', ['name' => $result['user']->name, 'email' => $result['user']->email, 'phone' => (string) $result['organization']->phone]),
            ],
            __('Ver la administradora'),
            route('platform.organizations.edit', $result['organization']),
        ));

        return $result;
    }
}
