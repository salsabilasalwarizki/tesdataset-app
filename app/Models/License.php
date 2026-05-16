<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class License extends Model
{
    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'license_id';
    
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
        'license_name',    // e.g., "CC BY 4.0", "MIT", "Apache 2.0"
        'description',     // Full license description
        'license_url',     // Link to license text
    ];
    
    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'license_id' => 'integer',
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
        'license_id',
        'license_name',
        'description',
        'license_url',
        'created_at',
        'updated_at',
    ];
    
    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the datasets that use this license.
     */
    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'license_id', 'license_id');
    }
    
    /*
    |--------------------------------------------------------------------------
    | ACCESSORS & MUTATORS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the license name in slug format.
     */
    protected function slug(): Attribute
    {
        return Attribute::make(
            get: fn() => Str::slug($this->license_name)
        );
    }
    
    /**
     * Get the short license name (first 3 words).
     */
    protected function shortName(): Attribute
    {
        return Attribute::make(
            get: fn() => Str::words($this->license_name, 3, '...')
        );
    }
    
    /**
     * Get the badge class for UI display.
     */
    protected function badgeClass(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->getBadgeClass()
        );
    }
    
    /**
     * Get the license badge HTML for display.
     */
    protected function badge(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->getBadgeHtml()
        );
    }
    
    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get Bootstrap badge class based on license type.
     */
    public function getBadgeClass(): string
    {
        $name = strtolower($this->license_name);
        
        return match (true) {
            str_contains($name, 'cc by') => 'bg-primary',
            str_contains($name, 'cc by-sa') => 'bg-info',
            str_contains($name, 'cc by-nc') => 'bg-warning text-dark',
            str_contains($name, 'cc by-nd') => 'bg-secondary',
            str_contains($name, 'mit') => 'bg-success',
            str_contains($name, 'apache') => 'bg-danger',
            str_contains($name, 'gpl') => 'bg-dark',
            str_contains($name, 'proprietary') => 'bg-light text-dark border',
            default => 'bg-secondary',
        };
    }
    
    /**
     * Get HTML badge for UI display.
     */
    public function getBadgeHtml(): string
    {
        $class = $this->getBadgeClass();
        $name = e($this->license_name);
        $url = $this->license_url;
        
        if ($url) {
            return "<a href=\"{$url}\" target=\"_blank\" class=\"badge {$class}\">{$name}</a>";
        }
        
        return "<span class=\"badge {$class}\">{$name}</span>";
    }
    
    /**
     * Check if license is Creative Commons.
     */
    public function isCreativeCommons(): bool
    {
        return stripos($this->license_name, 'creative commons') !== false 
            || stripos($this->license_name, 'cc ') === 0;
    }
    
    /**
     * Check if license allows commercial use.
     */
    public function allowsCommercialUse(): bool
    {
        $name = strtolower($this->license_name);
        
        // NC = Non-Commercial
        if (str_contains($name, 'nc') || str_contains($name, 'non-commercial')) {
            return false;
        }
        
        // Most open source licenses allow commercial use
        return true;
    }
    
    /**
     * Check if license requires attribution.
     */
    public function requiresAttribution(): bool
    {
        $name = strtolower($this->license_name);
        
        // BY = Attribution required
        if (str_contains($name, 'by') || str_contains($name, 'attribution')) {
            return true;
        }
        
        // Most licenses require attribution
        return !str_contains($name, 'public domain') 
            && !str_contains($name, 'unlicense');
    }
    
    /**
     * Check if license requires share-alike.
     */
    public function requiresShareAlike(): bool
    {
        $name = strtolower($this->license_name);
        return str_contains($name, 'sa') || str_contains($name, 'share-alike');
    }
    
    /**
     * Get the count of datasets using this license.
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
     * Get the license URL for filtering datasets.
     */
    public function getUrl(): string
    {
        return route('datasets.index', ['license' => $this->slug]);
    }
    
    /**
     * Format license for citation style.
     */
    public function formatForCitation(): string
    {
        if ($this->license_url) {
            return "{$this->license_name} ({$this->license_url})";
        }
        return $this->license_name;
    }
    
    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */
    
    /**
     * Scope to search licenses by name.
     */
    public function scopeSearch($query, string $keyword)
    {
        return $query->where('license_name', 'LIKE', "%{$keyword}%")
                    ->orWhere('description', 'LIKE', "%{$keyword}%");
    }
    
    /**
     * Scope to get only Creative Commons licenses.
     */
    public function scopeCreativeCommons($query)
    {
        return $query->where(function($q) {
            $q->where('license_name', 'LIKE', '%Creative Commons%')
              ->orWhere('license_name', 'LIKE', 'CC %');
        });
    }
    
    /**
     * Scope to get only open source licenses.
     */
    public function scopeOpenSource($query)
    {
        return $query->where(function($q) {
            $q->where('license_name', 'LIKE', '%MIT%')
              ->orWhere('license_name', 'LIKE', '%Apache%')
              ->orWhere('license_name', 'LIKE', '%GPL%')
              ->orWhere('license_name', 'LIKE', '%Creative Commons%');
        });
    }
    
    /**
     * Scope to order by name alphabetically.
     */
    public function scopeOrderByName($query, string $direction = 'asc')
    {
        return $query->orderBy('license_name', $direction);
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
     * Find or create license from various input formats.
     */
    public static function findOrCreateFromInput(string $input): self
    {
        $name = trim($input);
        
        // Normalize common license names
        $normalized = self::normalizeLicenseName($name);
        
        return static::firstOrCreate(
            ['license_name' => $normalized],
            ['description' => self::getDefaultDescription($normalized)]
        );
    }
    
    /**
     * Normalize license name for consistent storage.
     */
    public static function normalizeLicenseName(string $name): string
    {
        $name = trim($name);
        
        // Common normalizations
        $normalizations = [
            'creative commons attribution 4.0 international' => 'CC BY 4.0',
            'creative commons attribution-sharealike 4.0 international' => 'CC BY-SA 4.0',
            'creative commons attribution-noncommercial 4.0 international' => 'CC BY-NC 4.0',
            'cc by 4.0 international' => 'CC BY 4.0',
            'mit license' => 'MIT',
            'apache license 2.0' => 'Apache 2.0',
            'gnu general public license v3.0' => 'GPL-3.0',
        ];
        
        $lower = strtolower($name);
        foreach ($normalizations as $from => $to) {
            if (str_contains($lower, strtolower($from))) {
                return $to;
            }
        }
        
        return $name;
    }
    
    /**
     * Get default description for common licenses.
     */
    public static function getDefaultDescription(string $licenseName): ?string
    {
        $descriptions = [
            'CC BY 4.0' => 'Creative Commons Attribution 4.0 International - Allows sharing and adaptation with attribution.',
            'CC BY-SA 4.0' => 'Creative Commons Attribution-ShareAlike 4.0 International - Allows sharing and adaptation with attribution and share-alike.',
            'CC BY-NC 4.0' => 'Creative Commons Attribution-NonCommercial 4.0 International - Allows sharing and adaptation with attribution, non-commercial use only.',
            'MIT' => 'MIT License - Permissive license allowing commercial use, modification, distribution, and private use.',
            'Apache 2.0' => 'Apache License 2.0 - Permissive license allowing commercial use with patent grant.',
            'GPL-3.0' => 'GNU General Public License v3.0 - Copyleft license requiring derivative works to use the same license.',
        ];
        
        return $descriptions[$licenseName] ?? null;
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
        
        // Auto-normalize license_name before saving
        static::saving(function ($license) {
            if ($license->license_name) {
                $license->license_name = self::normalizeLicenseName($license->license_name);
            }
            
            // Auto-set description if empty and license is common
            if (empty($license->description)) {
                $license->description = self::getDefaultDescription($license->license_name);
            }
        });
    }
}