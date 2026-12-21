<?php

namespace App\Services\Qr;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

class QrCodeSvgGenerator
{
    /**
     * Side of the image, in pixels, when the caller does not ask for another.
     */
    public const DEFAULT_SIZE = 240;

    /**
     * Draw a QR code with the given content as an SVG that can be placed directly in a page. It uses the
     * medium error correction, which tolerates a screen that is a little dirty or seen from afar, and keeps
     * the empty border around the code, which is what lets the camera of a banking app find it.
     *
     * @param string $content
     * @param int $size
     *
     * @return string
     *
     * @throws \InvalidArgumentException
     */
    public function generate(string $content, int $size = self::DEFAULT_SIZE): string
    {
        if (trim($content) === '') {
            throw new InvalidArgumentException('A QR code needs something to carry.');
        }

        $svg = (new Writer(new ImageRenderer(new RendererStyle($size), new SvgImageBackEnd())))
            ->writeString($content, ecLevel: ErrorCorrectionLevel::M());

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
