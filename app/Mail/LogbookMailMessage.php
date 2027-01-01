<?php

namespace App\Mail;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * MailMessage dengan metadata desain email Logbook:
 *  - category(): label kategori di header (mis. "Jadwal", "Pengingat").
 *  - title():    judul email (H1) — fungsi email, bukan sapaan.
 *  - tone():     nada visual kategori: info | success | warning | danger.
 *  - preheader(): teks pratinjau di kotak masuk (opsional; fallback otomatis).
 *
 * Metadata disimpan di viewData sehingga tersedia di template
 * notifications::email. Untuk email dengan view markdown kustom, kirim
 * key yang sama lewat data ->markdown('emails.xxx', [...]).
 */
class LogbookMailMessage extends MailMessage
{
    public function category(string $category): static
    {
        $this->viewData['category'] = $category;

        return $this;
    }

    public function title(string $title): static
    {
        $this->viewData['title'] = $title;

        return $this;
    }

    /**
     * @param  'info'|'success'|'warning'|'danger'  $tone
     */
    public function tone(string $tone): static
    {
        $this->viewData['tone'] = $tone;

        return $this;
    }

    public function preheader(string $text): static
    {
        $this->viewData['preheader'] = $text;

        return $this;
    }
}
