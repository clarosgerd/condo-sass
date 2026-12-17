<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Shared\Import\SpreadsheetReader;
use Illuminate\Http\UploadedFile;

/**
 * C5: lee la planilla de viviendas y residentes (ver SpreadsheetReader y UnitImportColumns). La
 * columna obligatoria es «Código».
 *
 * @internal
 */
final class UnitImportReader
{
    public const int MAX_ROWS = 2000;

    public function __construct(private readonly SpreadsheetReader $reader) {}

    /**
     * @return list<array{row: int, values: array<string, mixed>}>
     */
    public function read(UploadedFile $file): array
    {
        return $this->reader->read(
            $file,
            UnitImportColumns::keyFor(...),
            'code',
            UnitImportColumns::COLUMNS['code'],
            self::MAX_ROWS,
        );
    }
}
