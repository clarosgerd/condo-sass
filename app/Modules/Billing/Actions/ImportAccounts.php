<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\AccountImportColumns;
use App\Modules\Billing\Support\AccountImportResult;
use App\Shared\Import\Cells;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * E2 (BIL-01): carga cuentas por plantilla en el condominio activo. Cada fila se valida e importa
 * por separado: las válidas quedan, las inválidas vuelven con su motivo.
 *
 * Reimportar no duplica: la cuenta se busca por código y, si existe, se actualiza. Una celda vacía
 * de tipo o de "Activa" conserva lo que la cuenta ya tenía (en una nueva: Ingreso y Sí). De una
 * cuenta de sistema solo cambia el nombre; pedirle otro tipo o desactivarla es un error de la fila.
 * Un código repetido en el archivo se importa una vez: las filas siguientes vuelven con error.
 */
final class ImportAccounts
{
    public function __construct(
        private readonly CreateAccount $create,
        private readonly UpdateAccount $update,
    ) {}

    /**
     * @param  list<array{row: int, values: array<string, mixed>}>  $rows
     */
    public function handle(array $rows): AccountImportResult
    {
        $result = new AccountImportResult;
        /** @var array<string, int> $seen código => fila donde apareció */
        $seen = [];

        foreach ($rows as ['row' => $row, 'values' => $raw]) {
            $values = $this->normalize($raw);
            $validator = Validator::make($values, $this->rules(), $this->messages(), $this->attributes());

            if ($validator->fails()) {
                $result->fail($row, $raw, array_values($validator->errors()->all()));

                continue;
            }

            /** @var string $code */
            $code = $values['code'];

            if (isset($seen[$code])) {
                $result->fail($row, $raw, [__('El código :code ya está en la fila :row.', ['code' => $code, 'row' => $seen[$code]])]);

                continue;
            }

            $seen[$code] = $row;
            $account = Account::query()->where('code', $code)->first();

            if ($account?->is_system && $this->changesLockedFields($account, $values)) {
                $result->fail($row, $raw, [__('La cuenta :code es del sistema: solo se le puede cambiar el nombre.', ['code' => $code])]);

                continue;
            }

            // Ya validado: «Activa» es Sí, No o vacío.
            $active = is_bool($values['is_active']) ? $values['is_active'] : null;

            DB::transaction(function () use ($account, $values, $active, $result): void {
                if ($account === null) {
                    $this->create->handle([
                        'code' => (string) $values['code'],
                        'name' => (string) $values['name'],
                        'type' => $values['type'] ?? AccountType::Income->value,
                        'is_active' => $active ?? true,
                    ]);
                    $result->created++;
                } else {
                    $this->update->handle($account, [
                        'code' => $account->code,
                        'name' => (string) $values['name'],
                        'type' => $values['type'] ?? $account->type->value,
                        'is_active' => $active ?? $account->is_active,
                    ]);

                    if ($account->wasChanged()) {
                        $result->updated++;
                    }
                }

                $result->rowsImported++;
            });
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{code: string|null, name: string|null, type: string|null, is_active: bool|string|null}
     */
    private function normalize(array $raw): array
    {
        $code = Cells::text($raw['code'] ?? null);

        return [
            'code' => $code === null ? null : mb_strtoupper($code),
            'name' => Cells::text($raw['name'] ?? null),
            'type' => AccountImportColumns::type(Cells::text($raw['type'] ?? null)),
            'is_active' => Cells::boolean(Cells::text($raw['is_active'] ?? null)),
        ];
    }

    /**
     * @param  array{code: string|null, name: string|null, type: string|null, is_active: bool|string|null}  $values
     */
    private function changesLockedFields(Account $account, array $values): bool
    {
        return ($values['type'] !== null && $values['type'] !== $account->type->value)
            || $values['is_active'] === false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'code' => ['required', 'string', 'min:2', 'max:10', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(AccountType::class)],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'code.regex' => __('El código lleva solo letras, números, guion o guion bajo, sin espacios.'),
            'type.enum' => __('El tipo tiene que ser Ingreso o Egreso.'),
            'is_active.boolean' => __('«Activa» tiene que ser Sí o No.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return array_map(fn (string $label) => mb_strtolower($label), AccountImportColumns::COLUMNS);
    }
}
