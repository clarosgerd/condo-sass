<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Support\DocumentFiles;
use App\Modules\Community\Support\DocumentVisibility;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * I3: sube un documento o lo edita (título, categoría, roles y, si viene, un archivo nuevo que
 * reemplaza al anterior). El archivo llega como archivo común, así sirve igual para web y API.
 */
final class SaveDocument
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array{title: string, category: DocumentCategory, roles: list<string>}  $data
     * @param  array{file: SplFileInfo, name: string}|null  $upload
     */
    public function handle(?Document $document, array $data, ?array $upload, ?int $uploaderId = null): Document
    {
        $roles = $this->roles($data['roles']);

        if ($document === null && $upload === null) {
            throw ValidationException::withMessages(['file' => __('Subí el archivo del documento.')]);
        }

        $document ??= new Document(['uploaded_by' => $uploaderId]);
        $previous = $document->exists ? $document->file_path : null;
        $stored = $upload !== null
            ? [...DocumentFiles::store($upload['file'], $upload['name'], $this->tenant->idOrFail()), 'name' => $upload['name']]
            : null;

        try {
            DB::transaction(function () use ($document, $data, $roles, $stored): void {
                $document->fill(['title' => $data['title'], 'category' => $data['category'], 'roles' => $roles]);

                if ($stored !== null) {
                    $document->fill([
                        'file_path' => $stored['path'],
                        'file_name' => mb_substr($stored['name'], 0, 255),
                        'mime_type' => mb_substr($stored['mime_type'], 0, 100),
                        'file_size' => $stored['size'],
                    ]);
                }

                $document->save();
            });
        } catch (Throwable $exception) {
            DocumentFiles::delete($stored['path'] ?? null);

            throw $exception;
        }

        if ($stored !== null && $previous !== null) {
            DocumentFiles::delete($previous);
        }

        return $document;
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function roles(array $roles): array
    {
        $choosable = array_map(fn (CondominiumRole $role) => $role->value, DocumentVisibility::choosableRoles());
        $valid = array_values(array_filter($choosable, fn (string $role) => in_array($role, $roles, true)));

        if ($valid === [] || count($valid) !== count(array_unique($roles))) {
            throw ValidationException::withMessages(['roles' => __('Elegí quién lo ve: al menos un rol.')]);
        }

        return $valid;
    }
}
