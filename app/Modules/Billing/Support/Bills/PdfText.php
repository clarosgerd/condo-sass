<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support\Bills;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * @internal SP6, capa 1: el texto seleccionable de un PDF (las facturas electrónicas del SIAT lo
 * tienen). Un escaneo o un PDF que no se puede abrir da texto vacío y pasa a la IA.
 */
final class PdfText
{
    /** Menos que esto es un PDF de imágenes con algún resto de texto. */
    private const int MIN_LENGTH = 40;

    public static function of(string $absolutePath): string
    {
        try {
            $text = (new Parser)->parseFile($absolutePath)->getText();
        } catch (Throwable) {
            return '';
        }

        $text = trim((string) preg_replace('/[ \t]+/u', ' ', $text));

        return mb_strlen($text) < self::MIN_LENGTH ? '' : $text;
    }
}
