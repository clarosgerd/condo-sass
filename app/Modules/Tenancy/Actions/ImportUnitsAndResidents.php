<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\ResidentRelation;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\UnitImportColumns;
use App\Modules\Tenancy\Support\UnitImportResult;
use App\Shared\Phone\PhoneNumber;
use App\Shared\Phone\PhoneRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * C5: importa viviendas y residentes en el condominio activo. Cada fila se valida e importa por
 * separado: las válidas quedan, las inválidas vuelven con su motivo.
 *
 * Reimportar no duplica: la vivienda se busca por código y el residente por correo dentro de la
 * vivienda; si ya están, se actualizan. Si una vivienda aparece en varias filas, sus datos salen
 * de la primera que se importa; las demás solo suman residentes. Una celda vacía de tipo o de
 * "Activa" conserva lo que la vivienda ya tenía.
 *
 * No manda correos: para que un residente entre se lo invita aparte (C7).
 */
final class ImportUnitsAndResidents
{
    public function __construct(
        private readonly CreateUnit $createUnit,
        private readonly UpdateUnit $updateUnit,
        private readonly AddResident $addResident,
        private readonly UpdateResident $updateResident,
    ) {}

    /**
     * @param  list<array{row: int, values: array<string, mixed>}>  $rows
     */
    public function handle(array $rows): UnitImportResult
    {
        $result = new UnitImportResult;
        /** @var array<string, true> $unitsDone códigos cuyos datos ya se tomaron de una fila */
        $unitsDone = [];

        foreach ($rows as ['row' => $row, 'values' => $raw]) {
            $values = $this->normalize($raw);
            $validator = Validator::make($values, $this->rules(), $this->messages(), $this->attributes());

            if ($validator->fails()) {
                $result->fail($row, $raw, array_values($validator->errors()->all()));

                continue;
            }

            try {
                DB::transaction(function () use ($values, $unitsDone, $result): void {
                    $this->importRow($values, isset($unitsDone[$values['code']]), $result);
                });
            } catch (ValidationException $exception) {
                $result->fail($row, $raw, array_values($exception->validator->errors()->all()));

                continue;
            }

            $unitsDone[$values['code']] = true;
            $result->rowsImported++;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function importRow(array $values, bool $unitDone, UnitImportResult $result): void
    {
        $code = (string) $values['code'];
        $unit = Unit::query()->where('code', $code)->lockForUpdate()->first();

        if ($unit?->isAdministration()) {
            throw ValidationException::withMessages(['code' => __('La unidad de administración no se importa.')]);
        }

        $unitData = [
            'code' => $code,
            'block' => $values['block'],
            'floor' => $values['floor'],
            'aliquot' => $values['aliquot'],
            'area_m2' => $values['area_m2'],
        ];

        if ($unit === null) {
            $unit = $this->createUnit->handle([
                ...$unitData,
                'type' => $values['type'] ?? UnitType::Dwelling->value,
                'is_active' => $values['is_active'] ?? true,
            ]);
            $result->unitsCreated++;
        } elseif (! $unitDone) {
            $this->updateUnit->handle($unit, [
                ...$unitData,
                'type' => $values['type'] ?? $unit->type->value,
                'is_active' => $values['is_active'] ?? $unit->is_active,
            ]);

            if ($unit->wasChanged()) {
                $result->unitsUpdated++;
            }
        }

        if ($values['resident_email'] === null) {
            return;
        }

        $email = mb_strtolower((string) $values['resident_email']);
        $flags = [
            'relation' => (string) $values['relation'],
            'is_primary' => (bool) ($values['is_primary'] ?? false),
            'is_billing_contact' => (bool) ($values['is_billing_contact'] ?? false),
        ];
        // WP1: el celular, si viene; vacío no borra el que ya tenga.
        $phone = $values['resident_phone'] === null ? [] : ['phone' => PhoneNumber::normalize((string) $values['resident_phone'])];

        $existing = UnitResident::query()
            ->where('unit_id', $unit->id)
            ->whereIn('user_id', User::query()->select('id')->where('email', $email))
            ->first();

        if ($existing === null) {
            $this->addResident->handle($unit, [
                'name' => (string) $values['resident_name'],
                'email' => $email,
                ...$flags,
                ...$phone,
                'since' => $values['since'],
            ]);
            $result->residentsAdded++;

            return;
        }

        $before = [$existing->relation, $existing->is_primary, $existing->is_billing_contact, $existing->since?->toDateString(), $existing->user->phone];

        $this->updateResident->handle($existing, [
            ...$flags,
            ...$phone,
            'since' => $values['since'] ?? $existing->since?->toDateString(),
            'until' => $existing->until?->toDateString(),
        ]);

        $after = [$existing->relation, $existing->is_primary, $existing->is_billing_contact, $existing->since?->toDateString(), $existing->user->phone];

        if ($before !== $after) {
            $result->residentsUpdated++;
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw): array
    {
        $text = fn (string $key): ?string => UnitImportColumns::text($raw[$key] ?? null);
        $code = $text('code');

        return [
            'code' => $code === null ? null : mb_strtoupper($code),
            'block' => $text('block'),
            'floor' => $text('floor'),
            'type' => UnitImportColumns::type($text('type')),
            'aliquot' => $this->number($text('aliquot')),
            'area_m2' => $this->number($text('area_m2')),
            'is_active' => UnitImportColumns::boolean($text('is_active')),
            'resident_name' => $text('resident_name'),
            'resident_email' => $text('resident_email'),
            'resident_phone' => $text('resident_phone'),
            'relation' => UnitImportColumns::relation($text('relation')),
            'is_primary' => UnitImportColumns::boolean($text('is_primary')),
            'is_billing_contact' => UnitImportColumns::boolean($text('is_billing_contact')),
            'since' => UnitImportColumns::date($raw['since'] ?? null),
        ];
    }

    /** Acepta coma decimal ("1,25"). */
    private function number(?string $value): ?string
    {
        return $value !== null && preg_match('/^-?\d+,\d+$/', $value) === 1 ? str_replace(',', '.', $value) : $value;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'block' => ['nullable', 'string', 'max:30'],
            'floor' => ['nullable', 'string', 'max:10'],
            'type' => ['nullable', Rule::enum(UnitType::class)->only(UnitType::selectable())],
            'aliquot' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'area_m2' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'is_active' => ['nullable', 'boolean'],
            'resident_name' => ['nullable', 'required_with:resident_email', 'string', 'max:120'],
            'resident_email' => ['nullable', 'required_with:resident_name,relation', 'email', 'max:255'],
            'resident_phone' => ['nullable', 'string', 'max:30', new PhoneRule],
            'relation' => ['nullable', 'required_with:resident_email', Rule::enum(ResidentRelation::class)],
            'is_primary' => ['nullable', 'boolean'],
            'is_billing_contact' => ['nullable', 'boolean'],
            'since' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'type.enum' => __('El tipo tiene que ser Vivienda, Área común o Comercial.'),
            'relation.enum' => __('La relación tiene que ser Propietario, Inquilino o Familiar.'),
            'is_active.boolean' => __('«Activa» tiene que ser Sí o No.'),
            'is_primary.boolean' => __('«Principal» tiene que ser Sí o No.'),
            'is_billing_contact.boolean' => __('«Contacto facturación» tiene que ser Sí o No.'),
            'since.date_format' => __('«Desde» tiene que ser una fecha (DD/MM/AAAA).'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return array_map(fn (string $label) => '«'.$label.'»', UnitImportColumns::COLUMNS);
    }
}
