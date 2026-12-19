<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\VisitType;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * N1 (ACC-09): una invitación nueva. Las fechas sin zona son de la hora del condominio (lo que manda
 * el formulario); con zona, ese instante (la app). CI y placa van como en las visitas.
 */
class VisitInvitationRequest extends FormRequest
{
    /** Para algo más largo está la visita recurrente (ACC-11). */
    public const int MAX_DAYS = 30;

    public const int MAX_DAYS_AHEAD = 90;

    public const int MAX_USES = 100;

    protected function prepareForValidation(): void
    {
        $clean = fn (string $key, bool $compact) => ($value = $compact
            ? mb_strtoupper(preg_replace('/\s+/u', '', $this->text($key)) ?? '')
            : trim(preg_replace('/\s+/u', ' ', $this->text($key)) ?? '')) === '' ? null : $value;

        $this->merge([
            'name' => $clean('name', false),
            'document' => $clean('document', true),
            'plate' => $clean('plate', true),
            'instructions' => trim($this->text('instructions')) === '' ? null : trim($this->text('instructions')),
            'max_uses' => $this->filled('max_uses') ? $this->input('max_uses') : 1,
        ]);
    }

    /**
     * Las unidades para las que puede invitar.
     *
     * @return list<int>
     */
    protected function unitIds(): array
    {
        return array_column(app(ListResidentUnits::class)->handle((int) $this->user()?->id), 'id');
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::in($this->unitIds())],
            'type' => ['required', Rule::enum(VisitType::class)],
            'name' => ['required', 'string', 'max:120'],
            'document' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Z-]+$/'],
            'plate' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Z-]+$/'],
            'valid_from' => ['required', 'string', 'date'],
            'valid_until' => ['required', 'string', 'date'],
            'max_uses' => ['required', 'integer', 'between:1,'.self::MAX_USES],
            'instructions' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();

            if (! $errors->has('max_uses') && (int) $this->input('max_uses') > 1 && $this->input('document') !== null) {
                $errors->add('document', __('El CI es de una sola persona: dejalo vacío si invitás a un grupo.'));
            }

            if ($errors->hasAny(['valid_from', 'valid_until'])) {
                return;
            }

            $from = $this->instant('valid_from');
            $until = $this->instant('valid_until');

            if ($until->lessThanOrEqualTo($from)) {
                $errors->add('valid_until', __('Tiene que terminar después de empezar.'));
            } elseif ($until->isPast()) {
                $errors->add('valid_until', __('Ese momento ya pasó.'));
            } elseif ($until->greaterThan($from->addDays(self::MAX_DAYS))) {
                $errors->add('valid_until', __('Una invitación dura como mucho :days días.', ['days' => self::MAX_DAYS]));
            }

            if ($from->greaterThan(now()->addDays(self::MAX_DAYS_AHEAD))) {
                $errors->add('valid_from', __('Se invita con hasta :days días de anticipación.', ['days' => self::MAX_DAYS_AHEAD]));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'unit_id' => __('unidad'),
            'name' => __('nombre'),
            'document' => __('CI'),
            'plate' => __('placa'),
            'valid_from' => __('desde'),
            'valid_until' => __('hasta'),
            'max_uses' => __('cantidad de personas'),
            'instructions' => __('indicaciones'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.in' => __('Elegí una de tus unidades.'),
            'document.regex' => __('El CI lleva solo números, letras y guion.'),
            'plate.regex' => __('La placa lleva solo números, letras y guion.'),
        ];
    }

    /**
     * @return array{unit_id: int, type: string, name: string, document: string|null, plate: string|null, valid_from: CarbonImmutable, valid_until: CarbonImmutable, max_uses: int, instructions: string|null}
     */
    public function invitationData(): array
    {
        $data = $this->validated();

        return [
            'unit_id' => (int) $data['unit_id'],
            'type' => (string) $data['type'],
            'name' => (string) $data['name'],
            'document' => $data['document'] ?? null,
            'plate' => $data['plate'] ?? null,
            'valid_from' => $this->instant('valid_from'),
            'valid_until' => $this->instant('valid_until'),
            'max_uses' => (int) $data['max_uses'],
            'instructions' => $data['instructions'] ?? null,
        ];
    }

    private function instant(string $key): CarbonImmutable
    {
        return CarbonImmutable::parse($this->text($key), app(DescribeActiveCondominium::class)->handle()['timezone'])->utc();
    }

    /** Un arreglo en lugar de un texto cuenta como vacío. */
    private function text(string $key): string
    {
        $value = $this->input($key);

        return is_scalar($value) ? (string) $value : '';
    }
}
