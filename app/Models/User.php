<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use LogsActivity;
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'nip',
        'phone',
        'role',
        'base_gaji',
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

    public function absensi()
    {
        return $this->hasMany(Absensi::class);
    }

    public function cashbon()
    {
        return $this->hasMany(Cashbon::class);
    }

    public function absensiThisMonth()
    {
        return $this->hasMany(Absensi::class)
            ->whereYear('tanggal', now()->year)
            ->whereMonth('tanggal', now()->month);
    }

    public function cashbons()
    {
        return $this->hasMany(Cashbon::class)->whereYear('tanggal', now()->year)
            ->whereMonth('tanggal', now()->month)->where('status', "Disetujui");
    }
}
