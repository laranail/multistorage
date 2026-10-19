<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Support\Auth\OAuthTokenFetcher;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;
use Simtabi\Laranail\MultiStorage\Support\Dropbox\DropboxTokenProvider;
use Simtabi\Laranail\MultiStorage\Services\Disks\MicrosoftOneDriveService;

/**
 * Dropbox, Microsoft Graph and Box tokens expire within hours, so those disks are configured with
 * long-lived credentials and exchange them on demand. These pin the exchange, the cache, and the
 * failure message.
 */
final class TokenProviderTest extends TestCase
{
    private const string URL = 'https://auth.example.test/token';

    public function test_a_token_is_fetched_once_and_cached(): void
    {
        $token = TestCredentials::secret('cached');
        Http::fake([self::URL => Http::response(['access_token' => $token, 'expires_in' => 3600])]);

        $fetcher = $this->app->make(OAuthTokenFetcher::class);

        $this->assertSame($token, $fetcher->fetch('dropbox', self::URL, ['grant_type' => 'refresh_token']));
        $this->assertSame($token, $fetcher->fetch('dropbox', self::URL, ['grant_type' => 'refresh_token']));
        Http::assertSentCount(1);
    }

    public function test_different_credentials_get_different_tokens(): void
    {
        Http::fake([self::URL => Http::sequence()->push(['access_token' => 'a', 'expires_in' => 3600])->push(['access_token' => 'b', 'expires_in' => 3600])]);

        $fetcher = $this->app->make(OAuthTokenFetcher::class);

        $this->assertSame('a', $fetcher->fetch('box', self::URL, ['client_id' => 'one']));
        $this->assertSame('b', $fetcher->fetch('box', self::URL, ['client_id' => 'two']));
    }

    public function test_no_credential_reaches_the_cache_key(): void
    {
        Http::fake([self::URL => Http::response(['access_token' => 'tok', 'expires_in' => 3600])]);

        $secret = TestCredentials::secret('client');
        $this->app->make(OAuthTokenFetcher::class)->fetch('box', self::URL, ['client_secret' => $secret]);

        $store = $this->app['cache']->store()->getStore();
        $keys = array_keys((fn () => $this->storage)->call($store));

        $this->assertCount(1, $keys);
        $this->assertStringNotContainsString($secret, $keys[0]);
    }

    public function test_a_refused_exchange_names_the_disk_and_the_reason(): void
    {
        Http::fake([self::URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'refresh token revoked'], 400)]);

        $this->expectException(MultiStorageException::class);
        $this->expectExceptionMessage('The [dropbox] disk could not obtain an access token: refresh token revoked');

        $this->app->make(OAuthTokenFetcher::class)->fetch('dropbox', self::URL, []);
    }

    public function test_dropbox_refreshes_after_a_401_and_not_after_other_errors(): void
    {
        Http::fake([DropboxTokenProvider::TOKEN_URL => Http::sequence()
            ->push(['access_token' => 'old', 'expires_in' => 14400])
            ->push(['access_token' => 'new', 'expires_in' => 14400])]);

        $provider = new DropboxTokenProvider($this->app->make(OAuthTokenFetcher::class), 'key', 'secret', 'refresh');

        $this->assertSame('old', $provider->getToken());
        $this->assertFalse($provider->refresh($this->clientError(409)));
        $this->assertSame('old', $provider->getToken());
        $this->assertTrue($provider->refresh($this->clientError(401)));
        $this->assertSame('new', $provider->getToken());

        Http::assertSent(static fn (Request $r) => $r['grant_type'] === 'refresh_token'
            && $r['refresh_token'] === 'refresh' && $r['client_id'] === 'key' && $r['client_secret'] === 'secret');
    }

    public function test_onedrive_exchanges_client_credentials_against_the_tenant(): void
    {
        Http::fake(['https://login.microsoftonline.com/*' => Http::response(['access_token' => TestCredentials::secret('graph'), 'expires_in' => 3599])]);

        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::MICROSOFT_ONEDRIVE, ['config' => [
            'tenant_id' => 'contoso', 'client_id' => 'app', 'client_secret' => TestCredentials::secret('tenant'), 'drive' => 'b!x',
        ]]);

        $token = (fn () => $this->accessToken())->call($service);

        $this->assertSame(TestCredentials::secret('graph'), $token);
        Http::assertSent(static fn (Request $r) => $r->url() === 'https://login.microsoftonline.com/contoso/oauth2/v2.0/token'
            && $r['grant_type'] === 'client_credentials' && $r['scope'] === 'https://graph.microsoft.com/.default');
        $this->assertInstanceOf(MicrosoftOneDriveService::class, $service);
    }

    private function clientError(int $status): ClientException
    {
        return new ClientException('error', new PsrRequest('POST', 'https://api.dropboxapi.com'), new PsrResponse($status));
    }
}
