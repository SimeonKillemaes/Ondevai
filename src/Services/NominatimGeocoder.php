<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Geocoding with OpenStreetMap Nominatim (free), following its usage policy:
 * a User-Agent that identifies OndeVai and at most one request per second.
 * Any failure returns null, so saving the address never depends on Nominatim.
 */
final class NominatimGeocoder implements Geocoder
{
    private const URL = 'https://nominatim.openstreetmap.org/search';
    private const USER_AGENT = 'OndeVai/1.0 (neighbourhood shopping app; student project)';

    private string $throttleFile;

    public function __construct(
        private readonly int $timeoutSeconds = 5,
        ?string $throttleFile = null,
    ) {
        $this->throttleFile = $throttleFile ?? sys_get_temp_dir() . '/ondevai-nominatim.time';
    }

    public function locate(string $street, string $postcode): ?Coordinates
    {
        $url = self::URL . '?' . http_build_query([
            'street' => $street,
            'postalcode' => $postcode,
            'country' => 'Portugal',
            'format' => 'jsonv2',
            'limit' => 1,
        ]);
        $context = stream_context_create(['http' => [
            'header' => 'User-Agent: ' . self::USER_AGENT,
            'timeout' => $this->timeoutSeconds,
        ]]);

        $this->waitForOneSecondSinceLastRequest();
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            error_log('Nominatim request failed');
            return null;
        }

        return self::parseResponse($body);
    }

    /** Reads the first result of a Nominatim JSON answer. */
    public static function parseResponse(string $body): ?Coordinates
    {
        $results = json_decode($body, true);
        $first = is_array($results) ? ($results[0] ?? null) : null;

        if (!is_array($first) || !is_numeric($first['lat'] ?? null) || !is_numeric($first['lon'] ?? null)) {
            return null;
        }

        return new Coordinates((float) $first['lat'], (float) $first['lon']);
    }

    /**
     * Remembers the time of the last request in a small file (locked, so two
     * visitors registering at the same moment also wait for each other).
     */
    private function waitForOneSecondSinceLastRequest(): void
    {
        $handle = @fopen($this->throttleFile, 'c+');
        if ($handle === false) {
            sleep(1); // cannot keep track: simply wait the full second
            return;
        }

        flock($handle, LOCK_EX);
        $last = (float) stream_get_contents($handle);
        $wait = 1.0 - (microtime(true) - $last);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) microtime(true));
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
