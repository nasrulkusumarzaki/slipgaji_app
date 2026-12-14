<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\Pekerjaan;
use App\Models\Slip;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class AbsensiController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $tanggal = CarbonImmutable::parse($validated['tanggal'] ?? today()->toDateString());

        $pekerjaans = $request->user()
            ->pekerjaans()
            ->where('aktif', true)
            ->with([
                'shifts',
                'absensis' => fn ($query) => $query->whereDate('tanggal', $tanggal->toDateString()),
            ])
            ->orderByRaw("jenis = 'utama' desc")
            ->orderBy('nama')
            ->get();

        return inertia('Absensi/Index', [
            'tanggal' => $tanggal->toDateString(),
            'pekerjaans' => $pekerjaans->map(function (Pekerjaan $pekerjaan): array {
                $absensi = $pekerjaan->absensis->first();

                return [
                    'id' => $pekerjaan->id,
                    'nama' => $pekerjaan->nama,
                    'jenis' => $pekerjaan->jenis,
                    'warna' => $pekerjaan->warna,
                    'shifts' => $pekerjaan->shifts->map(fn ($shift): array => [
                        'id' => $shift->id,
                        'nama' => $shift->nama,
                        'jam_mulai' => substr($shift->jam_mulai, 0, 5),
                        'jam_selesai' => substr($shift->jam_selesai, 0, 5),
                    ])->values(),
                    'absensi' => $absensi ? [
                        'status' => $absensi->status,
                        'shift_id' => $absensi->shift_id,
                        'jam_lembur' => (float) $absensi->jam_lembur,
                        'alasan' => $absensi->alasan,
                        'dibayar' => $absensi->dibayar,
                    ] : null,
                ];
            })->values(),
        ]);
    }

    public function store(Request $request, PayrollService $payroll): RedirectResponse
    {
        $validated = $request->validate([
            'pekerjaan_id' => ['required', 'integer', 'exists:pekerjaans,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['masuk', 'sakit', 'izin', 'libur', 'alpa'])],
            'shift_id' => ['nullable', 'integer'],
            'jam_lembur' => ['nullable', 'numeric', 'between:0,12', 'multiple_of:0.5'],
            'alasan' => ['nullable', 'required_if:status,sakit,izin', 'string', 'max:1000'],
            'dibayar' => ['nullable', 'boolean'],
        ]);

        $pekerjaan = Pekerjaan::findOrFail($validated['pekerjaan_id']);
        abort_unless((int) $pekerjaan->user_id === (int) $request->user()->id, 403);

        $shiftRules = [
            'shift_id' => [
                'nullable',
                'integer',
                Rule::exists('shifts', 'id')->where('pekerjaan_id', $pekerjaan->id),
            ],
        ];
        if ($validated['status'] === 'masuk' && $pekerjaan->shifts()->exists()) {
            $shiftRules['shift_id'][] = 'required';
        }
        $request->validate($shiftRules);

        $tanggal = CarbonImmutable::parse($validated['tanggal'])->startOfDay();
        $tanggalString = $tanggal->toDateString();
        $statusDenganAlasan = in_array($validated['status'], ['sakit', 'izin'], true);

        $payroll->generate($request->user(), (int) $pekerjaan->id);

        DB::transaction(function () use ($validated, $pekerjaan, $request, $tanggal, $tanggalString, $statusDenganAlasan, $payroll): void {
            Absensi::updateOrCreate(
                [
                    'pekerjaan_id' => $pekerjaan->id,
                    'tanggal' => $tanggal,
                ],
                [
                    'user_id' => $request->user()->id,
                    'status' => $validated['status'],
                    'shift_id' => $validated['status'] === 'masuk' ? ($validated['shift_id'] ?? null) : null,
                    'jam_lembur' => $validated['status'] === 'masuk' ? ($validated['jam_lembur'] ?? 0) : 0,
                    'alasan' => $statusDenganAlasan ? $validated['alasan'] : null,
                    'dibayar' => $statusDenganAlasan && ($validated['dibayar'] ?? false),
                ]
            );

            Slip::query()
                ->where('pekerjaan_id', $pekerjaan->id)
                ->where('status', 'ngegantung')
                ->whereDate('periode_mulai', '<=', $tanggalString)
                ->whereDate('periode_selesai', '>=', $tanggalString)
                ->forceDelete();

            $payroll->generate($request->user());
        });

        return to_route('absensi.index', ['tanggal' => $tanggalString])
            ->with('success', 'Absensi berhasil disimpan.');
    }

    public function massal(Request $request): Response
    {
        $validated = $request->validate([
            'pekerjaan_id' => ['nullable', 'integer'],
            'mulai' => ['nullable', 'required_with:selesai', 'date_format:Y-m-d', 'before_or_equal:today'],
            'selesai' => ['nullable', 'required_with:mulai', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:mulai'],
            'status' => ['nullable', Rule::in(['masuk', 'sakit', 'izin', 'libur', 'alpa'])],
            'skip_sundays' => ['nullable', 'boolean'],
            'timpa' => ['nullable', 'boolean'],
        ]);

        $pekerjaans = $request->user()->pekerjaans()
            ->where('aktif', true)
            ->with('shifts')
            ->orderByRaw("jenis = 'utama' desc")
            ->orderBy('nama')
            ->get();
        $preview = null;
        $nilaiPreview = null;

        if (! empty($validated['pekerjaan_id']) && ! empty($validated['mulai']) && ! empty($validated['selesai'])) {
            $pekerjaan = Pekerjaan::query()->findOrFail($validated['pekerjaan_id']);
            abort_unless((int) $pekerjaan->user_id === (int) $request->user()->id, 403);

            $tanggalMulai = CarbonImmutable::parse($validated['mulai']);
            $tanggalSelesai = CarbonImmutable::parse($validated['selesai']);
            $jumlahHari = $tanggalMulai->diffInDays($tanggalSelesai) + 1;
            if ($jumlahHari > 62) {
                throw ValidationException::withMessages([
                    'selesai' => 'Rentang tanggal tidak boleh lebih dari 62 hari.',
                ]);
            }

            $tanggalDiproses = [];
            $jumlahMingguDilewati = 0;
            for ($tanggal = $tanggalMulai; $tanggal->lessThanOrEqualTo($tanggalSelesai); $tanggal = $tanggal->addDay()) {
                if (($validated['skip_sundays'] ?? false) && $tanggal->dayOfWeek === CarbonImmutable::SUNDAY) {
                    $jumlahMingguDilewati++;

                    continue;
                }
                $tanggalDiproses[] = $tanggal->toDateString();
            }

            $absensiRentang = $tanggalDiproses === [] ? collect() : Absensi::query()
                ->where('pekerjaan_id', $pekerjaan->id)
                ->whereDate('tanggal', '>=', $tanggalMulai->toDateString())
                ->whereDate('tanggal', '<=', $tanggalSelesai->toDateString())
                ->get()
                ->keyBy(fn (Absensi $absensi): string => $absensi->tanggal->toDateString());
            $jumlahSudahAda = collect($tanggalDiproses)
                ->filter(fn (string $tanggal): bool => $absensiRentang->has($tanggal))
                ->count();
            $timpa = (bool) ($validated['timpa'] ?? false);
            $slipCairTerkena = Slip::query()
                ->where('pekerjaan_id', $pekerjaan->id)
                ->where('status', 'cair')
                ->whereDate('periode_mulai', '<=', $tanggalSelesai->toDateString())
                ->whereDate('periode_selesai', '>=', $tanggalMulai->toDateString())
                ->exists();

            $preview = [
                'dibuat' => count($tanggalDiproses) - $jumlahSudahAda,
                'dilewati' => $jumlahMingguDilewati + ($timpa ? 0 : $jumlahSudahAda),
                'ditimpa' => $timpa ? $jumlahSudahAda : 0,
                'peringatan_slip_cair' => $slipCairTerkena,
            ];
            $nilaiPreview = [
                'pekerjaan_id' => $pekerjaan->id,
                'mulai' => $tanggalMulai->toDateString(),
                'selesai' => $tanggalSelesai->toDateString(),
                'status' => $validated['status'] ?? 'masuk',
                'skip_sundays' => (bool) ($validated['skip_sundays'] ?? false),
                'timpa' => $timpa,
            ];
        }

        return inertia('Absensi/Massal', [
            'pekerjaans' => $pekerjaans->map(fn (Pekerjaan $pekerjaan): array => [
                'id' => $pekerjaan->id,
                'nama' => $pekerjaan->nama,
                'shifts' => $pekerjaan->shifts->map(fn ($shift): array => [
                    'id' => $shift->id,
                    'nama' => $shift->nama,
                    'jam_mulai' => substr($shift->jam_mulai, 0, 5),
                    'jam_selesai' => substr($shift->jam_selesai, 0, 5),
                ])->values(),
            ])->values(),
            'preview' => $preview,
            'nilaiPreview' => $nilaiPreview,
        ]);
    }

    public function simpanMassal(Request $request, PayrollService $payroll): RedirectResponse
    {
        $validated = $request->validate([
            'pekerjaan_id' => ['required', 'integer', 'exists:pekerjaans,id'],
            'mulai' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'selesai' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:mulai'],
            'status' => ['required', Rule::in(['masuk', 'sakit', 'izin', 'libur', 'alpa'])],
            'shift_id' => ['nullable', 'integer'],
            'jam_lembur' => ['nullable', 'numeric', 'between:0,12', 'multiple_of:0.5'],
            'alasan' => ['nullable', 'required_if:status,sakit,izin', 'string', 'max:1000'],
            'dibayar' => ['nullable', 'boolean'],
            'skip_sundays' => ['nullable', 'boolean'],
            'timpa' => ['nullable', 'boolean'],
        ]);

        $pekerjaan = Pekerjaan::query()->findOrFail($validated['pekerjaan_id']);
        abort_unless((int) $pekerjaan->user_id === (int) $request->user()->id, 403);
        $tanggalMulai = CarbonImmutable::parse($validated['mulai']);
        $tanggalSelesai = CarbonImmutable::parse($validated['selesai']);
        if ($tanggalMulai->diffInDays($tanggalSelesai) + 1 > 62) {
            throw ValidationException::withMessages([
                'selesai' => 'Rentang tanggal tidak boleh lebih dari 62 hari.',
            ]);
        }

        $request->validate([
            'shift_id' => [
                'nullable',
                'integer',
                Rule::exists('shifts', 'id')->where('pekerjaan_id', $pekerjaan->id),
            ],
        ]);

        $tanggalDiproses = [];
        for ($tanggal = $tanggalMulai; $tanggal->lessThanOrEqualTo($tanggalSelesai); $tanggal = $tanggal->addDay()) {
            if (($validated['skip_sundays'] ?? false) && $tanggal->dayOfWeek === CarbonImmutable::SUNDAY) {
                continue;
            }
            $tanggalDiproses[] = $tanggal->toDateString();
        }

        $statusDenganAlasan = in_array($validated['status'], ['sakit', 'izin'], true);
        $jumlahDibuat = 0;
        $jumlahDilewati = $tanggalMulai->diffInDays($tanggalSelesai) + 1 - count($tanggalDiproses);
        $jumlahDitimpa = 0;
        $tanggalDisimpan = [];

        $payroll->generate($request->user(), (int) $pekerjaan->id);

        DB::transaction(function () use ($validated, $pekerjaan, $request, $payroll, $tanggalDiproses, $statusDenganAlasan, &$jumlahDibuat, &$jumlahDilewati, &$jumlahDitimpa, &$tanggalDisimpan): void {
            $absensiRentang = $tanggalDiproses === [] ? collect() : Absensi::query()
                ->where('pekerjaan_id', $pekerjaan->id)
                ->whereDate('tanggal', '>=', min($tanggalDiproses))
                ->whereDate('tanggal', '<=', max($tanggalDiproses))
                ->get()
                ->keyBy(fn (Absensi $absensi): string => $absensi->tanggal->toDateString());

            foreach ($tanggalDiproses as $tanggal) {
                $absensi = $absensiRentang->get($tanggal);

                if ($absensi && ! ($validated['timpa'] ?? false)) {
                    $jumlahDilewati++;

                    continue;
                }

                $atributAbsensi = [
                    'user_id' => $request->user()->id,
                    'status' => $validated['status'],
                    'shift_id' => $validated['status'] === 'masuk' ? ($validated['shift_id'] ?? null) : null,
                    'jam_lembur' => $validated['status'] === 'masuk' ? ($validated['jam_lembur'] ?? 0) : 0,
                    'alasan' => $statusDenganAlasan ? $validated['alasan'] : null,
                    'dibayar' => $statusDenganAlasan && ($validated['dibayar'] ?? false),
                ];
                if ($absensi) {
                    $absensi->update($atributAbsensi);
                } else {
                    Absensi::create([
                        'pekerjaan_id' => $pekerjaan->id,
                        'tanggal' => $tanggal,
                        ...$atributAbsensi,
                    ]);
                }

                $jumlahDitimpa += $absensi ? 1 : 0;
                $jumlahDibuat += $absensi ? 0 : 1;
                $tanggalDisimpan[] = $tanggal;
            }

            if ($tanggalDisimpan === []) {
                return;
            }

            $slipsNgegantung = Slip::query()
                ->where('pekerjaan_id', $pekerjaan->id)
                ->where('status', 'ngegantung')
                ->whereDate('periode_mulai', '<=', max($tanggalDisimpan))
                ->whereDate('periode_selesai', '>=', min($tanggalDisimpan))
                ->get();
            $dataPencocokan = $slipsNgegantung
                ->filter(fn (Slip $slip): bool => $slip->gaji_diterima !== null)
                ->mapWithKeys(fn (Slip $slip): array => [$slip->periode_mulai->toDateString() => [
                    'gaji_diterima' => $slip->gaji_diterima,
                    'catatan_selisih' => $slip->catatan_selisih,
                    'dicek_at' => $slip->dicek_at,
                ]]);
            $slipsNgegantung->each(fn (Slip $slip) => $slip->forceDelete());

            $payroll->generate($request->user(), (int) $pekerjaan->id);

            foreach ($dataPencocokan as $mulai => $data) {
                Slip::query()
                    ->where('pekerjaan_id', $pekerjaan->id)
                    ->whereDate('periode_mulai', $mulai)
                    ->update($data);
            }
        });

        $peringatan = Slip::query()
            ->where('pekerjaan_id', $pekerjaan->id)
            ->where('status', 'cair')
            ->whereDate('periode_mulai', '<=', $tanggalSelesai->toDateString())
            ->whereDate('periode_selesai', '>=', $tanggalMulai->toDateString())
            ->exists();
        $pesan = "Absensi massal selesai: {$jumlahDibuat} dibuat, {$jumlahDilewati} dilewati, {$jumlahDitimpa} ditimpa.";

        return to_route('absensi.massal')
            ->with('success', $pesan)
            ->with('warning', $peringatan ? 'Slip periode ini sudah Cair, hitungan tidak berubah.' : null);
    }
}
