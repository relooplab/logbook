<?php

namespace App\Notifications;

use App\Mail\LogbookMailMessage;
use App\Models\Institution;
use App\Support\Petunjuk;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Email selamat datang untuk user baru, dikirim sekali setelah akun aktif
 * (email terverifikasi, atau langsung setelah daftar bila verifikasi tidak
 * diwajibkan). Berisi langkah pertama sesuai peran + tautan ke Petunjuk.
 */
class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Keterangan singkat per topik langkah pertama (judul diambil dari Petunjuk). */
    private const STEP_NOTES = [
        'b1' => 'isi NIM, WhatsApp, dan afiliasi sampai program studi.',
        'b2' => 'kirim permintaan ke dosen pembimbing, lalu tunggu persetujuannya.',
        'b3' => 'satu entri logbook untuk setiap sesi bimbingan.',
        'c1' => 'wajib diisi sebelum menu lain terbuka.',
        'c2' => 'kontak dan tautan jadwal bimbingan untuk mahasiswa.',
        'c3' => 'putuskan permintaan mahasiswa paling lambat 4 hari.',
    ];

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Samakan brand/nama pengirim dengan institusi penerima.
        Institution::forUser($notifiable)->applyToConfig();

        $app = config('app.name');
        $isDosen = $notifiable->isDosen();

        $mail = (new LogbookMailMessage)
            ->theme('clean-minimal')
            ->category('Akun')
            ->title('Selamat datang di '.$app)
            ->subject('Selamat datang di '.$app)
            ->greeting('Halo, '.$notifiable->name)
            ->line($isDosen
                ? "Akun dosen Anda di {$app} sudah aktif. Di sini Anda dapat membimbing, mereview logbook, dan menilai mahasiswa."
                : "Akun Anda di {$app} sudah aktif. Di sini Anda mencatat bimbingan TA/KP bersama dosen pembimbing.");

        $steps = $this->steps($notifiable);
        if ($steps !== []) {
            $mail->line('Mulai dengan langkah berikut:')
                ->line(new HtmlString(implode("\n", $steps)));
        }

        $mail->action('Buka Petunjuk Penggunaan', route('petunjuk.index'))
            ->line('Petunjuk juga bisa dibuka kapan saja lewat menu **Petunjuk** di panel kiri aplikasi.');

        if (! $isDosen) {
            $mail->line('Catatan: bila permintaan bimbingan belum disetujui dosen dalam 1 bulan sejak dikirim, akun mahasiswa dihapus otomatis.');
        }

        return $mail;
    }

    /** Daftar bernomor (markdown) langkah pertama sesuai peran, tanpa A1 (daftar & verifikasi sudah selesai). */
    private function steps(object $notifiable): array
    {
        $topics = array_values(array_filter(
            Petunjuk::firstSteps($notifiable),
            fn ($t) => $t['group'] !== 'a'
        ));

        $lines = [];
        foreach ($topics as $i => $t) {
            $note = self::STEP_NOTES[$t['code']] ?? '';
            $lines[] = ($i + 1).'. ['.$t['title'].']('.route('petunjuk.show', $t['code']).')'.($note !== '' ? ' — '.$note : '');
        }

        return $lines;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Selamat datang! Baca Petunjuk untuk memulai.',
            'url' => route('petunjuk.index'),
        ];
    }
}
