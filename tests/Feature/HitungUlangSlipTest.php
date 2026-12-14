<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Slip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HitungUlangSlipTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_dry_run_reports_differences_without_changing_slips(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $user = User::factory()->create();
        $pekerjaanNgegantung = $this->buatPekerjaan($user, 'Pending');
        $pekerjaanCair = $this->buatPekerjaan($user, 'Sudah Cair');
        $this->buatAbsensi($user, $pekerjaanNgegantung, '2026-11-23');
        $this->buatAbsensi($user, $pekerjaanCair, '2026-11-23');
        $slipNgegantung = $this->buatSlip($user, $pekerjaanNgegantung, 'ngegantung', 1);
        $slipCair = $this->buatSlip($user, $pekerjaanCair, 'cair', 1);

        $this->artisan('slip:hitung-ulang', ['--user' => $user->id])
            ->expectsTable(
                ['Status', 'Nomor slip', 'Total lama', 'Total baru', 'Selisih'],
                [
                    ['Ngegantung', $slipNgegantung->nomor, 1, 150000, 149999],
                    ['Cair (tidak diubah)', $slipCair->nomor, 1, 150000, 149999],
                ]
            )
            ->assertExitCode(0);

        $this->assertSame(1, $slipNgegantung->fresh()->total);
        $this->assertSame(1, $slipCair->fresh()->total);
        $this->assertSame(2, Slip::query()->count());
    }

    public function test_apply_rebuilds_only_different_pending_slips_and_preserves_paid_slips(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $user = User::factory()->create();
        $pendingJob = $this->buatPekerjaan($user, 'Pending');
        $paidJob = $this->buatPekerjaan($user, 'Sudah Cair');
        $this->buatAbsensi($user, $pendingJob, '2026-11-23');
        $this->buatAbsensi($user, $paidJob, '2026-11-23');
        $pendingSlip = $this->buatSlip($user, $pendingJob, 'ngegantung', 1);
        $paidSlip = $this->buatSlip($user, $paidJob, 'cair', 1);

        $this->artisan('slip:hitung-ulang', [
            '--user' => $user->id,
            '--terapkan' => true,
        ])->assertExitCode(0);

        $slipBaru = Slip::query()->where('pekerjaan_id', $pendingJob->id)->firstOrFail();
        $this->assertNotSame($pendingSlip->id, $slipBaru->id);
        $this->assertSame(150000, $slipBaru->total);
        $this->assertSame('cair', $paidSlip->fresh()->status);
        $this->assertSame(1, $paidSlip->fresh()->total);
    }

    public function test_job_filter_rejects_a_job_owned_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner, 'Rahasia');

        $this->artisan('slip:hitung-ulang', [
            '--user' => $otherUser->id,
            '--pekerjaan' => $pekerjaan->id,
        ])->assertExitCode(1);
    }

    private function buatPekerjaan(User $user, string $nama = 'Pekerjaan uji'): Pekerjaan
    {
        return Pekerjaan::create([
            'user_id' => $user->id,
            'nama' => $nama,
            'jenis' => 'sampingan',
            'hitungan' => 'per_hari',
            'gaji' => 100000,
            'tarif_lembur' => 10000,
            'bonus' => 50000,
            'sistem_gajian' => 'mingguan',
            'cutoff_1' => null,
            'cair_mode' => 'jeda_hari',
            'cair_tanggal_1' => null,
            'cair_tanggal_2' => null,
            'cair_jeda_hari' => 30,
            'warna' => '#0f766e',
            'aktif' => true,
        ]);
    }

    private function buatAbsensi(User $user, Pekerjaan $pekerjaan, string $tanggal): void
    {
        Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => $tanggal,
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
    }

    private function buatSlip(User $user, Pekerjaan $pekerjaan, string $status, int $total): Slip
    {
        return Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => sprintf('SG/202611/%04d/23', $pekerjaan->id),
            'periode_mulai' => '2026-11-23',
            'periode_selesai' => '2026-11-29',
            'tanggal_cair' => '2026-12-30',
            'gaji_pokok' => $total,
            'lembur' => 0,
            'bonus' => 0,
            'total' => $total,
            'status' => $status,
        ]);
    }
}
