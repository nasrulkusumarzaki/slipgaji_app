<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected $fillable = ['pekerjaan_id', 'nama', 'jam_mulai', 'jam_selesai'];

    public function pekerjaan()
    {
        return $this->belongsTo(Pekerjaan::class);
    }

    public function durasiJam(): float
    {
        $mulai = CarbonImmutable::parse($this->jam_mulai);
        $selesai = CarbonImmutable::parse($this->jam_selesai);

        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai = $selesai->addDay();
        }

        return $selesai->diffInMinutes($mulai, true) / 60;
    }
    //
}
