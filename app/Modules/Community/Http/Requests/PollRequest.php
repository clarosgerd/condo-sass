<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use App\Modules\Community\Actions\SavePoll;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * VT1 (COM-03): crear o editar una votación en borrador. El cierre llega en hora del condominio (sin
 * zona) y se guarda en UTC.
 */
final class PollRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $options = $this->input('options');

        $this->merge([
            'title' => trim((string) $this->input('title')),
            'description' => trim((string) $this->input('description')) ?: null,
            'quorum_percent' => $this->filled('quorum_percent') ? $this->input('quorum_percent') : null,
            'options' => is_array($options) ? array_values(array_map(fn (mixed $option): string => is_scalar($option) ? trim((string) $option) : '', $options)) : $options,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'mode' => ['required', Rule::enum(PollMode::class)],
            'quorum_percent' => ['nullable', 'integer', 'between:1,100'],
            'closes_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'options' => ['required', 'array', 'min:'.SavePoll::MIN_OPTIONS, 'max:'.SavePoll::MAX_OPTIONS],
            'options.*' => ['nullable', 'string', 'max:150'],
            'meeting_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('pregunta'), 'description' => __('detalle'), 'mode' => __('cómo se cuenta'),
            'quorum_percent' => __('quórum'), 'closes_at' => __('cierre'), 'options' => __('opciones'), 'options.*' => __('opción'), 'meeting_id' => __('reunión'),
        ];
    }

    /**
     * @return array{title: string, description: string|null, mode: PollMode, quorum_percent: int|null, closes_at: CarbonImmutable|null, options: list<string>, meeting_id: int|null}
     */
    public function pollData(): array
    {
        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $description = $this->validated('description');
        $closes = $this->validated('closes_at');
        /** @var list<string|null> $options */
        $options = $this->validated('options');

        return [
            'title' => (string) $this->validated('title'),
            'description' => is_string($description) ? $description : null,
            'mode' => PollMode::from((string) $this->validated('mode')),
            'quorum_percent' => $this->filled('quorum_percent') ? $this->integer('quorum_percent') : null,
            // Hora de pared del condominio: a UTC antes de guardar.
            'closes_at' => is_string($closes) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $closes, $timezone)?->utc() : null,
            'options' => array_map(fn (?string $option): string => (string) $option, $options),
            'meeting_id' => $this->filled('meeting_id') ? $this->integer('meeting_id') : null,
        ];
    }
}
