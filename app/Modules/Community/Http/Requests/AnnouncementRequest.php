<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use App\Modules\Community\Enums\AnnouncementAudience;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * I2: título, texto y audiencia de un comunicado. Que el bloque o el rol existan lo revisa
 * SaveAnnouncement.
 */
final class AnnouncementRequest extends FormRequest
{
    public const int BODY_MAX = 10_000;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'body' => trim(str_replace("\r\n", "\n", (string) $this->input('body'))),
            'audience_value' => trim((string) $this->input('audience_value')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'audience' => ['required', Rule::enum(AnnouncementAudience::class)],
            'audience_value' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => __('título'), 'body' => __('texto'), 'audience' => __('audiencia'), 'audience_value' => __('bloque o rol')];
    }

    /**
     * @return array{title: string, body: string, audience: AnnouncementAudience, audience_value: string|null}
     */
    public function announcementData(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'body' => $this->string('body')->toString(),
            'audience' => AnnouncementAudience::from($this->string('audience')->toString()),
            'audience_value' => $this->input('audience_value'),
        ];
    }
}
