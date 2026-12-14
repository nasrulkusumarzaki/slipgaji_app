<?php

namespace App\Http\Controllers;

use App\Models\Pengingat;
use App\Models\Slip;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SlipController extends Controller
{
    public function index(Request $request, PayrollService $payroll): Response
    {
        $user = $request->user();
        $filter = $request->validate([
            'pekerjaan' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['ngegantung', 'cair'])],
            'pencocokan' => ['nullable', Rule::in(['ada_selisih', 'belum_dicek'])],
        ]);

        if (! empty($filter['pekerjaan']) && ! $user->pekerjaans()->whereKey($filter['pekerjaan'])->exists()) {
            abort(403);
        }

        $payroll->generate($user);

        $slips = Slip::query()
            ->where('user_id', $user->id)
            ->with('pekerjaan:id,nama,warna,sistem_gajian')
            ->when($filter['pekerjaan'] ?? null, fn ($query, $pekerjaanId) => $query->where('pekerjaan_id', $pekerjaanId))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(($filter['pencocokan'] ?? null) === 'ada_selisih', fn ($query) => $query
                ->whereNotNull('gaji_diterima')
                ->whereColumn('gaji_diterima', '!=', 'total'))
            ->when(($filter['pencocokan'] ?? null) === 'belum_dicek', fn ($query) => $query->whereNull('dicek_at'))
            ->orderByDesc('periode_selesai')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Slip $slip) => [
                'id' => $slip->id,
                'nomor' => $slip->nomor,
                'pekerjaan_id' => $slip->pekerjaan_id,
                'nama_pekerjaan' => $slip->pekerjaan->nama,
                'warna' => $slip->pekerjaan->warna,
                'sistem_gajian' => $slip->pekerjaan->sistem_gajian,
                'periode_mulai' => $slip->periode_mulai->toDateString(),
                'periode_selesai' => $slip->periode_selesai->toDateString(),
                'tanggal_cair' => $slip->tanggal_cair->toDateString(),
                'total' => $slip->total,
                'status' => $slip->status,
                'dicek_at' => $slip->dicek_at?->toDateTimeString(),
                'gaji_diterima' => $slip->gaji_diterima,
                'selisih' => $slip->gaji_diterima === null ? null : $slip->gaji_diterima - $slip->total,
                'sisa_hari' => $slip->status === 'ngegantung'
                    ? max(0, CarbonImmutable::today()->diffInDays($slip->tanggal_cair, false))
                    : null,
            ]);

        return Inertia::render('Slip/Index', [
            'slips' => $slips,
            'pekerjaans' => $user->pekerjaans()->orderBy('nama')->get(['id', 'nama', 'warna']),
            'filter' => [
                'pekerjaan' => isset($filter['pekerjaan']) ? (int) $filter['pekerjaan'] : null,
                'status' => $filter['status'] ?? null,
                'pencocokan' => $filter['pencocokan'] ?? null,
            ],
        ]);
    }

    public function rekap(Request $request, PayrollService $payroll): Response
    {
        $user = $request->user();
        $data = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
        ]);
        $payroll->generate($user);

        $bulan = CarbonImmutable::createFromFormat('!Y-m', $data['bulan'] ?? now()->format('Y-m'));
        $mulai = $bulan->startOfMonth();
        $selesai = $bulan->endOfMonth();
        $slips = Slip::query()
            ->where('user_id', $user->id)
            ->whereBetween('periode_selesai', [$mulai->toDateString(), $selesai->toDateString()])
            ->with('pekerjaan:id,nama,warna')
            ->orderByDesc('total')
            ->get();

        $perPekerjaan = $slips->groupBy('pekerjaan_id')->map(fn ($pekerjaanSlips) => [
            'id' => $pekerjaanSlips->first()->pekerjaan_id,
            'nama' => $pekerjaanSlips->first()->pekerjaan->nama,
            'warna' => $pekerjaanSlips->first()->pekerjaan->warna,
            'total' => (int) $pekerjaanSlips->sum('total'),
        ])->sortByDesc('total')->values();

        $total = (int) $slips->sum('total');
        $slipSudahDicek = $slips->whereNotNull('gaji_diterima');
        $bulanSebelumnya = $mulai->subMonth();
        $sebelumnya = (int) Slip::query()
            ->where('user_id', $user->id)
            ->whereBetween('periode_selesai', [
                $bulanSebelumnya->startOfMonth()->toDateString(),
                $bulanSebelumnya->endOfMonth()->toDateString(),
            ])
            ->sum('total');

        return Inertia::render('Slip/Rekap', [
            'bulan' => $bulan->format('Y-m'),
            'ringkasan' => [
                'total' => $total,
                'pokok' => (int) $slips->sum('gaji_pokok'),
                'lembur' => (int) $slips->sum('lembur'),
                'bonus' => (int) $slips->sum('bonus'),
                'cair' => (int) $slips->where('status', 'cair')->sum('total'),
                'ngegantung' => (int) $slips->where('status', 'ngegantung')->sum('total'),
                'sebelumnya' => $sebelumnya,
                'selisih' => $total - $sebelumnya,
                'total_selisih' => (int) $slipSudahDicek->sum(fn (Slip $slip): int => $slip->gaji_diterima - $slip->total),
                'belum_dicek' => $slips->whereNull('dicek_at')->count(),
            ],
            'perPekerjaan' => $perPekerjaan,
        ]);
    }

    public function show(Request $request, Slip $slip, PayrollService $payroll): Response
    {
        abort_unless($slip->user_id === $request->user()->id, 403);
        $payroll->generate($request->user());
        $slip->load('pekerjaan:id,nama,warna,tarif_lembur,bonus,hitungan,gaji,sistem_gajian,cutoff_1');
        $rincian = $payroll->rincian($slip->pekerjaan, $slip->periode_mulai, $slip->periode_selesai);
        $dapatDicek = $slip->status === 'cair' || $slip->tanggal_cair->lessThanOrEqualTo(CarbonImmutable::today());
        $dataSlip = $this->detailSlip($slip);
        $dataSlip['cara_hitung'] = $rincian;
        $dataSlip['absensi_berubah'] = $slip->status === 'cair'
            && $rincian['hasil']['total'] !== $slip->total;
        $dataSlip['selisih_absensi'] = $rincian['hasil']['total'] - $slip->total;
        $dataSlip['dapat_dicek'] = $dapatDicek;
        $dataSlip['gaji_diterima'] = $slip->gaji_diterima;
        $dataSlip['catatan_selisih'] = $slip->catatan_selisih;
        $dataSlip['selisih_diterima'] = $slip->gaji_diterima === null ? null : $slip->gaji_diterima - $slip->total;

        return Inertia::render('Slip/Show', [
            'slip' => $dataSlip,
        ]);
    }

    public function diterima(Request $request, Slip $slip): RedirectResponse
    {
        abort_unless((int) $slip->user_id === (int) $request->user()->id, 403);
        abort_unless(
            $slip->status === 'cair' || $slip->tanggal_cair->lessThanOrEqualTo(CarbonImmutable::today()),
            403
        );

        $validated = $request->validate([
            'gaji_diterima' => ['required', 'integer', 'min:0'],
            'catatan_selisih' => ['nullable', 'string', 'max:255'],
        ]);
        $slip->update([
            'gaji_diterima' => $validated['gaji_diterima'],
            'catatan_selisih' => $validated['catatan_selisih'] ?? null,
            'dicek_at' => now(),
        ]);

        return to_route('slip.show', $slip)->with('success', 'Pencocokan gaji berhasil disimpan.');
    }

    public function destroy(Request $request, Slip $slip): RedirectResponse
    {
        abort_unless((int) $slip->user_id === (int) $request->user()->id, 403);

        DB::transaction(function () use ($slip): void {
            Pengingat::query()->where('slip_id', $slip->id)->update(['slip_id' => null]);
            $slip->delete();
        });

        return back()->with('success', 'Slip gaji berhasil dihapus dari riwayat.');
    }

    public function pdf(Request $request, Slip $slip, PayrollService $payroll): HttpResponse
    {
        abort_unless($slip->user_id === $request->user()->id, 403);
        $payroll->generate($request->user());
        $slip->load('user:id,name', 'pekerjaan:id,nama,warna,tarif_lembur,bonus');
        $dataSlip = $this->detailSlip($slip);

        $pdf = Pdf::loadView('slip.pdf', [
            'slip' => $dataSlip,
            'namaPengguna' => $slip->user->name,
            'tanggalCetak' => CarbonImmutable::today()->locale('id')->translatedFormat('d F Y'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('slip-'.str()->slug($slip->pekerjaan->nama).'-'.$slip->periode_mulai->toDateString().'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function detailSlip(Slip $slip): array
    {
        $detail = $slip->detail ?? [];
        $jamLembur = (float) ($detail['jam_lembur'] ?? 0);
        $mingguBonus = (int) ($detail['minggu_bonus'] ?? 0);

        return [
            'id' => $slip->id,
            'nomor' => $slip->nomor,
            'nama_pekerjaan' => $slip->pekerjaan->nama,
            'warna' => $slip->pekerjaan->warna,
            'periode_mulai' => $slip->periode_mulai->toDateString(),
            'periode_selesai' => $slip->periode_selesai->toDateString(),
            'tanggal_cair' => $slip->tanggal_cair->toDateString(),
            'status' => $slip->status,
            'gaji_pokok' => $slip->gaji_pokok,
            'lembur' => $slip->lembur,
            'bonus' => $slip->bonus,
            'total' => $slip->total,
            'jam_lembur' => $jamLembur,
            'tarif_lembur' => (int) ($detail['tarif_lembur'] ?? ($jamLembur > 0
                ? round($slip->lembur / $jamLembur)
                : $slip->pekerjaan->tarif_lembur)),
            'minggu_bonus' => $mingguBonus,
            'tarif_bonus' => (int) ($detail['tarif_bonus'] ?? ($mingguBonus > 0
                ? round($slip->bonus / $mingguBonus)
                : $slip->pekerjaan->bonus)),
            'minggu_hangus' => (int) ($detail['minggu_hangus'] ?? 0),
            'minggu_hangus_tanggal' => $detail['minggu_hangus_tanggal'] ?? [],
            'kehadiran' => [
                'masuk' => (int) ($detail['jumlah_masuk'] ?? 0),
                'sakit' => (int) ($detail['jumlah_sakit'] ?? 0),
                'izin' => (int) ($detail['jumlah_izin'] ?? 0),
                'libur' => (int) ($detail['jumlah_libur'] ?? 0),
                'alpa' => (int) ($detail['jumlah_alpa'] ?? 0),
            ],
        ];
    }
}
