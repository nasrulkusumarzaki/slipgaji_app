<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Slip extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'pekerjaan_id', 'nomor', 'periode_mulai', 'periode_selesai',
        'tanggal_cair', 'gaji_pokok', 'lembur', 'bonus', 'total', 'status',
        'detail', 'cair_at', 'gaji_diterima', 'catatan_selisih', 'dicek_at',
    ];

    protected function casts(): array
    {
        return [
            'periode_mulai' => 'date',
            'periode_selesai' => 'date',
            'tanggal_cair' => 'date',
            'gaji_pokok' => 'integer',
            'lembur' => 'integer',
            'bonus' => 'integer',
            'total' => 'integer',
            'detail' => 'array',
            'cair_at' => 'datetime',
            'gaji_diterima' => 'integer',
            'dicek_at' => 'datetime',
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
    //
}
