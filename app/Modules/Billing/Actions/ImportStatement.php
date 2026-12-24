<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\StatementFile;
use App\Modules\Billing\Support\StatementMapping;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CO1 (CON-01): segundo paso. Con las columnas elegidas, lee el extracto subido y guarda sus líneas
 * en la cuenta bancaria. Todo o nada: con una fila que no se entiende no se importa nada.
 *
 * - Una línea ya importada en la cuenta (misma fecha, monto, detalle y referencia) no se repite. Si
 *   el archivo trae dos iguales, son dos: cuenta cuántas veces aparece cada una.
 * - El saldo inicial y final del banco: los que se cargan o, si hay columna de saldo, los que dice
 *   el archivo (en orden de fecha, de más viejo a más nuevo o al revés).
 * - El mapeo queda en la cuenta para el próximo extracto.
 *
 * @phpstan-import-type Line from StatementFile
 */
final class ImportStatement
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ProposeMatches $propose,
        private readonly RegisterBankFees $fees,
    ) {}

    /**
     * @param  array<string, mixed>  $mapping
     */
    public function handle(Treasury $treasury, string $token, array $mapping, ?int $opening, ?int $closing, ?int $importedBy = null, ?string $fileName = null): BankStatement
    {
        if ($treasury->kind !== TreasuryKind::Bank || ! $treasury->is_active) {
            throw ValidationException::withMessages(['file' => __('El extracto es de una cuenta bancaria activa.')]);
        }

        $condominiumId = $this->tenant->idOrFail();
        $pending = UploadStatementFile::folder($condominiumId).'/'.basename($token);
        $disk = Storage::disk(ReceiptFiles::DISK);

        if (preg_match('/^[0-9a-f-]{36}\.(xlsx|xls|csv)$/', $token) !== 1 || ! $disk->exists($pending)) {
            throw ValidationException::withMessages(['file' => __('El archivo ya no está: subilo de nuevo.')]);
        }

        $map = StatementMapping::from($mapping);
        ['lines' => $lines, 'errors' => $errors] = StatementFile::parse(StatementFile::grid($pending), $map);

        if ($errors !== []) {
            throw ValidationException::withMessages(['rows' => array_slice($errors, 0, 10)]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['mapping.first_row' => __('Con esas columnas no encontramos movimientos: revisá la fila donde empiezan y la columna de la fecha.')]);
        }

        [$opening, $closing] = self::balances($lines, $opening, $closing);
        $dates = array_column($lines, 'posted_on');

        return DB::transaction(function () use ($treasury, $lines, $map, $opening, $closing, $dates, $importedBy, $fileName, $pending, $disk, $condominiumId, $token): BankStatement {
            // Bloqueada la cuenta, dos importaciones a la vez no duplican.
            Treasury::query()->whereKey($treasury->id)->lockForUpdate()->first();

            $seen = [];
            $rows = [];

            foreach ($lines as $line) {
                $fingerprint = self::fingerprint($line);
                $seen[$fingerprint] = ($seen[$fingerprint] ?? 0) + 1;
                $rows[] = [...$line, 'fingerprint' => $fingerprint, 'occurrence' => $seen[$fingerprint]];
            }

            $existing = BankStatementLine::query()->where('treasury_id', $treasury->id)->whereIn('fingerprint', array_keys($seen))
                ->get(['fingerprint', 'occurrence'])->map(fn (BankStatementLine $line): string => $line->fingerprint.'#'.$line->occurrence)->flip();
            $new = array_values(array_filter($rows, fn (array $row): bool => ! $existing->has($row['fingerprint'].'#'.$row['occurrence'])));

            if ($new === []) {
                throw ValidationException::withMessages(['file' => __('Todas las líneas de este extracto ya estaban importadas.')]);
            }

            $statement = BankStatement::query()->create([
                'treasury_id' => $treasury->id,
                'period_from' => min($dates),
                'period_to' => max($dates),
                'opening_balance' => $opening,
                'closing_balance' => $closing,
                'movements_total' => array_sum(array_column($lines, 'amount')),
                'file_path' => '',
                'file_name' => mb_substr($fileName ?? $token, 0, 255),
                'rows_read' => count($lines),
                'duplicates' => count($lines) - count($new),
                'imported_by' => $importedBy,
            ]);

            foreach ($new as $row) {
                BankStatementLine::query()->create([...$row, 'treasury_id' => $treasury->id, 'bank_statement_id' => $statement->id, 'status' => 'pending']);
            }

            $path = 'statements/'.$condominiumId.'/'.$statement->id.'-'.Str::random(8).'.'.pathinfo($token, PATHINFO_EXTENSION);
            $disk->move($pending, $path);
            $statement->forceFill(['file_path' => $path])->save();
            $treasury->forceFill(['statement_mapping' => $map->toArray()])->save();
            // CO2: de entrada, lo que calza solo queda propuesto. CO3: después, los gastos del banco
            // que no estaban cargados se registran solos.
            $this->propose->handle($statement);
            $this->fees->handle($statement, $importedBy);

            return $statement;
        });
    }

    /**
     * @param  list<Line>  $lines
     * @return array{int, int}
     */
    private static function balances(array $lines, ?int $opening, ?int $closing): array
    {
        if ($opening !== null && $closing !== null) {
            return [$opening, $closing];
        }

        $withBalance = array_filter($lines, fn (array $line): bool => $line['balance'] !== null);
        $dates = array_column($lines, 'posted_on');
        $sorted = $dates;
        sort($sorted);

        if (count($withBalance) === count($lines)) {
            $first = $lines[0];
            $last = $lines[count($lines) - 1];

            // Del más viejo al más nuevo, o al revés, como lo bajan algunos bancos.
            $ends = match (true) {
                $dates === $sorted => [$first, $last],
                $dates === array_reverse($sorted) => [$last, $first],
                default => null,
            };

            if ($ends !== null) {
                [$oldest, $newest] = $ends;

                return [$opening ?? (int) $oldest['balance'] - $oldest['amount'], $closing ?? (int) $newest['balance']];
            }
        }

        throw ValidationException::withMessages(['closing_balance' => __('Cargá el saldo inicial y el final que dice el extracto.')]);
    }

    /** @param  Line  $line */
    private static function fingerprint(array $line): string
    {
        $normalize = fn (?string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $text)));

        return hash('sha256', implode('|', [$line['posted_on'], $line['amount'], $normalize($line['description']), $normalize($line['reference'])]));
    }
}
