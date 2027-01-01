<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Support;

use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Encryption\DecryptException;
use Simtabi\Laranail\MultiStorage\Uploads\UploadProfile;
use Simtabi\Laranail\MultiStorage\Exceptions\UploadRejected;

/**
 * State the client carries but cannot read or change: encrypted, typed, expiring and, when a user is
 * given, usable only by that user.
 */
final readonly class SealedToken
{
    private const string PURPOSE = 'laranail-multistorage.';

    public function __construct(private Encrypter $encrypter) {}

    /** Permission to upload within a profile. Issue it from code that has already authorised the user. */
    public function grant(UploadProfile $profile, int|string|null $userId = null): string
    {
        return $this->seal('grant', ['profile' => $profile->toArray(), 'id' => Str::uuid()->toString()], $userId, $profile->ttl);
    }

    /** @param array<string, mixed> $data */
    public function seal(string $type, array $data, int|string|null $userId, int $ttl): string
    {
        return $this->encrypter->encrypt([
            'type'    => self::PURPOSE . $type,
            'user'    => $userId === null ? null : (string) $userId,
            'expires' => Carbon::now()->getTimestamp() + $ttl,
            'data'    => $data,
        ]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws UploadRejected
     */
    public function open(string $type, string $token, int|string|null $userId): array
    {
        try {
            $payload = $this->encrypter->decrypt($token);
        } catch (DecryptException) {
            $payload = null;
        }

        if (! is_array($payload) || ($payload['type'] ?? null) !== self::PURPOSE . $type) {
            throw new UploadRejected('token', 'The token is not valid.', 403);
        }

        if ($payload['expires'] < Carbon::now()->getTimestamp()) {
            throw new UploadRejected('expired', 'The token has expired.', 403);
        }

        if ($payload['user'] !== null && $payload['user'] !== ($userId === null ? null : (string) $userId)) {
            throw new UploadRejected('token', 'The token is not valid.', 403);
        }

        return $payload['data'];
    }
}
