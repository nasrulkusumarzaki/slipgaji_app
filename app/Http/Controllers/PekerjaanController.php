<?php

namespace App\Http\Controllers;

use App\Models\Pekerjaan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PekerjaanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $pekerjaans = $request->user()->pekerjaans()->orderByRaw("jenis = 'utama' desc")->latest()->get();

        return Inertia::render('Pekerjaan/Index', ['pekerjaans' => $pekerjaans]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Pekerjaan/Form', ['pekerjaan' => null]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $this->validatePekerjaan($request);
        $this->cekUtama($request->user()->id, $data['jenis']);
        $data['user_id'] = $request->user()->id;
        $this->normalisasiPengaturanCair($data);
        Pekerjaan::create($data);

        return to_route('pekerjaan.index')->with('success', 'Pekerjaan berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Pekerjaan $pekerjaan)
    {
        $this->pastikanMilik($request->user(), $pekerjaan);
        $pekerjaan->load('shifts');

        return Inertia::render('Pekerjaan/Form', ['pekerjaan' => $pekerjaan]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Pekerjaan $pekerjaan)
    {
        $this->pastikanMilik($request->user(), $pekerjaan);
        $data = $this->validatePekerjaan($request);
        $this->cekUtama($request->user()->id, $data['jenis'], $pekerjaan->id);
        $this->normalisasiPengaturanCair($data);
        $pekerjaan->update($data);

        return to_route('pekerjaan.index')->with('success', 'Pekerjaan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Pekerjaan $pekerjaan)
    {
        $this->pastikanMilik($request->user(), $pekerjaan);
        $pekerjaan->delete();

        return to_route('pekerjaan.index')->with('success', 'Pekerjaan berhasil dihapus.');
    }

    private function validatePekerjaan(Request $request): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(['utama', 'sampingan'])],
            'hitungan' => ['required', Rule::in(['per_hari', 'per_pertemuan', 'per_jam', 'per_bulan'])],
            'gaji' => ['required', 'integer', 'min:0'],
            'tarif_lembur' => ['required', 'integer', 'min:0'],
            'bonus' => ['required', 'integer', 'min:0'],
            'sistem_gajian' => ['required', Rule::in(['mingguan', 'dua_mingguan', 'bulanan', 'langsung_cair'])],
            'cutoff_1' => ['nullable', 'integer', 'between:1,28'],
            'cair_mode' => ['required', Rule::in(['tanggal_tetap', 'jeda_hari', 'akhir_bulan'])],
            'cair_tanggal_1' => ['nullable', 'integer', 'between:1,31'],
            'cair_tanggal_2' => ['nullable', 'integer', 'between:1,31'],
            'cair_jeda_hari' => ['required', 'integer', 'min:0', 'max:65535'],
            'warna' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        $data['aktif'] = $request->boolean('aktif', true);

        return $data;
    }

    private function cekUtama(int $userId, string $jenis, ?int $abaikanId = null): void
    {
        if ($jenis !== 'utama') {
            return;
        }

        $query = Pekerjaan::where('user_id', $userId)->where('jenis', 'utama');
        if ($abaikanId) {
            $query->where('id', '!=', $abaikanId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'jenis' => 'User hanya boleh memiliki satu pekerjaan utama.',
            ]);
        }
    }

    private function pastikanMilik($user, Pekerjaan $pekerjaan): void
    {
        if ((int) $pekerjaan->user_id !== (int) $user->id) {
            abort(403);
        }
    }

    private function normalisasiPengaturanCair(array &$data): void
    {
        if ($data['sistem_gajian'] === 'langsung_cair') {
            $data['cutoff_1'] = null;
        }

        if ($data['sistem_gajian'] === 'langsung_cair' || $data['cair_mode'] === 'akhir_bulan') {
            $data['cair_tanggal_1'] = null;
            $data['cair_tanggal_2'] = null;
            $data['cair_jeda_hari'] = 0;
        } elseif ($data['cair_mode'] === 'jeda_hari') {
            $data['cair_tanggal_1'] = null;
            $data['cair_tanggal_2'] = null;
        } else {
            $data['cair_jeda_hari'] = 0;
        }
    }
}
