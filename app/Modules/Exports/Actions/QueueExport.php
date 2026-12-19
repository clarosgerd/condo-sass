<?php

declare(strict_types=1);

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Enums\ExportStatus;
use App\Modules\Exports\Jobs\GenerateExport;
use App\Modules\Exports\Models\Export;
use App\Shared\Export\ExportFormat;
use App\Shared\Tenancy\TenantContext;

/**
 * J1: pide a la cola una exportación grande. Guarda el tipo y los filtros, no la consulta: el job
 * la vuelve a armar con ellos dentro del condominio.
 */
final class QueueExport
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function handle(int $userId, string $type, string $title, ExportFormat $format, array $params): Export
    {
        $export = Export::query()->create([
            'user_id' => $userId,
            'type' => $type,
            'title' => mb_substr($title, 0, 150),
            'format' => $format,
            'params' => $params,
            'status' => ExportStatus::Pending,
        ]);

        dispatch((new GenerateExport($export->id))->forTenant($this->tenant->idOrFail())->afterCommit());

        return $export;
    }
}
