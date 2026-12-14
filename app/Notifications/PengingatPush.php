<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class PengingatPush extends Notification
{
    public function __construct(
        public string $judul,
        public string $pesan,
        public string $url,
        public string $tipe = 'test',
        public string $tag = 'pengingat',
    ) {}

    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User || ! $notifiable->notif_push) {
            return [];
        }

        $aktif = match ($this->tipe) {
            'lupa_absen' => $notifiable->notif_absen,
            'gajian_h1', 'gajian_hari_ini', 'cek_gaji' => $notifiable->notif_gajian,
            'test' => true,
            default => false,
        };

        return $aktif ? [WebPushChannel::class] : [];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->judul)
            ->body($this->pesan)
            ->icon('/icons/slip-gaji-192.png')
            ->tag($this->tag)
            ->data([
                'judul' => $this->judul,
                'pesan' => $this->pesan,
                'url' => $this->url,
                'tag' => $this->tag,
            ]);
    }
}
