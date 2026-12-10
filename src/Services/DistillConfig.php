<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Env;

/**
 * Settings for the integration with Distill, in one place.
 * The origin comes from the contract (docs/API_CONTRACT.md, section 2) and can be changed with
 * DISTILL_ORIGIN without touching the code.
 */
final class DistillConfig
{
    public const DEFAULT_ORIGIN = 'https://distill-ma7f.vercel.app';
    public const PRODUCTION_BASE_URL = 'https://ondevai.onrender.com';
    public const LOCAL_BASE_URL = 'http://localhost:8000';

    /** Distill's origin without a trailing slash, e.g. "https://distill-ma7f.vercel.app". */
    public static function origin(): string
    {
        $origin = trim((string) Env::get('DISTILL_ORIGIN', ''));

        return rtrim($origin === '' ? self::DEFAULT_ORIGIN : $origin, '/');
    }

    /**
     * OndeVai's own address, for the returnUrl in 4.1. Taken from APP_BASE_URL, never from the request's
     * Host header (which a visitor can change).
     */
    public static function appBaseUrl(): string
    {
        $url = trim((string) Env::get('APP_BASE_URL', ''));
        if ($url === '') {
            $url = self::isProduction() ? self::PRODUCTION_BASE_URL : self::LOCAL_BASE_URL;
        }

        return rtrim($url, '/');
    }

    /**
     * The fake Distill (FakeDistillClient and the fake guest page) is only used when DISTILL_CLIENT=fake,
     * and never in production, whatever the settings say.
     */
    public static function isFakeMode(): bool
    {
        return Env::get('DISTILL_CLIENT') === 'fake' && !self::isProduction();
    }

    /**
     * The real client needs both; without them Distill counts as "not configured" (no button, no lookups).
     * Never in the automated tests (APP_ENV=test), even if a local .env holds real values.
     */
    public static function hasRealClient(): bool
    {
        return Env::get('APP_ENV') !== 'test'
            && trim((string) Env::get('DISTILL_BASE_URL', '')) !== ''
            && trim((string) Env::get('DISTILL_PARTNER_KEY', '')) !== '';
    }

    /** Where a guest-session link may point: Distill, or our own fake page in fake mode. */
    public static function guestOrigin(): string
    {
        return self::isFakeMode() ? self::appBaseUrl() : self::origin();
    }

    private static function isProduction(): bool
    {
        return Env::get('APP_ENV') === 'production';
    }
}
