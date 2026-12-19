<?php

declare(strict_types=1);

/*
 * Proceso hijo de SequencesConcurrencyTest: levanta la app, fija el condominio y pide N números
 * de la secuencia. Imprime la lista en JSON. Se lanza en paralelo desde el test.
 *
 * Uso: php next-sequence.php <condominium_id> <key> <veces>
 */

use App\Shared\Tenancy\Sequences;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $condominiumId, $key, $times] = $argv;

$values = $app->make(TenantContext::class)->run((int) $condominiumId, function () use ($app, $key, $times) {
    $sequences = $app->make(Sequences::class);
    $values = [];

    for ($i = 0; $i < (int) $times; $i++) {
        $values[] = $sequences->next($key);
    }

    return $values;
});

echo json_encode($values);
