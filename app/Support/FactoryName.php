<?php

namespace App\Support;

/**
 * Penyeragaman nama factory dari export ERP.
 *
 * ERP menulis pabrik dengan gaya berbeda-beda ("F1", "Factory 1", "FACTORY-1").
 * Kelas ini menyamakan kuncinya supaya impor dan filter dashboard tidak
 * memecah satu pabrik menjadi beberapa nama.
 */
final class FactoryName
{
    /**
     * Kunci pembanding: huruf kecil tanpa spasi/simbol, dengan pola
     * "Factory N" dan "F N" dipetakan ke kunci yang sama ("fN").
     */
    public static function key(?string $name): string
    {
        $normalized = preg_replace('/[^a-z0-9]+/i', '', mb_strtolower(trim((string) $name))) ?? '';

        if (preg_match('/^(?:factory|f)0*(\d+)$/', $normalized, $matches) === 1) {
            return 'f'.(int) $matches[1];
        }

        return $normalized;
    }

    /**
     * Pilih ejaan yang dipakai bersama untuk satu kunci.
     *
     * Ejaan yang sudah memakai pola "Factory N" didahulukan, lalu ejaan yang
     * paling sering muncul, supaya data lama tidak berubah bentuk.
     *
     * @param  iterable<int, string>  $names
     */
    public static function preferred(iterable $names): ?string
    {
        $counts = [];

        foreach ($names as $name) {
            $clean = trim((string) $name);

            if ($clean === '') {
                continue;
            }

            $counts[$clean] = ($counts[$clean] ?? 0) + 1;
        }

        if ($counts === []) {
            return null;
        }

        uksort($counts, function (string $a, string $b) use ($counts): int {
            $aExplicit = preg_match('/^factory[\s\-_]*\d+$/i', $a) === 1;
            $bExplicit = preg_match('/^factory[\s\-_]*\d+$/i', $b) === 1;

            if ($aExplicit !== $bExplicit) {
                return $aExplicit ? -1 : 1;
            }

            if ($counts[$a] !== $counts[$b]) {
                return $counts[$b] <=> $counts[$a];
            }

            return strcmp($a, $b);
        });

        return array_key_first($counts);
    }

    /**
     * Kunci pencocokan nama cell: huruf kecil, spasi dirapatkan, dan pemisah
     * "-" / "_" disamakan sehingga "F1 - 13", "F1_13", dan "F1-13" satu cell.
     */
    public static function cellKey(?string $name): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name) ?? ''));

        return preg_replace('/\s*[-_]\s*/', '-', $key) ?? $key;
    }
}
