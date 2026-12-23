<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffFiles;
use App\Modules\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** PE1: la ficha de una persona del personal. Va por POST multipart, por la foto. */
final class StaffMemberRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->route('organization');
        $member = $this->route('staffMember');

        return [
            'name' => ['required', 'string', 'max:120'],
            'document_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique('staff_members', 'document_number')
                    ->where('organization_id', $organization instanceof Organization ? $organization->id : 0)
                    ->ignore($member instanceof StaffMember ? $member->id : null)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ ()-]+$/'],
            'position' => ['required', Rule::enum(StaffPosition::class)],
            'hired_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:2100-12-31'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:'.StaffFiles::PHOTO_MIMES, 'max:'.StaffFiles::PHOTO_MAX_KB],
            'remove_photo' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => __('nombre'),
            'document_number' => __('CI'),
            'phone' => __('teléfono'),
            'position' => __('puesto'),
            'hired_on' => __('fecha de ingreso'),
            'notes' => __('notas'),
            'photo' => __('foto'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document_number.unique' => __('Ya hay otra persona del personal con ese CI.'),
            'document_number.regex' => __('El CI lleva solo letras, números y guiones.'),
            'phone.regex' => __('El teléfono lleva solo números, espacios y + ( ) -.'),
            'photo.image' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.mimes' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.max' => __('La foto pesa más de :max KB.'),
        ];
    }

    /**
     * @return array{name: string, document_number: ?string, phone: ?string, position: StaffPosition, hired_on: ?CarbonImmutable, is_active: bool, notes: ?string}
     */
    public function memberData(): array
    {
        $document = trim((string) $this->input('document_number'));
        $phone = trim((string) $this->input('phone'));
        $notes = trim((string) $this->input('notes'));
        $hired = (string) $this->input('hired_on');

        return [
            'name' => trim((string) $this->input('name')),
            'document_number' => $document === '' ? null : mb_strtoupper($document),
            'phone' => $phone === '' ? null : $phone,
            'position' => StaffPosition::from((string) $this->input('position')),
            'hired_on' => $hired === '' ? null : CarbonImmutable::parse($hired),
            'is_active' => $this->boolean('is_active', true),
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /** @return array{file: UploadedFile, extension: string}|null */
    public function photo(): ?array
    {
        $photo = $this->file('photo');

        if (! $photo instanceof UploadedFile) {
            return null;
        }

        // La extensión según el contenido, no según el nombre que mandó el navegador.
        $extension = str_replace('jpeg', 'jpg', strtolower((string) $photo->guessExtension()));

        return ['file' => $photo, 'extension' => in_array($extension, ['jpg', 'png', 'webp'], true) ? $extension : 'jpg'];
    }
}
