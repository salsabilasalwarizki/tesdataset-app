<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'institution',
        'institution_address',
        'bio',
        'avatar_url',
        'role',
        'is_active',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
    ];

    protected $appends = ['avatar_initials'];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'approved_by', 'id')
                    ->orWhere('rejected_by', $this->id);
    }

    public function uploadedDatasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'created_by', 'id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    protected function avatarInitials(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn() => Str::upper(implode('', array_map(fn($n) => $n[0] ?? '', explode(' ', $this->name))))
        );
    }

    protected function avatarUrl(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn() => $this->attributes['avatar_url'] 
                ?? "https://ui-avatars.com/api/?name=" . urlencode($this->name) . "&background=random"
        );
    }

    protected function isAdmin(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn() => $this->role === 'admin'
        );
    }

    protected function isModerator(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn() => $this->role === 'moderator'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    public function getDisplayName(): string
    {
        return $this->name ?: $this->email;
    }

    public function getShortBio(): ?string
    {
        return $this->bio ? Str::limit($this->bio, 150) : null;
    }

    public function canManageDatasets(): bool
    {
        return in_array($this->role, ['admin', 'moderator', 'curator']);
    }

    public function canApproveDatasets(): bool
    {
        return in_array($this->role, ['admin', 'moderator']);
    }

    public function getRoleBadge(): string
    {
        $classes = [
            'admin' => 'bg-danger',
            'moderator' => 'bg-warning text-dark',
            'curator' => 'bg-info',
            'user' => 'bg-secondary',
        ];
        $role = $this->role ?? 'user';
        return "<span class=\"badge {$classes[$role]}\">" . ucfirst($role) . "</span>";
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVerified($query)
    {
        return $query->whereNotNull('email_verified_at');
    }

    public function scopeSearch($query, string $keyword)
    {
        return $query->where(function($q) use ($keyword) {
            $q->where('name', 'LIKE', "%{$keyword}%")
              ->orWhere('email', 'LIKE', "%{$keyword}%")
              ->orWhere('institution', 'LIKE', "%{$keyword}%");
        });
    }

    /*
    |--------------------------------------------------------------------------
    | PASSWORD & SECURITY
    |--------------------------------------------------------------------------
    */

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified(): bool
    {
        return $this->forceFill([
            'email_verified_at' => $this->freshTimestamp(),
        ])->save();
    }

    public function sendEmailVerificationNotification(): void
    {
        // Implement notification logic if needed
    }

    /*
    |--------------------------------------------------------------------------
    | FACTORY
    |--------------------------------------------------------------------------
    */

    protected static function newFactory()
    {
        return UserFactory::new();
    }
}