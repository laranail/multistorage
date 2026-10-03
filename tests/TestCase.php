<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Tests;

use Orchestra\Testbench\TestCase as BaseTestCase;
use Simtabi\Laranail\MultiStorage\Providers\MultiStorageServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [MultiStorageServiceProvider::class];
    }
}
