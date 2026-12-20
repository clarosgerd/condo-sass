<?php

return [
    /*
     * V2: pagos simulados, para probar y mostrar el cobro por QR sin mover dinero. En producción no
     * funcionan aunque esto esté encendido (Payments\Support\Providers).
     */
    'simulator' => (bool) env('PAYMENTS_SIMULATOR', false),
];
