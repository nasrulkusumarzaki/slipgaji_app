<?php

namespace App\Console\Commands;

use App\Models\Pekerjaan;
use App\Models\Pengingat;
use App\Models\Shift;
use App\Models\Slip;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:bersihkan {--force : Hapus tanpa konfirmasi, termasuk di production}')]
#[Description('Menghapus akun demo beserta seluruh datanya')]
class BersihkanDemo extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Perintah ditolak di production tanpa opsi --force.');

            return self::FAILURE;
        }

        $demoUser = User::query()->where('email', 'demo@slipgaji.test')->first();
        if (! $demoUser) {
            $this->info('Akun demo tidak ditemukan. Tidak ada data yang dihapus.');

            return self::SUCCESS;
        }

        $pekerjaanIds = Pekerjaan::query()->where('user_id', $demoUser->id)->select('id');
        $jumlah = [
            ['Jenis data', 'Jumlah'],
            ['Pengguna demo', 1],
            ['Pekerjaan', Pekerjaan::query()->where('user_id', $demoUser->id)->count()],
            ['Shift', Shift::query()->whereIn('pekerjaan_id', $pekerjaanIds)->count()],
            ['Absensi', $demoUser->absensis()->count()],
            ['Slip', Slip::withTrashed()->where('user_id', $demoUser->id)->count()],
            ['Pengingat', Pengingat::query()->where('user_id', $demoUser->id)->count()],
        ];
        $this->table($jumlah[0], array_slice($jumlah, 1));

        if (! $this->option('force') && ! $this->confirm('Hapus akun demo beserta seluruh datanya?', false)) {
            $this->warn('Penghapusan dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($demoUser): void {
            $demoUser->delete();
        });

        $this->info('Akun demo dan seluruh datanya berhasil dihapus.');

        return self::SUCCESS;
    }
}
