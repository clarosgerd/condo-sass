<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\BuildDebtReminders;
use App\Modules\Billing\Support\AccountStatement;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * H4 (BIL-14): estado de cuenta de una vivienda entre dos fechas, en pantalla y en PDF. Por defecto,
 * del 1 de enero a hoy. La autorización va en cada ruta (`can:`).
 *
 * I1: el residente ve el de sus unidades con `mine` y `minePdf` (la misma página, en modo residente).
 * La API arma lo mismo con `build`.
 */
final class AccountStatementController extends Controller
{
    public const string PDF_VIEW = 'billing::statements.unit';

    public function show(Request $request, int $unit, BuildDebtReminders $reminders): InertiaResponse
    {
        $data = self::fromRequest($request, $unit);
        $today = CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
        // WP1: el recordatorio de deuda por WhatsApp, si la vivienda tiene algo vencido.
        $reminder = $reminders->handle([$unit], $today)[$unit] ?? null;

        return Inertia::render('condominium/billing/statements/show', [...$data, 'mode' => 'admin', 'reminder' => DebtStatusController::reminder($reminder)]);
    }

    public function pdf(Request $request, int $unit): Response
    {
        return self::stream(self::fromRequest($request, $unit));
    }

    public function mine(Request $request, int $unit): InertiaResponse
    {
        return Inertia::render('condominium/billing/statements/show', [...self::fromRequest($request, $unit), 'mode' => 'resident']);
    }

    public function minePdf(Request $request, int $unit): Response
    {
        return self::stream(self::fromRequest($request, $unit));
    }

    /**
     * @param  array{unit: array{id: int, code: string, type_label: string, contact: string|null, is_active: bool}, statement: array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}, filters: array{from: string, to: string}}  $data
     */
    public static function stream(array $data): Response
    {
        return self::document($data)
            ->stream('estado-de-cuenta-'.$data['unit']['code'].'-'.$data['filters']['from'].'-'.$data['filters']['to'].'.pdf');
    }

    /**
     * El PDF (A4). Las opciones van antes del papel, como en el recibo de G2.
     *
     * @param  array{unit: array{id: int, code: string, type_label: string, contact: string|null, is_active: bool}, statement: array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}, filters: array{from: string, to: string}}  $data
     */
    public static function document(array $data): Document
    {
        $place = app(DescribeActiveCondominium::class)->handle();
        $money = fn (int $amount): string => Money::format($amount, $place['currency']);
        $date = fn (string $day): string => CarbonImmutable::parse($day)->format('d/m/Y');

        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'tempDir' => storage_path('framework')])
            ->loadView(self::PDF_VIEW, [
                'condominium' => ['name' => $place['name'], 'address' => $place['address']],
                'unit' => $data['unit'],
                'from' => $date($data['filters']['from']),
                'to' => $date($data['filters']['to']),
                'opening' => $money($data['statement']['opening']),
                'closing' => $money($data['statement']['closing']),
                'debits' => $money($data['statement']['debits']),
                'credits' => $money($data['statement']['credits']),
                'closingInFavor' => $data['statement']['closing'] < 0,
                'after' => $data['statement']['after'] === 0 ? null : $money($data['statement']['after']),
                'ledger' => $money($data['statement']['closing'] + $data['statement']['after']),
                'movements' => array_map(fn (array $movement): array => [
                    'date' => $date($movement['date']),
                    'description' => $movement['description'],
                    'debit' => $movement['debit'] > 0 ? $money($movement['debit']) : '',
                    'credit' => $movement['credit'] > 0 ? $money($movement['credit']) : '',
                    'balance' => $money($movement['balance']),
                ], $data['statement']['movements']),
                'issuedAt' => CarbonImmutable::now($place['timezone'])->format('d/m/Y H:i'),
            ])
            ->setPaper('a4', 'portrait');
    }

    /**
     * @return array{unit: array{id: int, code: string, type_label: string, contact: string|null, is_active: bool}, statement: array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}, filters: array{from: string, to: string}}
     */
    private static function fromRequest(Request $request, int $unitId): array
    {
        return self::build($unitId, $request->query('from'), $request->query('to'));
    }

    /**
     * El estado de cuenta de una unidad del condominio activo (404 si no es de acá). Fechas como
     * AAAA-MM-DD; si faltan o no valen, del 1 de enero al día de hoy.
     *
     * @return array{unit: array{id: int, code: string, type_label: string, contact: string|null, is_active: bool}, statement: array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}, filters: array{from: string, to: string}}
     */
    public static function build(int $unitId, mixed $from, mixed $to): array
    {
        $unit = app(DescribeUnits::class)->handle([$unitId])[$unitId] ?? null;
        abort_if($unit === null, 404);

        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $until = self::date($to) ?? $today;
        $since = self::date($from) ?? $until->startOfYear();

        if ($since->greaterThan($until)) {
            $since = $until->startOfYear();
        }

        return [
            'unit' => [
                'id' => $unit['id'],
                'code' => $unit['code'],
                'type_label' => $unit['type_label'],
                'contact' => $unit['billing_contact'],
                'is_active' => $unit['is_active'],
            ],
            'statement' => AccountStatement::forUnit($unit['id'], $since, $until, $timezone),
            'filters' => ['from' => $since->toDateString(), 'to' => $until->toDateString()],
        ];
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}
