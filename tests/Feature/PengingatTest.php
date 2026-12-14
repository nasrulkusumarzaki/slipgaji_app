<?php

namespace Tests\Feature;

use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\Slip;
use App\Models\User;
use App\Notifications\PengingatPush;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Psr7\Request as PushRequest;
use GuzzleHttp\Psr7\Response as PushResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\ReportHandler;
use NotificationChannels\WebPush\WebPushMessage;
use Tests\TestCase;

class PengingatTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_adds_unread_reminders_and_a_pending_slip_due_tomorrow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'demo@slipgaji.test')->firstOrFail();
        $slip = Slip::query()
            ->where('user_id', $user->id)
            ->where('status', 'ngegantung')
            ->whereDate('tanggal_cair', CarbonImmutable::tomorrow()->toDateString())
            ->whereHas('pekerjaan', fn ($query) => $query->where('nama', 'Simulasi H-1'))
            ->firstOrFail();

        $this->assertSame(3, $user->pengingats()->whereNull('dibaca_at')->count());
        $this->assertTrue($user->pengingats()->where('slip_id', $slip->id)->exists());
    }

    public function test_reminder_command_creates_h1_once_and_sends_push_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 07:59:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Pabrik']);
        $slip = $this->buatSlip($user, $pekerjaan);
        $user->updatePushSubscription('https://push.example.test/device/1', 'public-key', 'auth-token');
        Notification::fake();

        $this->artisan('pengingat:proses')->assertExitCode(0);
        $this->assertDatabaseMissing('pengingats', [
            'user_id' => $user->id,
            'tipe' => 'gajian_h1',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));
        $this->artisan('pengingat:proses')->assertExitCode(0);
        $this->artisan('pengingat:proses')->assertExitCode(0);

        $pengingat = Pengingat::query()
            ->where('user_id', $user->id)
            ->where('tipe', 'gajian_h1')
            ->firstOrFail();
        $this->assertSame($slip->id, $pengingat->slip_id);
        $this->assertSame('Gaji cair besok', $pengingat->judul);
        $this->assertSame('/slip/'.$slip->id, $pengingat->url);
        $this->assertNotNull($pengingat->dikirim_at);
        $this->assertSame(1, Pengingat::where('user_id', $user->id)->where('tipe', 'gajian_h1')->count());
        Notification::assertSentToOnce($user, PengingatPush::class);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('pengingat.0.slip_id', $slip->id)
                ->where('pengingatBelumDibaca', 1)
            );
    }

    public function test_lupa_absen_is_created_after_user_time_only_for_jobs_without_attendance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 19:59:00', 'Asia/Jakarta'));
        $userBelumAbsen = User::factory()->create(['jam_notif_absen' => '20:00:00']);
        $pekerjaanBelumAbsen = $this->buatPekerjaan($userBelumAbsen);
        $userSudahAbsen = User::factory()->create(['jam_notif_absen' => '20:00:00']);
        $pekerjaanSudahAbsen = $this->buatPekerjaan($userSudahAbsen);
        $pekerjaanSudahAbsen->absensis()->create([
            'user_id' => $userSudahAbsen->id,
            'tanggal' => '2026-12-01',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);

        $this->artisan('pengingat:proses')->assertExitCode(0);
        $this->assertDatabaseMissing('pengingats', [
            'user_id' => $userBelumAbsen->id,
            'tipe' => 'lupa_absen',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:01:00', 'Asia/Jakarta'));
        $this->artisan('pengingat:proses')->assertExitCode(0);

        $this->assertDatabaseHas('pengingats', [
            'user_id' => $userBelumAbsen->id,
            'tipe' => 'lupa_absen',
            'url' => '/absensi?tanggal=2026-12-01',
        ]);
        $this->assertDatabaseMissing('pengingats', [
            'user_id' => $userSudahAbsen->id,
            'tipe' => 'lupa_absen',
        ]);
    }

    public function test_reminders_are_created_but_push_is_not_sent_when_push_is_disabled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $pushDimatikan = User::factory()->create(['notif_push' => false]);
        $pekerjaanPushDimatikan = $this->buatPekerjaan($pushDimatikan);
        $this->buatSlip($pushDimatikan, $pekerjaanPushDimatikan);
        $pushDimatikan->updatePushSubscription('https://push.example.test/device/disabled', 'public-key', 'auth-token');
        $kategoriDimatikan = User::factory()->create(['notif_gajian' => false]);
        $pekerjaanKategoriDimatikan = $this->buatPekerjaan($kategoriDimatikan);
        $this->buatSlip($kategoriDimatikan, $pekerjaanKategoriDimatikan);
        $kategoriDimatikan->updatePushSubscription('https://push.example.test/device/category-disabled', 'public-key', 'auth-token');
        Notification::fake();

        $this->artisan('pengingat:proses')->assertExitCode(0);

        $this->assertDatabaseHas('pengingats', [
            'user_id' => $pushDimatikan->id,
            'tipe' => 'gajian_h1',
            'dikirim_at' => null,
        ]);
        $this->assertDatabaseHas('pengingats', [
            'user_id' => $kategoriDimatikan->id,
            'tipe' => 'gajian_h1',
            'dikirim_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_notification_page_and_mark_all_read_are_scoped_to_the_owner(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $milikUser = Pengingat::create([
            'user_id' => $user->id,
            'tipe' => 'lupa_absen',
            'judul' => 'Jangan lupa absensi',
            'pesan' => 'Catat absensi hari ini.',
            'url' => '/absensi?tanggal=2026-12-01',
            'tanggal' => '2026-12-01',
        ]);
        $milikUserLain = Pengingat::create([
            'user_id' => $user->id,
            'tipe' => 'gajian_hari_ini',
            'judul' => 'Gaji cair hari ini',
            'pesan' => 'Gaji Pabrik cair hari ini.',
            'url' => '/slip/1',
            'tanggal' => '2026-12-01',
        ]);
        $milikOrangLain = Pengingat::create([
            'user_id' => $otherUser->id,
            'tipe' => 'lupa_absen',
            'judul' => 'Milik pengguna lain',
            'pesan' => 'Rahasia.',
            'url' => '/notifikasi',
            'tanggal' => '2026-12-01',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pengingatBelumDibaca', 2)
            );
        $this->actingAs($user)
            ->get('/notifikasi')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Notifikasi/Index')
                ->has('kelompok.hari_ini', 2)
                ->where('kelompok.hari_ini.0.id', $milikUserLain->id)
            );
        $this->actingAs($user)
            ->post("/notifikasi/{$milikUser->id}/baca")
            ->assertRedirect('/absensi?tanggal=2026-12-01');
        $this->assertNotNull($milikUser->fresh()->dibaca_at);

        $this->actingAs($user)
            ->post('/notifikasi/baca-semua')
            ->assertRedirect();
        $this->assertNotNull($milikUserLain->fresh()->dibaca_at);
        $this->assertNull($milikOrangLain->fresh()->dibaca_at);

        $this->actingAs($user)
            ->post("/notifikasi/{$milikOrangLain->id}/baca")
            ->assertForbidden();
        $this->assertNull($milikOrangLain->fresh()->dibaca_at);
    }

    public function test_user_cannot_remove_or_claim_another_users_push_subscription(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $endpoint = 'https://push.example.test/device/other';
        $otherUser->updatePushSubscription($endpoint, 'public-key', 'auth-token');

        $this->actingAs($user)
            ->delete('/push/langganan', ['endpoint' => $endpoint])
            ->assertForbidden();
        $this->actingAs($user)
            ->post('/push/langganan', [
                'endpoint' => $endpoint,
                'keys' => ['p256dh' => 'new-key', 'auth' => 'new-token'],
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('push_subscriptions', [
            'endpoint' => $endpoint,
            'subscribable_id' => $otherUser->id,
        ]);
    }

    public function test_user_can_register_and_remove_their_own_push_subscription(): void
    {
        $user = User::factory()->create();
        $endpoint = 'https://push.example.test/device/owned';

        $this->actingAs($user)
            ->postJson('/push/langganan', [
                'endpoint' => $endpoint,
                'keys' => ['p256dh' => 'public-key', 'auth' => 'auth-token'],
            ])
            ->assertCreated();
        $this->assertDatabaseHas('push_subscriptions', [
            'endpoint' => $endpoint,
            'subscribable_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->deleteJson('/push/langganan', ['endpoint' => $endpoint])
            ->assertOk();
        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => $endpoint]);
    }

    public function test_expired_push_subscription_is_removed_without_blocking_a_later_report(): void
    {
        $user = User::factory()->create();
        $endpointExpired = 'https://push.example.test/device/expired';
        $endpointValid = 'https://push.example.test/device/valid';
        $user->updatePushSubscription($endpointExpired, 'public-key', 'auth-token');
        $user->updatePushSubscription($endpointValid, 'public-key', 'auth-token');
        $subscriptionExpired = $user->pushSubscriptions()->where('endpoint', $endpointExpired)->firstOrFail();
        $subscriptionValid = $user->pushSubscriptions()->where('endpoint', $endpointValid)->firstOrFail();
        $handler = new ReportHandler(app('events'));
        $message = (new WebPushMessage)->title('Pengingat uji');

        $handler->handleReport(
            new MessageSentReport(new PushRequest('POST', $endpointExpired), new PushResponse(410), false, 'Gone'),
            $subscriptionExpired,
            $message,
        );
        $handler->handleReport(
            new MessageSentReport(new PushRequest('POST', $endpointValid), new PushResponse(201), true),
            $subscriptionValid,
            $message,
        );

        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => $endpointExpired]);
        $this->assertDatabaseHas('push_subscriptions', ['endpoint' => $endpointValid]);
    }

    public function test_user_can_update_notification_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profil/notifikasi', [
                'notif_push' => true,
                'notif_gajian' => false,
                'notif_absen' => true,
                'jam_notif_gajian' => '09:15',
                'jam_notif_absen' => '19:45',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->notif_gajian);
        $this->assertSame('09:15', substr((string) $user->fresh()->jam_notif_gajian, 0, 5));
        $this->assertSame('19:45', substr((string) $user->fresh()->jam_notif_absen, 0, 5));
    }

    public function test_push_test_sends_a_notification_and_is_limited_to_three_requests_per_minute(): void
    {
        config([
            'webpush.vapid.public_key' => 'test-public-key',
            'webpush.vapid.private_key' => 'test-private-key',
        ]);
        $user = User::factory()->create();
        $user->updatePushSubscription('https://push.example.test/device/test', 'public-key', 'auth-token');
        Notification::fake();

        for ($jumlah = 0; $jumlah < 3; $jumlah++) {
            $response = $this->actingAs($user)->postJson('/push/tes');
            $response
                ->assertJson(['message' => 'Notifikasi uji berhasil dikirim.'])
                ->assertOk();
        }

        $this->actingAs($user)->postJson('/push/tes')->assertTooManyRequests();
        Notification::assertSentTimes(PengingatPush::class, 3);
    }

    public function test_daily_command_reminds_the_owner_to_check_pay_received_the_day_after_cair(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $pekerjaan = $this->buatPekerjaan($user, ['nama' => 'Pabrik']);
        $pekerjaan->absensis()->create([
            'user_id' => $user->id,
            'tanggal' => '2026-11-30',
            'status' => 'masuk',
            'jam_lembur' => 0,
            'dibayar' => false,
        ]);
        $slip = Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => 'SG/202611/0001/23',
            'periode_mulai' => '2026-11-23',
            'periode_selesai' => '2026-11-29',
            'tanggal_cair' => '2026-11-30',
            'gaji_pokok' => 100000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 100000,
            'status' => 'cair',
        ]);

        $this->artisan('slip:harian')->assertExitCode(0);

        $pengingat = Pengingat::query()->where('tipe', 'cek_gaji')->firstOrFail();
        $this->assertSame($slip->id, $pengingat->slip_id);
        $this->assertSame(
            'Gaji Pabrik sudah cair kemarin. Cocokkan dengan yang kamu terima.',
            $pengingat->pesan
        );
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pengingat.0.slip_id', $slip->id)
                ->where('pengingat.0.tipe', 'cek_gaji')
            );
    }

    public function test_dashboard_shows_at_most_three_unread_reminders_and_owner_can_mark_one_read(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $pengingat = null;

        for ($i = 1; $i <= 4; $i++) {
            $pengingat = Pengingat::create([
                'user_id' => $user->id,
                'tipe' => 'lupa_absen',
                'pesan' => "Pengingat dummy {$i}",
                'tanggal' => today()->subDays($i)->toDateString(),
            ]);
        }

        $pengingatOrangLain = Pengingat::create([
            'user_id' => $otherUser->id,
            'tipe' => 'lupa_absen',
            'pesan' => 'Pengingat pengguna lain',
            'tanggal' => today()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->has('pengingat', 3)
                ->where('pengingatBelumDibaca', 4)
            );

        $this->actingAs($user)
            ->from('/dashboard')
            ->post("/pengingat/{$pengingat->id}/baca")
            ->assertRedirect('/dashboard');

        $this->assertNotNull($pengingat->fresh()->dibaca_at);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('pengingat', 3)
                ->where('pengingatBelumDibaca', 3)
            );

        $this->actingAs($user)
            ->post("/pengingat/{$pengingatOrangLain->id}/baca")
            ->assertForbidden();
        $this->assertNull($pengingatOrangLain->fresh()->dibaca_at);
    }

    public function test_all_five_bottom_navigation_pages_open_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        foreach (['/dashboard', '/pekerjaan', '/absensi', '/slip', '/profil'] as $path) {
            $this->actingAs($user)->get($path)->assertOk();
        }
    }

    private function buatPekerjaan(User $user, array $atribut = []): Pekerjaan
    {
        return Pekerjaan::create(array_merge([
            'user_id' => $user->id,
            'nama' => 'Pekerjaan Uji',
            'jenis' => 'sampingan',
            'hitungan' => 'per_hari',
            'gaji' => 100000,
            'tarif_lembur' => 0,
            'bonus' => 0,
            'sistem_gajian' => 'mingguan',
            'cutoff_1' => null,
            'cair_mode' => 'jeda_hari',
            'cair_tanggal_1' => null,
            'cair_tanggal_2' => null,
            'cair_jeda_hari' => 1,
            'warna' => '#0f766e',
            'aktif' => true,
        ], $atribut));
    }

    private function buatSlip(User $user, Pekerjaan $pekerjaan): Slip
    {
        return Slip::create([
            'user_id' => $user->id,
            'pekerjaan_id' => $pekerjaan->id,
            'nomor' => sprintf('SG/202611/%04d/23', $pekerjaan->id),
            'periode_mulai' => '2026-11-23',
            'periode_selesai' => '2026-11-29',
            'tanggal_cair' => CarbonImmutable::tomorrow()->toDateString(),
            'gaji_pokok' => 100000,
            'lembur' => 0,
            'bonus' => 0,
            'total' => 100000,
            'status' => 'ngegantung',
            'detail' => [],
            'cair_at' => null,
        ]);
    }
}
