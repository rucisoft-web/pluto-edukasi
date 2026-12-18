<?php

namespace App\Support;

use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR sebagai data URI PNG (GD) agar bisa dipakai dompdf tanpa remote fetch. */
class Qr
{
    public static function png(string $data, int $scale = 5): string
    {
        $o = new QROptions(['outputType' => QROutputInterface::GDIMAGE_PNG, 'scale' => $scale, 'imageBase64' => true, 'addQuietzone' => true]);
        return (new QRCode($o))->render($data);
    }
}
