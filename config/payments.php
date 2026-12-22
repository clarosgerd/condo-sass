<?php

return [
    /*
     * V2: pagos simulados, para probar y mostrar el cobro por QR sin mover dinero. En producción no
     * funcionan aunque esto esté encendido (Payments\Support\Providers).
     */
    'simulator' => (bool) env('PAYMENTS_SIMULATOR', false),

    /*
     * Y1: el servicio SIP de MC4. Las direcciones son las mismas para todos; las credenciales son de
     * cada cuenta (`payment_accounts`). Sin las dos direcciones, SIP no se usa.
     */
    'sip' => [
        'auth_url' => env('SIP_AUTH_URL'),
        'api_url' => env('SIP_API_URL'),
        'timeout' => (int) env('SIP_TIMEOUT', 15),
    ],
];
