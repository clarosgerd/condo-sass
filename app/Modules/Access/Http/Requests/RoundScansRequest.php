<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Actions\RecordRoundScans;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RD1 (ACC-17): un lote de pasadas por los puntos, desde la web y la app. La autorización la hace
 * la ruta.
 */
final class RoundScansRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'scans' => ['required', 'array', 'min:1', 'max:'.RecordRoundScans::MAX_ITEMS],
            'scans.*.client_uuid' => ['required', 'uuid', 'distinct'],
            'scans.*.token' => ['required', 'string', 'max:80'],
            'scans.*.scanned_at' => ['nullable', 'date'],
            'scans.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'scans.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'scans.*.accuracy' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return list<array{client_uuid: string, token: string, scanned_at?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: int|float|null}>
     */
    public function scans(): array
    {
        /** @var list<array{client_uuid: string, token: string, scanned_at?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: int|float|null}> */
        return array_values($this->validated('scans'));
    }
}
