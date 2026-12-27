<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Requests;

use App\Modules\Support\Enums\TicketKind;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Support\SupportFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SplFileInfo;

/**
 * SP1 (PLT-08): un pedido nuevo, o (sin `organization_id` ni tipo) una respuesta. Con hasta 3 capturas.
 */
final class TicketRequest extends FormRequest
{
    public function opening(): bool
    {
        return $this->route()?->getName() === 'support.store';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'body' => ['required', 'string', 'max:'.SupportMessage::MAX_LENGTH],
            'attachments' => ['nullable', 'array', 'max:'.SupportFiles::MAX_FILES],
            'attachments.*' => ['file', 'mimes:'.SupportFiles::MIMES, 'max:'.SupportFiles::MAX_KB],
        ];

        if ($this->opening()) {
            $rules += [
                'organization_id' => ['required', 'integer'],
                'kind' => ['required', Rule::enum(TicketKind::class)],
                'priority' => ['required', Rule::enum(TicketPriority::class)],
                'subject' => ['required', 'string', 'max:150'],
                'page_url' => ['nullable', 'string', 'max:500'],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'organization_id' => __('administradora'),
            'kind' => __('tipo'),
            'priority' => __('prioridad'),
            'subject' => __('asunto'),
            'body' => __('mensaje'),
            'attachments' => __('adjuntos'),
            'attachments.*' => __('adjunto'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attachments.max' => __('Hasta :max adjuntos.', ['max' => SupportFiles::MAX_FILES]),
            'attachments.*.mimes' => __('Solo imágenes (JPG, PNG, WebP) o PDF.'),
            'attachments.*.max' => __('Cada adjunto, hasta :mb MB.', ['mb' => SupportFiles::MAX_KB / 1024]),
        ];
    }

    /**
     * @return array{organization_id: int, kind: TicketKind, priority: TicketPriority, subject: string, body: string, page_url: string|null, user_agent: string|null}
     */
    public function ticketData(): array
    {
        $page = trim((string) $this->input('page_url'));

        return [
            'organization_id' => $this->integer('organization_id'),
            'kind' => TicketKind::from($this->string('kind')->toString()),
            'priority' => TicketPriority::from($this->string('priority')->toString()),
            'subject' => $this->string('subject')->trim()->toString(),
            'body' => $this->string('body')->toString(),
            'page_url' => $page === '' ? null : $page,
            'user_agent' => Str::limit((string) $this->userAgent(), 300, '') ?: null,
        ];
    }

    /**
     * @return list<array{file: SplFileInfo, name: string, mime: string}>
     */
    public function uploads(): array
    {
        /** @var array<int, UploadedFile> $files */
        $files = $this->file('attachments', []);

        return array_values(array_map(fn (UploadedFile $file): array => [
            'file' => $file,
            'name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
        ], $files));
    }
}
