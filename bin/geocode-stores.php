<?php

declare(strict_types=1);

/*
 * One-time helper: looks up the coordinates of the four seed stores with
 * OpenStreetMap Nominatim and prints them. It writes nothing; check the
 * results on the map, then copy them into database/seed.sql by hand.
 *
 * Usage: php bin/geocode-stores.php
 */

const USER_AGENT = 'OndeVai/0.1 (FEUP student project)';
const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/search';

// Addresses from docs/data-model.md §4
$stores = [
    'Continente Matosinhos' => ['street' => 'Rua João Mendonça 505', 'postalcode' => '4464-503', 'city' => 'Senhora da Hora'],
    'Continente Bom Dia Matosinhos Retail Park' => ['street' => 'Rua Azemel 38', 'postalcode' => '4455-877', 'city' => 'Santa Cruz do Bispo'],
    'Continente Bom Dia Foz' => ['street' => 'Rua João de Barros 265', 'postalcode' => '4150-414', 'city' => 'Porto'],
    'Continente Bom Dia Senhora da Luz' => ['street' => 'Rua da Senhora da Luz 238', 'postalcode' => '4150-058', 'city' => 'Porto'],
];

/** @return array{lat: string, lon: string, display_name: string}|null */
function lookUp(array $query): ?array
{
    $url = NOMINATIM_URL . '?' . http_build_query($query + ['country' => 'Portugal', 'format' => 'jsonv2', 'limit' => 1]);
    $context = stream_context_create(['http' => [
        'header' => 'User-Agent: ' . USER_AGENT,
        'timeout' => 15,
    ]]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        throw new RuntimeException('Nominatim could not be reached.');
    }

    $results = json_decode($body, true);

    return is_array($results) && isset($results[0]) ? $results[0] : null;
}

$first = true;
foreach ($stores as $name => $address) {
    if (!$first) {
        sleep(1); // Nominatim usage policy: at most one request per second
    }
    $first = false;

    echo $name, PHP_EOL;

    // Try the full address first; if not found, the street without house number.
    $result = lookUp($address);
    $precision = 'house number';
    if ($result === null) {
        sleep(1);
        $result = lookUp(['street' => preg_replace('/\s+\d+\w*$/u', '', $address['street'])] + $address);
        $precision = 'street only';
    }

    if ($result === null) {
        echo "  not found\n\n";
        continue;
    }

    $lat = number_format((float) $result['lat'], 6, '.', '');
    $lon = number_format((float) $result['lon'], 6, '.', '');
    echo "  found ($precision): {$result['display_name']}\n";
    echo "  latitude $lat, longitude $lon\n";
    echo "  check: https://www.openstreetmap.org/?mlat=$lat&mlon=$lon#map=18/$lat/$lon\n\n";
}
