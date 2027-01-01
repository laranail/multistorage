<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Console;

use Throwable;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\Package\Tools\Commands\Command;
use Simtabi\Laranail\MultiStorage\Support\UploadDisks;
use Simtabi\Laranail\MultiStorage\Uploads\DirectUpload;
use Simtabi\Laranail\MultiStorage\Uploads\ChunkedUpload;
use Simtabi\Laranail\MultiStorage\Contracts\SupportsDirectUpload;

/** Removes what abandoned uploads left behind. Only the package's own temporary places are touched. */
final class PruneUploadsCommand extends Command
{
    protected $signature = 'laranail::multistorage.prune-uploads
        {--hours= : Remove what is older than this; by default 48, or twice the upload ttl if longer}
        {--disk=* : Also look on these disks}';

    protected $description = 'Remove abandoned chunked and direct uploads.';

    public function handle(Factory $files, MultiStorage $storage, UploadDisks $disks): int
    {
        $ttl = (int) config('laranail.multistorage.uploads.defaults.ttl', 86400);
        $hours = (int) ($this->option('hours') ?? max(48, (int) ceil($ttl * 2 / 3600)));

        if ($hours < 1) {
            $this->error('--hours must be at least 1.');

            return self::FAILURE;
        }

        $before = time() - $hours * 3600;
        $asked = array_map(strval(...), (array) $this->option('disk'));
        $known = array_values(array_unique([...$disks->all(), ...$asked]));
        $own = config('laranail.multistorage.uploads.chunks.disk');
        $failed = false;

        // "local" is where 0.1.2 kept chunks.
        $removed = $this->pruneChunks($files->disk($own === null || $own === '' ? 'local' : (string) $own), ChunkedUpload::DIRECTORY, $before);
        $services = [];

        foreach ($known as $disk) {
            try {
                $services[$disk] = $service = $storage->disk($disk);
                $removed += $this->pruneChunks($service->filesystem(), $service->path(ChunkedUpload::DIRECTORY), $before);
            } catch (Throwable $e) {
                $this->error("{$disk}: {$e->getMessage()}");
                $failed = true;
            }
        }

        $this->info("Removed {$removed} chunked upload(s).");

        foreach ($services as $disk => $service) {
            if (! $service instanceof SupportsDirectUpload) {
                continue;
            }

            try {
                $this->pruneDirect($service, $disk, $before);
            } catch (Throwable $e) {
                $this->error("{$disk}: {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function pruneChunks(Filesystem $disk, string $root, int $before): int
    {
        $removed = 0;

        foreach ($disk->directories($root) as $directory) {
            $newest = max([0, ...array_map($disk->lastModified(...), $disk->files($directory))]);

            if ($newest < $before) {
                $disk->deleteDirectory($directory);
                $removed++;
            }
        }

        return $removed;
    }

    private function pruneDirect(SupportsDirectUpload $service, string $disk, int $before): void
    {
        $client = $service->multipartClient();
        $bucket = $service->bucket();
        $prefix = substr($service->objectKey(DirectUpload::PENDING . 'x'), 0, -1);
        $old = static fn (DateTimeInterface|string $at): bool => ($at instanceof DateTimeInterface ? $at->getTimestamp() : strtotime($at)) < $before;
        $aborted = $deleted = 0;

        foreach ($client->getPaginator('ListMultipartUploads', ['Bucket' => $bucket, 'Prefix' => $prefix]) as $page) {
            foreach ($page['Uploads'] ?? [] as $upload) {
                if ($old($upload['Initiated'])) {
                    $client->abortMultipartUpload(['Bucket' => $bucket, 'Key' => $upload['Key'], 'UploadId' => $upload['UploadId']]);
                    $aborted++;
                }
            }
        }

        foreach ($client->getPaginator('ListObjectsV2', ['Bucket' => $bucket, 'Prefix' => $prefix]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                if ($old($object['LastModified'])) {
                    $client->deleteObject(['Bucket' => $bucket, 'Key' => $object['Key']]);
                    $deleted++;
                }
            }
        }

        $this->info("{$disk}: aborted {$aborted} unfinished upload(s), deleted {$deleted} object(s).");
    }
}
