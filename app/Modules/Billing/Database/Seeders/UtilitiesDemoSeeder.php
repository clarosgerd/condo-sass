<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Support\Reading;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Support\DemoDates;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Modules\Tenancy\Support\PlanFeatures;
use App\Shared\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use SplFileInfo;

/**
 * SP7 (doc 22): servicios de ejemplo, solo en los condominios cuyo plan los tiene (Profesional o la
 * Demo), para recorrer SP5 y SP6:
 *
 * - AGUA (la del consumo por planilla) pasa a ser de agua y LUZ, de luz, con medidores de las
 *   empresas de la ciudad del condominio (SC1): DELAPAZ y EPSAS en La Paz, ELFEC y SEMAPA en
 *   Cochabamba, CRE y SAGUAPAC en Santa Cruz. Sin ciudad, las de La Paz.
 * - Las lecturas de luz del mes pasado, sin cargo: este mes la anterior aparece sola.
 * - Una factura de su empresa de luz ya leída, por verificar (sin llamar a la IA).
 */
class UtilitiesDemoSeeder extends Seeder
{
    /** Precio del kWh de la demo, en centavos. */
    private const int LIGHT_PRICE = 120;

    /** SC1: las empresas de luz y agua de la demo, por ciudad del condominio. */
    private const array PROVIDERS_BY_CITY = [
        'LPZ' => ['light' => 'delapaz', 'water' => 'epsas'],
        'CBBA' => ['light' => 'elfec', 'water' => 'semapa'],
        'SCZ' => ['light' => 'cre', 'water' => 'saguapac'],
    ];

    public function run(RunForEachCondominium $forEach, ListBillableUnits $units, TenantContext $tenant, DescribeActiveCondominium $condominium): void
    {
        DemoSeeding::guard();

        $forEach->handle(function () use ($units, $tenant, $condominium): void {
            $condominiumId = $tenant->idOrFail();

            if (! in_array('utilities', PlanFeatures::ofCondominium($condominiumId), true) || UtilityMeter::query()->exists()) {
                return;
            }

            $slugs = self::PROVIDERS_BY_CITY[$condominium->handle()['city'] ?? 'LPZ'] ?? self::PROVIDERS_BY_CITY['LPZ'];
            $lightProvider = UtilityProvider::query()->where('slug', $slugs['light'])->first();
            $waterProvider = UtilityProvider::query()->where('slug', $slugs['water'])->first();
            $light = Account::query()->firstOrCreate(['code' => 'LUZ'], ['name' => 'Luz', 'type' => AccountType::Income, 'due_day' => 20]);
            $light->forceFill(['service_type' => ServiceType::Electricity])->save();
            $water = Account::query()->where('code', 'AGUA')->first();
            $water?->forceFill(['service_type' => ServiceType::Water])->save();

            $list = $units->handle();
            $last = null;

            foreach ($list as $i => $unit) {
                UtilityMeter::query()->create([
                    'account_id' => $light->id, 'unit_id' => $unit['id'],
                    'utility_provider_id' => $lightProvider?->id, 'supply_number' => (string) (4_120_300 + $i * 17),
                ]);

                if ($water !== null) {
                    UtilityMeter::query()->create([
                        'account_id' => $water->id, 'unit_id' => $unit['id'],
                        'utility_provider_id' => $waterProvider?->id, 'supply_number' => 'EP-'.(80_500 + $i),
                    ]);
                }

                $previous = (4_000 + $i * 137) * 1000;
                $current = $previous + (120 + ($i * 13) % 90) * 1000;
                MeterReading::query()->create([
                    'account_id' => $light->id, 'unit_id' => $unit['id'], 'period' => DemoDates::month(-1)->toDateString(),
                    'previous' => Reading::format($previous), 'current' => Reading::format($current),
                ]);
                $last ??= ['unit' => $unit, 'current' => $current, 'supply' => (string) (4_120_300 + $i * 17)];
            }

            if ($last !== null) {
                $this->bill($condominiumId, $light, $last, $lightProvider);
            }
        });
    }

    /**
     * La factura de este mes de la primera vivienda, como la habría dejado la lectura con IA.
     *
     * @param  array{unit: array{id: int, code: string}, current: int, supply: string}  $last
     */
    private function bill(int $condominiumId, Account $light, array $last, ?UtilityProvider $provider): void
    {
        $name = $provider->name ?? 'DELAPAZ';
        $consumption = 142_000;
        $current = $last['current'] + $consumption;
        $amount = Reading::amountFor($consumption, self::LIGHT_PRICE);
        $month = DemoDates::month();
        $data = [
            'provider' => $name, 'service_type' => 'electricity', 'account_number' => $last['supply'], 'billing_period' => $month->format('Y-m'),
            'previous_reading' => $last['current'] / 1000, 'current_reading' => $current / 1000, 'consumption' => $consumption / 1000,
            'unit' => 'kWh', 'total_amount_bs' => $amount / 100, 'due_date' => $month->addMonth()->setDay(10)->toDateString(),
        ];

        $pdf = tempnam(sys_get_temp_dir(), 'demo-bill');

        try {
            file_put_contents($pdf, Pdf::loadHTML(self::html($data, $provider))->output());
            $path = ReceiptFiles::store(new SplFileInfo($pdf), 'factura-'.strtolower($name).'.pdf', "condominiums/{$condominiumId}/utility-bills");
        } finally {
            @unlink($pdf);
        }

        UtilityBill::query()->create([
            'path' => $path, 'original_name' => 'factura-'.strtolower($name).'-'.$last['unit']['code'].'.pdf', 'mime' => 'application/pdf',
            'size' => (int) ReceiptFiles::file($path)->getSize(), 'status' => UtilityBillStatus::Extracted, 'method' => 'ai', 'extracted' => $data,
            'utility_provider_id' => $provider?->id, 'account_id' => $light->id, 'unit_id' => $last['unit']['id'], 'supply_number' => $last['supply'],
            'period' => $month->toDateString(), 'previous' => Reading::format($last['current']), 'current' => Reading::format($current),
            'amount' => $amount, 'due_date' => $data['due_date'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function html(array $data, ?UtilityProvider $provider): string
    {
        $rows = '';

        foreach ([
            ($provider->supply_label ?? 'Nro. de consumidor') => $data['account_number'], 'Período' => $data['billing_period'],
            'Lectura anterior' => $data['previous_reading'].' kWh', 'Lectura actual' => $data['current_reading'].' kWh',
            'Consumo' => $data['consumption'].' kWh', 'Total a pagar' => 'Bs '.number_format((float) $data['total_amount_bs'], 2, ',', '.'),
            'Vencimiento' => $data['due_date'],
        ] as $label => $value) {
            $rows .= '<tr><td>'.e($label).'</td><td><b>'.e((string) $value).'</b></td></tr>';
        }

        $title = $provider === null ? 'DELAPAZ' : $provider->name.' · '.$provider->legal_name;
        $nit = $provider?->nit === null ? '' : 'NIT '.$provider->nit.' · ';

        return '<h2>'.e($title).'</h2><p>'.e($nit).'Aviso de cobranza (ejemplo de la demo)</p>'
            .'<table cellpadding="6">'.$rows.'</table>';
    }
}
