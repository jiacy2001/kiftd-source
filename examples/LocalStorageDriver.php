<?php

namespace App\Services\Storage;

use App\Contracts\StorageDriver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class LocalStorageDriver implements StorageDriver
{
    protected string $basePath;
    protected string $baseUrl;

    public function __construct(array $config)
    {
        $this->basePath = rtrim($config['base_path'] ?? storage_path('app/public'), '/');
        $this->baseUrl = rtrim($config['base_url'] ?? url('storage'), '/');
        
        if (!File::exists($this->basePath)) {
            File::makeDirectory($this->basePath, 0755, true);
        }
    }

    public function upload(string $path, $file): array
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        $directory = dirname($fullPath);
        
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if ($file instanceof UploadedFile) {
            $file->move($directory, basename($fullPath));
        } elseif (is_string($file) && file_exists($file)) {
            copy($file, $fullPath);
        } else {
            throw new \InvalidArgumentException('Invalid file provided');
        }

        return [
            'path' => $path,
            'size' => filesize($fullPath),
            'hash' => hash_file('sha256', $fullPath)
        ];
    }

    public function delete(string $path): bool
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        if (File::exists($fullPath)) {
            return File::delete($fullPath);
        }
        return true;
    }

    public function deleteMultiple(array $paths): bool
    {
        foreach ($paths as $path) {
            $this->delete($path);
        }
        return true;
    }

    public function getUrl(string $path, int $expires = 3600): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        
        if ($expires > 0) {
            $timestamp = time() + $expires;
            $signature = hash_hmac('sha256', $path . $timestamp, config('app.key'));
            $url .= '?t=' . $timestamp . '&s=' . $signature;
        }
        
        return $url;
    }

    public function get(string $path): string
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        if (!File::exists($fullPath)) {
            throw new \RuntimeException("File not found: {$path}");
        }
        return File::get($fullPath);
    }

    public function readStream(string $path)
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        if (!File::exists($fullPath)) {
            throw new \RuntimeException("File not found: {$path}");
        }
        return fopen($fullPath, 'rb');
    }

    public function exists(string $path): bool
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        return File::exists($fullPath);
    }

    public function size(string $path): int
    {
        $fullPath = $this->basePath . '/' . ltrim($path, '/');
        if (!File::exists($fullPath)) {
            throw new \RuntimeException("File not found: {$path}");
        }
        return File::size($fullPath);
    }

    public function copy(string $from, string $to): bool
    {
        $fromPath = $this->basePath . '/' . ltrim($from, '/');
        $toPath = $this->basePath . '/' . ltrim($to, '/');
        
        $toDir = dirname($toPath);
        if (!File::exists($toDir)) {
            File::makeDirectory($toDir, 0755, true);
        }
        
        return File::copy($fromPath, $toPath);
    }

    public function move(string $from, string $to): bool
    {
        $fromPath = $this->basePath . '/' . ltrim($from, '/');
        $toPath = $this->basePath . '/' . ltrim($to, '/');
        
        $toDir = dirname($toPath);
        if (!File::exists($toDir)) {
            File::makeDirectory($toDir, 0755, true);
        }
        
        return File::move($fromPath, $toPath);
    }

    public function getDriverName(): string
    {
        return 'local';
    }
}
