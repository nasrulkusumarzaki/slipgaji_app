<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Shift;
use App\Models\Slip;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_week_periods_and_fixed_pay_dates_use_the_expected_boundaries(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'sistem_gajian' => 'dua_mingguan',
            'cutoff_1' => 15,
            'cair_tanggal_1' => 15,
            'cair_tanggal_2' => 30,
        ]);
        $payroll = app(PayrollService::class);

        [$awalPeriodePertama, $akhirPeriodePertama] = $payroll->periode($pekerjaan, '2026-12-01');
        [$awalPeriodeKedua, $akhirPeriodeKedua] = $payroll->periode($pekerjaan, '2026-12-16');

        $this->assertSame('2026-12-01', $awalPeriodePertama->toDateString());
        $this->assertSame('2026-12-15', $akhirPeriodePertama->toDateString());
        $this->assertSame('2026-12-16', $awalPeriodeKedua->toDateString());
        $this->assertSame('2026-12-31', $akhirPeriodeKedua->toDateString());
        $this->assertSame('2026-12-30', $payroll->tanggalCair($pekerjaan, $akhirPeriodePertama)->toDateString());
        $this->assertSame('2027-01-15', $payroll->tanggalCair($pekerjaan, $akhirPeriodeKedua)->toDateString());
    }

    public function test_month_end_periods_pay_on_the_actual_last_day_including_february(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'nama' => 'Ngelatih',
            'sistem_gajian' => 'bulanan',
            'cutoff_1' => null,
            'cair_mode' => 'akhir_bulan',
            'cair_tanggal_1' => null,
            'cair_tanggal_2' => null,
        ]);
        $payroll = app(PayrollService::class);

        [$awalJanuari, $akhirJanuari] = $payroll->periode($pekerjaan, '2026-01-15');
        [$awalFebruari, $akhirFebruari] = $payroll->periode($pekerjaan, '2026-02-15');
        [$awalFebruariKabisat, $akhirFebruariKabisat] = $payroll->periode($pekerjaan, '2024-02-15');

        $this->assertSame('2026-01-01', $awalJanuari->toDateString());
        $this->assertSame('2026-01-31', $akhirJanuari->toDateString());
        $this->assertSame('2026-01-31', $payroll->tanggalCair($pekerjaan, $akhirJanuari)->toDateString());
        $this->assertSame('2026-02-01', $awalFebruari->toDateString());
        $this->assertSame('2026-02-28', $akhirFebruari->toDateString());
        $this->assertSame('2026-02-28', $payroll->tanggalCair($pekerjaan, $akhirFebruari)->toDateString());
        $this->assertSame('2024-02-01', $awalFebruariKabisat->toDateString());
        $this->assertSame('2024-02-29', $akhirFebruariKabisat->toDateString());
        $this->assertSame('2024-02-29', $payroll->tanggalCair($pekerjaan, $akhirFebruariKabisat)->toDateString());
    }

    public function test_monthly_cutoff_on_the_28th_starts_the_next_period_on_the_29th(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'sistem_gajian' => 'bulanan',
            'cutoff_1' => 28,
            'cair_mode' => 'jeda_hari',
            'cair_jeda_hari' => 1,
        ]);
        $payroll = app(PayrollService::class);

        [$mulai, $selesai] = $payroll->periode($pekerjaan, '2026-12-01');

        $this->assertSame('2026-11-29', $mulai->toDateString());
        $this->assertSame('2026-12-28', $selesai->toDateString());
        $this->assertSame('2026-12-29', $payroll->tanggalCair($pekerjaan, $selesai)->toDateString());
    }

    public function test_generate_marks_slips_cair_when_their_pay_date_arrives(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);
        $slipJatuhTempo = $this->buatSlip($user, $pekerjaan, '2026-11-01', '2026-11-30', '2026-12-30');
        $slipBelumJatuhTempo = $this->buatSlip($user, $pekerjaan, '2026-12-01', '2026-12-31', '2026-12-31');

        app(PayrollService::class)->generate($user);

        $this->assertSame('cair', $slipJatuhTempo->fresh()->status);
        $this->assertNotNull($slipJatuhTempo->fresh()->cair_at);
        $this->assertSame('ngegantung', $slipBelumJatuhTempo->fresh()->status);
    }

    public function test_sick_leave_and_absence_forfeit_weekly_bonus_while_a_holiday_does_not(): void
    {
        $user = User::factory()->create();
        $payroll = app(PayrollService::class);

        foreach (['sakit', 'izin', 'alpa'] as $statusHangus) {
            $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Pekerjaan '.$statusHangus]);
            $this->buatAbsensi($user, $pekerjaan, '2026-11-23', 'masuk');
            $this->buatAbsensi($user, $pekerjaan, '2026-11-24', $statusHangus);

            $hasil = $payroll->hitung($pekerjaan, '2026-11-23', '2026-11-29');

            $this->assertSame(0, $hasil['bonus'], "Bonus seharusnya hangus saat ada {$statusHangus}.");
            $this->assertSame(1, $hasil['detail']['minggu_hangus']);
        }

        $pekerjaanLibur = $this->buatPekerjaan($user, ['nama' => 'Pekerjaan libur']);
        $this->buatAbsensi($user, $pekerjaanLibur, '2026-11-23', 'masuk');
        $this->buatAbsensi($user, $pekerjaanLibur, '2026-11-24', 'libur');

        $hasilLibur = $payroll->hitung($pekerjaanLibur, '2026-11-23', '2026-11-29');

        $this->assertSame(50000, $hasilLibur['bonus']);
        $this->assertSame(0, $hasilLibur['detail']['minggu_hangus']);
    }

    public function test_two_week_pay_dates_cover_month_end_and_february_clamping(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'sistem_gajian' => 'dua_mingguan',
            'cutoff_1' => 15,
            'cair_tanggal_1' => 15,
            'cair_tanggal_2' => 30,
        ]);
        $payroll = app(PayrollService::class);

        [$mulaiJanuari, $akhirJanuari] = $payroll->periode($pekerjaan, '2026-01-16');
        [$mulaiFebruari, $akhirFebruari] = $payroll->periode($pekerjaan, '2026-02-16');
        [$mulaiPeriodePertama, $akhirPeriodePertama] = $payroll->periode($pekerjaan, '2026-02-01');

        $this->assertSame('2026-01-16', $mulaiJanuari->toDateString());
        $this->assertSame('2026-01-31', $akhirJanuari->toDateString());
        $this->assertSame('2026-02-15', $payroll->tanggalCair($pekerjaan, $akhirJanuari)->toDateString());
        $this->assertSame('2026-02-16', $mulaiFebruari->toDateString());
        $this->assertSame('2026-02-28', $akhirFebruari->toDateString());
        $this->assertSame('2026-03-15', $payroll->tanggalCair($pekerjaan, $akhirFebruari)->toDateString());
        $this->assertSame('2026-02-01', $mulaiPeriodePertama->toDateString());
        $this->assertSame('2026-02-15', $akhirPeriodePertama->toDateString());
        $this->assertSame('2026-02-28', $payroll->tanggalCair($pekerjaan, $akhirPeriodePertama)->toDateString());
    }

    public function test_monthly_cutoff_25_assigns_dates_and_five_day_delay(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'sistem_gajian' => 'bulanan',
            'cutoff_1' => 25,
            'cair_mode' => 'jeda_hari',
            'cair_jeda_hari' => 5,
        ]);
        $payroll = app(PayrollService::class);

        [$periodePertama, $akhirPertama] = $payroll->periode($pekerjaan, '2026-01-25');
        [$periodeKedua, $akhirKedua] = $payroll->periode($pekerjaan, '2026-01-26');

        $this->assertSame('2025-12-26', $periodePertama->toDateString());
        $this->assertSame('2026-01-25', $akhirPertama->toDateString());
        $this->assertSame('2026-01-30', $payroll->tanggalCair($pekerjaan, $akhirPertama)->toDateString());
        $this->assertSame('2026-01-26', $periodeKedua->toDateString());
        $this->assertSame('2026-02-25', $akhirKedua->toDateString());
        $this->assertSame('2026-03-02', $payroll->tanggalCair($pekerjaan, $akhirKedua)->toDateString());
    }

    public function test_boundary_week_bonus_uses_full_week_and_is_counted_only_in_period_of_sunday(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'sistem_gajian' => 'dua_mingguan',
            'cutoff_1' => 15,
        ]);
        $this->buatAbsensi($user, $pekerjaan, '2026-01-14', 'sakit');
        $this->buatAbsensi($user, $pekerjaan, '2026-01-16', 'masuk');
        $payroll = app(PayrollService::class);

        $hasilPeriodeSebelum = $payroll->hitung($pekerjaan, '2026-01-01', '2026-01-15');
        $rincianPeriodeDenganMinggu = $payroll->rincian($pekerjaan, '2026-01-16', '2026-01-31');

        $this->assertSame(0, $hasilPeriodeSebelum['bonus']);
        $this->assertSame(0, $rincianPeriodeDenganMinggu['hasil']['bonus']);
        $this->assertSame(1, $rincianPeriodeDenganMinggu['hasil']['detail']['minggu_hangus']);
        $this->assertSame([
            ['tanggal' => '2026-01-14', 'status' => 'sakit'],
        ], $rincianPeriodeDenganMinggu['mingguan'][0]['penyebab_hangus']);
        $this->assertSame('hangus', $rincianPeriodeDenganMinggu['mingguan'][0]['status']);
    }

    public function test_week_crossing_month_is_calculated_whole_and_bonus_needs_a_masuk_day(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'bonus' => 50000,
        ]);
        $this->buatAbsensi($user, $pekerjaan, '2026-01-26', 'masuk');
        $this->buatAbsensi($user, $pekerjaan, '2026-02-01', 'libur');
        $payroll = app(PayrollService::class);

        [$mulai, $selesai] = $payroll->periode($pekerjaan, '2026-01-31');
        $hasil = $payroll->hitung($pekerjaan, $mulai, $selesai);
        $pekerjaanTanpaMasuk = $this->buatPekerjaan($user, ['nama' => 'Hanya Libur']);
        $this->buatAbsensi($user, $pekerjaanTanpaMasuk, '2026-01-26', 'libur');
        $hasilTanpaMasuk = $payroll->hitung($pekerjaanTanpaMasuk, '2026-01-26', '2026-02-01');

        $this->assertSame('2026-01-26', $mulai->toDateString());
        $this->assertSame('2026-02-01', $selesai->toDateString());
        $this->assertSame(50000, $hasil['bonus']);
        $this->assertSame(0, $hasilTanpaMasuk['bonus']);
    }

    public function test_hourly_night_shift_null_shift_paid_sickness_and_daily_breakdown_reconcile(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'hitungan' => 'per_jam',
            'gaji' => 12345,
            'bonus' => 0,
            'tarif_lembur' => 7777,
        ]);
        $shiftMalam = Shift::create([
            'pekerjaan_id' => $pekerjaan->id,
            'nama' => 'Malam',
            'jam_mulai' => '22:00',
            'jam_selesai' => '06:00',
        ]);
        Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'shift_id' => $shiftMalam->id,
            'jam_lembur' => 1.5,
            'dibayar' => false,
        ]);
        $this->buatAbsensi($user, $pekerjaan, '2026-11-24', 'masuk');
        Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-11-25',
            'status' => 'sakit',
            'jam_lembur' => 0,
            'dibayar' => true,
        ]);

        $rincian = app(PayrollService::class)->rincian($pekerjaan, '2026-11-23', '2026-11-29');
        $pokokHarian = array_sum(array_column($rincian['harian'], 'kontribusi_pokok'));
        $lemburHarian = array_sum(array_column($rincian['harian'], 'kontribusi_lembur'));

        $this->assertSame(24.0, $rincian['hasil']['detail']['jam_kerja_dibayar']);
        $this->assertSame(296280, $rincian['hasil']['gaji_pokok']);
        $this->assertSame(11666, $rincian['hasil']['lembur']);
        $this->assertSame($rincian['hasil']['gaji_pokok'], $pokokHarian);
        $this->assertSame($rincian['hasil']['lembur'], $lemburHarian);
        $this->assertSame(
            $rincian['hasil']['total'],
            $pokokHarian + $lemburHarian + $rincian['hasil']['bonus']
        );
    }

    public function test_monthly_salary_is_divided_by_pay_period_and_daily_rows_sum_to_the_same_total(): void
    {
        $user = User::factory()->create();
        $payroll = app(PayrollService::class);

        foreach ([
            ['mingguan', '2026-11-23', '2026-11-29', 25000],
            ['dua_mingguan', '2026-11-16', '2026-11-30', 50001],
            ['bulanan', '2026-11-01', '2026-11-30', 100001],
        ] as [$sistem, $mulai, $selesai, $diharapkan]) {
            $pekerjaan = $this->buatPekerjaan($user, [
                'nama' => 'Gaji '.$sistem,
                'hitungan' => 'per_bulan',
                'gaji' => 100001,
                'sistem_gajian' => $sistem,
            ]);
            $rincian = $payroll->rincian($pekerjaan, $mulai, $selesai);

            $this->assertSame($diharapkan, $rincian['hasil']['gaji_pokok']);
            $this->assertSame(
                $rincian['hasil']['gaji_pokok'],
                array_sum(array_column($rincian['harian'], 'kontribusi_pokok'))
            );
        }
    }

    private function buatAbsensi(User $user, Pekerjaan $pekerjaan, string $tanggal, string $status): Absensi
    {
        return Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => $tanggal,
            'status' => $status,
            'jam_lembur' => 0,
            'alasan' => in_array($status, ['sakit', 'izin'], true) ? 'Alasan uji' : null,
            'dibayar' => false,
        ]);
    }

    private function buatPekerjaan(User $user, array $atribut = []): Pekerjaan
    {
        return Pekerjaan::create(array_merge([
            'user_id' => $user->id,
            'nama' => 'Pekerjaan uji',
            'jenis' => 'sampingan',
            'hitungan' => 'per_hari',
            'gaji' => 100000,
            'tarif_lembur' => 10000,
            'bonus' => 50000,
            'sistem_gajian' => 'mingguan',
            'cutoff_1' => null,
            'cair_mode' => 'tanggal_tetap',
            'cair_tanggal_1' => 15,
            'cair_tanggal_2' => 30,
            'cair_jeda_hari' => 0,
            'warna' => '#0f766e',
            'aktif' => true,
        ], $atribut));
    }

    private function buatSlip(
        User $user,
        Pekerjaan $pekerjaan,
        string $periodeMulai,
        string $periodeSelesai,
        string $tanggalCair,
    ): Slip {
        return Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => 'SG/'.str_replace('-', '', $periodeMulai).'/'.$pekerjaan->id,
            'periode_mulai' => $periodeMulai,
            'periode_selesai' => $periodeSelesai,
            'tanggal_cair' => $tanggalCair,
            'gaji_pokok' => 100000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 100000,
            'status' => 'ngegantung',
        ]);
    }
}
