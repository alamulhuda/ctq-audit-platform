<?php

namespace App\Support;

final class ArticleCode
{
    /**
     * Kode artikel kanonik: spasi dirapikan dan huruf diseragamkan.
     */
    public static function normalize(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $code = trim(preg_replace('/\s+/', ' ', $code) ?? '');

        return $code === '' ? null : mb_strtoupper($code);
    }
}
