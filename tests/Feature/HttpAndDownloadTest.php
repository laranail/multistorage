<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\MultiStorage\Support\SealedToken;
use Simtabi\Laranail\MultiStorage\Downloads\Downloader;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

final class HttpAndDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('users/5/notes.txt', '0123456789');
        Storage::disk('local')->put('users/6/other.txt', 'other');
    }

    public function test_every_public_name_is_vendor_scoped(): void
    {
        foreach (['uploads.store', 'direct.create', 'direct.sign', 'direct.parts', 'direct.complete', 'direct.abort', 'downloads.show'] as $name) {
            $this->assertTrue(Route::has("laranail-multistorage.{$name}"), $name);
        }

        $hints = view()->getFinder()->getHints();
        $this->assertArrayHasKey('laranail/multistorage', $hints);
        $this->assertArrayHasKey('laranail-multistorage', $hints);
        $this->assertNotEmpty(ServiceProvider::pathsToPublish(group: 'laranail::multistorage-assets'));
    }

    public function test_the_api_needs_a_signed_in_user(): void
    {
        $this->postJson('laranail/multistorage/uploads/direct', [])->assertUnauthorized();
    }

    public function test_an_upload_and_a_ranged_download_over_http(): void
    {
        $user = (new User)->forceFill(['id' => 5]);
        $token = $this->app->make(SealedToken::class)->grant(UploadProfile::make()->folder('users/5'), 5);

        $stored = $this->actingAs($user)
            ->post('laranail/multistorage/uploads', ['token' => $token, 'file' => UploadedFile::fake()->createWithContent('a.txt', 'hello world')], ['Accept' => 'application/json'])
            ->assertCreated()->json();

        Storage::disk('local')->assertExists($stored['path']);

        $link = $this->downloader()->file('users/5/notes.txt')->link(60, 5);
        $response = $this->actingAs($user)->get($link, ['Range' => 'bytes=2-5'])->assertStatus(206);

        $this->assertSame('2345', $response->streamedContent());
        $this->assertSame('bytes 2-5/10', $response->headers->get('Content-Range'));

        $this->actingAs((new User)->forceFill(['id' => 6]))->getJson($link)->assertForbidden();
        $this->actingAs($user)->postJson('laranail/multistorage/uploads', ['token' => $token])->assertUnprocessable();
    }

    #[TestWith(['bytes=0-', 206, '0123456789'])]
    #[TestWith(['bytes=-3', 206, '789'])]
    #[TestWith(['bytes=5-999', 206, '56789'])]
    #[TestWith(['bytes=10-', 416, ''])]
    #[TestWith(['bytes=1-2,4-5', 200, '0123456789'])]
    #[TestWith(['junk', 200, '0123456789'])]
    public function test_ranges(string $range, int $status, string $body): void
    {
        $request = Request::create('/');
        $request->headers->set('Range', $range);
        $response = $this->downloader()->within('users/5')->file('notes.txt')->response($request);

        ob_start();
        $response->sendContent();

        $this->assertSame($body, ob_get_clean());
        $this->assertSame($status, $response->getStatusCode());
    }

    public function test_download_headers_are_safe(): void
    {
        Storage::disk('local')->put('x/page.html', '<html></html>');
        $response = $this->downloader()->file('x/page.html')->inline()->as("a\"\r\nb.html")->response(Request::create('/'));

        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("\n", $response->headers->get('Content-Disposition'));
    }

    public function test_a_download_cannot_leave_its_folder(): void
    {
        $this->expectException(UploadRejected::class);

        $this->downloader()->within('users/5')->file('../6/other.txt');
    }

    public function test_the_component_renders_with_a_sealed_grant(): void
    {
        $html = Blade::render('<x-laranail-multistorage::uploader :profile="$p" name="doc" multiple />', [
            'p' => UploadProfile::make()->allowedMimeTypes(['application/pdf']),
        ]);

        $this->assertStringContainsString('accept="application/pdf"', $html);
        $this->assertStringContainsString('doc[]', $html);
        $this->assertStringContainsString('vendor/laranail/multistorage/assets/js/component.js', $html);
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('laranail.multistorage.http.enabled', true);
    }

    private function downloader(): Downloader
    {
        return $this->app->make(Downloader::class);
    }
}
