<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\Slip;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BersihkanDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_force_removes_only_demo_user_and_cascades_its_data(): void
    {
        $demo = User::factory()->create(['email' => 'demo@slipgaji.test']);
        $pekerjaanDemo = $this->buatPekerjaan($demo, 'Demo');
        $shiftDemo = $pekerjaanDemo->shifts()->create([
            'nama' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
        ]);
        Absensi::create([
            'user_id' => $demo->id,
            'pekerjaan_id' => $pekerjaanDemo->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'shift_id' => $shiftDemo->id,
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        Slip::create($this->atributSlip($demo, $pekerjaanDemo));
        Pengingat::create([
            'user_id' => $demo->id,
            'tipe' => 'lupa_absen',
            'pesan' => 'Pengingat demo',
            'tanggal' => '2026-11-23',
        ]);

        $userLain = User::factory()->create();
        $pekerjaanLain = $this->buatPekerjaan($userLain, 'Nyata');
        $shiftLain = $pekerjaanLain->shifts()->create([
            'nama' => 'Malam',
            'jam_mulai' => '22:00',
            'jam_selesai' => '06:00',
        ]);
        $absensiLain = Absensi::create([
            'user_id' => $userLain->id,
            'pekerjaan_id' => $pekerjaanLain->id,
            'tanggal' => '2026-11-23',
            'status' => 'masuk',
            'shift_id' => $shiftLain->id,
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slipLain = Slip::create($this->atributSlip($userLain, $pekerjaanLain));
        $pengingatLain = Pengingat::create([
            'user_id' => $userLain->id,
            'tipe' => 'lupa_absen',
            'pesan' => 'Pengingat nyata',
            'tanggal' => '2026-11-23',
        ]);

        $this->artisan('demo:bersihkan', ['--force' => true])->assertExitCode(0);

        $this->assertModelMissing($demo);
        $this->assertModelMissing($pekerjaanDemo);
        $this->assertModelMissing($shiftDemo);
        $this->assertDatabaseMissing('absensis', ['user_id' => $demo->id]);
        $this->assertDatabaseMissing('slips', ['user_id' => $demo->id]);
        $this->assertDatabaseMissing('pengingats', ['user_id' => $demo->id]);
        $this->assertModelExists($userLain);
        $this->assertModelExists($pekerjaanLain);
        $this->assertModelExists($shiftLain);
        $this->assertModelExists($absensiLain);
        $this->assertModelExists($slipLain);
        $this->assertModelExists($pengingatLain);
    }

    public function test_demo_cleanup_requires_confirmation_and_preserves_data_when_cancelled(): void
    {
        $demo = User::factory()->create(['email' => 'demo@slipgaji.test']);
        $this->buatPekerjaan($demo, 'Demo');

        $this->artisan('demo:bersihkan')
            ->expectsOutputToContain('Pekerjaan')
            ->expectsConfirmation('Hapus akun demo beserta seluruh datanya?', 'no')
            ->assertExitCode(0);

        $this->assertModelExists($demo);
        $this->assertDatabaseCount('pekerjaans', 1);
    }

    public function test_production_cleanup_is_refused_without_force(): void
    {
        $this->app->instance('env', 'production');
        $demo = User::factory()->create(['email' => 'demo@slipgaji.test']);

        $this->artisan('demo:bersihkan')->assertExitCode(1);

        $this->assertModelExists($demo);
    }

    public function test_database_seeder_skips_demo_data_in_production(): void
    {
        $this->app->instance('env', 'production');

        app(DatabaseSeeder::class)->run();

        $this->assertDatabaseEmpty('users');
    }

    private function buatPekerjaan(User $user, string $nama): Pekerjaan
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

    private function atributSlip(User $user, Pekerjaan $pekerjaan): array
    {
        return [
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => sprintf('SG/202611/%04d/23', $pekerjaan->id),
            'periode_mulai' => '2026-11-23',
            'periode_selesai' => '2026-11-29',
            'tanggal_cair' => '2026-12-29',
            'gaji_pokok' => 100000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 100000,
            'status' => 'ngegantung',
        ];
    }
}
