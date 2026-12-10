<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Contract 3.2: the store name Distill read matches an OndeVai store when both are the same after
 * ignoring capitals, accents, extra spaces and any part in brackets.
 * "CONTINENTE BOM DIA CUFRA" matches "Continente Bom Dia Cufra (Av. da Boavista)".
 *
 * Accents are removed with a fixed table, not with intl's Normalizer (not installed in the Docker
 * image on Render) or iconv (gives different results on Windows and Linux). The table covers the
 * Latin letters with accents used in Portuguese and its neighbours, so the result is the same everywhere.
 */
final class StoreNameMatcher
{
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
    ];

    /**
     * The id of the store whose name matches, or null.
     *
     * @param list<array{id: int|string, name: string}> $stores
     */
    public static function find(?string $nameRead, array $stores): ?int
    {
        if ($nameRead === null) {
            return null;
        }
        $wanted = self::normalise($nameRead);
        if ($wanted === '') {
            return null;
        }
        foreach ($stores as $store) {
            if (self::normalise($store['name']) === $wanted) {
                return (int) $store['id'];
            }
        }

        return null;
    }

    /** "Continente Bom Dia Cufra (Av. da Boavista)" → "continente bom dia cufra" */
    public static function normalise(string $name): string
    {
        $text = mb_strtolower($name, 'UTF-8');                 // also lowers Á, Ç … to á, ç …
        $text = strtr($text, self::ACCENTS);
        $text = (string) preg_replace('/\([^)]*\)/u', ' ', $text); // any part in brackets
        $text = (string) preg_replace('/\s+/u', ' ', $text);       // extra spaces

        return trim($text);
    }
}
