<?php

namespace Database\Seeders;

use App\Modules\Access\Database\Seeders\AccessDemoSeeder;
use App\Modules\Access\Database\Seeders\AlarmsDemoSeeder;
use App\Modules\Access\Database\Seeders\HouseholdDemoSeeder;
use App\Modules\Access\Database\Seeders\LostFoundDemoSeeder;
use App\Modules\Billing\Database\Seeders\BillingDemoSeeder;
use App\Modules\Billing\Database\Seeders\BudgetsDemoSeeder;
use App\Modules\Billing\Database\Seeders\ExpenseLinksDemoSeeder;
use App\Modules\Billing\Database\Seeders\FundsDemoSeeder;
use App\Modules\Billing\Database\Seeders\QrPaymentsDemoSeeder;
use App\Modules\Billing\Database\Seeders\StatementsDemoSeeder;
use App\Modules\Billing\Database\Seeders\TreasuriesDemoSeeder;
use App\Modules\Billing\Database\Seeders\UtilitiesDemoSeeder;
use App\Modules\Community\Database\Seeders\CommunityDemoSeeder;
use App\Modules\Community\Database\Seeders\MeetingsDemoSeeder;
use App\Modules\Community\Database\Seeders\PollsDemoSeeder;
use App\Modules\Payments\Database\Seeders\PaymentsDemoSeeder;
use App\Modules\Reservations\Database\Seeders\ReservationsDemoSeeder;
use App\Modules\Staff\Database\Seeders\StaffDemoSeeder;
use App\Modules\Support\Database\Seeders\SupportDemoSeeder;
use App\Modules\Tasks\Database\Seeders\RecurringTasksDemoSeeder;
use App\Modules\Tasks\Database\Seeders\TasksDemoSeeder;
use App\Modules\Tenancy\Database\Seeders\TenancyDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * D9: `php artisan migrate:fresh --seed` deja una demo completa. Cada módulo suma acá su
 * seeder de ejemplo, en orden de dependencia. Sin `WithoutModelEvents`: la demo trae también su
 * historial de auditoría.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenancyDemoSeeder::class,
            BillingDemoSeeder::class,
            CommunityDemoSeeder::class,
            AccessDemoSeeder::class,
            TasksDemoSeeder::class,
            ReservationsDemoSeeder::class,
            PaymentsDemoSeeder::class,
            QrPaymentsDemoSeeder::class,
            StaffDemoSeeder::class,
            ExpenseLinksDemoSeeder::class,
            BudgetsDemoSeeder::class,
            TreasuriesDemoSeeder::class,
            FundsDemoSeeder::class,
            StatementsDemoSeeder::class,
            RecurringTasksDemoSeeder::class,
            AlarmsDemoSeeder::class,
            LostFoundDemoSeeder::class,
            HouseholdDemoSeeder::class,
            PollsDemoSeeder::class,
            MeetingsDemoSeeder::class,
            UtilitiesDemoSeeder::class,
            SupportDemoSeeder::class,
        ]);
    }
}
