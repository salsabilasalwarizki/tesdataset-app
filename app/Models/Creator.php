<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Creator extends Model
{
    protected $primaryKey = 'creator_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = ['name', 'email', 'affiliation', 'orcid'];

    protected $casts = [
        'creator_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $visible = ['creator_id', 'name', 'email', 'affiliation', 'orcid'];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function datasets(): BelongsToMany
    {
        return $this->belongsToMany(
            Dataset::class,
            'dataset_creator',
            'creator_id',
            'dataset_id'
        )->withPivot('contribution_role')->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->name));
    }

    protected function initials(): Attribute
    {
        return Attribute::make(
            get: fn() => Str::upper(implode('', array_map(fn($n) => $n[0] ?? '', explode(' ', $this->name))))
        );
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn() => "https://ui-avatars.com/api/?name=" . urlencode($this->name) . "&background=random"
        );
    }

    protected function orcidUrl(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->orcid 
                ? "https://orcid.org/{$this->orcid}" 
                : null
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getDatasetCount(): int
    {
        return $this->relationLoaded('datasets') 
            ? $this->datasets->count() 
            : $this->datasets()->count();
    }

    public function hasOrcid(): bool
    {
        return !empty($this->orcid);
    }

    public function getDisplayName(): string
    {
        return $this->name ?: $this->email ?: 'Unknown Creator';
    }

    public function getUrl(): string
    {
        return route('creators.show', $this);
    }

    public function formatForCitation(): string
    {
        $parts = explode(' ', trim($this->name));
        if (count($parts) >= 2) {
            $lastName = array_pop($parts);
            $initials = implode('. ', array_map(fn($n) => strtoupper($n[0]), $parts)) . '.';
            return "{$lastName}, {$initials}";
        }
        return $this->name;
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeSearch($query, string $keyword)
    {
        return $query->where(function($q) use ($keyword) {
            $q->where('name', 'LIKE', "%{$keyword}%")
              ->orWhere('email', 'LIKE', "%{$keyword}%")
              ->orWhere('affiliation', 'LIKE', "%{$keyword}%");
        });
    }

    public function scopeWithOrcid($query)
    {
        return $query->whereNotNull('orcid')->where('orcid', '!=', '');
    }

    public function scopeWithMinDatasets($query, int $min)
    {
        return $query->has('datasets', '>=', $min);
    }

    public function scopeOrderByName($query, string $direction = 'asc')
    {
        return $query->orderBy('name', $direction);
    }

    public function scopeOrderByUsage($query, string $direction = 'desc')
    {
        return $query->withCount('datasets')->orderBy('datasets_count', $direction);
    }

    /*
    |--------------------------------------------------------------------------
    | STATIC HELPERS
    |--------------------------------------------------------------------------
    */

    public static function findOrCreateFromInput(string $input): self
    {
        $name = trim($input);
        
        return static::firstOrCreate(
            ['name' => $name],
            ['email' => null, 'affiliation' => null, 'orcid' => null]
        );
    }

    public static function parseName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName));
        
        return [
            'first_name' => $parts[0] ?? '',
            'last_name' => implode(' ', array_slice($parts, -1)),
            'middle_names' => implode(' ', array_slice($parts, 1, -1)),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | BOOT
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($creator) {
            if ($creator->name) {
                $creator->name = Str::title(trim($creator->name));
            }
            if ($creator->orcid && !preg_match('/^\d{4}-\d{4}-\d{4}-\d{4}$/', $creator->orcid)) {
                $creator->orcid = null;
            }
        });
    }
}