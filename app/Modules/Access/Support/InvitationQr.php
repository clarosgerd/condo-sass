<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * N1: el QR de una invitación como SVG en un data URI, para mostrarlo con <img>.
 */
final class InvitationQr
{
    public static function dataUri(string $content): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd)))->writeString($content);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
