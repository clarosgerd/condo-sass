<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * MT1 (COM-04): crear o editar una reunión. La fecha llega en hora del condominio (sin zona) y se
 * guarda en UTC. El link tiene que ser https.
 */
final class MeetingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'agenda' => trim((string) $this->input('agenda')) ?: null,
            'location' => trim((string) $this->input('location')) ?: null,
            'link' => trim((string) $this->input('link')) ?: null,
            'quorum_percent' => $this->filled('quorum_percent') ? $this->input('quorum_percent') : null,
            'duration_minutes' => $this->filled('duration_minutes') ? $this->input('duration_minutes') : 60,
            'quorum_basis' => $this->input('quorum_basis') ?: MeetingQuorumBasis::Units->value,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'agenda' => ['nullable', 'string', 'max:4000'],
            'audience' => ['required', Rule::enum(MeetingAudience::class)],
            'modality' => ['required', Rule::enum(MeetingModality::class)],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'duration_minutes' => ['required', 'integer', 'between:15,720'],
            'location' => ['nullable', 'string', 'max:200'],
            'link' => ['nullable', 'string', 'max:500', 'url:https'],
            'quorum_basis' => ['required', Rule::enum(MeetingQuorumBasis::class)],
            'quorum_percent' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('título'), 'agenda' => __('orden del día'), 'audience' => __('tipo de reunión'),
            'modality' => __('modalidad'), 'starts_at' => __('fecha y hora'), 'duration_minutes' => __('duración'),
            'location' => __('lugar'), 'link' => __('link de la sala'), 'quorum_basis' => __('cómo se mide el quórum'),
            'quorum_percent' => __('quórum'),
        ];
    }

    /**
     * @return array{title: string, agenda: string|null, audience: MeetingAudience, modality: MeetingModality, starts_at: CarbonImmutable|null, duration_minutes: int, location: string|null, link: string|null, quorum_basis: MeetingQuorumBasis, quorum_percent: int|null}
     */
    public function meetingData(): array
    {
        $timezone = app(DescribeActiveCondominium::class)->handle()['timezone'];
        $starts = $this->validated('starts_at');
        $text = fn (string $key): ?string => is_string($value = $this->validated($key)) ? $value : null;

        return [
            'title' => (string) $this->validated('title'),
            'agenda' => $text('agenda'),
            'audience' => MeetingAudience::from((string) $this->validated('audience')),
            'modality' => MeetingModality::from((string) $this->validated('modality')),
            // Hora de pared del condominio: a UTC antes de guardar.
            'starts_at' => is_string($starts) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $starts, $timezone)?->utc() : null,
            'duration_minutes' => $this->integer('duration_minutes'),
            'location' => $text('location'),
            'link' => $text('link'),
            'quorum_basis' => MeetingQuorumBasis::from((string) $this->validated('quorum_basis')),
            'quorum_percent' => $this->filled('quorum_percent') ? $this->integer('quorum_percent') : null,
        ];
    }
}
