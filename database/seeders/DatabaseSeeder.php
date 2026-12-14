<?php

namespace Database\Seeders;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\Shift;
use App\Models\Slip;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $user = User::updateOrCreate(
            ['email' => 'demo@slipgaji.test'],
            [
                'name' => 'Budi Santoso',
                'password' => 'password',
                'no_hp' => '081234567890',
                'email_verified_at' => now(),
            ]
        );

        $pabrik = Pekerjaan::updateOrCreate(
            ['user_id' => $user->id, 'nama' => 'Pabrik'],
            [
                'jenis' => 'utama',
                'hitungan' => 'per_hari',
                'gaji' => 120000,
                'tarif_lembur' => 20000,
                'bonus' => 100000,
                'sistem_gajian' => 'dua_mingguan',
                'cutoff_1' => 15,
                'cair_mode' => 'tanggal_tetap',
                'cair_tanggal_1' => 15,
                'cair_tanggal_2' => 30,
                'cair_jeda_hari' => 0,
                'warna' => '#0f766e',
                'aktif' => true,
            ]
        );

        $pagi = Shift::updateOrCreate(
            ['pekerjaan_id' => $pabrik->id, 'nama' => 'Pagi'],
            ['jam_mulai' => '07:00:00', 'jam_selesai' => '15:00:00']
        );
        $siang = Shift::updateOrCreate(
            ['pekerjaan_id' => $pabrik->id, 'nama' => 'Siang'],
            ['jam_mulai' => '15:00:00', 'jam_selesai' => '23:00:00']
        );

        $ngelatih = Pekerjaan::updateOrCreate(
            ['user_id' => $user->id, 'nama' => 'Ngelatih'],
            [
                'jenis' => 'sampingan',
                'hitungan' => 'per_pertemuan',
                'gaji' => 150000,
                'tarif_lembur' => 0,
                'bonus' => 0,
                'sistem_gajian' => 'bulanan',
                'cutoff_1' => null,
                'cair_mode' => 'akhir_bulan',
                'cair_tanggal_1' => null,
                'cair_tanggal_2' => null,
                'cair_jeda_hari' => 0,
                'warna' => '#b45309',
                'aktif' => true,
            ]
        );

        $mulai = CarbonImmutable::today()->subDays(74);
        for ($i = 0; $i < 75; $i++) {
            $tanggal = $mulai->addDays($i);

            if ($tanggal->dayOfWeek === CarbonImmutable::SUNDAY) {
                Absensi::updateOrCreate(
                    ['pekerjaan_id' => $pabrik->id, 'tanggal' => $tanggal->toDateString()],
                    ['user_id' => $user->id, 'status' => 'libur', 'dibayar' => false, 'jam_lembur' => 0]
                );
            } elseif ($i % 10 === 0) {
                Absensi::updateOrCreate(
                    ['pekerjaan_id' => $pabrik->id, 'tanggal' => $tanggal->toDateString()],
                    ['user_id' => $user->id, 'status' => 'sakit', 'dibayar' => true, 'alasan' => 'Demam', 'jam_lembur' => 0]
                );
            } elseif ($i % 13 === 0) {
                Absensi::updateOrCreate(
                    ['pekerjaan_id' => $pabrik->id, 'tanggal' => $tanggal->toDateString()],
                    ['user_id' => $user->id, 'status' => 'izin', 'dibayar' => false, 'alasan' => 'Keperluan keluarga', 'jam_lembur' => 0]
                );
            } else {
                $shift = $i % 2 === 0 ? $pagi : $siang;
                Absensi::updateOrCreate(
                    ['pekerjaan_id' => $pabrik->id, 'tanggal' => $tanggal->toDateString()],
                    [
                        'user_id' => $user->id,
                        'status' => 'masuk',
                        'shift_id' => $shift->id,
                        'dibayar' => true,
                        'jam_lembur' => $i % 7 === 0 ? 2 : 0,
                    ]
                );
            }

            if (in_array($tanggal->dayOfWeek, [
                CarbonImmutable::TUESDAY,
                CarbonImmutable::THURSDAY,
                CarbonImmutable::SATURDAY,
            ], true)) {
                Absensi::updateOrCreate(
                    ['pekerjaan_id' => $ngelatih->id, 'tanggal' => $tanggal->toDateString()],
                    ['user_id' => $user->id, 'status' => 'masuk', 'dibayar' => true, 'jam_lembur' => 0]
                );
            }
        }

        app(PayrollService::class)->generate($user);

        $pekerjaanPengingat = Pekerjaan::updateOrCreate(
            ['user_id' => $user->id, 'nama' => 'Simulasi H-1'],
            [
                'jenis' => 'sampingan',
                'hitungan' => 'per_hari',
                'gaji' => 250000,
                'tarif_lembur' => 0,
                'bonus' => 0,
                'sistem_gajian' => 'mingguan',
                'cutoff_1' => null,
                'cair_mode' => 'jeda_hari',
                'cair_tanggal_1' => null,
                'cair_tanggal_2' => null,
                'cair_jeda_hari' => 1,
                'warna' => '#1d4ed8',
                'aktif' => false,
            ]
        );
        $periodeSelesai = CarbonImmutable::today()->startOfWeek(CarbonImmutable::MONDAY)->subDay();
        $periodeMulai = $periodeSelesai->startOfWeek(CarbonImmutable::MONDAY);
        $besok = CarbonImmutable::tomorrow();
        $nomorSlipDemo = sprintf(
            'SG/%s/%04d/%s',
            $periodeMulai->format('Ym'),
            $pekerjaanPengingat->id,
            $periodeMulai->format('d')
        );

        $slipPengingat = Slip::updateOrCreate(
            [
                'pekerjaan_id' => $pekerjaanPengingat->id,
                'periode_mulai' => $periodeMulai->toDateString(),
            ],
            [
                'user_id' => $user->id,
                'nomor' => $nomorSlipDemo,
                'periode_selesai' => $periodeSelesai->toDateString(),
                'tanggal_cair' => $besok->toDateString(),
                'gaji_pokok' => $pekerjaanPengingat->gaji,
                'lembur' => 0,
                'bonus' => 0,
                'total' => $pekerjaanPengingat->gaji,
                'status' => 'ngegantung',
                'detail' => [
                    'jumlah_masuk' => 1,
                    'jumlah_sakit' => 0,
                    'jumlah_izin' => 0,
                    'jumlah_libur' => 0,
                    'jumlah_alpa' => 0,
                    'jam_lembur' => 0,
                    'tarif_lembur' => 0,
                    'minggu_bonus' => 0,
                    'tarif_bonus' => 0,
                    'minggu_hangus' => 0,
                    'minggu_hangus_tanggal' => [],
                ],
                'cair_at' => null,
            ]
        );

        $pengingatGajian = "Gaji {$pekerjaanPengingat->nama} cair besok";
        Pengingat::updateOrCreate(
            [
                'user_id' => $user->id,
                'tipe' => 'gajian_h1',
                'pesan' => $pengingatGajian,
                'tanggal' => $besok->toDateString(),
            ],
            ['slip_id' => $slipPengingat->id, 'dibaca_at' => null]
        );
        foreach (['Pabrik', 'Simulasi H-1'] as $namaPekerjaan) {
            Pengingat::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'tipe' => 'lupa_absen',
                    'pesan' => "Belum mencatat absensi {$namaPekerjaan}",
                    'tanggal' => CarbonImmutable::yesterday()->toDateString(),
                ],
                ['slip_id' => null, 'dibaca_at' => null]
            );
        }
    }
}
