<?php

namespace App\Http\Controllers;

use App\Models\Pengingat;
use App\Models\Slip;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, PayrollService $payroll)
    {
        $user = $request->user();
        $payroll->generate($user);
        $hariIni = CarbonImmutable::today();
        $bulanIni = $hariIni->format('Y-m');

        $slips = Slip::with('pekerjaan')->where('user_id', $user->id)->get();
        $total = (int) $slips->where('status', 'cair')->filter(fn (Slip $slip) => $slip->tanggal_cair->format('Y-m') === $bulanIni
        )->sum('total');
        $ngegantung = (int) $slips->where('status', 'ngegantung')->sum('total');

        $berjalan = 0;
        $cards = [];
        foreach ($user->pekerjaans()
            ->where('aktif', true)
            ->with('absensiTerakhir')
            ->orderByRaw("jenis = 'utama' desc")
            ->get() as $pekerjaan) {
            [$mulai, $selesai] = $payroll->periode($pekerjaan, $hariIni);
            $estimasi = $pekerjaan->sistem_gajian === 'langsung_cair'
                ? 0
                : (int) $payroll->hitung($pekerjaan, $mulai, $selesai)['total'];
            $tanggalCair = $pekerjaan->sistem_gajian === 'langsung_cair'
                ? null
                : $payroll->tanggalCair($pekerjaan, $selesai);
            $berjalan += $estimasi;

            $cards[] = [
                'id' => $pekerjaan->id,
                'nama' => $pekerjaan->nama,
                'jenis' => $pekerjaan->jenis,
                'warna' => $pekerjaan->warna,
                'label_hitungan' => $pekerjaan->label_hitungan,
                'label_gajian' => $pekerjaan->label_gajian,
                'berjalan' => $estimasi,
                'ngegantung' => (int) $slips->where('pekerjaan_id', $pekerjaan->id)->where('status', 'ngegantung')->sum('total'),
                'cair' => (int) $slips->where('pekerjaan_id', $pekerjaan->id)->where('status', 'cair')
                    ->filter(fn (Slip $slip) => $slip->tanggal_cair->format('Y-m') === $bulanIni)->sum('total'),
                'periode_mulai' => $mulai->toDateString(),
                'periode_selesai' => $selesai->toDateString(),
                'tanggal_cair' => $tanggalCair?->toDateString(),
                'tanggal_absensi_terakhir' => $pekerjaan->absensiTerakhir?->tanggal->toDateString(),
                'langsung_cair' => $pekerjaan->sistem_gajian === 'langsung_cair',
            ];
        }

        $gajianTerdekat = null;
        $peserta = $slips->where('status', 'ngegantung')->sortBy('tanggal_cair');
        if ($peserta->isNotEmpty()) {
            $slip = $peserta->first();
            $gajianTerdekat = [
                'nama' => $slip->pekerjaan->nama,
                'tanggal' => $slip->tanggal_cair->toDateString(),
                'nominal' => (int) $slip->total,
                'estimasi' => false,
            ];
        } else {
            foreach ($cards as $card) {
                if ($card['tanggal_cair']) {
                    $tanggal = CarbonImmutable::parse($card['tanggal_cair']);
                    if (! $gajianTerdekat || $tanggal->lessThan(CarbonImmutable::parse($gajianTerdekat['tanggal']))) {
                        $gajianTerdekat = [
                            'nama' => $card['nama'],
                            'tanggal' => $card['tanggal_cair'],
                            'nominal' => (int) $card['berjalan'],
                            'estimasi' => true,
                        ];
                    }
                }
            }
        }

        $grafik = [];
        for ($i = 11; $i >= 0; $i--) {
            $bulan = $hariIni->subMonthsNoOverflow($i);
            $jumlah = (int) $slips->filter(fn (Slip $slip) => $slip->periode_selesai->format('Y-m') === $bulan->format('Y-m')
            )->sum('total');
            $grafik[] = [
                'bulan' => $bulan->locale('id')->isoFormat('MMM'),
                'total' => $jumlah,
            ];
        }

        return Inertia::render('Dashboard', [
            'profil' => [
                'nama' => $user->name,
                'foto' => $user->foto_url,
            ],
            'pushAktif' => $user->notif_push && $user->pushSubscriptions()->exists(),
            'total' => $total,
            'status' => [
                'berjalan' => $berjalan,
                'ngegantung' => $ngegantung,
                'cair' => $total,
            ],
            'cards' => $cards,
            'gajianTerdekat' => $gajianTerdekat,
            'grafik' => $grafik,
            'pengingat' => $user->pengingats()
                ->whereNull('dibaca_at')
                ->with('slip:id,user_id')
                ->latest()
                ->orderByDesc('id')
                ->limit(3)
                ->get()
                ->map(fn (Pengingat $pengingat): array => [
                    'id' => $pengingat->id,
                    'tipe' => $pengingat->tipe,
                    'pesan' => $pengingat->pesan,
                    'tanggal' => $pengingat->tanggal->toDateString(),
                    'slip_id' => (int) $pengingat->slip?->user_id === (int) $user->id ? $pengingat->slip_id : null,
                ])
                ->values(),
        ]);
    }
}
