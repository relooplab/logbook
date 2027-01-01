@php
    // Ubah HTML email jadi teks polos: <br> jadi baris baru, tag dibuang,
    // entitas didekode, spasi/baris berlebih dirapikan.
    $plain = function (?string $value): string {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/[ \t]+\n/', "\n", $text);
        $text = preg_replace('/^[ \t]+/m', '', $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    };
@endphp
{!! $plain($header ?? '') !!}

{!! $plain($slot) !!}
@isset($subcopy)

{!! $plain($subcopy) !!}
@endisset

{!! $plain($footer ?? '') !!}
