<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\Disks\BoxService;

/**
 * Box addresses items by id, so every path is resolved by walking folders. These drive the adapter
 * against a fake Box API that keeps real state, so a write, a read and a delete have to agree.
 */
final class BoxAdapterTest extends TestCase
{
    /** @var array<string, array{type: string, name: string, parent: string, content?: string}> */
    private array $items = [];

    private int $nextId = 100;

    /** @var list<string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(fn (Request $request) => $this->box($request));
    }

    public function test_writes_into_nested_folders_it_creates(): void
    {
        $box = $this->disk();

        $box->upload('reports/2026/q3.txt', 'revenue');

        $folders = array_values(array_filter($this->items, static fn (array $i) => $i['type'] === 'folder'));
        $this->assertSame(['reports', '2026'], array_column($folders, 'name'));
        $this->assertTrue($box->exists('reports/2026/q3.txt'));
        $this->assertSame('revenue', $box->retrieve('reports/2026/q3.txt'));
        $this->assertFalse($box->exists('reports/2026/q4.txt'));
        $this->assertSame([TestCredentials::secret('developer')], array_values(array_unique($this->tokens)));
    }

    public function test_writing_an_existing_path_uploads_a_new_version(): void
    {
        $box = $this->disk();

        $box->upload('a.txt', 'one')->update('a.txt', 'two');

        $this->assertCount(1, array_filter($this->items, static fn (array $i) => $i['type'] === 'file'));
        $this->assertSame('two', $box->retrieve('a.txt'));
    }

    public function test_copy_move_and_delete(): void
    {
        $box = $this->disk()->upload('a.txt', 'x');

        $box->copy('a.txt', 'archive/b.txt')->move('a.txt', 'c.txt');

        $this->assertFalse($box->exists('a.txt'));
        $this->assertSame('x', $box->retrieve('archive/b.txt'));
        $this->assertSame('x', $box->retrieve('c.txt'));

        $box->delete('c.txt')->delete('never-existed.txt');
        $this->assertFalse($box->exists('c.txt'));
    }

    public function test_file_info_and_listing(): void
    {
        $box = $this->disk()->upload('docs/a.txt', 'hello');

        $info = $box->fetchFileInfo('docs/a.txt');
        $this->assertSame(5, $info['size']);
        $this->assertSame('text/plain', $info['mimetype']);

        $this->assertSame(['docs/a.txt'], $box->filesystem()->allFiles());
        $this->assertSame(['docs'], $box->filesystem()->allDirectories());
    }

    public function test_client_credentials_are_exchanged_for_a_cached_token(): void
    {
        $box = $this->disk(['client_id' => 'cid', 'client_secret' => TestCredentials::secret('enterprise'), 'subject_id' => '12345']);

        $box->upload('a.txt', 'x');
        $box->retrieve('a.txt');

        $grants = Http::recorded(static fn (Request $r) => $r->url() === BoxService::TOKEN_URL);
        $this->assertCount(1, $grants);
        $this->assertSame('client_credentials', $grants[0][0]['grant_type']);
        $this->assertSame('enterprise', $grants[0][0]['box_subject_type']);
        $this->assertSame([TestCredentials::secret('box')], array_values(array_unique($this->tokens)));
    }

    private function disk(?array $config = null): BoxService
    {
        $config ??= ['access_token' => TestCredentials::secret('developer')];
        $service = (new MultiStorage(MultiStorageDiskEnum::BOX))->disk('box');
        $this->assertInstanceOf(BoxService::class, $service);

        return MultiStorage::serviceFor(MultiStorageDiskEnum::BOX, ['config' => $config]);
    }

    /**
     * A small in-memory Box API: folders/{id}/items, folders, files/content (upload and new
     * version), files/{id}/content, files/{id} (move, delete) and files/{id}/copy.
     */
    private function box(Request $request): \GuzzleHttp\Promise\PromiseInterface
    {
        $url = $request->url();

        if ($url === BoxService::TOKEN_URL) {
            return Http::response(['access_token' => TestCredentials::secret('box'), 'expires_in' => 3600]);
        }

        $this->tokens[] = substr($request->header('Authorization')[0] ?? '', 7);
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (preg_match('#^/2\.0/folders/(\w+)/items$#', $path, $m)) {
            $entries = [];
            foreach ($this->items as $id => $item) {
                if ($item['parent'] === $m[1]) {
                    $entries[] = ['id' => (string) $id, 'type' => $item['type'], 'name' => $item['name'], 'size' => strlen($item['content'] ?? ''), 'modified_at' => '2026-10-04T12:00:00-04:00'];
                }
            }

            return Http::response(['total_count' => count($entries), 'entries' => $entries]);
        }

        if ($path === '/2.0/folders' && $request->method() === 'POST') {
            return Http::response(['id' => $this->add('folder', $request['name'], $request['parent']['id'])], 201);
        }

        if ($path === '/api/2.0/files/content') {
            $attributes = json_decode($this->part($request, 'attributes'), true);

            return Http::response(['entries' => [['id' => $this->add('file', $attributes['name'], $attributes['parent']['id'], $this->part($request, 'file'))]]], 201);
        }

        if (preg_match('#^/api/2\.0/files/(\w+)/content$#', $path, $m)) {
            $this->items[$m[1]]['content'] = $this->part($request, 'file');

            return Http::response(['entries' => [['id' => $m[1]]]], 201);
        }

        if (preg_match('#^/2\.0/files/(\w+)/content$#', $path, $m)) {
            return Http::response($this->items[$m[1]]['content'] ?? '', isset($this->items[$m[1]]) ? 200 : 404);
        }

        if (preg_match('#^/2\.0/files/(\w+)/copy$#', $path, $m)) {
            return Http::response(['id' => $this->add('file', $request['name'], $request['parent']['id'], $this->items[$m[1]]['content'])], 201);
        }

        if (preg_match('#^/2\.0/files/(\w+)$#', $path, $m)) {
            if ($request->method() === 'DELETE') {
                unset($this->items[$m[1]]);

                return Http::response(null, 204);
            }

            $this->items[$m[1]]['name'] = $request['name'];
            $this->items[$m[1]]['parent'] = $request['parent']['id'];

            return Http::response(['id' => $m[1]]);
        }

        return Http::response(['message' => "unexpected {$request->method()} {$path}"], 500);
    }

    private function add(string $type, string $name, string $parent, ?string $content = null): string
    {
        $id = (string) $this->nextId++;
        $this->items[$id] = array_filter(['type' => $type, 'name' => $name, 'parent' => $parent, 'content' => $content], static fn ($v) => $v !== null);

        return $id;
    }

    private function part(Request $request, string $name): string
    {
        foreach ($request->data() as $part) {
            if (($part['name'] ?? null) === $name) {
                return (string) $part['contents'];
            }
        }

        return '';
    }
}
