<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, BelongsToMany};
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Dataset extends Model
{
    protected $primaryKey = 'dataset_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'name', 'description', 'donated_date', 'last_updated',
        'characteristics', 'feature_type', 'num_instances', 'num_features',
        'has_missing_values', 'additional_info', 'attribute_info',
        'view_count', 'download_count', 'citation_count',
        'task_id', 'subject_area_id', 'license_id', 'doi_id',
        'status', 'is_public', 'approved_at', 'approved_by',
        'rejected_at', 'rejected_by', 'admin_notes',
    ];

    protected $casts = [
        'donated_date' => 'date',
        'last_updated' => 'date',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'has_missing_values' => 'boolean',
        'is_public' => 'boolean',
        'additional_info' => 'array',
        'attribute_info' => 'array',
        'view_count' => 'integer',
        'download_count' => 'integer',
        'citation_count' => 'integer',
        'num_instances' => 'integer',
        'num_features' => 'integer',
    ];

    protected $hidden = ['approved_by', 'rejected_by', 'admin_notes'];

    protected $visible = [
        'dataset_id', 'name', 'description', 'donated_date', 'last_updated',
        'characteristics', 'feature_type', 'num_instances', 'num_features',
        'has_missing_values', 'view_count', 'download_count', 'citation_count',
        'task', 'subjectArea', 'license', 'doi', 'creators', 'keywords',
        'papers', 'files', 'variables', 'status', 'is_public',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id', 'task_id');
    }

    public function subjectArea(): BelongsTo
    {
        return $this->belongsTo(SubjectArea::class, 'subject_area_id', 'area_id');
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class, 'license_id', 'license_id');
    }

    public function doi(): BelongsTo
    {
        return $this->belongsTo(Doi::class, 'doi_id', 'doi_id');
    }

    public function variables(): HasMany
    {
        return $this->hasMany(Variable::class, 'dataset_id', 'dataset_id')
                    ->orderBy('order_index');
    }

    public function files(): HasMany
    {
        return $this->hasMany(File::class, 'dataset_id', 'dataset_id');
    }

    public function creators(): BelongsToMany
    {
        return $this->belongsToMany(
            Creator::class, 
            'dataset_creator', 
            'dataset_id', 
            'creator_id'
        )
        ->withPivot('contribution_role')
        ->withTimestamps();
    }

    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(
            Keyword::class,
            'dataset_keyword',
            'dataset_id',
            'keyword_id'
        )->withTimestamps();
    }

    public function papers(): BelongsToMany
    {
        return $this->belongsToMany(
            Paper::class,
            'dataset_paper',
            'dataset_id',
            'paper_id'
        )->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function citation(): Attribute
    {
        return Attribute::make(get: fn() => $this->generateCitation());
    }

    private function generateCitation(): string
    {
        $creators = $this->creators->pluck('name')->join(', ');
        $year = $this->donated_date?->year ?? date('Y');
        $doiString = $this->doi?->doi_string;
        $doiLink = $doiString ? " https://doi.org/{$doiString}" : '';
        return "{$creators} ({$year}). {$this->name} [Dataset]. UCI Machine Learning Repository.{$doiLink}";
    }

    protected function donatedDateFormatted(): Attribute
    {
        return Attribute::make(get: fn() => $this->donated_date?->format('n/j/Y') ?? 'N/A');
    }

    protected function statusBadgeClass(): Attribute
    {
        return Attribute::make(
            get: fn() => match($this->status ?? 'pending') {
                'approved' => 'success',
                'rejected' => 'danger',
                default => 'warning',
            }
        );
    }

    protected function shortDescription(): Attribute
    {
        return Attribute::make(get: fn() => Str::limit($this->description, 200));
    }

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->name));
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopePublished($query)
    {
        return $query->where('status', 'approved')->where('is_public', true);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeSearch($query, ?string $keyword)
    {
        if (!$keyword) return $query;
        return $query->where(function($q) use ($keyword) {
            $q->where('name', 'LIKE', "%{$keyword}%")
              ->orWhere('description', 'LIKE', "%{$keyword}%")
              ->orWhereHas('keywords', function($kq) use ($keyword) {
                  $kq->where('keyword_name', 'LIKE', "%{$keyword}%");
              });
        });
    }

    public function scopeWithTask($query, $taskId)
    {
        return $taskId ? $query->where('task_id', $taskId) : $query;
    }

    public function scopeWithSubjectArea($query, $areaId)
    {
        return $areaId ? $query->where('subject_area_id', $areaId) : $query;
    }

    public function scopeWithDataType($query, ?string $dataType)
    {
        if (!$dataType) return $query;
        return $query->where('characteristics', 'LIKE', "%{$dataType}%");
    }

    public function scopeWithKeywords($query, ?array $keywordIds)
    {
        if (empty($keywordIds)) return $query;
        return $query->whereHas('keywords', function($q) use ($keywordIds) {
            $q->whereIn('keyword_id', $keywordIds);
        });
    }

    public function scopeWithInstancesRange($query, ?int $min, ?int $max)
    {
        if ($min !== null) $query->where('num_instances', '>=', $min);
        if ($max !== null) $query->where('num_instances', '<=', $max);
        return $query;
    }

    public function scopeWithFeaturesRange($query, ?int $min, ?int $max)
    {
        if ($min !== null) $query->where('num_features', '>=', $min);
        if ($max !== null) $query->where('num_features', '<=', $max);
        return $query;
    }

    public function scopeOrderByPopular($query, string $direction = 'desc')
    {
        return $query->orderBy('view_count', $direction);
    }

    public function scopeOrderByDownloads($query, string $direction = 'desc')
    {
        return $query->orderBy('download_count', $direction);
    }

    public function scopeOrderByCitations($query, string $direction = 'desc')
    {
        return $query->orderBy('citation_count', $direction);
    }

    public function scopeOrderByRecent($query, string $direction = 'desc')
    {
        return $query->orderBy('donated_date', $direction);
    }

    public function scopeOrderByName($query, string $direction = 'asc')
    {
        return $query->orderBy('name', $direction);
    }

    /*
    |--------------------------------------------------------------------------
    | CSV MAPPING HELPERS (Untuk Import Scraped Data)
    |--------------------------------------------------------------------------
    */

    /**
     * Get value from CSV row with multiple possible column names (case-insensitive)
     */
    public static function getCsvValue(array $row, array $possibleKeys, $default = null)
    {
        foreach ($possibleKeys as $key) {
            $normalizedKey = strtolower(trim($key));
            foreach ($row as $csvKey => $value) {
                if (strtolower(trim($csvKey)) === $normalizedKey && !empty($value) && $value !== 'null') {
                    return trim($value);
                }
            }
        }
        return $default;
    }

    /**
     * Parse numeric values like "4.9K", "4226 views", "1.2M instances"
     */
    public static function parseCsvNumber($value): ?int
    {
        if (empty($value) || $value === '-' || $value === 'null') return null;
        
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^0-9.KMB]/', '', $value);
        
        if (preg_match('/^([\d.]+)\s*([KMB])?$/', $value, $matches)) {
            $num = (float) $matches[1];
            return match($matches[2] ?? null) {
                'K' => (int) ($num * 1000),
                'M' => (int) ($num * 1000000),
                'B' => (int) ($num * 1000000000),
                default => (int) $num,
            };
        }
        
        return filter_var($value, FILTER_SANITIZE_NUMBER_INT) ?: null;
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getIconClass(): string
    {
        $name = strtolower($this->name);
        $characteristics = strtolower($this->characteristics ?? '');
        $subjectArea = strtolower($this->subjectArea->area_name ?? '');
        
        if (Str::contains($name, 'iris')) return 'bi-flower1';
        elseif (Str::contains($name, ['heart', 'cardio', 'cardiac'])) return 'bi-heart-pulse';
        elseif (Str::contains($name, ['sound', 'audio', 'speech'])) return 'bi-volume-up';
        elseif (Str::contains($name, ['image', 'vision', 'photo', 'picture'])) return 'bi-image';
        elseif (Str::contains($name, ['text', 'nlp', 'language', 'corpus'])) return 'bi-chat-square-text';
        elseif (Str::contains($name, ['time', 'series', 'temporal', 'sequence'])) return 'bi-graph-up';
        
        if (Str::contains($characteristics, 'image')) return 'bi-image';
        elseif (Str::contains($characteristics, 'text')) return 'bi-chat-square-text';
        elseif (Str::contains($characteristics, ['time-series', 'sequential', 'temporal'])) return 'bi-graph-up';
        elseif (Str::contains($characteristics, ['multivariate', 'tabular', 'relational'])) return 'bi-table';
        
        if (Str::contains($subjectArea, ['health', 'medicine', 'bio'])) return 'bi-heart-pulse';
        elseif (Str::contains($subjectArea, ['computer', 'ai', 'ml'])) return 'bi-cpu';
        elseif (Str::contains($subjectArea, ['social', 'behavior'])) return 'bi-people';
        
        if ($this->num_instances && $this->num_instances > 100000) return 'bi-database-fill';
        
        return 'bi-database';
    }

    public function hasDownloadableFiles(): bool
    {
        return $this->files->contains(function($file) {
            return in_array(strtolower($file->file_format), ['csv', 'arff', 'txt', 'json', 'zip']);
        });
    }

    public function getPrimaryFile()
    {
        return $this->files->firstWhere('is_primary', true) ?? $this->files->first();
    }

    public function getPrimaryFileSize(): string
    {
        $file = $this->getPrimaryFile();
        return $file ? $file->file_size : 'N/A';
    }

    public function isPublished(): bool
    {
        return $this->status === 'approved' && $this->is_public;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function getDescriptiveInfo(string $key, $default = null)
    {
        $additional = $this->additional_info ?? [];
        $descriptive = $additional['descriptive'] ?? [];
        return $descriptive[$key] ?? $default;
    }

    public function getKeywordsCount(): int { return $this->keywords->count(); }
    public function getCreatorsCount(): int { return $this->creators->count(); }
    public function getFilesCount(): int { return $this->files->count(); }
    public function getVariablesCount(): int { return $this->variables->count(); }

    public function getDownloadUrl(): ?string
    {
        $file = $this->getPrimaryFile();
        if (!$file) return null;
        return route('datasets.download', [$this, $file]);
    }

    public function incrementViewCount(): void { $this->increment('view_count'); }
    public function incrementDownloadCount(): void { $this->increment('download_count'); }
    public function incrementCitationCount(): void { $this->increment('citation_count'); }

    public function approvedByUser()
    {
        return $this->approved_by ? \App\Models\User::find($this->approved_by) : null;
    }

    public function rejectedByUser()
    {
        return $this->rejected_by ? \App\Models\User::find($this->rejected_by) : null;
    }

    public function isCreator(\App\Models\User $user): bool
    {
        return $this->creators->contains(function($creator) use ($user) {
            return $creator->email === $user->email || $creator->name === $user->name;
        });
    }

    public function getUrl(): string { return route('datasets.show', $this); }
    public function getEditUrl(): ?string { return null; }

    protected static function boot()
    {
        parent::boot();
        static::updating(function($dataset) {
            $dataset->last_updated = now();
        });
    }
}