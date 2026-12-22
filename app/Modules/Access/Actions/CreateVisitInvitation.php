<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\VisitInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * N1 (ACC-09): crea la invitación con su código corto. Los datos llegan validados (la unidad es de
 * quien invita y el período está en UTC). O3: $byAdministration si invita la administración.
 */
final class CreateVisitInvitation
{
    /** Sin 0, O, 1, I ni L: se dictan por teléfono y se escriben en portería. */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const int CODE_LENGTH = 8;

    private const int ATTEMPTS = 5;

    /**
     * @param  array{unit_id: int, type: string, name: string, document: string|null, plate: string|null, valid_from: CarbonImmutable, valid_until: CarbonImmutable, max_uses: int, instructions: string|null}  $data
     */
    public function handle(array $data, int $hostId, bool $byAdministration = false): VisitInvitation
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => VisitInvitation::query()->create([
                    ...$data,
                    'public_id' => (string) Str::uuid(),
                    'code' => $this->code(),
                    'host_id' => $hostId,
                    'by_administration' => $byAdministration,
                ]));
            } catch (UniqueConstraintViolationException $exception) {
                // El código ya salió en este condominio: se prueba con otro.
                if ($attempt === self::ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    private function code(): string
    {
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
