<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Exports\Actions\WriteExportWithHeader;
use App\Modules\Tenancy\Actions\BuildPlatformOverview;
use App\Modules\Tenancy\Listings\PlatformOverviewExport;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Export\ExportFormat;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * PL3 (doc 21): el tablero de consolidación del superadmin y su Excel. La autorización va en cada ruta
 * (`can:`), como Facturación.
 */
final class DashboardController extends Controller
{
    public function index(BuildPlatformOverview $overview): Response
    {
        return Inertia::render('platform/dashboard/index', ['overview' => $overview->handle()]);
    }

    public function export(BuildPlatformOverview $overview, WriteExportWithHeader $write): BinaryFileResponse
    {
        $data = $overview->handle();
        $path = tempnam(sys_get_temp_dir(), 'plataforma');
        $write->handle(new PlatformOverviewExport($data), ExportFormat::Xlsx, (string) $path, __('Plataforma'), SubscriptionAccount::CURRENCY, SubscriptionAccount::TIMEZONE);

        return response()->download((string) $path, 'tablero-plataforma-'.$data['today'].'.xlsx')->deleteFileAfterSend();
    }
}
