<?php

namespace App\Console\Commands;

use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\User;
use App\Notifications\PengingatPush as NotifikasiPengingatPush;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pengingat:proses')]
#[Description('Membuat pengingat harian dan mengirim push sesuai pengaturan pengguna')]
class ProsesPengingat extends Command
{
    public function handle(): int
    {
        $sekarang = CarbonImmutable::now('Asia/Jakarta');
        $tanggal = $sekarang->toDateString();
        $besok = $sekarang->addDay()->toDateString();

        foreach (User::query()->get() as $user) {
            if ($this->sudahWaktunya($sekarang, (string) $user->jam_notif_gajian)) {
                $this->buatPengingatGajian($user, $tanggal, $besok);
            }

            if ($this->sudahWaktunya($sekarang, (string) $user->jam_notif_absen)) {
                $this->buatPengingatAbsen($user, $tanggal);
            }
        }

        $this->kirimPushYangMemenuhiSyarat($sekarang);

        return self::SUCCESS;
    }

    private function buatPengingatGajian(User $user, string $tanggal, string $besok): void
    {
        $slipsBesok = $user->slips()
            ->with('pekerjaan')
            ->where('status', 'ngegantung')
            ->whereDate('tanggal_cair', $besok)
            ->get();

        foreach ($slipsBesok as $slip) {
            $this->buatPengingat(
                $user,
                $slip->id,
                'gajian_h1',
                "Gaji {$slip->pekerjaan->nama} cair besok",
                'Gaji cair besok',
                $besok,
                route('slip.show', $slip, false),
            );
        }

        $slipsHariIni = $user->slips()
            ->with('pekerjaan')
            ->whereDate('tanggal_cair', $tanggal)
            ->get();

        foreach ($slipsHariIni as $slip) {
            $this->buatPengingat(
                $user,
                $slip->id,
                'gajian_hari_ini',
                "Gaji {$slip->pekerjaan->nama} cair hari ini",
                'Gaji cair hari ini',
                $tanggal,
                route('slip.show', $slip, false),
            );
        }
    }

    private function buatPengingatAbsen(User $user, string $tanggal): void
    {
        $pekerjaanBelumDiisi = $user->pekerjaans()
            ->where('aktif', true)
            ->where('sistem_gajian', '!=', 'langsung_cair')
            ->get()
            ->contains(fn (Pekerjaan $pekerjaan): bool => ! $pekerjaan->absensis()
                ->whereDate('tanggal', $tanggal)
                ->exists());

        if (! $pekerjaanBelumDiisi) {
            return;
        }

        $pesan = 'Kamu belum mencatat absensi untuk pekerjaan hari ini.';
        $this->buatPengingat(
            $user,
            null,
            'lupa_absen',
            $pesan,
            'Jangan lupa absensi',
            $tanggal,
            '/absensi?tanggal='.$tanggal,
        );
    }

    private function buatPengingat(
        User $user,
        ?int $slipId,
        string $tipe,
        string $pesan,
        string $judul,
        string $tanggal,
        string $url,
    ): Pengingat {
        $identitas = [
            'user_id' => $user->id,
            'tipe' => $tipe,
            'pesan' => $pesan,
        ];
        $pengingat = Pengingat::query()
            ->where($identitas)
            ->whereDate('tanggal', $tanggal)
            ->first();

        if ($pengingat) {
            if (! $pengingat->judul || ! $pengingat->url) {
                $pengingat->forceFill(['judul' => $judul, 'url' => $url])->save();
            }

            return $pengingat;
        }

        $pengingat = Pengingat::firstOrCreate($identitas + [
            'tanggal' => CarbonImmutable::parse($tanggal, 'Asia/Jakarta')->startOfDay(),
        ], [
            'slip_id' => $slipId,
            'judul' => $judul,
            'url' => $url,
        ]);

        if (! $pengingat->judul || ! $pengingat->url) {
            $pengingat->forceFill(['judul' => $judul, 'url' => $url])->save();
        }

        return $pengingat;
    }

    private function kirimPushYangMemenuhiSyarat(CarbonImmutable $sekarang): void
    {
        $pengingats = Pengingat::query()
            ->with('user')
            ->whereNull('dikirim_at')
            ->where('created_at', '>=', $sekarang->subHours(48))
            ->get();

        foreach ($pengingats as $pengingat) {
            $user = $pengingat->user;

            if (! $user || ! $user->notif_push || ! $this->jenisNotifikasiAktif($user, $pengingat->tipe)) {
                continue;
            }

            if (! $this->sudahWaktunya($sekarang, $this->jamUntuk($user, $pengingat->tipe))) {
                continue;
            }

            $tanggalDibuat = $pengingat->created_at->setTimezone('Asia/Jakarta');
            $waktuNotifikasi = $tanggalDibuat->startOfDay()
                ->setTimeFromTimeString($this->jamUntuk($user, $pengingat->tipe));

            if ($sekarang->greaterThan($waktuNotifikasi->addHours(6)) || ! $user->pushSubscriptions()->exists()) {
                continue;
            }

            $user->notify(new NotifikasiPengingatPush(
                $pengingat->judul ?: 'Pengingat Slip Gaji',
                $pengingat->pesan,
                $pengingat->url ?: '/notifikasi',
                $pengingat->tipe,
                'pengingat-'.$pengingat->id,
            ));

            $pengingat->forceFill(['dikirim_at' => $sekarang])->save();
        }
    }

    private function sudahWaktunya(CarbonImmutable $sekarang, string $jam): bool
    {
        return $sekarang->greaterThanOrEqualTo($sekarang->startOfDay()->setTimeFromTimeString($jam));
    }

    private function jenisNotifikasiAktif(User $user, string $tipe): bool
    {
        return match ($tipe) {
            'gajian_h1', 'gajian_hari_ini', 'cek_gaji' => $user->notif_gajian,
            'lupa_absen' => $user->notif_absen,
            default => false,
        };
    }

    private function jamUntuk(User $user, string $tipe): string
    {
        return $tipe === 'lupa_absen'
            ? (string) $user->jam_notif_absen
            : (string) $user->jam_notif_gajian;
    }
}
