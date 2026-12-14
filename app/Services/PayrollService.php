<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Slip;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    public function periode(Pekerjaan $pekerjaan, CarbonImmutable|\DateTimeInterface|string $tanggal): array
    {
        $tanggal = $tanggal instanceof CarbonImmutable
            ? $tanggal
            : CarbonImmutable::instance(Carbon::parse($tanggal));

        return match ($pekerjaan->sistem_gajian) {
            'mingguan' => [
                $tanggal->startOfWeek(CarbonImmutable::MONDAY),
                $tanggal->endOfWeek(CarbonImmutable::SUNDAY),
            ],
            'dua_mingguan' => $this->periodeDuaMingguan($pekerjaan, $tanggal),
            'bulanan' => $this->periodeBulanan($pekerjaan, $tanggal),
            'langsung_cair' => [$tanggal, $tanggal],
            default => [$tanggal, $tanggal],
        };
    }

    private function periodeDuaMingguan(Pekerjaan $pekerjaan, CarbonImmutable $tanggal): array
    {
        $t = (int) ($pekerjaan->cutoff_1 ?: 15);
        if ($tanggal->day <= $t) {
            return [
                $tanggal->startOfMonth(),
                $tanggal->startOfMonth()->day(min($t, $tanggal->daysInMonth)),
            ];
        }

        return [
            $tanggal->startOfMonth()->day($t + 1),
            $tanggal->endOfMonth(),
        ];
    }

    private function periodeBulanan(Pekerjaan $pekerjaan, CarbonImmutable $tanggal): array
    {
        $bulanIni = $tanggal->startOfMonth();

        if (! $pekerjaan->cutoff_1) {
            return [$bulanIni, $this->getLastDayOfMonth($tanggal)];
        }

        $t = (int) $pekerjaan->cutoff_1;
        if ($tanggal->day <= $t) {
            $bulanLalu = $bulanIni->subMonthNoOverflow()->startOfMonth();
            $mulai = $bulanLalu->addDays($t);
            $selesai = $bulanIni->day($t);

            return [$mulai, $selesai];
        }

        $bulanDepan = $bulanIni->addMonthNoOverflow();

        return [
            $bulanIni->day($t + 1),
            $bulanDepan->day(min($t, $this->getLastDayOfMonth($bulanDepan)->day)),
        ];
    }

    public function tanggalCair(Pekerjaan $pekerjaan, CarbonImmutable|\DateTimeInterface|string $akhirPeriode): CarbonImmutable
    {
        $akhir = $akhirPeriode instanceof CarbonImmutable
            ? $akhirPeriode
            : CarbonImmutable::instance(Carbon::parse($akhirPeriode));

        if ($pekerjaan->sistem_gajian === 'langsung_cair') {
            return $akhir;
        }

        if ($pekerjaan->cair_mode === 'akhir_bulan') {
            return $this->getLastDayOfMonth($akhir);
        }

        if ($pekerjaan->cair_mode === 'jeda_hari') {
            return $akhir->addDays((int) $pekerjaan->cair_jeda_hari);
        }

        $tanggalTetap = array_values(array_filter([
            $pekerjaan->cair_tanggal_1 ? (int) $pekerjaan->cair_tanggal_1 : null,
            $pekerjaan->cair_tanggal_2 ? (int) $pekerjaan->cair_tanggal_2 : null,
        ]));

        if (! $tanggalTetap) {
            return $akhir;
        }

        sort($tanggalTetap);
        foreach (range(0, 2) as $offset) {
            $bulan = $akhir->addMonthsNoOverflow($offset)->startOfMonth();
            foreach ($tanggalTetap as $tanggal) {
                $cair = $bulan->day(min($tanggal, $bulan->daysInMonth));
                if ($cair->greaterThan($akhir)) {
                    return $cair;
                }
            }
        }

        return $akhir;
    }

    private function getLastDayOfMonth(CarbonImmutable $tanggal): CarbonImmutable
    {
        return $tanggal->endOfMonth();
    }

    public function hitung(Pekerjaan $pekerjaan, CarbonImmutable|\DateTimeInterface|string $mulai, CarbonImmutable|\DateTimeInterface|string $selesai): array
    {
        return $this->hitungDenganRincian($pekerjaan, $mulai, $selesai)['hasil'];
    }

    /**
     * @return array{
     *     hasil: array<string, mixed>,
     *     harian: array<int, array<string, mixed>>,
     *     mingguan: array<int, array<string, mixed>>,
     *     rumus: array<int, string>
     * }
     */
    public function rincian(Pekerjaan $pekerjaan, CarbonImmutable|\DateTimeInterface|string $mulai, CarbonImmutable|\DateTimeInterface|string $selesai): array
    {
        return $this->hitungDenganRincian($pekerjaan, $mulai, $selesai);
    }

    /**
     * @return array{
     *     hasil: array<string, mixed>,
     *     harian: array<int, array<string, mixed>>,
     *     mingguan: array<int, array<string, mixed>>,
     *     rumus: array<int, string>
     * }
     */
    private function hitungDenganRincian(
        Pekerjaan $pekerjaan,
        CarbonImmutable|\DateTimeInterface|string $mulai,
        CarbonImmutable|\DateTimeInterface|string $selesai,
    ): array {
        $mulai = $mulai instanceof CarbonImmutable
            ? $mulai
            : CarbonImmutable::instance(Carbon::parse($mulai));
        $selesai = $selesai instanceof CarbonImmutable
            ? $selesai
            : CarbonImmutable::instance(Carbon::parse($selesai));

        $mingguPertama = $mulai->startOfWeek(CarbonImmutable::MONDAY);
        $mingguTerakhir = $selesai->endOfWeek(CarbonImmutable::SUNDAY);
        $semuaAbsensi = $pekerjaan->absensis()
            ->with('shift')
            ->whereDate('tanggal', '>=', $mingguPertama->toDateString())
            ->whereDate('tanggal', '<=', $mingguTerakhir->toDateString())
            ->get();
        $absensis = $semuaAbsensi->filter(
            fn (Absensi $absensi): bool => $absensi->tanggal->betweenIncluded($mulai, $selesai)
        );
        $absensiPerTanggal = $absensis->keyBy(fn (Absensi $absensi): string => $absensi->tanggal->toDateString());

        $jumlahMasuk = $absensis->where('status', 'masuk')->count();
        $jumlahSakit = $absensis->where('status', 'sakit')->count();
        $jumlahIzin = $absensis->where('status', 'izin')->count();
        $jumlahLibur = $absensis->where('status', 'libur')->count();
        $jumlahAlpa = $absensis->where('status', 'alpa')->count();

        $dibayarSakitIzin = $absensis->whereIn('status', ['sakit', 'izin'])->where('dibayar', true)->count();

        $jumlahPeriode = match ($pekerjaan->sistem_gajian) {
            'mingguan' => 4,
            'dua_mingguan' => 2,
            default => 1,
        };
        $gajiBulananPeriode = (int) round(((int) $pekerjaan->gaji) / $jumlahPeriode);
        $hariPeriode = [];
        for ($tanggal = $mulai; $tanggal->lessThanOrEqualTo($selesai); $tanggal = $tanggal->addDay()) {
            $hariPeriode[$tanggal->toDateString()] = 0.0;
        }

        $jamKerjaPerTanggal = [];
        $jamLemburPerTanggal = [];
        $satuanPokokPerTanggal = [];
        foreach ($hariPeriode as $tanggal => $_) {
            $absensi = $absensiPerTanggal->get($tanggal);
            $hariDibayar = $absensi && (
                $absensi->status === 'masuk'
                || ($absensi->dibayar && in_array($absensi->status, ['sakit', 'izin'], true))
            );

            $satuanPokokPerTanggal[$tanggal] = $hariDibayar
                && in_array($pekerjaan->hitungan, ['per_hari', 'per_pertemuan'], true)
                    ? (int) $pekerjaan->gaji
                    : 0;

            $jamKerjaPerTanggal[$tanggal] = $hariDibayar && $pekerjaan->hitungan === 'per_jam'
                ? ($absensi->shift ? $absensi->shift->durasiJam() : 8.0)
                : 0.0;

            $jamLemburPerTanggal[$tanggal] = $absensi?->status === 'masuk'
                ? (float) $absensi->jam_lembur
                : 0.0;
        }

        $gajiPokokPerTanggal = match ($pekerjaan->hitungan) {
            'per_hari', 'per_pertemuan' => $satuanPokokPerTanggal,
            'per_jam' => $this->alokasikanPembulatan(array_map(
                fn (float $jam): float => $jam * (int) $pekerjaan->gaji,
                $jamKerjaPerTanggal
            )),
            'per_bulan' => $this->alokasikanPembulatan(array_fill_keys(
                array_keys($hariPeriode),
                $gajiBulananPeriode / count($hariPeriode)
            )),
            default => $hariPeriode,
        };
        $jamKerja = array_sum($jamKerjaPerTanggal);
        $gajiPokok = (int) array_sum($gajiPokokPerTanggal);
        $jamLembur = (float) array_sum($jamLemburPerTanggal);
        $lemburPerTanggal = $this->alokasikanPembulatan(array_map(
            fn (float $jam): float => $jam * (int) $pekerjaan->tarif_lembur,
            $jamLemburPerTanggal
        ));
        $lembur = (int) array_sum($lemburPerTanggal);

        $mingguBonus = 0;
        $mingguHangus = 0;
        $mingguHangusTanggal = [];
        $mingguan = [];
        if ($pekerjaan->sistem_gajian !== 'langsung_cair') {
            for ($senin = $mingguPertama; $senin->lessThanOrEqualTo($selesai); $senin = $senin->addWeek()) {
                $minggu = $semuaAbsensi->filter(
                    fn (Absensi $absensi): bool => $absensi->tanggal->betweenIncluded($senin, $senin->addDays(6))
                );
                $hariMinggu = $senin->addDays(6);
                $dihitung = $hariMinggu->betweenIncluded($mulai, $selesai);
                $adaMasuk = $minggu->contains(fn (Absensi $absensi): bool => $absensi->status === 'masuk');
                $penyebabHangus = $minggu
                    ->filter(fn (Absensi $absensi): bool => in_array($absensi->status, Absensi::HANGUSKAN_BONUS, true))
                    ->map(fn (Absensi $absensi): array => [
                        'tanggal' => $absensi->tanggal->toDateString(),
                        'status' => $absensi->status,
                    ])
                    ->values()
                    ->all();

                if (! $dihitung) {
                    $statusBonus = 'periode_lain';
                } elseif (! $adaMasuk) {
                    $statusBonus = 'tanpa_masuk';
                } elseif ($penyebabHangus !== []) {
                    $statusBonus = 'hangus';
                    $mingguHangus++;
                    $mingguHangusTanggal[] = [
                        'mulai' => $senin->toDateString(),
                        'selesai' => $hariMinggu->toDateString(),
                    ];
                } else {
                    $statusBonus = 'bonus';
                    $mingguBonus++;
                }

                $mingguan[] = [
                    'mulai' => $senin->toDateString(),
                    'selesai' => $hariMinggu->toDateString(),
                    'dihitung' => $dihitung,
                    'status' => $statusBonus,
                    'dapat_bonus' => $dihitung && $statusBonus === 'bonus',
                    'penyebab_hangus' => $penyebabHangus,
                ];
            }
        }

        $bonus = $mingguBonus * (int) $pekerjaan->bonus;
        $total = $gajiPokok + $lembur + $bonus;

        $detail = [
            'jumlah_masuk' => $jumlahMasuk,
            'jumlah_sakit' => $jumlahSakit,
            'jumlah_izin' => $jumlahIzin,
            'jumlah_libur' => $jumlahLibur,
            'jumlah_alpa' => $jumlahAlpa,
            'jam_kerja_dibayar' => $jamKerja,
            'jam_lembur' => $jamLembur,
            'tarif_lembur' => (int) $pekerjaan->tarif_lembur,
            'minggu_bonus' => $mingguBonus,
            'tarif_bonus' => (int) $pekerjaan->bonus,
            'minggu_hangus' => $mingguHangus,
            'minggu_hangus_tanggal' => $mingguHangusTanggal,
        ];

        $harian = [];
        foreach ($hariPeriode as $tanggal => $_) {
            $absensi = $absensiPerTanggal->get($tanggal);
            $harian[] = [
                'tanggal' => $tanggal,
                'status' => $absensi?->status,
                'shift' => $absensi?->shift ? [
                    'nama' => $absensi->shift->nama,
                    'jam_mulai' => substr($absensi->shift->jam_mulai, 0, 5),
                    'jam_selesai' => substr($absensi->shift->jam_selesai, 0, 5),
                    'durasi_jam' => $absensi->shift->durasiJam(),
                ] : null,
                'jam_kerja' => $jamKerjaPerTanggal[$tanggal],
                'jam_lembur' => $jamLemburPerTanggal[$tanggal],
                'kontribusi_pokok' => $gajiPokokPerTanggal[$tanggal],
                'kontribusi_lembur' => $lemburPerTanggal[$tanggal],
            ];
        }

        $rumus = $this->rumus($pekerjaan, $jumlahMasuk, $dibayarSakitIzin, $jamKerja, $jamLembur, $mingguBonus, $gajiBulananPeriode, $gajiPokok, $lembur, $bonus, $total);

        return [
            'hasil' => [
                'gaji_pokok' => $gajiPokok,
                'lembur' => $lembur,
                'bonus' => $bonus,
                'total' => $total,
                'detail' => $detail,
            ],
            'harian' => $harian,
            'mingguan' => $mingguan,
            'rumus' => $rumus,
        ];
    }

    /**
     * @param  array<string, float>  $jumlahMentahPerTanggal
     * @return array<string, int>
     */
    private function alokasikanPembulatan(array $jumlahMentahPerTanggal): array
    {
        $hasil = [];
        $akumulasi = 0.0;
        $sebelumnyaDibulatkan = 0;

        foreach ($jumlahMentahPerTanggal as $tanggal => $jumlahMentah) {
            $akumulasi += $jumlahMentah;
            $dibulatkan = (int) round($akumulasi);
            $hasil[$tanggal] = $dibulatkan - $sebelumnyaDibulatkan;
            $sebelumnyaDibulatkan = $dibulatkan;
        }

        return $hasil;
    }

    /**
     * @return array<int, string>
     */
    private function rumus(
        Pekerjaan $pekerjaan,
        int $jumlahMasuk,
        int $dibayarSakitIzin,
        float $jamKerja,
        float $jamLembur,
        int $mingguBonus,
        int $gajiBulananPeriode,
        int $gajiPokok,
        int $lembur,
        int $bonus,
        int $total,
    ): array {
        $formatRupiah = fn (int $nilai): string => 'Rp '.number_format($nilai, 0, ',', '.');
        $rumus = [];

        if (in_array($pekerjaan->hitungan, ['per_hari', 'per_pertemuan'], true)) {
            $rumus[] = "{$jumlahMasuk} hari masuk × ".$formatRupiah((int) $pekerjaan->gaji).' = '.$formatRupiah($jumlahMasuk * (int) $pekerjaan->gaji);
            if ($dibayarSakitIzin > 0) {
                $rumus[] = "{$dibayarSakitIzin} hari sakit/izin dibayar × ".$formatRupiah((int) $pekerjaan->gaji).' = '.$formatRupiah($dibayarSakitIzin * (int) $pekerjaan->gaji);
            }
        } elseif ($pekerjaan->hitungan === 'per_jam') {
            $rumus[] = number_format($jamKerja, 1, ',', '.').' jam dibayar × '.$formatRupiah((int) $pekerjaan->gaji).' = '.$formatRupiah($gajiPokok);
        } else {
            $jumlahPeriode = match ($pekerjaan->sistem_gajian) {
                'mingguan' => 4,
                'dua_mingguan' => 2,
                default => 1,
            };
            $rumus[] = 'Gaji bulanan '.$formatRupiah((int) $pekerjaan->gaji)." ÷ {$jumlahPeriode} = ".$formatRupiah($gajiBulananPeriode);
        }

        $rumus[] = number_format($jamLembur, 1, ',', '.').' jam lembur × '.$formatRupiah((int) $pekerjaan->tarif_lembur).' = '.$formatRupiah($lembur);
        $rumus[] = "{$mingguBonus} minggu × ".$formatRupiah((int) $pekerjaan->bonus).' = '.$formatRupiah($bonus);
        $rumus[] = $formatRupiah($gajiPokok).' + '.$formatRupiah($lembur).' + '.$formatRupiah($bonus).' = '.$formatRupiah($total);

        return $rumus;
    }

    public function generate(?User $user = null, ?int $pekerjaanId = null): int
    {
        $filterPekerjaan = fn ($query) => $query->when($pekerjaanId, fn ($pekerjaanQuery) => $pekerjaanQuery->whereKey($pekerjaanId));
        $users = $user
            ? collect([$user->load(['pekerjaans' => $filterPekerjaan])])
            : User::with(['pekerjaans' => $filterPekerjaan])->get();
        $dibuat = 0;
        $hariIni = CarbonImmutable::today();

        foreach ($users as $pengguna) {
            foreach ($pengguna->pekerjaans as $pekerjaan) {
                if ($pekerjaan->sistem_gajian === 'langsung_cair') {
                    $absensis = $pekerjaan->absensis()->where('status', 'masuk')->get();
                    foreach ($absensis as $absensi) {
                        $tanggal = CarbonImmutable::instance(Carbon::parse($absensi->tanggal));
                        [$mulai, $selesai] = $this->periode($pekerjaan, $tanggal);
                        $dibuat += $this->buatSlip($pengguna, $pekerjaan, $mulai, $selesai);
                    }
                } else {
                    $absensiTertua = $pekerjaan->absensis()->orderBy('tanggal')->first();
                    if (! $absensiTertua) {
                        continue;
                    }
                    $tanggal = CarbonImmutable::instance(Carbon::parse($absensiTertua->tanggal));
                    [$mulai, $selesai] = $this->periode($pekerjaan, $tanggal);

                    while ($selesai->lessThan($hariIni)) {
                        $dibuat += $this->buatSlip($pengguna, $pekerjaan, $mulai, $selesai);
                        [$mulai, $selesai] = $this->periodeBerikutnya($pekerjaan, $selesai);
                    }
                }
            }
        }

        $slipsJatuhTempo = Slip::query()
            ->where('status', 'ngegantung')
            ->whereDate('tanggal_cair', '<=', $hariIni->toDateString());
        if ($user) {
            $slipsJatuhTempo->where('user_id', $user->id);
        }
        if ($pekerjaanId) {
            $slipsJatuhTempo->where('pekerjaan_id', $pekerjaanId);
        }
        $slipsJatuhTempo->update(['status' => 'cair', 'cair_at' => now()]);

        return $dibuat;
    }

    private function periodeBerikutnya(Pekerjaan $pekerjaan, CarbonImmutable $selesai): array
    {
        return match ($pekerjaan->sistem_gajian) {
            'mingguan' => $this->periode($pekerjaan, $selesai->addDay()),
            'dua_mingguan' => $this->periode($pekerjaan, $selesai->addDay()),
            'bulanan' => $this->periode($pekerjaan, $selesai->addDay()),
            default => [$selesai->addDay(), $selesai->addDay()],
        };
    }

    private function buatSlip(User $user, Pekerjaan $pekerjaan, CarbonImmutable $mulai, CarbonImmutable $selesai): int
    {
        if (Slip::withTrashed()
            ->where('pekerjaan_id', $pekerjaan->id)
            ->whereDate('periode_mulai', $mulai->toDateString())
            ->exists()) {
            return 0;
        }

        $hitung = $this->hitung($pekerjaan, $mulai, $selesai);
        $tanggalCair = $this->tanggalCair($pekerjaan, $selesai);
        $hariIni = CarbonImmutable::today();
        $status = $tanggalCair->lessThanOrEqualTo($hariIni) ? 'cair' : 'ngegantung';

        $nomor = sprintf(
            'SG/%s/%04d/%s',
            $mulai->format('Ym'),
            $pekerjaan->id,
            $mulai->format('d')
        );

        DB::transaction(function () use ($user, $pekerjaan, $mulai, $selesai, $tanggalCair, $hitung, $status, $nomor) {
            Slip::create([
                'user_id' => $user->id,
                'pekerjaan_id' => $pekerjaan->id,
                'nomor' => $nomor,
                'periode_mulai' => $mulai->toDateString(),
                'periode_selesai' => $selesai->toDateString(),
                'tanggal_cair' => $tanggalCair->toDateString(),
                'gaji_pokok' => $hitung['gaji_pokok'],
                'lembur' => $hitung['lembur'],
                'bonus' => $hitung['bonus'],
                'total' => $hitung['total'],
                'status' => $status,
                'detail' => $hitung['detail'],
                'cair_at' => $status === 'cair' ? now() : null,
            ]);
        });

        return 1;
    }
}
