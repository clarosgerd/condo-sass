<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\Document;
use App\Modules\Community\Support\DocumentFiles;

/**
 * I3: borra un documento y su archivo (el registro queda en la auditoría).
 */
final class DeleteDocument
{
    public function handle(Document $document): void
    {
        $path = $document->file_path;
        $document->delete();
        DocumentFiles::delete($path);
    }
}
