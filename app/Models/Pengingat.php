<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengingat extends Model
{
    protected $fillable = [
        'user_id', 'slip_id', 'tipe', 'judul', 'pesan', 'url', 'tanggal', 'dibaca_at', 'dikirim_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'dibaca_at' => 'datetime',
            'dikirim_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function slip()
    {
        return $this->belongsTo(Slip::class);
    }
    //
}
