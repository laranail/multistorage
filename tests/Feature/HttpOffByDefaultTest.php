<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\MultiStorage\Tests\TestCase;

final class HttpOffByDefaultTest extends TestCase
{
    public function test_installing_the_package_opens_no_endpoint(): void
    {
        $this->assertFalse(Route::has('laranail-multistorage.uploads.store'));
        $this->assertFalse(Route::has('laranail-multistorage.direct.create'));
        $this->assertFalse(Route::has('laranail-multistorage.downloads.show'));
    }
}
