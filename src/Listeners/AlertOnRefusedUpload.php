<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Listeners;

use Throwable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Notifications\AnonymousNotifiable;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;
use Simtabi\Laranail\MultiStorage\Notifications\UploadRefusedNotification;

final readonly class AlertOnRefusedUpload
{
    public function __construct(
        private Repository $cache,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(UploadRefused $event): void
    {
        $alerts = (array) config('laranail.multistorage.uploads.alerts');

        if (empty($alerts['mail']) || ! in_array($event->reason, (array) ($alerts['reasons'] ?? []), true)) {
            return;
        }

        // A client can be refused as often as it likes; the inbox must not be.
        if (! $this->cache->add("laranail-multistorage:alert:{$event->reason}", true, max(1, (int) ($alerts['every'] ?? 600)))) {
            return;
        }

        try {
            (new AnonymousNotifiable)->route('mail', $alerts['mail'])->notify(new UploadRefusedNotification($event));
        } catch (Throwable $e) {
            // A mail fault must not change how the upload is answered.
            $this->exceptions->report($e);
        }
    }
}
