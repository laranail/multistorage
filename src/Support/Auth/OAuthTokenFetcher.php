<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support\Auth;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Factory;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * Exchanges long-lived credentials (a refresh token, or a client id and secret) for a short-lived
 * access token, and caches it until shortly before it expires.
 *
 * Dropbox, Microsoft Graph and Box all hand out access tokens that last hours at most, so a disk
 * configured with one stops working the same day. Configuring the long-lived credential instead and
 * fetching the token on demand is what keeps those disks usable.
 */
final readonly class OAuthTokenFetcher
{
    /** Seconds before the stated expiry at which a cached token is treated as expired. */
    private const int LEEWAY = 60;

    public function __construct(
        private Factory $http,
        private Repository $cache,
    ) {}

    /**
     * @param array<string, string> $form the token request's form fields
     *
     * @throws MultiStorageException
     */
    public function fetch(string $disk, string $tokenUrl, array $form): string
    {
        $key = $this->cacheKey($tokenUrl, $form);

        $cached = $this->cache->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http->asForm()->acceptJson()->post($tokenUrl, $form);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            $reason = $response->json('error_description') ?? $response->json('error') ?? 'HTTP ' . $response->status();

            throw MultiStorageException::authenticationFailed($disk, (string) $reason);
        }

        $ttl = (int) ($response->json('expires_in') ?? 3600) - self::LEEWAY;

        if ($ttl > 0) {
            $this->cache->put($key, $token, $ttl);
        }

        return $token;
    }

    /**
     * Drop a cached token, so the next fetch asks for a new one.
     *
     * @param array<string, string> $form
     */
    public function forget(string $tokenUrl, array $form): void
    {
        $this->cache->forget($this->cacheKey($tokenUrl, $form));
    }

    /**
     * Hashed, so no credential is ever written into a cache key.
     *
     * @param array<string, string> $form
     */
    private function cacheKey(string $tokenUrl, array $form): string
    {
        ksort($form);

        return 'laranail-multistorage:token:' . hash('sha256', $tokenUrl . "\0" . json_encode($form));
    }
}
