<?php

/*
 * Reglas de capas de 02-arquitectura.md §2. Si una falla, el código está en la capa equivocada.
 */

arch('los módulos usan strict_types')
    ->expect('App\Modules')
    ->toUseStrictTypes();

arch('las Actions no dependen de HTTP (las comparten la web y la API)')
    ->expect('App\Modules\*\Actions')
    ->not->toUse(['Illuminate\Http', 'Illuminate\Support\Facades\Request', 'request']);

arch('las Actions son clases finales con handle()')
    ->expect('App\Modules\*\Actions')
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('los modelos de los módulos no dependen de HTTP')
    ->expect('App\Modules\*\Models')
    ->not->toUse('Illuminate\Http');

arch('las Policies de los módulos terminan en Policy')
    ->expect('App\Modules\*\Policies')
    ->toHaveSuffix('Policy');
