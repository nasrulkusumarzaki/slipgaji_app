<?php

namespace Tests\Feature;

use App\Models\Pekerjaan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PekerjaanTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_a_monthly_job_that_pays_at_month_end(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('pekerjaan.store'), $this->dataPekerjaan([
            'nama' => 'Ngelatih',
            'sistem_gajian' => 'bulanan',
            'cutoff_1' => null,
            'cair_mode' => 'akhir_bulan',
        ]));

        $pekerjaan = Pekerjaan::where('user_id', $user->id)->where('nama', 'Ngelatih')->firstOrFail();

        $response->assertRedirect(route('pekerjaan.index', absolute: false));
        $this->assertSame('bulanan', $pekerjaan->sistem_gajian);
        $this->assertNull($pekerjaan->cutoff_1);
        $this->assertSame('akhir_bulan', $pekerjaan->cair_mode);
        $this->assertNull($pekerjaan->cair_tanggal_1);
        $this->assertNull($pekerjaan->cair_tanggal_2);
    }

    public function test_user_cannot_save_an_unsupported_pay_mode(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from(route('pekerjaan.create'))->post(
            route('pekerjaan.store'),
            $this->dataPekerjaan(['cair_mode' => 'tanggal_fleksibel']),
        );

        $response->assertRedirect(route('pekerjaan.create', absolute: false));
        $response->assertSessionHasErrors('cair_mode');
        $this->assertDatabaseCount('pekerjaans', 0);
    }

    private function dataPekerjaan(array $atribut = []): array
    {
        return array_merge([
            'nama' => 'Pekerjaan Uji',
            'jenis' => 'sampingan',
            'hitungan' => 'per_hari',
            'gaji' => 100000,
            'tarif_lembur' => 0,
            'bonus' => 0,
            'sistem_gajian' => 'bulanan',
            'cutoff_1' => null,
            'cair_mode' => 'tanggal_tetap',
            'cair_tanggal_1' => 15,
            'cair_tanggal_2' => 30,
            'cair_jeda_hari' => 0,
            'warna' => '#0f766e',
            'aktif' => true,
        ], $atribut);
    }
}
