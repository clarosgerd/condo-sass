<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * J3 (PLT-03): el manifest de la app instalable. Va por Laravel y no como archivo para que el
 * nombre salga de APP_NAME en cada ambiente (staging, producción).
 */
final class PwaController extends Controller
{
    /** El color de la marca (`--primary` del tema claro). */
    public const string THEME_COLOR = '#006d69';

    public function manifest(): JsonResponse
    {
        $name = (string) config('app.name');

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => mb_strlen($name) > 12 ? mb_substr($name, 0, 12) : $name,
            'description' => __('Expensas, pagos, comunicados y documentos de tu condominio.'),
            'lang' => str_replace('_', '-', app()->getLocale()),
            // Abre en el inicio de la persona: sus accesos (en el residente, Mis pagos, Comunicados y
            // Documentos). Sin sesión, el inicio manda al login y después vuelve.
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#ffffff',
            'theme_color' => self::THEME_COLOR,
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
