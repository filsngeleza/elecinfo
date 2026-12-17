<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code en SVG, généré localement (aucun service externe). */
class QrCode
{
    public static function svg(string $content, int $size = 180): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($content);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    public static function dataUri(string $content, int $size = 180): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($content, $size));
    }
}
