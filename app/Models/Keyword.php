<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Keyword extends Model
{
    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'keyword_id';
    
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
     * ⚠️ HAPUS 'description' karena tidak ada di tabel keywords
     */
    protected $fillable = [
        'keyword_name',  // ✅ Hanya ini yang ada di tabel
        // 'description' => ❌ HAPUS jika tabel tidak punya kolom ini
    ];
    
    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'keyword_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        // Tambahkan jika ada field sensitif di masa depan
    ];
    
    /**
     * The attributes that should be visible in arrays/JSON.
     */
    protected $visible = [
        'keyword_id',
        'keyword_name',
        'created_at',
        'updated_at',
    ];
    
    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the datasets that have this keyword.
     */
    public function datasets(): BelongsToMany
    {
        return $this->belongsToMany(
            Dataset::class,
            'dataset_keyword',
            'keyword_id',   // FK di pivot untuk Keyword (model ini)
            'dataset_id'    // FK di pivot untuk Dataset (model terkait)
        )->withTimestamps();
    }
    
    /*
    |--------------------------------------------------------------------------
    | ACCESSORS & MUTATORS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the keyword name in slug format.
     */
    protected function slug(): Attribute
    {
        return Attribute::make(
            get: fn() => Str::slug($this->keyword_name)
        );
    }
    
    /**
     * Get the keyword name with count of associated datasets.
     */
    protected function nameWithCount(): Attribute
    {
        return Attribute::make(
            get: fn() => "{$this->keyword_name} ({$this->getDatasetCount()})"
        );
    }
    
    /**
     * Get the formatted keyword for display (capitalize first letter).
     */
    protected function formatted(): Attribute
    {
        return Attribute::make(
            get: fn() => Str::headline($this->keyword_name)
        );
    }
    
    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the count of datasets using this keyword.
     */
    public function getDatasetCount(): int
    {
        // Gunakan cached count jika relationship sudah di-load
        if ($this->relationLoaded('datasets')) {
            return $this->datasets->count();
        }
        return $this->datasets()->count();
    }
    
    /**
     * Check if keyword is commonly used (threshold: 10+ datasets).
     */
    public function isPopular(int $threshold = 10): bool
    {
        return $this->getDatasetCount() >= $threshold;
    }
    
    /**
     * Get the keyword URL for filtering.
     */
    public function getUrl(): string
    {
        return route('datasets.index', ['keyword' => $this->slug]);
    }
    
    /**
     * Convert keyword to hashtag format.
     */
    public function toHashtag(): string
    {
        return '#' . Str::slug($this->keyword_name, '');
    }
    
    /**
     * Check if keyword matches search query (case-insensitive).
     */
    public function matches(string $query): bool
    {
        return Str::contains(strtolower($this->keyword_name), strtolower($query));
    }
    
    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */
    
    /**
     * Scope to search keywords by name.
     */
    public function scopeSearch($query, string $keyword)
    {
        return $query->where('keyword_name', 'LIKE', "%{$keyword}%");
    }
    
    /**
     * Scope to get keywords with minimum dataset count.
     */
    public function scopeWithMinDatasets($query, int $min)
    {
        return $query->has('datasets', '>=', $min);
    }
    
    /**
     * Scope to get popular keywords (default: 10+ datasets).
     */
    public function scopePopular($query, int $threshold = 10)
    {
        return $query->has('datasets', '>=', $threshold);
    }
    
    /**
     * Scope to order by name alphabetically.
     */
    public function scopeOrderByName($query, string $direction = 'asc')
    {
        return $query->orderBy('keyword_name', $direction);
    }
    
    /**
     * Scope to order by most used (dataset count).
     */
    public function scopeOrderByUsage($query, string $direction = 'desc')
    {
        return $query->withCount('datasets')
                    ->orderBy('datasets_count', $direction);
    }
    
    /*
    |--------------------------------------------------------------------------
    | STATIC HELPERS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Find or create keyword from various input formats.
     */
    public static function findOrCreateFromInput(string $input): self
    {
        $name = Str::lower(trim($input));
        
        return static::firstOrCreate(
            ['keyword_name' => $name],
            [] // Array kedua kosong karena tidak ada kolom lain
        );
    }
    
    /**
     * Create multiple keywords from comma-separated string.
     */
    public static function createManyFromString(string $keywordsString): array
    {
        $keywords = array_filter(array_map('trim', explode(',', $keywordsString)));
        
        return array_map(fn($kw) => static::findOrCreateFromInput($kw), $keywords);
    }
    
    /**
     * Get keyword names as array for a given dataset.
     */
    public static function namesForDataset(int $datasetId): array
    {
        return static::whereHas('datasets', fn($q) => $q->where('dataset_id', $datasetId))
                    ->pluck('keyword_name')
                    ->toArray();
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
        
        // Auto-lowercase keyword_name before saving
        static::saving(function ($keyword) {
            if ($keyword->keyword_name) {
                $keyword->keyword_name = Str::lower(trim($keyword->keyword_name));
            }
        });
        
        // Optional: Delete pivot records when keyword is deleted
        static::deleting(function ($keyword) {
            // Pivot records akan terhapus otomatis karena FOREIGN KEY CASCADE
            // Tapi bisa tambahkan logic custom jika perlu
        });
    }
}