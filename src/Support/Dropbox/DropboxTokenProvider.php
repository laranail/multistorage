<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support\Dropbox;

use GuzzleHttp\Exception\ClientException;
use Simtabi\Laranail\MultiStorage\Support\Auth\OAuthTokenFetcher;
use Spatie\Dropbox\RefreshableTokenProvider;

/**
 * Dropbox access tokens last four hours. This trades the app key, secret and a refresh token for a
 * fresh one, and on a 401 drops the cached token so spatie/dropbox-api retries with a new one.
 *
 * Loaded only when spatie/flysystem-dropbox is installed.
 */
final readonly class DropboxTokenProvider implements RefreshableTokenProvider
{
    public const string TOKEN_URL = 'https://api.dropbox.com/oauth2/token';

    public function __construct(
        private OAuthTokenFetcher $fetcher,
        private string $appKey,
        private string $appSecret,
        private string $refreshToken,
    ) {}

    public function getToken(): string
    {
        return $this->fetcher->fetch('dropbox', self::TOKEN_URL, $this->form());
    }

    public function refresh(ClientException $exception): bool
    {
        if ($exception->getResponse()->getStatusCode() !== 401) {
            return false;
        }

        $this->fetcher->forget(self::TOKEN_URL, $this->form());

        return true;
    }

    /** @return array<string, string> */
    private function form(): array
    {
        return [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $this->refreshToken,
            'client_id'     => $this->appKey,
            'client_secret' => $this->appSecret,
        ];
    }
}
