<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active', 'avatar_path'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, MustVerifyEmail
{
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $user) => Storage::disk('public')->deleteDirectory($user->avatarFolder()));
    }

    public function avatarFolder(): string
    {
        return "avatars/{$this->id}";
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    public function hasGlobalStatisticsAccess(): bool
    {
        return $this->hasAnyRole(['admin', 'superadmin']);
    }

    /**
     * @return list<string>
     */
    public function assignedProvinces(): array
    {
        return $this->provinces()
            ->pluck('province')
            ->filter(fn (?string $province): bool => filled($province))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** A superadmin can do everything an admin can. */
    public function isAdmin(): bool
    {
        return $this->hasRole(['superadmin', 'admin']);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DamageReport::class);
    }

    public function provinces(): HasMany
    {
        return $this->hasMany(UserProvince::class);
    }
}
