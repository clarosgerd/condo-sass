<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support\Bills;

use App\Modules\Billing\Models\UtilityProvider;

/**
 * @internal SP6 (§5 del PRD del extractor): la empresa de una factura, por su NIT o por su nombre
 * en el texto. El NIT manda; un nombre se busca como palabra entera ("CRE" no es "CREDITO").
 */
final class ProviderDetector
{
    public static function detect(string $text): ?UtilityProvider
    {
        if (trim($text) === '') {
            return null;
        }

        $providers = UtilityProvider::query()->where('is_active', true)->orderBy('id')->get();
        $digits = (string) preg_replace('/\D+/', ' ', $text);

        foreach ($providers as $provider) {
            if ($provider->nit !== null && preg_match('/\b'.preg_quote($provider->nit, '/').'\b/', $digits) === 1) {
                return $provider;
            }
        }

        foreach ($providers as $provider) {
            foreach ($provider->keywords as $keyword) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{N}])/iu', $text) === 1) {
                    return $provider;
                }
            }
        }

        return null;
    }
}
