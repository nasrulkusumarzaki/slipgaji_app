<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable([
    'name', 'email', 'password', 'no_hp', 'foto', 'google_id', 'notif_push',
    'notif_gajian', 'notif_absen', 'jam_notif_gajian', 'jam_notif_absen',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    protected $attributes = [
        'notif_push' => true,
        'notif_gajian' => true,
        'notif_absen' => true,
        'jam_notif_gajian' => '08:00:00',
        'jam_notif_absen' => '20:00:00',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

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
            'notif_push' => 'boolean',
            'notif_gajian' => 'boolean',
            'notif_absen' => 'boolean',
        ];
    }

    public function pekerjaans()
    {
        return $this->hasMany(Pekerjaan::class);
    }

    public function absensis()
    {
        return $this->hasMany(Absensi::class);
    }

    public function slips()
    {
        return $this->hasMany(Slip::class);
    }

    public function pengingats()
    {
        return $this->hasMany(Pengingat::class);
    }

    public function getFotoUrlAttribute(): ?string
    {
        if (! $this->foto) {
            return null;
        }

        return Str::startsWith($this->foto, ['http://', 'https://'])
            ? $this->foto
            : Storage::disk('public')->url($this->foto);
    }
}
