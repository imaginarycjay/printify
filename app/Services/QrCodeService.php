<?php

namespace App\Services;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class QrCodeService
{
    /**
     * Render a crisp base64 SVG data URI QR code compatible with both browser HTML and DomPDF.
     */
    public function renderSvgDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => true,
            'connectPaths' => true,
            'scale' => 4,
            'quietzoneSize' => 2,
        ]);

        return (string) (new QRCode($options))->render($payload);
    }
}
