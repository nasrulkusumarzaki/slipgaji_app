<?php

namespace App\Http\Controllers;

use App\Models\Pekerjaan;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function store(Request $request, Pekerjaan $pekerjaan): RedirectResponse
    {
        abort_unless((int) $pekerjaan->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i'],
        ]);

        $pekerjaan->shifts()->create($validated);

        return to_route('pekerjaan.edit', $pekerjaan)
            ->with('success', 'Shift berhasil ditambahkan.');
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        $pekerjaan = $shift->pekerjaan;
        abort_unless((int) $pekerjaan->user_id === (int) $request->user()->id, 403);

        $shift->delete();

        return to_route('pekerjaan.edit', $pekerjaan)
            ->with('success', 'Shift berhasil dihapus.');
    }
}
