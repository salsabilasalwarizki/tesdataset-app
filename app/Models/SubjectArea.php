<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class SubjectArea extends Model
{
    protected $primaryKey = 'area_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = ['area_name', 'description'];

    protected $casts = [
        'area_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $visible = ['area_id', 'area_name', 'description', 'created_at', 'updated_at'];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'subject_area_id', 'area_id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->area_name));
    }

    protected function shortName(): Attribute
    {
        return Attribute::make(get: fn() => Str::words($this->area_name, 3, '...'));
    }

    protected function badgeClass(): Attribute
    {
        return Attribute::make(get: fn() => $this->getBadgeClass());
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getBadgeClass(): string
    {
        $name = strtolower($this->area_name);
        
        // Computer Science
        if (str_contains($name, 'computer') || str_contains($name, 'ai') || 
            str_contains($name, 'ml') || str_contains($name, 'data') ||
            str_contains($name, 'machine learning') || str_contains($name, 'artificial intelligence')) {
            return 'bg-primary';
        }
        
        // Health and Medicine
        if (str_contains($name, 'health') || str_contains($name, 'medicine') || 
            str_contains($name, 'bio') || str_contains($name, 'clinical') ||
            str_contains($name, 'medical')) {
            return 'bg-success';
        }
        
        // Social Science
        if (str_contains($name, 'social') || str_contains($name, 'behavior') || 
            str_contains($name, 'psychology')) {
            return 'bg-info';
        }
        
        // Business
        if (str_contains($name, 'business') || str_contains($name, 'finance') || 
            str_contains($name, 'economics')) {
            return 'bg-warning text-dark';
        }
        
        // Physics and Chemistry
        if (str_contains($name, 'physics') || str_contains($name, 'chemistry') || 
            str_contains($name, 'engineering')) {
            return 'bg-danger';
        }
        
        // Climate and Environment
        if (str_contains($name, 'climate') || str_contains($name, 'environment') || 
            str_contains($name, 'earth')) {
            return 'bg-teal';
        }
        
        return 'bg-secondary';
    }

    public function getDatasetCount(): int
    {
        return $this->relationLoaded('datasets') 
            ? $this->datasets->count() 
            : $this->datasets()->count();
    }

    public function getUrl(): string
    {
        return route('datasets.index', ['subject_area' => $this->slug]);
    }

    public function isPopular(int $threshold = 10): bool
    {
        return $this->getDatasetCount() >= $threshold;
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeSearch($query, string $keyword)
    {
        return $query->where('area_name', 'LIKE', "%{$keyword}%")
                    ->orWhere('description', 'LIKE', "%{$keyword}%");
    }

    public function scopeWithMinDatasets($query, int $min)
    {
        return $query->has('datasets', '>=', $min);
    }

    public function scopePopular($query, int $threshold = 10)
    {
        return $query->has('datasets', '>=', $threshold);
    }

    public function scopeOrderByName($query, string $direction = 'asc')
    {
        return $query->orderBy('area_name', $direction);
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
        $normalized = self::normalizeAreaName($name);
        
        return static::firstOrCreate(
            ['area_name' => $normalized],
            ['description' => self::getDefaultDescription($normalized)]
        );
    }

    public static function normalizeAreaName(string $name): string
    {
        $normalizations = [
            'computer science' => 'Computer Science',
            'cs' => 'Computer Science',
            'machine learning' => 'Computer Science',
            'artificial intelligence' => 'Computer Science',
            'data science' => 'Computer Science',
            'health sciences' => 'Health and Medicine',
            'medical' => 'Health and Medicine',
            'social sciences' => 'Social Science',
            'behavioral' => 'Social Science',
            'business' => 'Business',
            'economics' => 'Business',
            'finance' => 'Business',
            'physics' => 'Physics and Chemistry',
            'chemistry' => 'Physics and Chemistry',
            'engineering' => 'Engineering',
            'climate' => 'Climate and Environment',
            'environmental' => 'Climate and Environment',
        ];
        
        $lower = strtolower($name);
        foreach ($normalizations as $from => $to) {
            if (str_contains($lower, $from)) {
                return $to;
            }
        }
        
        return Str::title($name);
    }

    public static function getDefaultDescription(string $areaName): ?string
    {
        $descriptions = [
            'Computer Science' => 'Datasets related to computer science, AI, machine learning, and data analysis.',
            'Health and Medicine' => 'Datasets related to healthcare, medical research, and clinical studies.',
            'Social Science' => 'Datasets related to sociology, psychology, and behavioral research.',
            'Business' => 'Datasets related to business, economics, and finance.',
            'Physics and Chemistry' => 'Datasets related to physical sciences and chemical research.',
            'Engineering' => 'Datasets related to engineering disciplines and applications.',
            'Climate and Environment' => 'Datasets related to climate science and environmental studies.',
        ];
        
        return $descriptions[$areaName] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | BOOT
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($area) {
            if ($area->area_name) {
                $area->area_name = self::normalizeAreaName($area->area_name);
            }
            if (empty($area->description)) {
                $area->description = self::getDefaultDescription($area->area_name);
            }
        });
    }
}