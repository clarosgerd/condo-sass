<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Treasury;
use Illuminate\Support\Str;

/**
 * @internal CO3 (CON-06, D-08): la regla de los gastos bancarios de una cuenta: qué palabras de la
 * descripción de un débito lo reconocen. Se compara sin tildes ni mayúsculas, sin puntos y con el
 * resto de la puntuación como espacio, así «I.T.F.» es «ITF» y «Mant. cta.» es «MANT CTA»; cada
 * palabra va entera («ITF» no reconoce «ITFX»).
 */
final class BankFees
{
    /** @var list<string> */
    public const array DEFAULT_WORDS = ['ITF', 'COMISION', 'MANTENIMIENTO DE CUENTA', 'MANT CTA'];

    public const int MAX_WORDS = 20;

    /** @return list<string> */
    public static function words(Treasury $treasury): array
    {
        return $treasury->bank_fee_words ?? self::DEFAULT_WORDS;
    }

    /**
     * Las palabras como las escribe la administración, separadas por coma o por renglón: limpias, sin
     * repetir y hasta 20.
     *
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        $words = [];

        foreach (preg_split('/[,\n]+/', $text) ?: [] as $word) {
            $word = self::normalize($word);

            if ($word !== '' && ! in_array($word, $words, true)) {
                $words[] = mb_substr($word, 0, 40);
            }
        }

        return array_slice($words, 0, self::MAX_WORDS);
    }

    /** @param  list<string>  $words */
    public static function matches(string $description, array $words): bool
    {
        $text = ' '.self::normalize($description).' ';

        foreach ($words as $word) {
            $word = self::normalize($word);

            if ($word !== '' && str_contains($text, ' '.$word.' ')) {
                return true;
            }
        }

        return false;
    }

    public static function normalize(string $text): string
    {
        $text = str_replace('.', '', mb_strtoupper(Str::ascii($text)));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z0-9]+/', ' ', $text)));
    }
}
