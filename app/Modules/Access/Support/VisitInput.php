<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Enums\VisitType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * K2 y Z1: limpieza y reglas de un ingreso, comunes a portería (VisitRequest) y al lote sin conexión
 * (SyncVisits). Va el CI o el nombre; CI y placa se guardan en mayúsculas y sin espacios.
 */
final class VisitInput
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> lo mismo con los campos de texto limpios
     */
    public static function clean(array $input): array
    {
        $text = fn (string $key): string => is_scalar($input[$key] ?? null) ? (string) $input[$key] : '';
        $clean = fn (string $key, bool $compact) => ($value = $compact
            ? mb_strtoupper(preg_replace('/\s+/u', '', $text($key)) ?? '')
            : trim(preg_replace('/\s+/u', ' ', $text($key)) ?? '')) === '' ? null : $value;
        $filled = fn (string $key) => ($input[$key] ?? null) === null || $input[$key] === '' ? null : $input[$key];

        return [
            ...$input,
            'document' => $clean('document', true),
            'plate' => $clean('plate', true),
            'name' => $clean('name', false),
            'notes' => $clean('notes', false),
            'unit_id' => $filled('unit_id'),
            'invitation' => $filled('invitation'),
        ];
    }

    /**
     * @param  list<int>  $unitIds  las viviendas que se aceptan
     * @param  list<int>  $pointIds  los puntos de acceso que se aceptan
     * @return array<string, list<string|ValidationRule|object>>
     */
    public static function rules(array $unitIds, array $pointIds): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(VisitType::class)],
            'document' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Z-]+$/', 'required_without_all:name,invitation'],
            'name' => ['nullable', 'string', 'max:120', 'required_without_all:document,invitation'],
            'plate' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Z-]+$/'],
            'unit_id' => ['nullable', 'integer', Rule::in($unitIds)],
            'access_point_id' => ['required', 'integer', Rule::in($pointIds)],
            'notes' => ['nullable', 'string', 'max:500'],
            'invitation' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'document' => __('CI'),
            'name' => __('nombre'),
            'plate' => __('placa'),
            'unit_id' => __('vivienda'),
            'access_point_id' => __('punto de acceso'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'document.required_without_all' => __('Anotá el CI o el nombre.'),
            'name.required_without_all' => __('Anotá el CI o el nombre.'),
            'document.regex' => __('El CI lleva solo números, letras y guion.'),
            'plate.regex' => __('La placa lleva solo números, letras y guion.'),
            'unit_id.in' => __('Elegí una vivienda activa del condominio.'),
            'access_point_id.in' => __('Elegí un punto de acceso activo.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  lo validado
     * @return array{client_uuid: string, type: string, name: string|null, document: string|null, plate: string|null, unit_id: int|null, access_point_id: int, notes: string|null, invitation: string|null}
     */
    public static function data(array $data): array
    {
        $text = fn (string $key): ?string => isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : null;

        return [
            'client_uuid' => (string) $text('client_uuid'),
            'type' => (string) $text('type'),
            'name' => $text('name'),
            'document' => $text('document'),
            'plate' => $text('plate'),
            'unit_id' => isset($data['unit_id']) && is_numeric($data['unit_id']) ? (int) $data['unit_id'] : null,
            'access_point_id' => (int) $text('access_point_id'),
            'notes' => $text('notes'),
            'invitation' => $text('invitation'),
        ];
    }
}
