<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Paper extends Model
{
    protected $primaryKey = 'paper_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'title',
        'authors',
        'publication_year',
        'venue',
        'paper_doi',
        'paper_url',
        'abstract',
        'citation_count',
    ];

    protected $casts = [
        'paper_id' => 'integer',
        'publication_year' => 'integer',
        'citation_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $hidden = [];

    protected $visible = [
        'paper_id',
        'title',
        'authors',
        'publication_year',
        'venue',
        'paper_doi',
        'paper_url',
        'abstract',
        'citation_count',
        'created_at',
        'updated_at',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function datasets(): BelongsToMany
    {
        return $this->belongsToMany(
            Dataset::class,
            'dataset_paper',
            'paper_id',
            'dataset_id'
        )->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function slug(): Attribute
    {
        return Attribute::make(get: fn() => Str::slug($this->title));
    }

    protected function shortTitle(): Attribute
    {
        return Attribute::make(get: fn() => Str::words($this->title, 10, '...'));
    }

    protected function formattedAuthors(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->authors 
                ? Str::limit($this->authors, 100) 
                : 'Unknown Author'
        );
    }

    protected function doiUrl(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->paper_doi 
                ? "https://doi.org/{$this->paper_doi}" 
                : $this->paper_url
        );
    }

    protected function badge(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->paper_url 
                ? "<a href=\"{$this->paper_url}\" target=\"_blank\" class=\"badge bg-primary\">Paper</a>"
                : "<span class=\"badge bg-secondary\">Paper</span>"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getCitationFormat(): string
    {
        $authors = $this->authors ?? 'Unknown';
        $year = $this->publication_year ?? 'n.d.';
        $title = $this->title ?? 'Untitled';
        $venue = $this->venue ?? '';
        
        $citation = "{$authors} ({$year}). {$title}.";
        if ($venue) $citation .= " {$venue}.";
        if ($this->doiUrl) $citation .= " {$this->doiUrl}";
        
        return $citation;
    }

    public function getDatasetCount(): int
    {
        return $this->relationLoaded('datasets') 
            ? $this->datasets->count() 
            : $this->datasets()->count();
    }

    public function hasDoi(): bool
    {
        return !empty($this->paper_doi) && Str::startsWith($this->paper_doi, '10.');
    }

    public function getUrl(): string
    {
        return route('papers.show', $this);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeSearch($query, string $keyword)
    {
        return $query->where(function($q) use ($keyword) {
            $q->where('title', 'LIKE', "%{$keyword}%")
              ->orWhere('authors', 'LIKE', "%{$keyword}%")
              ->orWhere('venue', 'LIKE', "%{$keyword}%");
        });
    }

    public function scopeWithDataset($query, int $datasetId)
    {
        return $query->whereHas('datasets', fn($q) => $q->where('dataset_id', $datasetId));
    }

    public function scopeOrderByYear($query, string $direction = 'desc')
    {
        return $query->orderBy('publication_year', $direction);
    }

    public function scopeOrderByCitations($query, string $direction = 'desc')
    {
        return $query->orderBy('citation_count', $direction);
    }

    public function scopeRecent($query, int $years = 5)
    {
        return $query->where('publication_year', '>=', date('Y') - $years);
    }

    /*
    |--------------------------------------------------------------------------
    | STATIC HELPERS
    |--------------------------------------------------------------------------
    */

    public static function findOrCreateFromInput(array $data): self
    {
        $title = trim($data['title'] ?? '');
        $doi = trim($data['paper_doi'] ?? $data['doi'] ?? '');
        
        // Try to find by DOI first (most reliable)
        if ($doi) {
            return static::firstOrCreate(
                ['paper_doi' => $doi],
                [
                    'title' => $title,
                    'authors' => $data['authors'] ?? null,
                    'publication_year' => $data['publication_year'] ?? null,
                    'venue' => $data['venue'] ?? null,
                    'paper_url' => $data['paper_url'] ?? null,
                ]
            );
        }
        
        // Fallback to title + year
        return static::firstOrCreate(
            [
                'title' => $title,
                'publication_year' => $data['publication_year'] ?? null,
            ],
            [
                'authors' => $data['authors'] ?? null,
                'venue' => $data['venue'] ?? null,
                'paper_doi' => $doi ?: null,
                'paper_url' => $data['paper_url'] ?? null,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BOOT
    |--------------------------------------------------------------------------
    */

    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($paper) {
            if ($paper->paper_doi && !Str::startsWith($paper->paper_doi, '10.')) {
                $paper->paper_doi = null;
            }
        });
    }
}