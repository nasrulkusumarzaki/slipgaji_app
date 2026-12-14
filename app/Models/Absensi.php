<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Absensi extends Model
{
    public const HANGUSKAN_BONUS = ['sakit', 'izin', 'alpa'];

    protected $fillable = [
        'user_id', 'pekerjaan_id', 'tanggal', 'status', 'shift_id',
        'jam_lembur', 'alasan', 'dibayar',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jam_lembur' => 'decimal:1',
            'dibayar' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pekerjaan()
    {
        return $this->belongsTo(Pekerjaan::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }
    //
}
