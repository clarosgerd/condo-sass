<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

/**
 * @internal F4: resultado de una importación de consumos.
 */
final class ConsumptionImportResult
{
    /**
     * @param  list<array{row: int, values: array<string, string|null>, messages: list<string>}>  $errors
     */
    public function __construct(
        public readonly int $charges,
        public readonly int $total,
        public readonly int $withoutConsumption,
        public readonly array $errors,
        public readonly ?int $batchId,
    ) {}

    /**
     * @return array{charges: int, total: int, without_consumption: int, rows_failed: int, batch_id: int|null}
     */
    public function summary(): array
    {
        return [
            'charges' => $this->charges,
            'total' => $this->total,
            'without_consumption' => $this->withoutConsumption,
            'rows_failed' => count($this->errors),
            'batch_id' => $this->batchId,
        ];
    }
}
