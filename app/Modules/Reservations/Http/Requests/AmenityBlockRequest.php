<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RS2: un bloqueo de días enteros, del día "desde" al día "hasta" inclusive, en la hora del condominio.
 * Con horas, solo ese tramo.
 */
final class AmenityBlockRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => preg_replace('/\s+/u', ' ', trim((string) $this->string('reason'))),
            'all_day' => $this->boolean('all_day', true),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure|object>>
     */
    public function rules(): array
    {
        $timed = $this->boolean('all_day') ? ['exclude'] : ['required', 'date_format:H:i'];

        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'all_day' => ['boolean'],
            'start' => $timed,
            'end' => $timed,
            'reason' => ['required', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['from' => __('desde'), 'to' => __('hasta'), 'start' => __('hora de inicio'), 'end' => __('hora de fin'), 'reason' => __('motivo')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['to.after_or_equal' => __('El último día no puede ser antes del primero.')];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $from = CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString(), $timezone)?->startOfDay();
        $to = CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString(), $timezone)?->startOfDay();

        if ($from === null || $to === null) {
            abort(422);
        }

        if ($this->boolean('all_day')) {
            return [$from->utc(), $to->addDay()->utc()];
        }

        $end = $to->setTimeFromTimeString($this->string('end')->toString());

        return [
            $from->setTimeFromTimeString($this->string('start')->toString())->utc(),
            ($this->string('end')->toString() === '00:00' ? $end->addDay() : $end)->utc(),
        ];
    }
}
