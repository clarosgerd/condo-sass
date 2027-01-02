<?php

return [
    /*
     * X3: la cuenta bancaria de la plataforma, para que las administradoras paguen su plan por
     * transferencia. Sin número de cuenta no se muestra.
     */
    'bank' => [
        'name' => env('PLATFORM_BANK_NAME', ''),
        'holder' => env('PLATFORM_BANK_HOLDER', ''),
        'account' => env('PLATFORM_BANK_ACCOUNT', ''),
        'tax_id' => env('PLATFORM_BANK_TAX_ID', ''),
    ],

    /*
     * SP3 (doc 22): la administradora del plan Demo, que `plataforma:reiniciar-demo` vuelve a sus
     * datos de ejemplo todos los días a las 03:00 (LP2). Sus cuentas son <rol>@prueba.test con esta
     * contraseña. Con `public`, la página comercial ofrece entrar a la Demo con un clic, sin contraseña.
     */
    'demo' => [
        'password' => env('DEMO_PASSWORD', 'password'),
        'public' => (bool) env('DEMO_PUBLIC', false),
    ],
];
