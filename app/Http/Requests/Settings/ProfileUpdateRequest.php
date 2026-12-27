<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Shared\Phone\PhoneNumber;
use App\Shared\Phone\PhoneRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // WP1: el teléfono para WhatsApp es opcional.
        return [...$this->profileRules($this->user()->id), 'phone' => ['nullable', 'string', 'max:30', new PhoneRule]];
    }

    /**
     * Lo validado, con el teléfono normalizado (+591…). Sin el campo, el teléfono no cambia.
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        $data = $this->validated();

        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize(is_string($data['phone']) ? $data['phone'] : null);
        }

        return $data;
    }
}
