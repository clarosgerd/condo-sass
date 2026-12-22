<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * RS2: la administración reserva un área para una vivienda. Día y horas en la hora del condominio;
 * "hasta 00:00" es la medianoche del final del día. Las reglas del área las revisa CreateReservation.
 * RS4: desde "Mis reservas", el residente solo elige entre sus viviendas vigentes.
 */
final class ReservationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $note = trim((string) $this->string('note'));
        $this->merge(['note' => $note === '' ? null : $note, 'no_charge' => $this->boolean('no_charge')]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure|object>>
     */
    public function rules(): array
    {
        $units = array_map(fn (array $unit): int => $unit['id'], $this->byResident()
            ? app(ListResidentUnits::class)->handle((int) $this->user()?->id)
            : app(ListActiveUnits::class)->handle());

        return [
            'amenity_id' => ['required', 'integer', Rule::exists('amenities', 'id')->where('condominium_id', app(DescribeActiveCondominium::class)->handle()['id'])],
            'unit_id' => ['required', 'integer', Rule::in($units)],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
            // RP1: solo cuenta en la reserva de la administración.
            'no_charge' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['amenity_id' => __('área'), 'unit_id' => __('vivienda'), 'date' => __('día'), 'start' => __('desde'), 'end' => __('hasta'), 'note' => __('nota')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['unit_id.in' => $this->byResident() ? __('Elegí una de tus viviendas.') : __('Elegí una vivienda activa del condominio.')];
    }

    public function byResident(): bool
    {
        return $this->routeIs('condominium.my-reservations.*', 'api.v1.reservations.*');
    }

    public function amenity(): Amenity
    {
        return Amenity::query()->findOrFail($this->integer('amenity_id'));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $day = $this->string('date')->toString();
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $day.' '.$this->string('start'), $timezone);
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i', $day.' '.$this->string('end'), $timezone);

        if ($start === null || $end === null) {
            abort(422);
        }

        // "Hasta 00:00" es el final del día.
        if ($this->string('end')->toString() === '00:00') {
            $end = $end->addDay();
        }

        return [$start->utc(), $end->utc()];
    }
}
