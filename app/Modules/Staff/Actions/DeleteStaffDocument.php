<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Support\StaffFiles;

/** PE1: quita un documento de la ficha, con su archivo. */
final class DeleteStaffDocument
{
    public function handle(StaffDocument $document): void
    {
        $path = $document->file_path;
        $document->delete();
        StaffFiles::delete($path);
    }
}
