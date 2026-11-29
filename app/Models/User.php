<?php

namespace App\Models;

use App\Http\Controllers\AvatarController;
use App\Traits\BelongsToTenant;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Jetstream\HasTeams;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasAvatar, FilamentUser
{
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use HasRoles;
    use HasTeams;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use BelongsToTenant;

    protected $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'mobile',
        'address',
        'password',
        'role',
        'status',
        'otp_code',
        'otp_expires_at',
        'phone_verified_at',
        'google_id',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    public function getPhoneAttribute($value)
    {
        return $value ?: ($this->attributes['mobile'] ?? null);
    }

    public function getMobileAttribute($value)
    {
        return $value ?: ($this->attributes['phone'] ?? null);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function defaultProfilePhotoUrl()
    {
        if ($this->profile_image) {
            return asset('storage/profile_images/'.$this->profile_image);
        }
        // If no profile image is set, generate a default avatar
        $avatarController = new AvatarController;

        return $avatarController->generateAvatar($this->name);
    }

    // Define the search scope
    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('mobile', 'like', '%'.$search.'%')
                ->orWhere('address', 'like', '%'.$search.'%')
                ->orWhereHas('roles', function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                });
            // ->orWhereHas('permissions', function ($q) use ($search) {
            //     $q->where('name', 'like', '%' . $search . '%');
            // });
        });
    }

    /**
     * Get the user's avatar URL for Filament.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->profile_photo_url;
    }

    /**
     * Lock down Filament panel access to authorized administrative roles only.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'portal') {
            return false;
        }

        return $this->hasAnyRole(['Super Admin', 'Admin', 'Product Manager']);
    }

    /**
     * Get the reseller profile associated with this user.
     */
    public function reseller()
    {
        return $this->hasOne(Reseller::class);
    }
}

