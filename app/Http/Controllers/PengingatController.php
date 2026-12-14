<?php

namespace App\Http\Controllers;

use App\Models\Pengingat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PengingatController extends Controller
{
    public function baca(Request $request, Pengingat $pengingat): RedirectResponse
    {
        abort_unless((int) $pengingat->user_id === (int) $request->user()->id, 403);

        if (! $pengingat->dibaca_at) {
            $pengingat->forceFill(['dibaca_at' => now()])->save();
        }

        return back();
    }
}
