<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Facades;

use Illuminate\Support\Facades\Facade;
use Simtabi\Laranail\MultiStorage\MultiStorage;

class MultiStorageFacade extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return MultiStorage::class;
    }
}
