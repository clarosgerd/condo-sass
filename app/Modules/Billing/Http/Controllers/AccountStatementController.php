<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Support\AccountStatement;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * H4 (BIL-14): estado de cuenta de una vivienda entre dos fechas, en pantalla y en PDF. Por defecto,
 * del 1 de enero a hoy. La autorización va en cada ruta (`can:`).
 */
final class AccountStatementController extends Controller
{
    public const string PDF_VIEW = 'billing::statements.unit';

    public function show(Request $request, int $unit, DescribeUnits $units, DescribeActiveCondominium $condominium): InertiaResponse
    {
        return Inertia::render('condominium/billing/statements/show', $this->data($request, $unit, $units, $condominium));
    }

    public function pdf(Request $request, int $unit, DescribeUnits $units, DescribeActiveCondominium $condominium): Response
    {
        $data = $this->data($request, $unit, $units, $condominium);
        $place = $condominium->handle();
        $money = fn (int $amount): string => Money::format($amount, $place['currency']);
        $date = fn (string $day): string => CarbonImmutable::parse($day)->format('d/m/Y');

        // Las opciones van antes del papel (como en el recibo de G2).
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
            ->setPaper('a4', 'portrait')
            ->stream('estado-de-cuenta-'.$data['unit']['code'].'-'.$data['filters']['from'].'-'.$data['filters']['to'].'.pdf');
    }

    /**
     * @return array{unit: array{id: int, code: string, type_label: string, contact: string|null, is_active: bool}, statement: array{opening: int, closing: int, debits: int, credits: int, after: int, movements: list<array{date: string, kind: string, description: string, debit: int, credit: int, balance: int}>}, filters: array{from: string, to: string}}
     */
    private function data(Request $request, int $unitId, DescribeUnits $units, DescribeActiveCondominium $condominium): array
    {
        $unit = $units->handle([$unitId])[$unitId] ?? null;
        abort_if($unit === null, 404);

        $timezone = $condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $to = $this->date($request->query('to')) ?? $today;
        $from = $this->date($request->query('from')) ?? $to->startOfYear();

        if ($from->greaterThan($to)) {
            $from = $to->startOfYear();
        }

        return [
            'unit' => [
                'id' => $unit['id'],
                'code' => $unit['code'],
                'type_label' => $unit['type_label'],
                'contact' => $unit['billing_contact'],
                'is_active' => $unit['is_active'],
            ],
            'statement' => AccountStatement::forUnit($unit['id'], $from, $to, $timezone),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    private function date(mixed $value): ?CarbonImmutable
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
