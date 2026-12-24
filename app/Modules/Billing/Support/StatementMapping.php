<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use Illuminate\Validation\ValidationException;

/**
 * @internal CO1 (CON-01): qué columna del extracto es cada dato (por letra: A, B, …), desde qué fila
 * empiezan los datos y cómo vienen los montos. Sirve para cualquier banco; se guarda en la cuenta
 * bancaria para la próxima vez.
 *
 * - `amounts`: `split` (una columna de débito y otra de crédito) o `signed` (una sola columna de
 *   monto, negativa cuando sale).
 * - `decimal`: el separador decimal de los montos escritos como texto (`,` en los bancos de acá).
 *
 * @phpstan-type Data array{first_row: int, date: string, description: string, reference: string|null, amounts: 'split'|'signed', debit: string|null, credit: string|null, amount: string|null, balance: string|null, decimal: ','|'.'}
 */
final readonly class StatementMapping
{
    /**
     * @param  'split'|'signed'  $amounts
     * @param  ','|'.'  $decimal
     */
    public function __construct(
        public int $firstRow,
        public string $date,
        public string $description,
        public ?string $reference,
        public string $amounts,
        public ?string $debit,
        public ?string $credit,
        public ?string $amount,
        public ?string $balance,
        public string $decimal,
    ) {}

    /**
     * Desde lo que llega del formulario (o lo guardado). Valida que las columnas sean letras y que
     * estén las que hacen falta.
     *
     * @param  array<string, mixed>  $data
     */
    public static function from(array $data): self
    {
        $column = function (string $key, bool $required) use ($data): ?string {
            $value = strtoupper(trim((string) ($data[$key] ?? '')));

            if ($value === '') {
                if ($required) {
                    throw ValidationException::withMessages(["mapping.{$key}" => __('Elegí la columna.')]);
                }

                return null;
            }

            if (preg_match('/^[A-Z]{1,2}$/', $value) !== 1) {
                throw ValidationException::withMessages(["mapping.{$key}" => __('Una columna es una letra: A, B, C…')]);
            }

            return $value;
        };

        $amounts = ($data['amounts'] ?? 'split') === 'signed' ? 'signed' : 'split';
        $firstRow = (int) ($data['first_row'] ?? 0);

        if ($firstRow < 1 || $firstRow > StatementFile::MAX_ROWS) {
            throw ValidationException::withMessages(['mapping.first_row' => __('Elegí la fila donde empiezan los movimientos.')]);
        }

        $mapping = new self(
            firstRow: $firstRow,
            date: (string) $column('date', true),
            description: (string) $column('description', true),
            reference: $column('reference', false),
            amounts: $amounts,
            debit: $amounts === 'split' ? $column('debit', true) : null,
            credit: $amounts === 'split' ? $column('credit', true) : null,
            amount: $amounts === 'signed' ? $column('amount', true) : null,
            balance: $column('balance', false),
            decimal: ($data['decimal'] ?? ',') === '.' ? '.' : ',',
        );

        $used = array_filter([$mapping->date, $mapping->description, $mapping->reference, $mapping->debit, $mapping->credit, $mapping->amount, $mapping->balance]);

        if (count($used) !== count(array_unique($used))) {
            throw ValidationException::withMessages(['mapping.date' => __('Cada dato va en una columna distinta.')]);
        }

        return $mapping;
    }

    /** @return Data */
    public function toArray(): array
    {
        return [
            'first_row' => $this->firstRow,
            'date' => $this->date,
            'description' => $this->description,
            'reference' => $this->reference,
            'amounts' => $this->amounts,
            'debit' => $this->debit,
            'credit' => $this->credit,
            'amount' => $this->amount,
            'balance' => $this->balance,
            'decimal' => $this->decimal,
        ];
    }

    /** A → 0, B → 1, … Z → 25, AA → 26. */
    public static function index(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    public static function letter(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26).$letters;
        }

        return $letters;
    }
}
