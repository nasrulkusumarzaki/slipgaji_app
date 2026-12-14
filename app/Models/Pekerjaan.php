<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pekerjaan extends Model
{
    use HasFactory;

    protected $table = 'pekerjaans';

    protected $fillable = [
        'user_id', 'nama', 'jenis', 'hitungan', 'gaji', 'tarif_lembur', 'bonus',
        'sistem_gajian', 'cutoff_1', 'cair_mode', 'cair_tanggal_1',
        'cair_tanggal_2', 'cair_jeda_hari', 'warna', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'gaji' => 'integer',
            'tarif_lembur' => 'integer',
            'bonus' => 'integer',
            'cutoff_1' => 'integer',
            'cair_tanggal_1' => 'integer',
            'cair_tanggal_2' => 'integer',
            'cair_jeda_hari' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shifts()
    {
        return $this->hasMany(Shift::class);
    }

    public function absensis()
    {
        return $this->hasMany(Absensi::class);
    }

    public function absensiTerakhir(): HasOne
    {
        return $this->absensis()->one()->ofMany([
            'tanggal' => 'max',
            'id' => 'max',
        ]);
    }

    public function slips()
    {
        return $this->hasMany(Slip::class);
    }

    public function getLabelHitunganAttribute(): string
    {
        return match ($this->hitungan) {
            'per_hari' => 'Per Hari',
            'per_pertemuan' => 'Per Pertemuan',
            'per_jam' => 'Per Jam',
            'per_bulan' => 'Per Bulan',
            default => $this->hitungan,
        };
    }

    public function getLabelGajianAttribute(): string
    {
        return match ($this->sistem_gajian) {
            'mingguan' => 'Mingguan',
            'dua_mingguan' => '2 Mingguan',
            'bulanan' => 'Bulanan',
            'langsung_cair' => 'Langsung Cair',
            default => $this->sistem_gajian,
        };
    }
    //
}
