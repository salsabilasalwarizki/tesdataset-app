<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Variable extends Model
{
    protected $primaryKey = 'variable_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'dataset_id',
        'variable_name',
        'role',           // input, output, target, feature, id
        'type',           // categorical, numerical, text, image, etc.
        'description',
        'units',
        'has_missing',
        'order_index',
        'min_value',
        'max_value',
        'unique_count',
    ];

    protected $casts = [
        'variable_id' => 'integer',
        'dataset_id' => 'integer',
        'has_missing' => 'boolean',
        'order_index' => 'integer',
        'min_value' => 'float',
        'max_value' => 'float',
        'unique_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $visible = [
        'variable_id',
        'dataset_id',
        'variable_name',
        'role',
        'type',
        'description',
        'units',
        'has_missing',
        'order_index',
        'min_value',
        'max_value',
        'unique_count',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class, 'dataset_id', 'dataset_id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->variable_name));
    }

    protected function formattedName(): Attribute
    {
        return Attribute::make(get: fn() => Str::headline($this->variable_name));
    }

    protected function typeBadge(): Attribute
    {
        return Attribute::make(get: fn() => $this->getTypeBadge());
    }

    protected function roleBadge(): Attribute
    {
        return Attribute::make(get: fn() => $this->getRoleBadge());
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getTypeBadge(): string
    {
        $type = strtolower($this->type ?? '');
        
        return match ($type) {
            'categorical', 'nominal', 'ordinal' => 'badge bg-info',
            'numerical', 'numeric', 'continuous', 'integer', 'real' => 'badge bg-primary',
            'text', 'string' => 'badge bg-success',
            'image', 'binary' => 'badge bg-warning text-dark',
            'datetime', 'date', 'time' => 'badge bg-secondary',
            default => 'badge bg-light text-dark border',
        };
    }

    public function getRoleBadge(): string
    {
        $role = strtolower($this->role ?? '');
        
        return match ($role) {
            'target', 'output', 'label', 'class' => 'badge bg-danger',
            'feature', 'input', 'predictor' => 'badge bg-primary',
            'id', 'identifier' => 'badge bg-secondary',
            default => 'badge bg-light text-dark border',
        };
    }

    public function isTarget(): bool
    {
        return in_array(strtolower($this->role ?? ''), ['target', 'output', 'label', 'class']);
    }

    public function isFeature(): bool
    {
        return in_array(strtolower($this->role ?? ''), ['feature', 'input', 'predictor']);
    }

    public function isCategorical(): bool
    {
        return in_array(strtolower($this->type ?? ''), ['categorical', 'nominal', 'ordinal']);
    }

    public function isNumerical(): bool
    {
        return in_array(strtolower($this->type ?? ''), ['numerical', 'numeric', 'continuous', 'integer', 'real']);
    }

    public function hasMissingValues(): bool
    {
        return (bool) $this->has_missing;
    }

    public function getRange(): ?string
    {
        if ($this->min_value !== null && $this->max_value !== null) {
            return "{$this->min_value} - {$this->max_value}";
        }
        return null;
    }

    public function getFormattedDescription(): ?string
    {
        return $this->description ? Str::limit($this->description, 200) : null;
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeForDataset($query, int $datasetId)
    {
        return $query->where('dataset_id', $datasetId)->orderBy('order_index');
    }

    public function scopeTargets($query)
    {
        return $query->where(function($q) {
            $q->where('role', 'target')
              ->orWhere('role', 'output')
              ->orWhere('role', 'label')
              ->orWhere('role', 'class');
        });
    }

    public function scopeFeatures($query)
    {
        return $query->where(function($q) {
            $q->where('role', 'feature')
              ->orWhere('role', 'input')
              ->orWhere('role', 'predictor');
        });
    }

    public function scopeCategorical($query)
    {
        return $query->whereIn('type', ['categorical', 'nominal', 'ordinal']);
    }

    public function scopeNumerical($query)
    {
        return $query->whereIn('type', ['numerical', 'numeric', 'continuous', 'integer', 'real']);
    }

    public function scopeWithMissingValues($query)
    {
        return $query->where('has_missing', true);
    }

    public function scopeSearch($query, string $keyword)
    {
        return $query->where('variable_name', 'LIKE', "%{$keyword}%")
                    ->orWhere('description', 'LIKE', "%{$keyword}%");
    }

    /*
    |--------------------------------------------------------------------------
    | STATIC HELPERS
    |--------------------------------------------------------------------------
    */

    public static function createFromCsvRow(array $row, int $datasetId, int $orderIndex = 0): self
    {
        return static::create([
            'dataset_id' => $datasetId,
            'variable_name' => trim($row['name'] ?? $row['variable_name'] ?? ''),
            'role' => trim($row['role'] ?? ''),
            'type' => trim($row['type'] ?? ''),
            'description' => trim($row['description'] ?? ''),
            'units' => trim($row['units'] ?? ''),
            'has_missing' => filter_var($row['has_missing'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'order_index' => $orderIndex,
            'min_value' => is_numeric($row['min'] ?? null) ? (float) $row['min'] : null,
            'max_value' => is_numeric($row['max'] ?? null) ? (float) $row['max'] : null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | BOOT
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($variable) {
            if ($variable->variable_name) {
                $variable->variable_name = Str::lower(trim($variable->variable_name));
            }
        });
    }
}