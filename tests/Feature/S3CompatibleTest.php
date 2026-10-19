<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Aws\Result;
use LogicException;
use Aws\MockHandler;
use Aws\CommandInterface;
use GuzzleHttp\Psr7\Utils;
use Aws\S3\Exception\S3Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;
use Simtabi\Laranail\MultiStorage\Services\S3CompatibleService;

/**
 * Each S3-compatible provider differs only in its endpoint and two defaults, so those are what is
 * pinned here, read off the S3 client Laravel actually builds; the operations are then exercised
 * once, through the AWS SDK's MockHandler, since they are shared.
 */
final class S3CompatibleTest extends TestCase
{
    /**
     * disk, extra settings, expected endpoint (null = AWS's own), region, path-style.
     *
     * @return iterable<string, array{MultiStorageDiskEnum, array, ?string, string, bool}>
     */
    public static function providers(): iterable
    {
        yield 'amazon s3' => [MultiStorageDiskEnum::AMAZON_S3, ['region' => 'eu-west-1'], null, 'eu-west-1', false];
        yield 'cloudflare r2' => [MultiStorageDiskEnum::CLOUDFLARE_R2, ['account_id' => 'abc123'], 'https://abc123.r2.cloudflarestorage.com', 'auto', true];
        yield 'contabo' => [MultiStorageDiskEnum::CONTABO, [], 'https://eu2.contabostorage.com', 'eu2', true];
        yield 'backblaze b2' => [MultiStorageDiskEnum::BACKBLAZE_B2, ['region' => 'eu-central-003'], 'https://s3.eu-central-003.backblazeb2.com', 'eu-central-003', false];
        yield 'idrive e2' => [MultiStorageDiskEnum::IDRIVE_E2, ['endpoint' => 'https://x1y2.va.idrivee2-11.com'], 'https://x1y2.va.idrivee2-11.com', 'us-east-1', true];
        yield 'storj' => [MultiStorageDiskEnum::STORJ, [], 'https://gateway.storjshare.io', 'us1', true];
        yield 'wasabi' => [MultiStorageDiskEnum::WASABI, ['region' => 'eu-central-2'], 'https://s3.eu-central-2.wasabisys.com', 'eu-central-2', false];
        yield 'do spaces' => [MultiStorageDiskEnum::DIGITALOCEAN_SPACES, ['region' => 'ams3'], 'https://ams3.digitaloceanspaces.com', 'ams3', false];
        yield 'minio' => [MultiStorageDiskEnum::MINIO, ['endpoint' => 'http://127.0.0.1:9000'], 'http://127.0.0.1:9000', 'us-east-1', true];
        yield 'hetzner' => [MultiStorageDiskEnum::HETZNER, ['region' => 'hel1'], 'https://hel1.your-objectstorage.com', 'hel1', false];
        yield 'linode' => [MultiStorageDiskEnum::LINODE, [], 'https://us-east-1.linodeobjects.com', 'us-east-1', false];
        yield 'scaleway' => [MultiStorageDiskEnum::SCALEWAY, [], 'https://s3.fr-par.scw.cloud', 'fr-par', false];
        yield 'vultr' => [MultiStorageDiskEnum::VULTR, [], 'https://ewr1.vultrobjects.com', 'ewr1', false];
        yield 'ovhcloud' => [MultiStorageDiskEnum::OVHCLOUD, [], 'https://s3.gra.io.cloud.ovh.net', 'gra', false];
        yield 's3 compatible' => [MultiStorageDiskEnum::S3_COMPATIBLE, ['endpoint' => 'https://objects.example.test'], 'https://objects.example.test', 'us-east-1', true];
    }

    public function test_every_s3_compatible_disk_is_covered(): void
    {
        $covered = array_map(static fn (array $row) => $row[0], iterator_to_array(self::providers()));

        $s3 = array_filter(
            MultiStorageDiskEnum::cases(),
            static fn (MultiStorageDiskEnum $disk): bool => is_subclass_of(MultiStorage::serviceClass($disk), S3CompatibleService::class),
        );

        $this->assertCount(15, $s3);
        $this->assertEqualsCanonicalizing(array_values($s3), array_values($covered));
    }

    #[DataProvider('providers')]
    public function test_the_client_targets_the_providers_endpoint(MultiStorageDiskEnum $disk, array $extra, ?string $endpoint, string $region, bool $pathStyle): void
    {
        $service = MultiStorage::serviceFor($disk, ['config' => self::credentials() + $extra]);
        $client = $service->filesystem()->getClient();

        $this->assertSame($region, $client->getRegion());
        $this->assertSame($pathStyle, (bool) $client->getConfig('use_path_style_endpoint'));

        if ($endpoint === null) {
            $this->assertStringContainsString('amazonaws.com', (string) $client->getEndpoint());
        } else {
            $this->assertSame($endpoint, (string) $client->getEndpoint());
        }
    }

    public function test_a_configured_endpoint_and_path_style_win_over_the_defaults(): void
    {
        $config = MultiStorage::serviceFor(MultiStorageDiskEnum::WASABI, ['config' => self::credentials() + [
            'endpoint'                => 'https://s3.private.example.test',
            'use_path_style_endpoint' => 'true',
        ]])->diskConfig();

        $this->assertSame('https://s3.private.example.test', $config['endpoint']);
        $this->assertTrue($config['use_path_style_endpoint']);
    }

    /**
     * Flysystem's copy() reads the source ACL with GetObjectAcl, which R2, B2 and others do not
     * implement; the operations test below fails with "expected CopyObject, got GetObjectAcl" if this
     * default flips.
     */
    public function test_only_aws_retains_visibility_on_copy_by_default(): void
    {
        foreach (MultiStorageDiskEnum::cases() as $disk) {
            if (! is_subclass_of(MultiStorage::serviceClass($disk), S3CompatibleService::class)) {
                continue;
            }

            $config = MultiStorage::serviceFor($disk, ['config' => self::credentials() + ['endpoint' => 'https://e.test', 'account_id' => 'a']])->diskConfig();

            $this->assertSame($disk === MultiStorageDiskEnum::AMAZON_S3, $config['retain_visibility'], $disk->value);
        }
    }

    public function test_operations_go_to_the_bucket_under_the_folder(): void
    {
        $calls = [];
        $mock = new MockHandler;

        $record = static function (string $name, Result|S3Exception $result) use ($mock, &$calls): void {
            $mock->append(static function (CommandInterface $command) use ($name, $result, &$calls) {
                $calls[] = [$command->getName(), $command['Bucket'], $command['Key'] ?? null, $command['CopySource'] ?? null];

                if ($command->getName() !== $name) {
                    throw new LogicException("expected {$name}, got {$command->getName()}");
                }

                return $result instanceof S3Exception ? throw $result : $result;
            });
        };

        $record('PutObject', new Result([]));
        $record('HeadObject', new Result([]));
        $record('HeadObject', new Result([]));
        $record('GetObject', new Result(['Body' => Utils::streamFor('hello')]));
        $record('HeadObject', new Result(['ContentLength' => 5]));   // the SDK sizes the source first
        $record('CopyObject', new Result([]));
        $record('DeleteObject', new Result([]));

        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::HETZNER, ['config' => self::credentials() + [
            'options' => ['handler' => $mock],
        ]])->setFolder('uploads');

        $service->upload('notes/a.txt', 'hello');
        $this->assertTrue($service->exists('notes/a.txt'));
        $this->assertSame('hello', $service->retrieve('notes/a.txt'));
        $service->copy('notes/a.txt', 'notes/b.txt');
        $service->delete('notes/a.txt');

        $this->assertSame([
            ['PutObject', 'acme', 'uploads/notes/a.txt', null],
            ['HeadObject', 'acme', 'uploads/notes/a.txt', null],
            ['HeadObject', 'acme', 'uploads/notes/a.txt', null],
            ['GetObject', 'acme', 'uploads/notes/a.txt', null],
            ['HeadObject', 'acme', 'uploads/notes/a.txt', null],
            ['CopyObject', 'acme', 'uploads/notes/b.txt', '/acme/uploads%2Fnotes%2Fa.txt'],
            ['DeleteObject', 'acme', 'uploads/notes/a.txt', null],
        ], $calls);
        $this->assertSame(0, $mock->count());
    }

    public function test_a_failed_write_raises_instead_of_reporting_success(): void
    {
        $mock = new MockHandler;
        $mock->append(static fn (CommandInterface $c) => throw new S3Exception('Access Denied', $c));

        $service = MultiStorage::serviceFor(MultiStorageDiskEnum::AMAZON_S3, ['config' => self::credentials() + [
            'options' => ['handler' => $mock],
        ]]);

        $this->expectException(\Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException::class);
        $this->expectExceptionMessage('Could not write [a.txt] to the [amazon_s3] disk');

        $service->upload('a.txt', 'x');
    }

    /**
     * @return array{key: string, secret: string, bucket: string}
     */
    private static function credentials(): array
    {
        return ['key' => 'AKIDEXAMPLE', 'secret' => TestCredentials::secret('storage'), 'bucket' => 'acme'];
    }
}
