<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Doi extends Model
{
    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'doi_id';
    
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
        'doi_string',      // e.g., "10.24432/C5603W"
        'resolution_url',  // e.g., "https://doi.org/10.24432/C5603W"
    ];
    
    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'doi_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        // Tambahkan jika ada field sensitif
    ];
    
    /**
     * The attributes that should be visible in arrays/JSON.
     */
    protected $visible = [
        'doi_id',
        'doi_string',
        'resolution_url',
        'created_at',
        'updated_at',
    ];
    
    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the datasets that have this DOI.
     */
    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'doi_id', 'doi_id');
    }
    
    /*
    |--------------------------------------------------------------------------
    | ACCESSORS & MUTATORS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Get the full DOI URL with https://doi.org/ prefix if not already present.
     */
    protected function fullUrl(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->resolution_url 
                ?? ($this->doi_string ? "https://doi.org/{$this->doi_string}" : null)
        );
    }
    
    /**
     * Get the DOI badge/link for display.
     */
    protected function badge(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->doi_string 
                ? "<a href=\"https://doi.org/{$this->doi_string}\" target=\"_blank\" class=\"badge bg-primary\">DOI: {$this->doi_string}</a>"
                : null
        );
    }
    
    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */
    
    /**
     * Check if this DOI is valid (starts with 10.).
     */
    public function isValid(): bool
    {
        return !empty($this->doi_string) && str_starts_with($this->doi_string, '10.');
    }
    
    /**
     * Get the count of datasets using this DOI.
     */
    public function getDatasetCount(): int
    {
        return $this->datasets()->count();
    }
    
    /**
     * Format DOI for citation style.
     */
    public function formatForCitation(): string
    {
        return $this->doi_string ? "https://doi.org/{$this->doi_string}" : '';
    }
}