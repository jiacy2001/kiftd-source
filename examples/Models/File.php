<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class File extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'original_name',
        'mime_type',
        'size',
        'extension',
        'hash',
        'parent_id',
        'user_id',
        'storage_driver',
        'storage_config_id',
        'storage_path',
        'is_folder',
        'constraint_level',
    ];

    protected $casts = [
        'is_folder' => 'boolean',
        'size' => 'integer',
        'constraint_level' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function storageConfig()
    {
        return $this->belongsTo(StorageConfig::class);
    }

    public function getIconAttribute()
    {
        if ($this->is_folder) {
            return 'folder';
        }

        $ext = strtolower($this->extension);
        $icons = [
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'ico'],
            'video' => ['mp4', 'avi', 'mov', 'wmv', 'flv', 'mkv', 'webm'],
            'audio' => ['mp3', 'wav', 'flac', 'aac', 'ogg', 'm4a'],
            'document' => ['doc', 'docx', 'pdf', 'txt', 'xls', 'xlsx', 'ppt', 'pptx'],
            'archive' => ['zip', 'rar', '7z', 'tar', 'gz'],
            'code' => ['php', 'js', 'html', 'css', 'java', 'py', 'go', 'rb'],
        ];

        foreach ($icons as $type => $extensions) {
            if (in_array($ext, $extensions)) {
                return $type;
            }
        }

        return 'file';
    }

    public function getReadableSizeAttribute()
    {
        $bytes = $this->size;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes >= 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, 2) . ' ' . $units[$i];
    }

    public function scopeFiles($query)
    {
        return $query->where('is_folder', false);
    }

    public function scopeFolders($query)
    {
        return $query->where('is_folder', true);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeInFolder($query, $folderId = 0)
    {
        return $query->where('parent_id', $folderId);
    }
}
