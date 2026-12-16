<?php

namespace App\Notifications;

use App\Models\Institution;
use App\Models\ThesisFinalization;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Permintaan review berkas finalisasi (kirim awal atau pengingat) untuk satu
 * batch item dalam satu notifikasi. API stabil untuk builder notifikasi G2:
 * constructor (ThesisFinalization $finalization, array $items, bool $reminder = false).
 */
class FinalizationReviewRequested extends ActivityNotification
{
    public ThesisFinalization $finalization;

    /** @var array<int, string> */
    public array $items;

    public bool $reminder;

    public function __construct(ThesisFinalization $finalization, array $items, bool $reminder = false)
    {
        $finalization->loadMissing('mahasiswaTa.mahasiswa');
        $this->finalization = $finalization;
        $this->items = array_values($items);
        $this->reminder = $reminder;

        $ta = $finalization->mahasiswaTa;
        $nama = $ta?->mahasiswa?->name ?? 'Mahasiswa';
        $labels = collect($this->items)
            ->map(fn ($item) => ThesisFinalization::ITEM_LABELS[$item] ?? $item)
            ->implode(', ');
        $jumlah = count($this->items);
        $message = $reminder
            ? "Pengingat: {$nama} masih menunggu persetujuan {$jumlah} berkas finalisasi: {$labels}."
            : "{$nama} mengirim {$jumlah} berkas finalisasi untuk disetujui: {$labels}.";

        parent::__construct(
            $message,
            route('finalization.review').'#finalisasi-'.$finalization->id,
            $reminder ? 'Periksa Berkas Finalisasi' : 'Finalisasi menunggu persetujuan',
            ['database', 'mail']
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        Institution::forUser($notifiable)->applyToConfig();

        $ta = $this->finalization->mahasiswaTa;
        $nama = $ta?->mahasiswa?->name ?? 'Mahasiswa';
        $jenis = $ta?->jenisLabel() ?? 'Program';

        $mail = (new MailMessage)
            ->theme('clean-minimal')
            ->subject($this->subject)
            ->greeting('Halo '.($notifiable->name ?? 'Dosen'))
            ->line($this->reminder
                ? 'Pengingat: berkas finalisasi berikut masih menunggu keputusan Anda.'
                : 'Berkas finalisasi berikut dikirim untuk disetujui.')
            ->line('Mahasiswa: '.$nama.' ('.$jenis.')')
            ->line('Daftar berkas yang menunggu persetujuan ('.count($this->items).'):');

        foreach ($this->items as $item) {
            $mail->line('- '.(ThesisFinalization::ITEM_LABELS[$item] ?? $item));
        }

        return $mail
            ->line($this->reminder
                ? 'Mohon periksa kembali berkas tersebut dan berikan keputusan Anda.'
                : 'Silakan periksa berkas tersebut dan ambil keputusan melalui halaman review.')
            ->action('Periksa Berkas Finalisasi', $this->url);
    }

    public function toArray(object $notifiable): array
    {
        return parent::toArray($notifiable) + [
            'finalization_id' => $this->finalization->id,
            'items' => $this->items,
            'reminder' => $this->reminder,
        ];
    }
}
