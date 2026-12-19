<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest
|--------------------------------------------------------------------------
|
| Las pruebas de estilo Pest (it(), test(), arch()) de Feature usan el TestCase de la app y una base
| limpia por prueba (condominios_test, fijada en phpunit.xml). Las clases de PHPUnit que ya existen
| declaran RefreshDatabase por su cuenta: esta configuración no las alcanza.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Concurrency: sin RefreshDatabase, porque lanzan procesos con su propia conexión que tienen que ver
// los datos ya confirmados. Cada prueba borra lo que crea.
pest()->extend(TestCase::class)->in('Concurrency');

// Unit: sin la aplicación (Money, cálculo de cuotas, máquinas de estado), rápidas y sin base.
