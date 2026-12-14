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
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ShiftAbsensiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_night_shift_and_deleting_it_keeps_absensi(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);

        $this->actingAs($user)
            ->post(route('pekerjaan.shift.store', $pekerjaan), [
                'nama' => 'Malam',
                'jam_mulai' => '22:00',
                'jam_selesai' => '06:00',
            ])
            ->assertRedirect(route('pekerjaan.edit', $pekerjaan, false));

        $shift = Shift::where('pekerjaan_id', $pekerjaan->id)->firstOrFail();
        $this->assertSame('22:00', substr($shift->jam_mulai, 0, 5));
        $this->assertSame('06:00', substr($shift->jam_selesai, 0, 5));
        $this->assertSame(8.0, $shift->durasiJam());

        $this->actingAs($user)
            ->get('/absensi')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Absensi/Index')
                ->where('pekerjaans.0.shifts.0.nama', 'Malam')
            );

        $this->actingAs($user)
            ->post(route('pekerjaan.shift.store', $pekerjaan), [
                'nama' => 'Shift tidak valid',
                'jam_mulai' => '25:00',
                'jam_selesai' => '06:00',
            ])
            ->assertSessionHasErrors('jam_mulai');

        $absensi = Absensi::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-12-01 00:00:00',
            'status' => 'masuk',
            'shift_id' => $shift->id,
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);

        $this->actingAs($user)
            ->delete(route('shift.destroy', $shift))
            ->assertRedirect(route('pekerjaan.edit', $pekerjaan, false));

        $this->assertDatabaseMissing('shifts', ['id' => $shift->id]);
        $this->assertNull($absensi->fresh()->shift_id);
    }

    public function test_user_cannot_create_or_delete_another_users_shift(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner);
        $shift = $pekerjaan->shifts()->create([
            'nama' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
        ]);

        $this->actingAs($otherUser)
            ->post(route('pekerjaan.shift.store', $pekerjaan), [
                'nama' => 'Malam',
                'jam_mulai' => '22:00',
                'jam_selesai' => '06:00',
            ])
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->delete(route('shift.destroy', $shift))
            ->assertForbidden();

        $this->assertDatabaseCount('shifts', 1);
    }

    public function test_absensi_index_only_shows_active_jobs_owned_by_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $sampingan = $this->buatPekerjaan($user, ['nama' => 'Sampingan', 'jenis' => 'sampingan']);
        $utama = $this->buatPekerjaan($user, ['nama' => 'Utama', 'jenis' => 'utama']);
        $this->buatPekerjaan($user, ['nama' => 'Nonaktif', 'aktif' => false]);
        $this->buatPekerjaan($otherUser, ['nama' => 'Milik orang lain']);
        $utama->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-12-01',
            'status' => 'libur',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);

        $this->actingAs($user)
            ->get('/absensi?tanggal=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Absensi/Index')
                ->where('tanggal', '2026-12-01')
                ->has('pekerjaans', 2)
                ->where('pekerjaans.0.id', $utama->id)
                ->where('pekerjaans.1.id', $sampingan->id)
                ->where('pekerjaans.0.absensi.status', 'libur')
                ->missing('pekerjaans.2')
            );

    }

    public function test_saving_absensi_rebuilds_only_pending_slip_and_keeps_cair_slips_unchanged(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['bonus' => 50000]);
        $shift = $pekerjaan->shifts()->create([
            'nama' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
        ]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-18',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $absensiYangDiubah = $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-25',
            'status' => 'masuk',
            'shift_id' => $shift->id,
            'jam_lembur' => 2,
            'dibayar' => false,
        ]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-26',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slipCair = $this->buatSlip($user, $pekerjaan, '2026-11-16', '2026-11-22', 'cair', '2026-11-25');
        $slipNgegantung = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-29');

        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser, ['nama' => 'Pekerjaan lain']);
        $slipOrangLain = $this->buatSlip($otherUser, $pekerjaanOrangLain, '2026-11-23', '2026-11-29', 'ngegantung', '2026-11-30');

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => '2026-11-25',
                'status' => 'sakit',
                'alasan' => 'Demam',
                'dibayar' => true,
                'shift_id' => $shift->id,
                'jam_lembur' => 2,
            ])
            ->assertRedirect(route('absensi.index', ['tanggal' => '2026-11-25'], false));

        $absensiYangDiubah->refresh();
        $this->assertSame('sakit', $absensiYangDiubah->status);
        $this->assertSame('Demam', $absensiYangDiubah->alasan);
        $this->assertTrue($absensiYangDiubah->dibayar);
        $this->assertNull($absensiYangDiubah->shift_id);
        $this->assertSame(0.0, (float) $absensiYangDiubah->jam_lembur);

        $slipBaru = Slip::where('pekerjaan_id', $pekerjaan->id)
            ->whereDate('periode_mulai', '2026-11-23')
            ->firstOrFail();
        $this->assertNotSame($slipNgegantung->id, $slipBaru->id);
        $this->assertSame('ngegantung', $slipBaru->status);
        $this->assertSame(200000, $slipBaru->gaji_pokok);
        $this->assertSame(0, $slipBaru->bonus);
        $this->assertSame(1, $slipBaru->detail['minggu_hangus']);

        $this->assertDatabaseHas('slips', [
            'id' => $slipCair->id,
            'status' => 'cair',
            'total' => $slipCair->total,
        ]);
        $this->assertDatabaseHas('slips', [
            'id' => $slipOrangLain->id,
            'status' => 'ngegantung',
        ]);
    }

    public function test_absensi_store_rejects_future_dates_and_missing_sick_reason(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => '2026-12-02',
                'status' => 'libur',
            ])
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => '2026-12-01',
                'status' => 'sakit',
            ])
            ->assertSessionHasErrors('alasan');

        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_user_cannot_record_absensi_for_another_users_job(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner);

        $this->actingAs($otherUser)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => today()->toDateString(),
                'status' => 'libur',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_user_cannot_view_another_users_job_edit_form(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner);

        $this->actingAs($otherUser)
            ->get(route('pekerjaan.edit', $pekerjaan))
            ->assertForbidden();
    }

    public function test_dashboard_estimate_uses_payroll_and_direct_cash_creates_a_paid_slip(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pabrik = $this->buatPekerjaan($user, [
            'nama' => 'Pabrik',
            'jenis' => 'utama',
            'gaji' => 120000,
            'sistem_gajian' => 'dua_mingguan',
            'cutoff_1' => 15,
            'cair_mode' => 'tanggal_tetap',
            'cair_tanggal_1' => 15,
            'cair_tanggal_2' => 30,
            'tarif_lembur' => 20000,
            'bonus' => 0,
        ]);
        $ngelatih = $this->buatPekerjaan($user, [
            'nama' => 'Ngelatih',
            'hitungan' => 'per_pertemuan',
            'sistem_gajian' => 'langsung_cair',
            'tarif_lembur' => 0,
            'bonus' => 0,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('status.berjalan', 0)
            );

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pabrik->id,
                'tanggal' => '2026-12-01',
                'status' => 'masuk',
                'jam_lembur' => 2,
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('status.berjalan', 160000)
                ->where('cards.0.tanggal_absensi_terakhir', '2026-12-01')
            );

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $ngelatih->id,
                'tanggal' => '2026-12-01',
                'status' => 'masuk',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('absensis', [
            'pekerjaan_id' => $ngelatih->id,
            'tanggal' => '2026-12-01 00:00:00',
            'status' => 'masuk',
        ]);
        $this->assertSame(100000, $ngelatih->fresh()->gaji);
        $this->assertSame('per_pertemuan', $ngelatih->fresh()->hitungan);
        $this->assertSame(
            1,
            $ngelatih->fresh()->absensis()
                ->whereDate('tanggal', '>=', '2026-12-01')
                ->whereDate('tanggal', '<=', '2026-12-01')
                ->count()
        );
        $this->assertSame(
            100000,
            app(PayrollService::class)->hitung($ngelatih->fresh(), '2026-12-01', '2026-12-01')['gaji_pokok']
        );
        $this->assertDatabaseHas('slips', [
            'user_id' => $user->id,
            'pekerjaan_id' => $ngelatih->id,
            'status' => 'cair',
            'total' => 100000,
        ]);
    }

    public function test_dashboard_shows_latest_absensi_date_on_each_owned_job_card(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $arsip = $this->buatPekerjaan($user, ['nama' => 'Arsip']);
        $kosong = $this->buatPekerjaan($user, ['nama' => 'Kosong']);
        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser, ['nama' => 'Milik orang lain']);

        $arsip->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-12-04',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $arsip->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-12-02',
            'status' => 'libur',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $pekerjaanOrangLain->absensis()->create([
            'user_id' => $otherUser->id,
            'tanggal' => '2026-12-05',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->has('cards', 2)
                ->where('cards.0.nama', 'Arsip')
                ->where('cards.0.tanggal_absensi_terakhir', '2026-12-04')
                ->where('cards.1.nama', 'Kosong')
                ->where('cards.1.tanggal_absensi_terakhir', null)
            );
    }

    public function test_absensi_rejects_a_shift_from_another_job(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Pekerjaan A']);
        $pekerjaanLain = $this->buatPekerjaan($user, ['nama' => 'Pekerjaan B']);
        $shiftLain = $pekerjaanLain->shifts()->create([
            'nama' => 'Shift lain',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
        ]);

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => today()->toDateString(),
                'status' => 'masuk',
                'shift_id' => $shiftLain->id,
                'jam_lembur' => 0.5,
            ])
            ->assertSessionHasErrors('shift_id');

        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_owner_can_record_masuk_with_a_shift_and_overtime(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);
        $shift = $pekerjaan->shifts()->create([
            'nama' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
        ]);

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => '2026-12-01',
                'status' => 'masuk',
                'shift_id' => $shift->id,
                'jam_lembur' => 1.5,
            ])
            ->assertRedirect(route('absensi.index', ['tanggal' => '2026-12-01'], false));

        $this->assertDatabaseHas('absensis', [
            'pekerjaan_id' => $pekerjaan->id,
            'tanggal' => '2026-12-01 00:00:00',
            'status' => 'masuk',
            'shift_id' => $shift->id,
            'jam_lembur' => 1.5,
        ]);
    }

    public function test_absensi_rejects_overtime_above_twelve_hours(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => today()->toDateString(),
                'status' => 'masuk',
                'jam_lembur' => 12.5,
            ])
            ->assertSessionHasErrors('jam_lembur');

        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_absensi_rejects_overtime_that_is_not_a_half_hour_increment(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);

        $this->actingAs($user)
            ->post('/absensi', [
                'pekerjaan_id' => $pekerjaan->id,
                'tanggal' => today()->toDateString(),
                'status' => 'masuk',
                'jam_lembur' => 1.3,
            ])
            ->assertSessionHasErrors('jam_lembur');

        $this->assertDatabaseCount('absensis', 0);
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
            'bonus' => 0,
            'sistem_gajian' => 'mingguan',
            'cutoff_1' => null,
            'cair_mode' => 'jeda_hari',
            'cair_tanggal_1' => null,
            'cair_tanggal_2' => null,
            'cair_jeda_hari' => 30,
            'warna' => '#0f766e',
            'aktif' => true,
        ], $atribut));
    }

    private function buatSlip(
        User $user,
        Pekerjaan $pekerjaan,
        string $mulai,
        string $selesai,
        string $status,
        string $tanggalCair,
    ): Slip {
        return Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => sprintf('SG/%s/%04d/%s', CarbonImmutable::parse($mulai)->format('Ym'), $pekerjaan->id, CarbonImmutable::parse($mulai)->format('d')),
            'periode_mulai' => $mulai,
            'periode_selesai' => $selesai,
            'tanggal_cair' => $tanggalCair,
            'gaji_pokok' => 100000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 100000,
            'status' => $status,
            'detail' => [],
            'cair_at' => $status === 'cair' ? now() : null,
        ]);
    }
}
