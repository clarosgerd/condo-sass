<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * LF1 (ACC-19): resolver un aviso, con una nota opcional («lo retiró en portería»).
 */
final class ResolveLostFoundRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['resolution' => ['nullable', 'string', 'max:200']];
    }

    public function resolution(): ?string
    {
        $value = $this->validated('resolution');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
