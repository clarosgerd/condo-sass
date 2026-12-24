<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Support\StatementMatches;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CO2 (CON-02, CON-04): lo que se hace con una línea sin cargar nada nuevo: confirmar o rechazar la
 * propuesta, marcarla como que no corresponde (con nota) o deshacer lo hecho. Deshacer una línea
 * registrada no borra el movimiento: queda en la cuenta, sin cruzar.
 */
final class ResolveStatementLine
{
    public function __construct(private readonly MatchLine $match) {}

    /** `$action`: confirm, reject, ignore (con `$note`) o undo. */
    public function handle(BankStatementLine $line, string $action, ?int $userId = null, ?string $note = null): BankStatementLine
    {
        return match ($action) {
            'confirm' => $this->confirm($line, $userId),
            'reject' => $this->reject($line),
            'ignore' => $this->ignore($line, (string) $note, $userId),
            'undo' => $this->undo($line),
            default => throw new \InvalidArgumentException('Acción desconocida: '.$action),
        };
    }

    private function confirm(BankStatementLine $line, ?int $userId = null): BankStatementLine
    {
        StatementMatches::assertStatus($line, ['proposed']);
        $movements = [];

        foreach ($line->matches()->get() as $match) {
            $movements[] = ['type' => $match->movement_type, 'id' => $match->movement_id];
        }

        return $this->match->handle($line, $movements, $userId);
    }

    private function reject(BankStatementLine $line): BankStatementLine
    {
        return $this->locked($line, ['proposed'], fn (BankStatementLine $line) => StatementMatches::reset($line));
    }

    private function ignore(BankStatementLine $line, string $note, ?int $userId = null): BankStatementLine
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => __('Contá por qué no corresponde.')]);
        }

        return $this->locked($line, StatementMatches::OPEN, function (BankStatementLine $line) use ($note, $userId): void {
            $line->matches()->delete();
            $line->forceFill(['status' => 'ignored', 'note' => mb_substr(trim($note), 0, 255), 'resolved_by' => $userId, 'resolved_at' => now()])->save();
        });
    }

    private function undo(BankStatementLine $line): BankStatementLine
    {
        return $this->locked($line, ['matched', 'registered', 'ignored'], fn (BankStatementLine $line) => StatementMatches::reset($line));
    }

    /**
     * @param  list<string>  $statuses
     * @param  callable(BankStatementLine): void  $change
     */
    private function locked(BankStatementLine $line, array $statuses, callable $change): BankStatementLine
    {
        return DB::transaction(function () use ($line, $statuses, $change): BankStatementLine {
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            StatementMatches::assertStatus($line, $statuses);
            StatementMatches::assertEditable($line->bank_statement_id);
            $change($line);

            return $line;
        });
    }
}
