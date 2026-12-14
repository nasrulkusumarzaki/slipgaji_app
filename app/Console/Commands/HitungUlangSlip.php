<?php

namespace App\Console\Commands;

use App\Models\Pekerjaan;
use App\Models\Slip;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('slip:hitung-ulang {--user= : ID atau email pemilik slip} {--pekerjaan= : ID pekerjaan} {--dry-run : Hanya tampilkan perbandingan} {--terapkan : Terapkan perubahan pada slip Ngegantung}')]
#[Description('Membandingkan dan menghitung ulang slip Ngegantung')]
class HitungUlangSlip extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PayrollService $payroll): int
    {
        if ($this->option('dry-run') && $this->option('terapkan')) {
            $this->error('Gunakan --dry-run atau --terapkan, bukan keduanya.');

            return self::FAILURE;
        }

        $userOption = $this->option('user');
        $pekerjaanOption = $this->option('pekerjaan');
        $adaFilterPengguna = $userOption !== null && $userOption !== '';
        $adaFilterPekerjaan = $pekerjaanOption !== null && $pekerjaanOption !== '';
        $user = $adaFilterPengguna
            ? User::query()->whereKey($userOption)->orWhere('email', $userOption)->first()
            : null;
        if ($adaFilterPengguna && ! $user) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        $pekerjaan = $adaFilterPekerjaan ? Pekerjaan::query()->find($pekerjaanOption) : null;
        if ($adaFilterPekerjaan && ! $pekerjaan) {
            $this->error('Pekerjaan tidak ditemukan.');

            return self::FAILURE;
        }
        if ($pekerjaan && $user && (int) $pekerjaan->user_id !== (int) $user->id) {
            $this->error('Pekerjaan bukan milik pengguna yang dipilih.');

            return self::FAILURE;
        }
        if ($pekerjaan && ! $user) {
            $user = $pekerjaan->user;
        }

        $slipsNgegantung = Slip::query()
            ->where('status', 'ngegantung')
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->when($pekerjaan, fn ($query) => $query->where('pekerjaan_id', $pekerjaan->id))
            ->with('pekerjaan')
            ->get();
        $slipsCair = Slip::query()
            ->where('status', 'cair')
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->when($pekerjaan, fn ($query) => $query->where('pekerjaan_id', $pekerjaan->id))
            ->with('pekerjaan')
            ->get();

        $perbedaanNgegantung = $slipsNgegantung->filter(
            fn (Slip $slip): bool => $payroll->hitung($slip->pekerjaan, $slip->periode_mulai, $slip->periode_selesai)['total'] !== $slip->total
        );
        $perbedaanCair = $slipsCair->filter(
            fn (Slip $slip): bool => $payroll->hitung($slip->pekerjaan, $slip->periode_mulai, $slip->periode_selesai)['total'] !== $slip->total
        );

        $baris = collect();
        foreach ($slipsNgegantung as $slip) {
            $baru = $payroll->hitung($slip->pekerjaan, $slip->periode_mulai, $slip->periode_selesai)['total'];
            $baris->push(['Ngegantung', $slip->nomor, $slip->total, $baru, $baru - $slip->total]);
        }
        foreach ($slipsCair as $slip) {
            $baru = $payroll->hitung($slip->pekerjaan, $slip->periode_mulai, $slip->periode_selesai)['total'];
            if ($baru !== $slip->total) {
                $baris->push(['Cair (tidak diubah)', $slip->nomor, $slip->total, $baru, $baru - $slip->total]);
            }
        }

        $this->table(['Status', 'Nomor slip', 'Total lama', 'Total baru', 'Selisih'], $baris);

        $diterapkan = 0;
        if ($this->option('terapkan')) {
            foreach ($perbedaanNgegantung->groupBy('pekerjaan_id') as $pekerjaanId => $slips) {
                $pemilik = $slips->first()->user;
                $dataPencocokan = $slips
                    ->filter(fn (Slip $slip): bool => $slip->gaji_diterima !== null)
                    ->mapWithKeys(fn (Slip $slip): array => [$slip->periode_mulai->toDateString() => [
                        'gaji_diterima' => $slip->gaji_diterima,
                        'catatan_selisih' => $slip->catatan_selisih,
                        'dicek_at' => $slip->dicek_at,
                    ]]);

                DB::transaction(function () use ($slips, $payroll, $pemilik, $pekerjaanId, $dataPencocokan, &$diterapkan): void {
                    foreach ($slips as $slip) {
                        $slip->forceDelete();
                        $diterapkan++;
                    }

                    $payroll->generate($pemilik, (int) $pekerjaanId);

                    foreach ($dataPencocokan as $periodeMulai => $data) {
                        Slip::query()
                            ->where('pekerjaan_id', $pekerjaanId)
                            ->whereDate('periode_mulai', $periodeMulai)
                            ->update($data);
                    }
                });
            }
        }

        $this->newLine();
        $this->info('Slip dicek: '.($slipsNgegantung->count() + $slipsCair->count()));
        $this->info('Slip berbeda: '.($perbedaanNgegantung->count() + $perbedaanCair->count()));
        $this->info('Slip Ngegantung diterapkan: '.$diterapkan);

        return self::SUCCESS;
    }
}
