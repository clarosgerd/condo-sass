<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Jobs\ProcessUtilityBill;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use SplFileInfo;

/**
 * SP6: guarda las facturas subidas en el disco privado y las manda a leer a la cola. Llegan como
 * archivo común (no como subida HTTP), igual que los comprobantes.
 */
final class UploadUtilityBills
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  list<array{file: SplFileInfo, name: string, mime: string}>  $files
     * @return list<UtilityBill>
     */
    public function handle(array $files, ?int $uploadedBy): array
    {
        $condominiumId = $this->tenant->idOrFail();
        $paths = [];

        try {
            return DB::transaction(function () use ($files, $uploadedBy, $condominiumId, &$paths): array {
                $bills = [];

                foreach ($files as $file) {
                    $paths[] = $path = ReceiptFiles::store($file['file'], $file['name'], "condominiums/{$condominiumId}/utility-bills");
                    $bill = UtilityBill::query()->create([
                        'path' => $path,
                        'original_name' => mb_substr($file['name'], 0, 255),
                        'mime' => $file['mime'],
                        'size' => (int) $file['file']->getSize(),
                        'uploaded_by' => $uploadedBy,
                    ]);
                    $bills[] = $bill;

                    dispatch((new ProcessUtilityBill($bill->id))->forTenant($condominiumId)->afterCommit());
                }

                return $bills;
            });
        } catch (\Throwable $exception) {
            array_map(ReceiptFiles::delete(...), $paths);

            throw $exception;
        }
    }
}
