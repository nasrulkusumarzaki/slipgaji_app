<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Slip;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AbsensiMassalTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_and_backfill_skip_sundays_and_existing_attendance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);
        $absensiSebelumnya = Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-12-02',
            'status' => 'libur',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $params = [
            'pekerjaan_id' => $pekerjaan->id,
            'mulai' => '2026-12-01',
            'selesai' => '2026-12-14',
            'status' => 'masuk',
            'skip_sundays' => true,
        ];

        $this->actingAs($user)
            ->get('/absensi/massal?'.http_build_query($params))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Absensi/Massal')
                ->where('preview.dibuat', 11)
                ->where('preview.dilewati', 3)
                ->where('preview.ditimpa', 0)
            );

        $this->actingAs($user)
            ->post('/absensi/massal', $params)
            ->assertRedirect('/absensi/massal')
            ->assertSessionHas('success', 'Absensi massal selesai: 11 dibuat, 3 dilewati, 0 ditimpa.');

        $this->assertDatabaseCount('absensis', 12);
        $this->assertSame('libur', $absensiSebelumnya->fresh()->status);
        $this->assertTrue(Absensi::query()
            ->where('pekerjaan_id', $pekerjaan->id)
            ->whereDate('tanggal', '2026-12-03')
            ->where('status', 'masuk')
            ->exists());
        $this->assertFalse(Absensi::query()
            ->where('pekerjaan_id', $pekerjaan->id)
            ->whereDate('tanggal', '2026-12-06')
            ->exists());
    }

    public function test_mass_backfill_can_overwrite_and_warns_without_changing_cair_slip(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);
        $absensi = Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-12-08',
            'status' => 'libur',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slipCair = Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => 'SG/202612/0001/07',
            'periode_mulai' => '2026-12-07',
            'periode_selesai' => '2026-12-13',
            'tanggal_cair' => '2026-12-14',
            'gaji_pokok' => 900000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 900000,
            'status' => 'cair',
        ]);

        $this->actingAs($user)
            ->get('/absensi/massal?'.http_build_query([
                'pekerjaan_id' => $pekerjaan->id,
                'mulai' => '2026-12-08',
                'selesai' => '2026-12-08',
                'status' => 'masuk',
                'timpa' => true,
            ]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preview.dibuat', 0)
                ->where('preview.dilewati', 0)
                ->where('preview.ditimpa', 1)
                ->where('preview.peringatan_slip_cair', true)
            );

        $this->actingAs($user)
            ->post('/absensi/massal', [
                'pekerjaan_id' => $pekerjaan->id,
                'mulai' => '2026-12-08',
                'selesai' => '2026-12-08',
                'status' => 'masuk',
                'jam_lembur' => 2,
                'timpa' => true,
            ])
            ->assertRedirect('/absensi/massal')
            ->assertSessionHas('warning', 'Slip periode ini sudah Cair, hitungan tidak berubah.');

        $this->assertSame('masuk', $absensi->fresh()->status);
        $this->assertSame(2.0, (float) $absensi->fresh()->jam_lembur);
        $this->assertSame(900000, $slipCair->fresh()->total);
        $this->assertSame('cair', $slipCair->fresh()->status);
    }

    public function test_mass_backfill_rejects_long_ranges_and_jobs_not_owned_by_the_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner);

        $this->actingAs($owner)
            ->from('/absensi/massal')
            ->post('/absensi/massal', [
                'pekerjaan_id' => $pekerjaan->id,
                'mulai' => '2026-10-01',
                'selesai' => '2026-12-02',
                'status' => 'masuk',
            ])
            ->assertSessionHasErrors('selesai');

        $this->actingAs($otherUser)
            ->post('/absensi/massal', [
                'pekerjaan_id' => $pekerjaan->id,
                'mulai' => '2026-12-01',
                'selesai' => '2026-12-02',
                'status' => 'masuk',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('absensis', 0);
    }

    private function buatPekerjaan(User $user): Pekerjaan
    {
        return Pekerjaan::create([
            'user_id' => $user->id,
            'nama' => 'Pabrik',
            'jenis' => 'utama',
            'hitungan' => 'per_hari',
            'gaji' => 120000,
            'tarif_lembur' => 20000,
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
}
