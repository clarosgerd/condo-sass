<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @internal RE4: reglas de las rendiciones de un condominio.
 *
 * - Van en orden: la primera es la que elija la administración; después, mes a mes, y una se cierra
 *   recién cuando la anterior está aprobada (su saldo final es el inicial de la siguiente).
 * - Un mes se cierra cuando terminó.
 * - Con la rendición cerrada o aprobada, el mes no admite egresos nuevos ni anulaciones.
 */
final class MonthlyReports
{
    public static function for(CarbonImmutable $month): ?MonthlyReport
    {
        return MonthlyReport::query()->where('period', $month->startOfMonth()->toDateString())->first();
    }

    /** La rendición del mes anterior, si existe. */
    public static function previous(CarbonImmutable $month): ?MonthlyReport
    {
        return self::for($month->startOfMonth()->subMonth());
    }

    /** Si no hay rendiciones antes de este mes: la primera lleva el saldo inicial a mano. */
    public static function isFirst(CarbonImmutable $month): bool
    {
        return ! MonthlyReport::query()->where('period', '<', $month->startOfMonth()->toDateString())->exists();
    }

    /**
     * Por qué no se puede cerrar todavía (vacío: se puede).
     *
     * @return list<string>
     */
    public static function closingBlockers(CarbonImmutable $month, CarbonImmutable $today): array
    {
        $blockers = [];

        // Por la clave del mes, no por instantes: el mes viene sin zona y "hoy" en la del condominio.
        if ($month->format('Y-m') >= $today->format('Y-m')) {
            $blockers[] = __('El mes todavía no terminó.');
        }

        if (! self::isFirst($month)) {
            $previous = self::previous($month);

            if ($previous === null) {
                $blockers[] = __('Falta la rendición de :month: van mes a mes.', ['month' => $month->subMonth()->translatedFormat('F \d\e Y')]);
            } elseif ($previous->status !== MonthlyReportStatus::Approved) {
                $blockers[] = __('La rendición de :month todavía no está aprobada.', ['month' => $month->subMonth()->translatedFormat('F \d\e Y')]);
            }
        }

        return $blockers;
    }

    /** El mes de esa fecha no tiene la rendición cerrada ni aprobada; si la tiene, avisa en ese campo. */
    public static function assertOpen(CarbonImmutable $date, string $field): void
    {
        $report = self::for($date);

        if ($report !== null && $report->status->isLocked()) {
            throw ValidationException::withMessages([$field => __('La rendición de :month ya está cerrada: registralo con una fecha de un mes abierto y aclaralo en el detalle.', [
                'month' => $date->translatedFormat('F \d\e Y'),
            ])]);
        }
    }
}
