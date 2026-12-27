<?php

use App\Modules\Access\AccessServiceProvider;
use App\Modules\Billing\BillingServiceProvider;
use App\Modules\Community\CommunityServiceProvider;
use App\Modules\Exports\ExportsServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Reservations\ReservationsServiceProvider;
use App\Modules\Staff\StaffServiceProvider;
use App\Modules\Support\SupportServiceProvider;
use App\Modules\Tasks\TasksServiceProvider;
use App\Modules\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TenancyServiceProvider::class,
    ExportsServiceProvider::class,
    BillingServiceProvider::class,
    CommunityServiceProvider::class,
    AccessServiceProvider::class,
    TasksServiceProvider::class,
    PaymentsServiceProvider::class,
    ReservationsServiceProvider::class,
    StaffServiceProvider::class,
    SupportServiceProvider::class,
];
