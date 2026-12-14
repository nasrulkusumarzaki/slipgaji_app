<?php

namespace App\Console\Commands;

use App\Models\Pengingat;
use App\Models\Slip;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('slip:harian')]
#[Description('Memperbarui slip dan membuat pengingat harian')]
class SlipHarian extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PayrollService $payroll): int
    {
        $payroll->generate();
        $kemarin = CarbonImmutable::yesterday();
        foreach (Slip::with('pekerjaan')
            ->where('status', 'cair')
            ->whereDate('tanggal_cair', $kemarin->toDateString())
            ->whereNull('gaji_diterima')
            ->get() as $slip) {
            $pesan = "Gaji {$slip->pekerjaan->nama} sudah cair kemarin. Cocokkan dengan yang kamu terima.";

            $identitas = [
                'user_id' => $slip->user_id,
                'tipe' => 'cek_gaji',
                'pesan' => $pesan,
            ];
            $sudahAda = Pengingat::query()
                ->where($identitas)
                ->whereDate('tanggal', $kemarin->toDateString())
                ->exists();

            if (! $sudahAda) {
                Pengingat::firstOrCreate($identitas + [
                    'tanggal' => $kemarin->startOfDay(),
                ], [
                    'slip_id' => $slip->id,
                    'judul' => 'Cocokkan gaji yang diterima',
                    'url' => route('slip.show', $slip, false),
                ]);
            }
        }

        foreach (Pengingat::where('tipe', 'cek_gaji')->whereNull('judul')->get() as $pengingat) {
            if ($pengingat->slip_id) {
                $pengingat->forceFill([
                    'judul' => 'Cocokkan gaji yang diterima',
                    'url' => route('slip.show', $pengingat->slip_id, false),
                ])->save();
            }
        }

        return self::SUCCESS;
    }
}
