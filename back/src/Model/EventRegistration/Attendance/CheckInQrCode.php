<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR code du jeton d'entree en PNG, pour le mail : les clients mail n'affichent pas le SVG.
 * Le front dessine le sien (SVG) : meme contenu, le seul jeton.
 */
final class CheckInQrCode
{
    /** 8 px par module : environ 300 px de cote, net a l'ecran comme imprime. */
    private const SCALE = 8;

    public static function png(string $checkInToken): string
    {
        $options = new QROptions([
            'outputType'       => QROutputInterface::GDIMAGE_PNG,
            'outputBase64'     => false,
            'eccLevel'         => EccLevel::M,
            'scale'            => self::SCALE,
            'addQuietzone'     => true,
            'quietzoneSize'    => 4,
            'imageTransparent' => false,
        ]);
        return (string) (new QRCode($options))->render($checkInToken);
    }
}
