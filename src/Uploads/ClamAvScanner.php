<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Uploads;

use Simtabi\Laranail\MultiStorage\Contracts\FileScanner;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;
use Simtabi\Laranail\MultiStorage\Exceptions\MultiStorageException;

/**
 * Streams a file to a ClamAV daemon with its INSTREAM command, so clamd needs no access to the
 * application's disk. Anything but a clean answer refuses the file: a scanner that is down, slow or
 * over its StreamMaxLength must not let uploads through unscanned.
 */
final readonly class ClamAvScanner implements FileScanner
{
    private const int CHUNK = 65536;

    public function __construct(
        private string $address,
        private float $timeout = 30,
    ) {}

    public function scan($stream): void
    {
        $socket = @stream_socket_client($this->address, $code, $error, $this->timeout);

        if ($socket === false) {
            throw new MultiStorageException("Could not reach ClamAV at [{$this->address}]: {$error}");
        }

        try {
            stream_set_timeout($socket, (int) ceil($this->timeout));
            $sent = $this->send($socket, "zINSTREAM\0");

            while ($sent && ($chunk = fread($stream, self::CHUNK)) !== false && $chunk !== '') {
                $sent = $this->send($socket, pack('N', strlen($chunk)) . $chunk);
            }

            if ($sent) {
                $this->send($socket, pack('N', 0));
            }

            // clamd may answer and close early, for instance over its size limit, so read anyway.
            $reply = rtrim((string) stream_get_contents($socket), "\0\n");
        } finally {
            fclose($socket);
        }

        if (str_ends_with($reply, ' FOUND')) {
            throw new UploadRejected('malware', 'The file was refused by the virus scanner.');
        }

        if ($reply !== 'stream: OK') {
            throw new MultiStorageException('ClamAV did not scan the file: ' . ($reply === '' ? 'no answer' : $reply));
        }
    }

    /** @param resource $socket */
    private function send($socket, string $bytes): bool
    {
        while ($bytes !== '') {
            $written = @fwrite($socket, $bytes);

            if ($written === false || $written === 0) {
                return false;
            }

            $bytes = substr($bytes, $written);
        }

        return true;
    }
}
