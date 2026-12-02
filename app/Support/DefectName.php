<?php

namespace App\Support;

/**
 * Normalisasi nama defect dari ERP/TQC supaya pencocokan tidak terpengaruh
 * huruf besar/kecil dan spasi berlebih.
 */
final class DefectName
{
    public static function normalize(?string $value): string
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '';

        return mb_strtolower($text);
    }
}
