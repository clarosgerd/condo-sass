<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @internal CO2 (CON-02 … CON-04): reglas comunes del cruce de una línea del extracto.
 */
final class StatementMatches
{
    /** Las líneas que todavía se pueden cruzar, registrar o marcar. */
    public const array OPEN = ['pending', 'proposed'];

    /**
     * Una línea ya resuelta (o por resolver) se puede tocar solo si está en esos estados.
     *
     * @param  list<string>  $statuses
     */
    public static function assertStatus(BankStatementLine $line, array $statuses): void
    {
        if (! in_array($line->status, $statuses, true)) {
            throw ValidationException::withMessages(['line' => __('Esta línea cambió mientras la mirabas: recargá la página.')]);
        }
    }

    /**
     * Un movimiento se anuló o cambió de caja: deja de explicar su línea. La línea (con todo lo que
     * tenía cruzado, porque la suma ya no da) vuelve a por revisar.
     */
    public static function release(string $type, int $id, string $field = 'reason'): void
    {
        $lineIds = BankStatementMatch::query()->where('movement_type', $type)->where('movement_id', $id)->pluck('bank_statement_line_id');

        if ($lineIds->isEmpty()) {
            return;
        }

        // CO2b: conciliado en un extracto cerrado, no se toca sin reabrirlo.
        $closed = BankStatement::query()->whereNotNull('closed_at')
            ->whereIn('id', BankStatementLine::query()->whereIn('id', $lineIds)->select('bank_statement_id'))->first();

        if ($closed !== null) {
            throw ValidationException::withMessages([$field => __('Está conciliado en el extracto del :from al :to, que está cerrado: reabrilo para cambiarlo.', [
                'from' => $closed->period_from->format('d/m/Y'), 'to' => $closed->period_to->format('d/m/Y'),
            ])]);
        }

        BankStatementMatch::query()->whereIn('bank_statement_line_id', $lineIds)->delete();
        BankStatementLine::query()->whereIn('id', $lineIds)->update(['status' => 'pending', 'note' => null, 'resolved_by' => null, 'resolved_at' => null]);
    }

    /** CO2b: un extracto cerrado no se cruza ni se borra. */
    public static function assertEditable(int $statementId): void
    {
        if (BankStatement::query()->whereKey($statementId)->whereNotNull('closed_at')->exists()) {
            throw ValidationException::withMessages(['statement' => __('Este extracto está cerrado: reabrilo para cambiarlo.')]);
        }
    }

    /** Vuelve la línea a por revisar, sin nada cruzado. */
    public static function reset(BankStatementLine $line): void
    {
        $line->matches()->delete();
        $line->forceFill(['status' => 'pending', 'note' => null, 'resolved_by' => null, 'resolved_at' => null])->save();
    }

    /** Lo que dice la gente: «Débito automático» y «DEBITO AUTOMATICO» son lo mismo. */
    public static function normalize(?string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii((string) $text)));
    }
}
