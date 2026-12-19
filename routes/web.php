<?php

use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\PekerjaanController;
use App\Http\Controllers\PengingatController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SlipController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::resource('pekerjaan', PekerjaanController::class)->except(['show']);
    Route::post('/pekerjaan/{pekerjaan}/shift', [ShiftController::class, 'store'])->name('pekerjaan.shift.store');
    Route::delete('/shift/{shift}', [ShiftController::class, 'destroy'])->name('shift.destroy');
    Route::get('/absensi', [AbsensiController::class, 'index'])->name('absensi.index');
    Route::post('/absensi', [AbsensiController::class, 'store'])->name('absensi.store');
    Route::get('/absensi/massal', [AbsensiController::class, 'massal'])->name('absensi.massal');
    Route::post('/absensi/massal', [AbsensiController::class, 'simpanMassal'])->name('absensi.massal.store');
    Route::post('/pengingat/{pengingat}/baca', [PengingatController::class, 'baca'])->name('pengingat.baca');
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/{pengingat}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::post('/push/langganan', [PushSubscriptionController::class, 'store'])->name('push.langganan.store');
    Route::delete('/push/langganan', [PushSubscriptionController::class, 'destroy'])->name('push.langganan.destroy');
    Route::post('/push/tes', [PushSubscriptionController::class, 'test'])->middleware('throttle:3,1')->name('push.test');
    Route::get('/slip', [SlipController::class, 'index'])->name('slip.index');
    Route::get('/slip/rekap', [SlipController::class, 'rekap'])->name('slip.rekap');
    Route::delete('/slip/{slip}', [SlipController::class, 'destroy'])->name('slip.destroy');
    Route::post('/slip/{slip}/diterima', [SlipController::class, 'diterima'])->name('slip.diterima');
    Route::get('/slip/{slip}/pdf', [SlipController::class, 'pdf'])->name('slip.pdf');
    Route::get('/slip/{slip}', [SlipController::class, 'show'])->name('slip.show');
    Route::get('/profil', [ProfilController::class, 'index'])->name('profil.index');
    Route::post('/profil', [ProfilController::class, 'update'])->name('profil.update');
    Route::post('/profil/notifikasi', [ProfilController::class, 'updateNotifikasi'])->name('profil.notifikasi');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/_cron', function (\Illuminate\Http\Request $request) {
    abort_unless(
        filled(env('CRON_SECRET')) && hash_equals((string) env('CRON_SECRET'), (string) $request->bearerToken()),
        404
    );
    Artisan::call('slip:harian');
    Artisan::call('pengingat:proses');
    return 'ok';
});

require __DIR__.'/auth.php';
