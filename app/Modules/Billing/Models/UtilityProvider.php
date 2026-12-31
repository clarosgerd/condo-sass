<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\ServiceType;
use App\Shared\Geography\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SP5 (doc 22): una empresa de luz, agua o gas del catálogo de la plataforma (no es de un
 * condominio). La siembra la migración 100106.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $legal_name
 * @property string|null $nit
 * @property string $city un departamento (App\Shared\Geography\Department) o NATIONAL
 * @property ServiceType $service_type
 * @property string $unit kWh o m3
 * @property string $supply_label cómo llama la empresa al número de suministro
 * @property list<string> $keywords
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UtilityProvider extends Model
{
    /** SC2: la unidad del consumo de cada servicio, como la guarda el catálogo (la migración 100106). */
    public const array UNITS = ['electricity' => 'kWh', 'water' => 'm3', 'gas' => 'm3'];

    /** SC2: a lo sumo estas palabras clave, de hasta 60 caracteres cada una. */
    private const int MAX_KEYWORDS = 10;

    /**
     * SC2: las palabras clave para reconocer la factura, de una por línea o separadas por comas. El
     * nombre va siempre; sin ninguna, el nombre y la razón social (como la migración 100106).
     *
     * @return list<string>
     */
    public static function keywordsFrom(string $input, string $name, string $legalName): array
    {
        $words = array_filter(array_map(fn (string $word): string => mb_substr(trim($word), 0, 60), preg_split('/[\n,]+/', $input) ?: []), fn (string $word): bool => $word !== '');
        $words = $words === [] ? [$name, $legalName] : [$name, ...$words];
        $unique = [];

        foreach ($words as $word) {
            $unique[mb_strtolower($word)] ??= $word;
        }

        return array_slice(array_values($unique), 0, self::MAX_KEYWORDS);
    }

    /**
     * SC2: la usa algún medidor o alguna factura, de cualquier condominio. Cruza condominios a
     * propósito, con el query builder (sin el scope de tenancy): es de solo lectura y de la plataforma.
     */
    public function inUse(): bool
    {
        return DB::table('utility_meters')->where('utility_provider_id', $this->id)->exists()
            || DB::table('utility_bills')->where('utility_provider_id', $this->id)->exists();
    }

    /** SC1: el nombre de la zona que atiende: su departamento o «Nacional». */
    public static function cityLabel(string $city): string
    {
        return $city === Department::NATIONAL ? __('Nacional') : (Department::tryFrom($city)?->label() ?? $city);
    }

    protected $fillable = ['slug', 'name', 'legal_name', 'nit', 'city', 'service_type', 'unit', 'supply_label', 'keywords', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_type' => ServiceType::class,
            'keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Las activas de un servicio, para elegir en un medidor.
     *
     * SC1: con la ciudad del condominio, primero las de esa ciudad y las nacionales (`here`) y después
     * las demás (`other`), cada grupo por nombre. No se ocultan: un condominio puede estar en el límite
     * entre dos zonas. Sin ciudad, van todas por nombre y sin grupo.
     *
     * SC2: `$keep` son las que ya usan los medidores en pantalla: aunque estén desactivadas siguen en
     * la lista, marcadas, para no perder el dato al guardar.
     *
     * @param  list<int>  $keep
     * @return list<array{value: int, label: string, supply_label: string, group: 'here'|'other'|null}>
     */
    public static function options(?ServiceType $service = null, ?string $city = null, array $keep = []): array
    {
        $here = [];
        $other = [];

        $providers = self::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $keep))
            ->when($service !== null && $service !== ServiceType::Other, fn (Builder $query) => $query->where('service_type', $service?->value))
            ->orderBy('name')
            ->get();

        foreach ($providers as $provider) {
            $group = $provider->groupFor($city);
            $option = [
                'value' => $provider->id,
                'label' => $provider->name.' · '.self::cityLabel($provider->city).($provider->is_active ? '' : ' '.__('(desactivada)')),
                'supply_label' => $provider->supply_label,
                'group' => $group,
            ];

            if ($group === 'other') {
                $other[] = $option;
            } else {
                $here[] = $option;
            }
        }

        return [...$here, ...$other];
    }

    /**
     * SC1: en qué grupo va para un condominio de esa ciudad; sin ciudad, en ninguno.
     *
     * @return 'here'|'other'|null
     */
    public function groupFor(?string $city): ?string
    {
        if ($city === null) {
            return null;
        }

        return $this->servesCity($city) ? 'here' : 'other';
    }

    /** SC1: atiende esa ciudad, porque es de ahí o porque es nacional. */
    public function servesCity(string $city): bool
    {
        return $this->city === $city || $this->city === Department::NATIONAL;
    }
}
