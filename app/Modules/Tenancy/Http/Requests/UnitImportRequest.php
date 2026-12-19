<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Shared\Http\ImportFileRequest;

/**
 * C5: archivo de viviendas y residentes. La autorización la hace la ruta (`can:`).
 */
final class UnitImportRequest extends ImportFileRequest {}
