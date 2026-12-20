<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * V1: el proveedor no respondió o respondió con un error. Se reintenta. El mensaje no lleva
 * credenciales ni el cuerpo de la respuesta.
 */
final class ProviderUnavailable extends RuntimeException {}
