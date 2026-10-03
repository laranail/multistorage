<?php

namespace Simtabi\Laranail\MultiStorage\Traits;

use Simtabi\Laranail\MultiStorage\Enum\MultiStorageDiskEnum;

trait ServiceConfigTrait
{
    /**
     * Fetches the configuration array for a given storage service.
     *
     * @return array The configuration array for the service.
     */
    public function fetchAllConfigs(): array
    {
        // The provider registers this at `laranail.multistorage`. Until 2026-10 it was read from the
        // bare `multistorage` key, so every service received an empty config. A config already kept
        // under the bare key is still honoured (deprecated), so an existing override keeps working.
        return config('multistorage.services') !== null
            ? config('multistorage', [])
            : config('laranail.multistorage', []);
    }

    /**
     * Fetches the configuration array for a given storage service.
     *
     * @param MultiStorageDiskEnum $serviceEnum The enum value of the service.
     * @return array The configuration array for the service.
     */
    public function fetchServiceConfig(MultiStorageDiskEnum $serviceEnum): array
    {
        $servicesConfig = $this->fetchAllConfigs();
        return $servicesConfig['services']['all'][$serviceEnum->value] ?? [];
    }

    /**
     * Fetches the global folder name for a given storage service.
     * @return string|null
     */
    public function getRootFolderName(): ?string
    {
        return config('laranail.multistorage.root_folder_name', null);
    }

    /**
     * Fetches the config option for using path-style endpoints.
     * @return bool
     */
    public function isUsePathStyleEndpoint(): bool
    {
        return (bool) config('laranail.multistorage.use_path_style_endpoint', false);
    }
}