<?php

namespace App\Http\Controllers;

use App\Models\Pengingat;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotifikasiController extends Controller
{
    public function index(Request $request): Response
    {
        $hariIni = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $kemarin = CarbonImmutable::now('Asia/Jakarta')->subDay()->toDateString();
        $paginasi = $request->user()->pengingats()
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $items = $paginasi->getCollection()->map(function (Pengingat $pengingat) use ($hariIni, $kemarin): array {
            $tanggalDibuat = $pengingat->created_at?->setTimezone('Asia/Jakarta')->toDateString();
            $kelompok = match ($tanggalDibuat) {
                $hariIni => 'hari_ini',
                $kemarin => 'kemarin',
                default => 'sebelumnya',
            };

            $url = $pengingat->url;
            if (! $url && $pengingat->slip_id) {
                $url = route('slip.show', $pengingat->slip_id, false);
            } elseif (! $url && $pengingat->tipe === 'lupa_absen') {
                $url = '/absensi?tanggal='.$pengingat->tanggal->toDateString();
            }

            return [
                'id' => $pengingat->id,
                'tipe' => $pengingat->tipe,
                'judul' => $pengingat->judul ?: 'Pengingat Slip Gaji',
                'pesan' => $pengingat->pesan,
                'url' => $url ?: '/notifikasi',
                'dibaca' => $pengingat->dibaca_at !== null,
                'dibuat_at' => $pengingat->created_at?->toIso8601String(),
                'kelompok' => $kelompok,
            ];
        });

        return Inertia::render('Notifikasi/Index', [
            'kelompok' => [
                'hari_ini' => $items->where('kelompok', 'hari_ini')->values(),
                'kemarin' => $items->where('kelompok', 'kemarin')->values(),
                'sebelumnya' => $items->where('kelompok', 'sebelumnya')->values(),
            ],
            'paginasi' => [
                'tautan_berikutnya' => $paginasi->nextPageUrl(),
                'tautan_sebelumnya' => $paginasi->previousPageUrl(),
            ],
        ]);
    }

    public function baca(Request $request, Pengingat $pengingat): RedirectResponse
    {
        if ((int) $pengingat->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $pengingat->forceFill(['dibaca_at' => now()])->save();
        $url = $pengingat->url;

        if (! $url || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            $url = route('notifikasi.index', absolute: false);
        }

        return redirect()->to($url);
    }

    public function bacaSemua(Request $request): RedirectResponse
    {
        $request->user()->pengingats()->whereNull('dibaca_at')->update(['dibaca_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
