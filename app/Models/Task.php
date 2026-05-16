<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Task extends Model
{
    protected $primaryKey = 'task_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = ['task_name', 'description'];

    protected $casts = [
        'task_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $visible = ['task_id', 'task_name', 'description', 'created_at', 'updated_at'];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'task_id', 'task_id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->task_name));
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
        $name = strtolower($this->task_name);
        
        return match (true) {
            str_contains($name, 'classification') => 'bg-primary',
            str_contains($name, 'regression') => 'bg-success',
            str_contains($name, 'clustering') => 'bg-info',
            str_contains($name, 'causal') => 'bg-warning text-dark',
            str_contains($name, 'recommender') => 'bg-danger',
            str_contains($name, 'other') || empty($name) => 'bg-secondary',
            default => 'bg-secondary',
        };
    }

    public function getDatasetCount(): int
    {
        return $this->relationLoaded('datasets') 
            ? $this->datasets->count() 
            : $this->datasets()->count();
    }

    public function getUrl(): string
    {
        return route('datasets.index', ['task' => $this->slug]);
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
        return $query->where('task_name', 'LIKE', "%{$keyword}%")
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
        return $query->orderBy('task_name', $direction);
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
        if (empty($name) || $name === '-' || $name === 'null') {
            $name = 'Other';
        }
        $normalized = self::normalizeTaskName($name);
        
        return static::firstOrCreate(
            ['task_name' => $normalized],
            ['description' => self::getDefaultDescription($normalized)]
        );
    }

    public static function normalizeTaskName(string $name): string
    {
        $normalizations = [
            'classification' => 'Classification',
            'regression' => 'Regression',
            'clustering' => 'Clustering',
            'causal discovery' => 'Causal Discovery',
            'causal-discovery' => 'Causal Discovery',
            'recommender systems' => 'Recommender Systems',
            'recommender' => 'Recommender Systems',
            'other' => 'Other',
            '-' => 'Other',
            'null' => 'Other',
        ];
        
        $lower = strtolower($name);
        foreach ($normalizations as $from => $to) {
            if ($lower === $from || str_contains($lower, $from)) {
                return $to;
            }
        }
        
        return Str::title($name);
    }

    public static function getDefaultDescription(string $taskName): ?string
    {
        $descriptions = [
            'Classification' => 'Predicting categorical labels or classes.',
            'Regression' => 'Predicting continuous numerical values.',
            'Clustering' => 'Grouping similar data points without predefined labels.',
            'Causal Discovery' => 'Identifying causal relationships between variables.',
            'Recommender Systems' => 'Suggesting items or content based on user preferences.',
            'Other' => 'Tasks that do not fit into standard categories.',
        ];
        
        return $descriptions[$taskName] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | BOOT
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($task) {
            if ($task->task_name) {
                $task->task_name = self::normalizeTaskName($task->task_name);
            }
            if (empty($task->description)) {
                $task->description = self::getDefaultDescription($task->task_name);
            }
        });
    }
}