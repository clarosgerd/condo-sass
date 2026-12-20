<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Support;

/**
 * R1: con qué categorías y ubicaciones arranca cada condominio, según los reclamos más comunes del
 * piloto. Cambiarlas acá no toca los condominios que ya existen.
 */
final class DefaultCatalogs
{
    /**
     * @return array<string, string> nombre → clase (CategoryKind)
     */
    public static function categories(): array
    {
        return [
            'Ascensores' => 'repair',
            'Portones y parqueo' => 'repair',
            'Iluminación' => 'repair',
            'Agua y cañerías' => 'repair',
            'Ruidos' => 'coexistence',
            'Mascotas' => 'coexistence',
            'Otros' => 'repair',
        ];
    }

    /**
     * @return list<string>
     */
    public static function locations(): array
    {
        return ['Ingreso', 'Pasillos', 'Ascensor', 'Parqueo', 'Áreas verdes'];
    }
}
