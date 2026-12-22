<?php

declare(strict_types=1);

/*
 * Proceso hijo de InvitationUsesConcurrencyTest: un guardia que registra N ingresos con la misma
 * invitación. Imprime cuántos entraron.
 *
 * Uso: php enter-with-invitation.php <condominium_id> <access_point_id> <código> <veces>
 */

use App\Modules\Access\Actions\RegisterVisit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $condominiumId, $pointId, $code, $times] = $argv;

echo $app->make(TenantContext::class)->run((int) $condominiumId, function () use ($app, $pointId, $code, $times): int {
    $entered = 0;

    for ($i = 0; $i < (int) $times; $i++) {
        try {
            $app->make(RegisterVisit::class)->handle([
                'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'access_point_id' => (int) $pointId, 'invitation' => $code,
            ], null);
            $entered++;
        } catch (ValidationException) {
            // Ya no quedan usos.
        }
    }

    return $entered;
});
