<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Console;

use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Factory;
use Simtabi\Laranail\MultiStorage\MultiStorage;
use Simtabi\Laranail\Package\Tools\Commands\Command;
use Simtabi\Laranail\MultiStorage\Uploads\DirectUpload;
use Simtabi\Laranail\MultiStorage\Uploads\ChunkedUpload;
use Simtabi\Laranail\MultiStorage\Contracts\SupportsDirectUpload;

/** Removes what abandoned uploads left behind. Only the package's own temporary places are touched. */
final class PruneUploadsCommand extends Command
{
    protected $signature = 'laranail::multistorage.prune-uploads
        {--hours=48 : Remove what is older than this. Keep it above the profiles\' ttl}
        {--disk=* : Also clear unfinished direct uploads on these S3 disks}';

    protected $description = 'Remove abandoned chunked and direct uploads.';

    public function handle(Factory $files, MultiStorage $storage): int
    {
        $hours = (int) $this->option('hours');

        if ($hours < 1) {
            $this->error('--hours must be at least 1.');

            return self::FAILURE;
        }

        $before = time() - $hours * 3600;
        $chunks = $files->disk((string) config('laranail.multistorage.uploads.chunks.disk', 'local'));
        $removed = 0;

        foreach ($chunks->directories(ChunkedUpload::DIRECTORY) as $directory) {
            $newest = max([0, ...array_map($chunks->lastModified(...), $chunks->files($directory))]);

            if ($newest < $before) {
                $chunks->deleteDirectory($directory);
                $removed++;
            }
        }

        $this->info("Removed {$removed} chunked upload(s).");

        foreach ((array) $this->option('disk') as $disk) {
            $service = $storage->disk((string) $disk);

            if (! $service instanceof SupportsDirectUpload) {
                $this->error("The [{$disk}] disk has no direct uploads.");

                return self::FAILURE;
            }

            $this->pruneDirect($service, (string) $disk, $before);
        }

        return self::SUCCESS;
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
