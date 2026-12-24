<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\StatementMatches;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * CO1 (CON-01): borra un extracto importado por error, con sus líneas y su archivo. Solo si ninguna
 * línea se cruzó todavía (CO2): después, lo cruzado queda.
 */
final class DeleteStatement
{
    public function handle(BankStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($statement->id);
            StatementMatches::assertEditable($statement->id);

            if ($statement->lines()->whereNotIn('status', StatementMatches::OPEN)->exists()) {
                throw ValidationException::withMessages(['statement' => __('Este extracto ya tiene líneas cruzadas: no se borra.')]);
            }

            $path = $statement->file_path;
            $statement->delete();

            DB::afterCommit(fn () => $path === '' ? null : Storage::disk(ReceiptFiles::DISK)->delete($path));
        });
    }
}
