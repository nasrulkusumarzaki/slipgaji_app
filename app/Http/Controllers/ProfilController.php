<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ProfilController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profil/Index', [
            'profil' => [
                'nama' => $user->name,
                'email' => $user->email,
                'no_hp' => $user->no_hp,
                'foto' => $user->foto_url,
            ],
            'pengaturanNotifikasi' => [
                'notif_push' => (bool) $user->notif_push,
                'notif_gajian' => (bool) $user->notif_gajian,
                'notif_absen' => (bool) $user->notif_absen,
                'jam_notif_gajian' => substr((string) $user->jam_notif_gajian, 0, 5),
                'jam_notif_absen' => substr((string) $user->jam_notif_absen, 0, 5),
            ],
            'pushAktif' => $user->pushSubscriptions()->exists(),
        ]);
    }

    public function updateNotifikasi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'notif_push' => ['required', 'boolean'],
            'notif_gajian' => ['required', 'boolean'],
            'notif_absen' => ['required', 'boolean'],
            'jam_notif_gajian' => ['required', 'date_format:H:i'],
            'jam_notif_absen' => ['required', 'date_format:H:i'],
        ]);

        $request->user()->update($data);

        return back()->with('success', 'Pengaturan notifikasi berhasil disimpan.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'regex:/^[0-9+ -]{8,20}$/'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $fotoLama = $user->foto;
        $fotoBaru = null;

        if ($request->hasFile('foto')) {
            $fotoBaru = $request->file('foto')->storePublicly('foto-profil', 'public');
            if (! $fotoBaru) {
                throw new RuntimeException('Foto profil gagal disimpan.');
            }
        }

        $user->name = $data['nama'];
        $user->no_hp = $data['no_hp'] ?? null;

        if ($fotoBaru) {
            $user->foto = $fotoBaru;
        }

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        if ($fotoBaru && $fotoLama && ! Str::startsWith($fotoLama, ['http://', 'https://'])) {
            $disk = Storage::disk('public');
            if ($disk->exists($fotoLama) && ! $disk->delete($fotoLama)) {
                throw new RuntimeException('Foto profil lama gagal dihapus.');
            }
        }

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}
