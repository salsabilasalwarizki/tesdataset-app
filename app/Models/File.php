<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class File extends Model
{
    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'file_id';
    
    /**
     * Indicates if the IDs are auto-incrementing.
     */
    public $incrementing = true;
    
    /**
     * The "type" of the primary key ID.
     */
    protected $keyType = 'int';
    
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'dataset_id',
        'filename',              // Stored filename on server
        'original_filename',     // Original filename from upload
        'file_format',           // CSV, ARFF, ZIP, etc.
        'file_size',             // Human-readable: "1.2 MB"
        'file_size_bytes',       // Actual bytes: 1258291
        'mime_type',             // text/csv, application/zip, etc.
        'is_primary',            // Boolean: is this the main file?
        'description',           // Optional file description
        'download_count',        // Track downloads
        'storage_path',          // Relative path in storage
        'checksum',              // MD5/SHA for integrity
    ];
    
    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'file_id' => 'integer',
        'dataset_id' => 'integer',
        'file_size_bytes' => 'integer',
        'download_count' => 'integer',
        'is_primary' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'storage_path',  // Internal path, not for API
        'checksum',      // Security: don't expose hash
    ];
    
    /**
     * The attributes that should be visible in arrays/JSON.
     */
    protected $visible = [
        'file_id',
        'dataset_id',
        'filename',
        'original_filename',
        'file_format',
        'file_size',
        'mime_type',
        'is_primary',
        'description',
        'download_count',
        'created_at',
        'updated_at',
    ];
    
    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the dataset that owns the file.
     */
    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class, 'dataset_id', 'dataset_id');
    }
    
    /*
    |--------------------------------------------------------------------------
    | ACCESSORS & MUTATORS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the formatted file size (human-readable).
     */
    protected function formattedSize(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->file_size 
                ?? $this->formatBytes($this->file_size_bytes)
        );
    }
    
    /**
     * Get the file extension.
     */
    protected function extension(): Attribute
    {
        return Attribute::make(
            get: fn() => pathinfo($this->filename ?? '', PATHINFO_EXTENSION)
        );
    }
    
    /**
     * Get the download URL for the file.
     */
    protected function downloadUrl(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->storage_path 
                ? route('files.download', $this) 
                : null
        );
    }
    
    /**
     * Get the icon class based on file format.
     */
    protected function iconClass(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->getIconClass()
        );
    }
    
    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Format bytes to human-readable string.
     */
    public function formatBytes(?int $bytes, int $precision = 2): string
    {
        if ($bytes === null || $bytes === 0) {
            return '0 B';
        }
        
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max(0, $bytes);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        return round($bytes / (1 << (10 * $pow)), $precision) . ' ' . $units[$pow];
    }
    
    /**
     * Get icon class based on file format.
     */
    public function getIconClass(): string
    {
        return match (strtolower($this->file_format ?? '')) {
            'csv', 'tsv' => 'bi-file-earmark-spreadsheet',
            'arff' => 'bi-file-earmark-code',
            'zip', 'rar', 'tar', 'gz' => 'bi-file-earmark-zip',
            'json' => 'bi-file-earmark-json',
            'xml' => 'bi-file-earmark-xml',
            'txt', 'text' => 'bi-file-earmark-text',
            'pdf' => 'bi-file-earmark-pdf',
            'sql' => 'bi-file-earmark-sql',
            'py', 'python' => 'bi-file-earmark-code',
            'r' => 'bi-file-earmark-code',
            default => 'bi-file-earmark',
        };
    }
    
    /**
     * Check if file exists on disk.
     */
    public function existsOnDisk(): bool
    {
        if (!$this->storage_path) {
            return false;
        }
        return Storage::disk('public')->exists($this->storage_path);
    }
    
    /**
     * Check if file is downloadable.
     */
    public function isDownloadable(): bool
    {
        $allowedFormats = ['csv', 'arff', 'txt', 'json', 'xml', 'zip', 'tar', 'gz', 'rar'];
        return in_array(strtolower($this->file_format ?? ''), $allowedFormats);
    }
    
    /**
     * Get the full storage path.
     */
    public function getFullPath(): ?string
    {
        return $this->storage_path 
            ? Storage::disk('public')->path($this->storage_path) 
            : null;
    }
    
    /**
     * Increment download count.
     */
    public function incrementDownloadCount(): void
    {
        $this->increment('download_count');
    }
    
    /**
     * Check if this is the primary file for the dataset.
     */
    public function isPrimary(): bool
    {
        return (bool) $this->is_primary;
    }
    
    /**
     * Get MIME type if not set.
     */
    public function getMimeType(): string
    {
        if ($this->mime_type) {
            return $this->mime_type;
        }
        
        return match (strtolower($this->file_format ?? '')) {
            'csv' => 'text/csv',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'zip' => 'application/zip',
            'txt' => 'text/plain',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }
    
    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */
    
    /**
     * Scope to get only primary files.
     */
    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }
    
    /**
     * Scope to get only downloadable files.
     */
    public function scopeDownloadable($query)
    {
        $formats = ['csv', 'arff', 'txt', 'json', 'xml', 'zip', 'tar', 'gz', 'rar'];
        return $query->whereIn('file_format', $formats);
    }
    
    /**
     * Scope to filter by format.
     */
    public function scopeWithFormat($query, string $format)
    {
        return $query->where('file_format', $format);
    }
    
    /**
     * Scope to order by size (largest first).
     */
    public function scopeOrderBySize($query, string $direction = 'desc')
    {
        return $query->orderBy('file_size_bytes', $direction);
    }
    
    /**
     * Scope to order by most downloaded.
     */
    public function scopeOrderByDownloads($query, string $direction = 'desc')
    {
        return $query->orderBy('download_count', $direction);
    }
    
    /*
    |--------------------------------------------------------------------------
    | BOOT METHOD
    |--------------------------------------------------------------------------
    */
    
    /**
     * Model boot method for events.
     */
    protected static function boot()
    {
        parent::boot();
        
        // Auto-delete file from storage when model is deleted
        static::deleting(function ($file) {
            if ($file->storage_path && Storage::disk('public')->exists($file->storage_path)) {
                Storage::disk('public')->delete($file->storage_path);
            }
        });
        
        // Auto-set file_size if file_size_bytes is set but file_size is empty
        static::saving(function ($file) {
            if ($file->file_size_bytes && empty($file->file_size)) {
                $file->file_size = $file->formatBytes($file->file_size_bytes);
            }
        });
    }
}