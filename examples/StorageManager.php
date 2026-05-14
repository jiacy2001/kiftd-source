<?php

namespace App\Services\Storage;

use App\Contracts\StorageDriver;
use App\Models\StorageConfig;
use Illuminate\Support\Facades\Cache;

class StorageManager
{
    protected array $drivers = [];
    
    protected ?StorageDriver $defaultDriver = null;
    
    public function __construct()
    {
        $this->initDefaultDriver();
    }
    
    protected function initDefaultDriver(): void
    {
        try {
            $defaultConfig = StorageConfig::where('is_default', true)
                ->where('status', 1)
                ->first();
                
            if ($defaultConfig) {
                $this->defaultDriver = $this->makeDriver($defaultConfig);
            } else {
                $this->defaultDriver = $this->makeLocalDriver();
            }
        } catch (\Exception $e) {
            $this->defaultDriver = $this->makeLocalDriver();
        }
    }
    
    protected function makeLocalDriver(): StorageDriver
    {
        return new LocalStorageDriver([
            'base_path' => storage_path('app/public'),
            'base_url' => url('storage')
        ]);
    }
    
    public function makeDriver(StorageConfig $config): StorageDriver
    {
        $cacheKey = 'storage_driver_' . $config->id;
        
        if (isset($this->drivers[$config->id])) {
            return $this->drivers[$config->id];
        }
        
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }
        
        $driver = $this->createDriverInstance($config);
        $this->drivers[$config->id] = $driver;
        Cache::put($cacheKey, $driver, now()->addHours(1));
        
        return $driver;
    }
    
    protected function createDriverInstance(StorageConfig $config): StorageDriver
    {
        $driverConfig = $config->config;
        
        return match($config->driver) {
            'local' => new LocalStorageDriver($driverConfig),
            'oss' => new OssStorageDriver($driverConfig),
            'cos' => new CosStorageDriver($driverConfig),
            'qiniu' => new QiniuStorageDriver($driverConfig),
            's3' => new S3StorageDriver($driverConfig),
            default => throw new \InvalidArgumentException("Unsupported driver: {$config->driver}")
        };
    }
    
    public function getDefaultDriver(): StorageDriver
    {
        return $this->defaultDriver;
    }
    
    public function driver(?string $configId = null): StorageDriver
    {
        if (is_null($configId)) {
            return $this->getDefaultDriver();
        }
        
        $config = StorageConfig::find($configId);
        if (!$config) {
            throw new \InvalidArgumentException("Storage config not found: {$configId}");
        }
        
        return $this->makeDriver($config);
    }
    
    public function __call($method, $parameters)
    {
        return $this->getDefaultDriver()->$method(...$parameters);
    }
}
