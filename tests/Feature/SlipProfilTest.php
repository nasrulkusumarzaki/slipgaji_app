<?php

namespace Tests\Feature;

use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\Slip;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SlipProfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_delete_paid_and_pending_slips_without_payroll_regenerating_them(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['sistem_gajian' => 'mingguan']);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-16',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slipCair = $this->buatSlip($user, $pekerjaan, '2026-11-16', '2026-11-22', 'cair', '2026-11-23');
        $slipNgegantung = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-15');
        $pengingat = Pengingat::create([
            'user_id' => $user->id,
            'slip_id' => $slipCair->id,
            'tipe' => 'gajian_h1',
            'pesan' => 'Pengingat slip untuk dihapus',
            'tanggal' => '2026-11-22',
        ]);

        $response = $this->actingAs($user)
            ->from(route('slip.index', absolute: false))
            ->delete(route('slip.destroy', $slipCair));
        $response->assertRedirect(route('slip.index', absolute: false))
            ->assertSessionHas('success', 'Slip gaji berhasil dihapus dari riwayat.');

        $this->actingAs($user)
            ->from(route('slip.index', absolute: false))
            ->delete(route('slip.destroy', $slipNgegantung))
            ->assertRedirect(route('slip.index', absolute: false));

        $this->assertNotNull(Slip::withTrashed()->findOrFail($slipCair->id)->deleted_at);
        $this->assertNotNull(Slip::withTrashed()->findOrFail($slipNgegantung->id)->deleted_at);
        $this->assertDatabaseHas('pengingats', ['id' => $pengingat->id, 'slip_id' => null]);

        $this->actingAs($user)
            ->get('/slip')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Index')
                ->has('slips.data', 0)
            );
        $this->assertSame(2, Slip::withTrashed()->count());
    }

    public function test_user_cannot_delete_another_users_slip(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($owner);
        $slip = $this->buatSlip($owner, $pekerjaan, '2026-11-23', '2026-11-29', 'cair', '2026-11-30');

        $this->actingAs($otherUser)
            ->delete(route('slip.destroy', $slip))
            ->assertForbidden();

        $this->assertNull(Slip::findOrFail($slip->id)->deleted_at);
    }

    public function test_slip_history_is_scoped_to_the_owner_and_filters_by_job_and_status(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Toko']);
        $pekerjaanLain = $this->buatPekerjaan($user, ['nama' => 'Kantor']);
        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser, ['nama' => 'Pekerjaan rahasia']);
        $slip = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20');
        $this->buatSlip($user, $pekerjaanLain, '2026-11-16', '2026-11-22', 'cair', '2026-11-30');
        $this->buatSlip($otherUser, $pekerjaanOrangLain, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20');

        $this->actingAs($user)
            ->get('/slip?pekerjaan='.$pekerjaan->id.'&status=ngegantung')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Index')
                ->where('filter.pekerjaan', $pekerjaan->id)
                ->where('filter.status', 'ngegantung')
                ->has('slips.data', 1)
                ->where('slips.data.0.id', $slip->id)
                ->where('slips.data.0.nama_pekerjaan', 'Toko')
            );

        $this->actingAs($user)
            ->get('/slip?pekerjaan='.$pekerjaanOrangLain->id)
            ->assertForbidden();
    }

    public function test_monthly_summary_uses_period_end_and_only_counts_the_current_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Gudang']);
        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser, ['nama' => 'Rahasia']);
        $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20', [
            'gaji_pokok' => 800,
            'lembur' => 100,
            'bonus' => 0,
            'total' => 900,
        ]);
        $this->buatSlip($user, $pekerjaan, '2026-10-26', '2026-11-01', 'cair', '2026-11-15', [
            'gaji_pokok' => 400,
            'lembur' => 50,
            'bonus' => 50,
            'total' => 500,
        ]);
        $this->buatSlip($user, $pekerjaan, '2026-10-19', '2026-10-25', 'cair', '2026-10-30', [
            'total' => 250,
        ]);
        $this->buatSlip($otherUser, $pekerjaanOrangLain, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20', [
            'total' => 7000,
        ]);

        $this->actingAs($user)
            ->get('/slip/rekap?bulan=2026-11')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Rekap')
                ->where('bulan', '2026-11')
                ->where('ringkasan.total', 1400)
                ->where('ringkasan.pokok', 1200)
                ->where('ringkasan.lembur', 150)
                ->where('ringkasan.bonus', 50)
                ->where('ringkasan.cair', 500)
                ->where('ringkasan.ngegantung', 900)
                ->where('ringkasan.sebelumnya', 250)
                ->where('ringkasan.selisih', 1150)
                ->has('perPekerjaan', 1)
                ->where('perPekerjaan.0.nama', 'Gudang')
                ->where('perPekerjaan.0.total', 1400)
            );
    }

    public function test_payroll_keeps_rate_snapshots_and_lists_forfeited_week_dates(): void
    {
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, [
            'tarif_lembur' => 12000,
            'bonus' => 40000,
        ]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'jam_lembur' => 1.5,
            'dibayar' => false,
        ]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-26',
            'status' => 'sakit',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);

        $hasil = app(PayrollService::class)->hitung($pekerjaan, '2026-11-23', '2026-11-29');

        $this->assertSame(12000, $hasil['detail']['tarif_lembur']);
        $this->assertSame(40000, $hasil['detail']['tarif_bonus']);
        $this->assertSame(1, $hasil['detail']['minggu_hangus']);
        $this->assertSame([
            ['mulai' => '2026-11-23', 'selesai' => '2026-11-29'],
        ], $hasil['detail']['minggu_hangus_tanggal']);
    }

    public function test_slip_detail_and_pdf_are_authorized_and_pdf_has_expected_filename(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create(['name' => 'Pengguna Uji']);
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Kedai Kopi']);
        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser);
        $slip = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20', [
            'gaji_pokok' => 800000,
            'lembur' => 20000,
            'bonus' => 50000,
            'total' => 870000,
            'detail' => [
                'jumlah_masuk' => 5,
                'jumlah_sakit' => 1,
                'jumlah_izin' => 0,
                'jumlah_libur' => 1,
                'jumlah_alpa' => 0,
                'jam_lembur' => 2,
                'minggu_bonus' => 1,
                'minggu_hangus' => 1,
                'tarif_lembur' => 10000,
                'tarif_bonus' => 50000,
            ],
        ]);
        $slipOrangLain = $this->buatSlip($otherUser, $pekerjaanOrangLain, '2026-11-23', '2026-11-29', 'ngegantung', '2026-12-20');

        $this->actingAs($user)
            ->get('/slip/'.$slip->id)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Show')
                ->where('slip.total', 870000)
                ->where('slip.tarif_lembur', 10000)
                ->where('slip.minggu_hangus', 1)
                ->where('slip.kehadiran.masuk', 5)
            );

        $this->actingAs($user)->get('/slip/'.$slipOrangLain->id)->assertForbidden();
        $this->actingAs($user)->get('/slip/'.$slipOrangLain->id.'/pdf')->assertForbidden();

        $response = $this->actingAs($user)->get('/slip/'.$slip->id.'/pdf');
        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('slip-kedai-kopi-2026-11-23.pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_profile_upload_replaces_local_photo_and_can_set_a_password(): void
    {
        Storage::fake('public');
        $user = User::factory()->create([
            'foto' => 'foto-profil/lama.png',
            'no_hp' => null,
        ]);
        Storage::disk('public')->put('foto-profil/lama.png', 'foto lama');

        $this->actingAs($user)
            ->post('/profil', [
                'nama' => 'Nama Baru',
                'no_hp' => '+62 812-3456-7890',
                'foto' => UploadedFile::fake()->image('baru.jpg'),
                'password' => 'password-baru',
                'password_confirmation' => 'password-baru',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('+62 812-3456-7890', $user->no_hp);
        $this->assertNotSame('foto-profil/lama.png', $user->foto);
        $this->assertTrue(Hash::check('password-baru', $user->password));
        Storage::disk('public')->assertExists($user->foto);
        Storage::disk('public')->assertMissing('foto-profil/lama.png');
    }

    public function test_profile_page_displays_google_photo_and_rejects_invalid_input(): void
    {
        $user = User::factory()->create([
            'foto' => 'https://example.test/avatar.jpg',
        ]);

        $this->actingAs($user)
            ->get('/profil')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Profil/Index')
                ->where('profil.foto', 'https://example.test/avatar.jpg')
                ->where('profil.email', $user->email)
            );

        $this->actingAs($user)
            ->from('/profil')
            ->post('/profil', [
                'nama' => 'Nama',
                'no_hp' => 'telepon-salah',
                'password' => 'baru',
                'password_confirmation' => 'tidak-sama',
            ])
            ->assertSessionHasErrors(['no_hp', 'password'])
            ->assertRedirect('/profil');

        $this->assertSame('https://example.test/avatar.jpg', $user->fresh()->foto);
    }

    public function test_slip_detail_shows_recalculation_trace_and_warns_when_attendance_changed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['bonus' => 0]);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slip = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'cair', '2026-11-30', [
            'gaji_pokok' => 50000,
            'total' => 50000,
        ]);
        $this->assertSame(
            100000,
            app(PayrollService::class)->rincian($pekerjaan, '2026-11-23', '2026-11-29')['hasil']['gaji_pokok']
        );

        $this->actingAs($user)
            ->get('/slip/'.$slip->id)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Show')
                ->where('slip.absensi_berubah', true)
                ->where('slip.selisih_absensi', 50000)
                ->where('slip.cara_hitung.hasil.gaji_pokok', 100000)
                ->where('slip.cara_hitung.harian.0.kontribusi_pokok', 100000)
                ->has('slip.cara_hitung.mingguan', 1)
            );
    }

    public function test_owner_can_record_received_pay_and_filter_the_result_and_other_users_cannot(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Pabrik']);
        $slip = $this->buatSlip($user, $pekerjaan, '2026-11-23', '2026-11-29', 'cair', '2026-11-30', [
            'total' => 1000,
        ]);
        $belumDicek = $this->buatSlip($user, $pekerjaan, '2026-11-16', '2026-11-22', 'ngegantung', '2026-12-20', [
            'total' => 2000,
        ]);
        $slipMasaDepan = $this->buatSlip($user, $pekerjaan, '2026-11-09', '2026-11-15', 'ngegantung', '2026-12-20');
        $pekerjaanOrangLain = $this->buatPekerjaan($otherUser);
        $slipOrangLain = $this->buatSlip($otherUser, $pekerjaanOrangLain, '2026-11-23', '2026-11-29', 'cair', '2026-11-30');

        $this->actingAs($user)
            ->post("/slip/{$slip->id}/diterima", [
                'gaji_diterima' => 900,
                'catatan_selisih' => 'Potongan tidak dikenal',
            ])
            ->assertRedirect("/slip/{$slip->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(900, $slip->fresh()->gaji_diterima);
        $this->assertSame('Potongan tidak dikenal', $slip->fresh()->catatan_selisih);
        $this->assertNotNull($slip->fresh()->dicek_at);

        $this->actingAs($user)
            ->get('/slip?pencocokan=ada_selisih')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Index')
                ->has('slips.data', 1)
                ->where('slips.data.0.selisih', -100)
            );

        $this->actingAs($user)
            ->get('/slip?pencocokan=belum_dicek')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Index')
                ->has('slips.data', 2)
            );

        $this->actingAs($user)
            ->get('/slip/rekap?bulan=2026-11')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Slip/Rekap')
                ->where('ringkasan.total_selisih', -100)
                ->where('ringkasan.belum_dicek', 2)
            );

        $this->actingAs($otherUser)
            ->post("/slip/{$slip->id}/diterima", ['gaji_diterima' => 0])
            ->assertForbidden();
        $this->actingAs($user)
            ->post("/slip/{$slipMasaDepan->id}/diterima", ['gaji_diterima' => 0])
            ->assertForbidden();
        $this->assertNull($slipOrangLain->fresh()->gaji_diterima);
        $this->assertNull($belumDicek->fresh()->gaji_diterima);
    }

    public function test_received_pay_comparison_handles_zero_matching_and_higher_amounts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user);

        foreach ([
            ['2026-11-23', 0, -1000],
            ['2026-11-16', 1000, 0],
            ['2026-11-09', 1200, 200],
        ] as [$mulai, $diterima, $selisih]) {
            $slip = $this->buatSlip($user, $pekerjaan, $mulai, CarbonImmutable::parse($mulai)->addDays(6)->toDateString(), 'cair', '2026-11-30', [
                'total' => 1000,
            ]);

            $this->actingAs($user)
                ->post("/slip/{$slip->id}/diterima", ['gaji_diterima' => $diterima])
                ->assertRedirect("/slip/{$slip->id}");

            $this->actingAs($user)
                ->get("/slip/{$slip->id}")
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('slip.selisih_diterima', $selisih)
                );
        }

        $slip = Slip::query()->where('user_id', $user->id)->firstOrFail();
        $this->actingAs($user)
            ->from("/slip/{$slip->id}")
            ->post("/slip/{$slip->id}/diterima", ['gaji_diterima' => -1])
            ->assertSessionHasErrors('gaji_diterima');
        $this->assertSame(0, $slip->fresh()->gaji_diterima);
    }

    private function buatPekerjaan(User $user, array $atribut = []): Pekerjaan
    {
        return Pekerjaan::create(array_merge([
            'user_id' => $user->id,
            'nama' => 'Pekerjaan Uji',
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
        ], $atribut));
    }

    private function buatSlip(
        User $user,
        Pekerjaan $pekerjaan,
        string $mulai,
        string $selesai,
        string $status,
        string $tanggalCair,
        array $atribut = [],
    ): Slip {
        return Slip::create(array_merge([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => sprintf('SG/%s/%04d/%s', CarbonImmutable::parse($mulai)->format('Ym'), $pekerjaan->id, CarbonImmutable::parse($mulai)->format('d')),
            'periode_mulai' => $mulai,
            'periode_selesai' => $selesai,
            'tanggal_cair' => $tanggalCair,
            'gaji_pokok' => 1000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 1000,
            'status' => $status,
            'detail' => [],
            'cair_at' => $status === 'cair' ? now() : null,
        ], $atribut));
    }
}
