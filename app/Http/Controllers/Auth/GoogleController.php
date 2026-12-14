<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class GoogleController extends Controller
{
    public function redirect(): SymfonyRedirectResponse|RedirectResponse
    {
        try {
            return Socialite::driver('google')->redirect();
        } catch (Throwable $exception) {
            Log::error('Gagal mengarahkan pengguna ke Google.', [
                'exception' => $exception,
            ]);

            return redirect()->route('login')->with('error', 'Login dengan Google gagal dimulai. Silakan coba lagi.');
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            Log::warning('Pengguna membatalkan atau Google menolak autentikasi.', [
                'provider_error' => $request->string('error')->toString(),
            ]);

            return redirect()->route('login')->with('error', 'Login dengan Google dibatalkan atau tidak dapat dilanjutkan.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            Log::error('Gagal mengambil profil dari Google.', [
                'exception' => $exception,
            ]);

            return redirect()->route('login')->with('error', 'Login dengan Google gagal. Silakan coba lagi.');
        }

        $googleId = $google->getId();
        $email = $google->getEmail();

        if (! $googleId || ! $email) {
            Log::warning('Google tidak mengembalikan ID atau email pengguna.');

            return redirect()->route('login')->with('error', 'Google tidak memberikan email. Pastikan email tersedia lalu coba lagi.');
        }

        $user = User::where('google_id', $googleId)->first();

        if (! $user) {
            $user = User::where('email', $email)->first();
        }

        if (! $user) {
            $user = new User;
            $user->email = $email;
            $user->password = null;
            $user->email_verified_at = Carbon::now();
        } elseif ($user->google_id && $user->google_id !== $googleId) {
            Log::warning('Akun email sudah terhubung ke akun Google lain.', [
                'user_id' => $user->id,
            ]);

            return redirect()->route('login')->with('error', 'Akun ini sudah terhubung ke akun Google lain.');
        }

        $user->name = $user->name ?: $google->getName() ?: $google->getNickname() ?: 'Pengguna';
        $user->foto = $user->foto ?: $google->getAvatar();
        $user->google_id = $google->getId();
        $user->email_verified_at = $user->email_verified_at ?: Carbon::now();
        $user->save();

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }
}
