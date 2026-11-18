<?php

declare(strict_types=1);

/*
 * One-time helper: looks up the coordinates of the seed stores with
 * OpenStreetMap Nominatim and prints them. It writes nothing; check the
 * results on the map, then copy them into database/seed.sql by hand.
 *
 * Usage: php bin/geocode-stores.php
 */

const USER_AGENT = 'OndeVai/1.0 (neighbourhood shopping app; student project)';
const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/search';

// Stores of docs/data-model.md §4: a structured address when the house number is known,
// otherwise the store name as OpenStreetMap knows it ("q" = free-text search)
$stores = [
    'Continente Matosinhos' => ['street' => 'Rua João Mendonça 505', 'postalcode' => '4464-503', 'city' => 'Senhora da Hora'],
    'Continente Bom Dia Porto Mota Pinto' => ['q' => 'Continente Bom Dia Mota Pinto Porto'],
    'Continente Bom Dia Cufra (Av. da Boavista)' => ['street' => 'Avenida da Boavista 2528', 'postalcode' => '4100-119', 'city' => 'Porto'],
    'Continente Bom Dia Via Rápida' => ['q' => 'Continente Bom Dia Via Rápida'],
    'Continente Antas' => ['q' => 'Continente Antas Porto'],
    'Continente Gaia Jardim (Arrábida)' => ['q' => 'Continente Arrábida Vila Nova de Gaia'],
    'Continente Bom Dia Foz' => ['q' => 'Continente Bom Dia Foz Porto'],
    'Continente Bom Dia Campo 24 de Agosto' => ['q' => 'Continente Bom Dia Campo 24 de Agosto Porto'],
];

/** @return array{lat: string, lon: string, display_name: string}|null */
function lookUp(array $query): ?array
{
    $url = NOMINATIM_URL . '?' . http_build_query($query + ['countrycodes' => 'pt', 'format' => 'jsonv2', 'limit' => 1]);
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

    // Try the full address (or store name) first; if not found, the street without house number.
    $result = lookUp($address);
    $precision = isset($address['q']) ? 'store name' : 'house number';
    if ($result === null && isset($address['street'])) {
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
