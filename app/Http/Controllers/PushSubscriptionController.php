<?php

namespace App\Http\Controllers;

use App\Notifications\PengingatPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\PushSubscription;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:1024'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        DB::transaction(function () use ($user, $data): void {
            $subscription = PushSubscription::query()
                ->where('endpoint', $data['endpoint'])
                ->lockForUpdate()
                ->first();

            if ($subscription) {
                if (! $user->ownsPushSubscription($subscription)) {
                    abort(403);
                }

                $subscription->update([
                    'public_key' => $data['keys']['p256dh'],
                    'auth_token' => $data['keys']['auth'],
                    'content_encoding' => null,
                ]);

                return;
            }

            $user->pushSubscriptions()->create([
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
            ]);
        });

        return response()->json(['message' => 'Notifikasi perangkat berhasil diaktifkan.'], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:1024'],
        ]);

        $user = $request->user();
        $subscription = $user->pushSubscriptions()
            ->where('endpoint', $data['endpoint'])
            ->first();

        if (! $subscription) {
            abort(403);
        }

        $user->deletePushSubscription($data['endpoint']);

        return response()->json(['message' => 'Notifikasi perangkat berhasil dimatikan.']);
    }

    public function test(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->notif_push) {
            return response()->json(['message' => 'Aktifkan saklar notifikasi push terlebih dahulu.'], 422);
        }

        if (! $user->pushSubscriptions()->exists()) {
            return response()->json(['message' => 'Aktifkan notifikasi pada perangkat ini terlebih dahulu.'], 422);
        }

        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            return response()->json(['message' => 'Kunci VAPID belum dikonfigurasi.'], 422);
        }

        $user->notify(new PengingatPush(
            'Notifikasi uji',
            'Notifikasi Slip Gaji berhasil diaktifkan di perangkat ini.',
            '/notifikasi',
        ));

        return response()->json(['message' => 'Notifikasi uji berhasil dikirim.']);
    }
}
