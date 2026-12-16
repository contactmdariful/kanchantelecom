<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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

    public function profile()
    {
        return $this->hasOne(Profile::class, 'user_id');
    }

    public function globalRoles()
    {
        return $this->hasMany(GlobalRole::class, 'user_id');
    }

    public function shopRoles()
    {
        return $this->hasMany(UserShopRole::class, 'user_id');
    }

    public function activeShop()
    {
        return $this->hasOne(UserActiveShop::class, 'user_id');
    }

    public function isSuperAdmin(): bool
    {
        return \App\Services\Authz::isSuperAdmin($this->id);
    }

    public function hasRole(string $role): bool
    {
        return \App\Services\Authz::hasRole($this->id, $role);
    }

    public function currentShopId(): ?string
    {
        return \App\Services\Authz::currentShopId($this->id);
    }
}
