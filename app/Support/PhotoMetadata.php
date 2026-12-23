<?php

namespace App\Support;

use RuntimeException;

/**
 * Removes GPS, time, device and other hidden data from a JPEG or PNG before it becomes public.
 * The picture itself is copied unchanged, and the rotation of a phone photo is kept.
 */
final class PhotoMetadata
{
    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** Optional PNG parts that only describe how to draw the picture. Required parts start with a capital letter. */
    private const PNG_KEEP = ['tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'sBIT', 'bKGD', 'pHYs', 'acTL', 'fcTL', 'fdAT'];

    /** @throws RuntimeException when the file cannot be read, so an uncleaned photo is never stored */
    public static function strip(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8") => self::stripJpeg($bytes),
            str_starts_with($bytes, self::PNG_SIGNATURE) => self::stripPng($bytes),
            default => throw new RuntimeException('Not a JPEG or PNG file.'),
        };
    }

    private static function stripJpeg(string $bytes): string
    {
        $kept = '';
        $orientation = 1;
        $pos = 2;
        $end = strlen($bytes);
        $hasPicture = false;

        while ($pos + 4 <= $end) {
            if ($bytes[$pos] !== "\xFF") {
                throw new RuntimeException('Damaged JPEG file.');
            }

            $marker = ord($bytes[$pos + 1]);

            if ($marker === 0xFF) { // padding
                $pos++;

                continue;
            }

            if ($marker === 0xD9) { // end of the picture
                break;
            }

            $length = unpack('n', $bytes, $pos + 2)[1] + 2;
            $segment = substr($bytes, $pos, $length);
            $content = substr($segment, 4);
            $pos += $length;

            if ($marker === 0xDA) { // the picture data runs until the next real marker
                $next = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $bytes, $match, PREG_OFFSET_CAPTURE, min($pos, $end)) ? $match[0][1] : $end;
                $segment .= substr($bytes, $pos, $next - $pos);
                $pos = $next;
                $hasPicture = true;
            }

            if ($marker === 0xE1 && str_starts_with($content, "Exif\0\0")) {
                $orientation = self::orientation(substr($content, 6));
            }

            $isDescription = ($marker >= 0xE0 && $marker <= 0xEF) || $marker === 0xFE;
            $isNeeded = ($marker === 0xE0 && str_starts_with($content, "JFIF\0"))
                || ($marker === 0xE2 && str_starts_with($content, "ICC_PROFILE\0"))
                || $marker === 0xEE; // colour information

            if (! $isDescription || $isNeeded) {
                $kept .= $segment;
            }
        }

        if (! $hasPicture) {
            throw new RuntimeException('JPEG file without a picture.');
        }

        // A new Exif block with nothing but the rotation, or the photo would appear on its side.
        $rotation = $orientation === 1 ? ''
            : "\xFF\xE1".pack('n', 34)."Exif\0\0MM\0*".pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientation, 0, 0);

        return "\xFF\xD8".$rotation.$kept."\xFF\xD9"; // anything after the end marker is dropped
    }

    /** Reads the rotation (1 to 8) without PHP's exif extension, which is off by default in Laragon. */
    private static function orientation(string $tiff): int
    {
        if (strlen($tiff) < 10) {
            return 1;
        }

        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $start = unpack($long, $tiff, 4)[1];

        if ($start + 2 > strlen($tiff)) {
            return 1;
        }

        $count = unpack($short, $tiff, $start)[1];

        for ($entry = $start + 2; $count-- > 0 && $entry + 12 <= strlen($tiff); $entry += 12) {
            if (unpack($short, $tiff, $entry)[1] === 0x0112) {
                $value = unpack($short, $tiff, $entry + 8)[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private static function stripPng(string $bytes): string
    {
        $kept = self::PNG_SIGNATURE;
        $end = strlen($bytes);

        for ($pos = 8; $pos + 12 <= $end; $pos += $length) {
            $length = unpack('N', $bytes, $pos)[1] + 12;
            $type = substr($bytes, $pos + 4, 4);

            if (ctype_upper($type[0]) || in_array($type, self::PNG_KEEP, true)) {
                $kept .= substr($bytes, $pos, $length);
            }

            if ($type === 'IEND') {
                return $kept;
            }
        }

        throw new RuntimeException('Damaged PNG file.');
    }
}
