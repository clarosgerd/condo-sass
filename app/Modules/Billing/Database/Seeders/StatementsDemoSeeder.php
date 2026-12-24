<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\ImportStatement;
use App\Modules\Billing\Actions\UploadStatementFile;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * CO2: en la demo, el extracto del mes de la cuenta de cobro, importado como desde la pantalla (con
 * su archivo y las propuestas del sistema), para cruzarlo y cerrarlo. Lo arma con los movimientos
 * del mes de la cuenta, con lo que pasa en la vida real:
 * - los abonos del mismo día llegan juntos, en una acreditación QR (CO3: si son por QR, se proponen
 *   juntos; si no, se cruzan a mano con varios);
 * - el último egreso todavía no lo cobró el banco (queda en tránsito);
 * - una comisión del banco que no está en el sistema (CO3: se carga sola como gasto bancario);
 * - un débito por error y su reversión (no corresponden).
 * No repite si ya hay extractos.
 */
class StatementsDemoSeeder extends Seeder
{
    public const int FEE = 1_500;

    public const int MISTAKE = 9_900;

    public function run(RunForEachCondominium $forEach, ImportStatement $import, DescribeActiveCondominium $condominium, TenantContext $tenant): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($import, $condominium, $tenant): void {
            $bank = Treasuries::collection();

            if ($bank === null || $bank->opening_on === null || BankStatement::query()->exists()) {
                return;
            }

            $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
            $from = $today->startOfMonth();
            $movements = TreasuryBalances::ledger($bank, $from, $today)['rows'];

            if (count($movements) < 3) {
                return;
            }

            // El último egreso del mes no llegó al banco.
            $pending = collect($movements)->where('kind', 'expense')->last();
            $lines = [];

            foreach (collect($movements)->reject(fn (array $row): bool => $row === $pending)->groupBy('date') as $date => $day) {
                $payments = $day->where('kind', 'payment');

                if ($payments->count() > 1) {
                    $lines[] = [$date, 'Abonos QR del día', 'QR-'.str_replace('-', '', (string) $date), $payments->sum('in')];
                }

                foreach ($day as $row) {
                    if ($row['kind'] === 'payment' && $payments->count() > 1) {
                        continue;
                    }

                    $lines[] = [$date, match ($row['kind']) {
                        'payment' => 'Depósito '.$row['label'],
                        'expense' => 'Pago '.mb_strtolower((string) $row['detail']),
                        'refund' => str_replace('Reintegro · ', 'Transferencia a ', $row['label']),
                        default => $row['label'],
                    }, null, $row['in'] - $row['out']];
                }
            }

            $last = (string) collect($movements)->max('date');
            $lines[] = [$last, 'Comisión mantenimiento de cuenta', 'COM-'.str_replace('-', '', $last), -self::FEE];
            $lines[] = [$last, 'Débito por error', null, -self::MISTAKE];
            $lines[] = [$last, 'Reversión débito por error', null, self::MISTAKE];
            usort($lines, fn (array $a, array $b): int => $a[0] <=> $b[0]);

            $balance = TreasuryBalances::current($from->subDay())[$bank->id] ?? 0;
            $money = fn (int $cents): string => number_format(abs($cents) / 100, 2, ',', '.');
            $csv = ['Fecha;Descripción;Referencia;Débito;Crédito;Saldo'];

            foreach ($lines as [$date, $description, $reference, $amount]) {
                $balance += $amount;
                $csv[] = implode(';', [CarbonImmutable::parse($date)->format('d/m/Y'), $description, $reference ?? '', $amount < 0 ? $money($amount) : '', $amount > 0 ? $money($amount) : '', ($balance < 0 ? '-' : '').$money($balance)]);
            }

            $token = Str::uuid()->toString().'.csv';
            Storage::disk(ReceiptFiles::DISK)->put(UploadStatementFile::folder($tenant->idOrFail()).'/'.$token, implode("\n", $csv)."\n");

            $import->handle($bank, $token, [
                'first_row' => 2, 'date' => 'A', 'description' => 'B', 'reference' => 'C',
                'amounts' => 'split', 'debit' => 'D', 'credit' => 'E', 'balance' => 'F', 'decimal' => ',',
            ], null, null, null, 'extracto-'.$from->format('Y-m').'.csv');
        });
    }
}
