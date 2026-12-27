<?php

declare(strict_types=1);

return [
    /*
     * SP1 (PLT-08): el buzón al que llegan los pedidos nuevos y las respuestas de las administradoras.
     * Vacío: no se manda correo y los pedidos se ven solo en el panel de la plataforma.
     */
    'email' => env('SUPPORT_EMAIL', ''),
];
