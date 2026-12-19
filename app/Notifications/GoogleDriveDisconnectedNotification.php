<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Koneksi Google Drive terputus (token dicabut/kedaluwarsa): tampil in-app
 * (database) dengan tautan ke Profil untuk menghubungkan ulang.
 */
class GoogleDriveDisconnectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const MESSAGE = 'Koneksi Google Drive terputus. Hubungkan ulang di Profil agar backup berlanjut.';

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{message:string,url:string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => self::MESSAGE,
            'url' => route('profile.index'),
        ];
    }
}
