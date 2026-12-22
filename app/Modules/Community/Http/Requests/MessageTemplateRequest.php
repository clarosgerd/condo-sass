<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tema, título y texto de un mensaje común. El límite deja que el texto completo entre en el enlace.
 */
final class MessageTemplateRequest extends FormRequest
{
    public const int BODY_MAX = 1500;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'topic' => trim((string) $this->string('topic')),
            'title' => trim((string) $this->string('title')),
            'body' => trim(str_replace("\r\n", "\n", (string) $this->string('body'))),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['topic' => __('tema'), 'title' => __('título'), 'body' => __('texto')];
    }

    /**
     * @return array{topic: string, title: string, body: string}
     */
    public function templateData(): array
    {
        return [
            'topic' => $this->string('topic')->toString(),
            'title' => $this->string('title')->toString(),
            'body' => $this->string('body')->toString(),
        ];
    }
}
