<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Revisi {{ $submission->jenisLabel() }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 2px; }
        h2 { font-size: 12px; text-align: center; font-weight: normal; margin: 0 0 4px; color: #333; }
        h3 { font-size: 12px; margin: 14px 0 4px; }
        .header { border: 1px solid #111; padding: 10px; margin: 14px 0; }
        .header table { width: 100%; border-collapse: collapse; }
        .header td { padding: 2px 4px; vertical-align: top; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #555; padding: 5px 6px; font-size: 11px; vertical-align: top; }
        table.data th { background: #eee; text-align: left; }
        .pesan { margin: 0 0 6px; white-space: pre-line; }
        .catatan { margin-top: 10px; font-size: 10px; color: #444; }
    </style>
</head>
<body>
    <h1>{{ strtoupper($institution->institution_name) }}</h1>
    @if ($institution->faculty)<h2>{{ $institution->faculty }}{{ $institution->study_program ? ' — '.$institution->study_program : '' }}</h2>@endif
    <h2>REKAP REVISI {{ strtoupper($submission->jenisLabel()) }}</h2>

    <div class="header">
        <table>
            @foreach ($students as $student)
                <tr><td style="width:150px"><strong>{{ $loop->first ? 'Nama / NIM' : '' }}</strong></td><td>: {{ $student->name }} / {{ $student->nim ?: '—' }}</td></tr>
            @endforeach
            @if ($ta->isKp())
                <tr><td><strong>Tempat KP</strong></td><td>: {{ $ta->tempat_kp ?: '—' }}</td></tr>
            @else
                <tr><td><strong>Judul</strong></td><td>: {{ $ta->judul_ta ?: '—' }}</td></tr>
            @endif
            <tr><td><strong>Kegiatan</strong></td><td>: {{ $submission->jenisLabel() }}, {{ $submission->tanggal?->translatedFormat('d F Y') ?? '—' }}</td></tr>
            <tr><td><strong>Dosen</strong></td><td>: {{ $dosen->name }}{{ $role ? ' ('.$role.')' : '' }}</td></tr>
        </table>
    </div>

    @foreach ($groups as $group)
        <h3>Putaran {{ $group['round'] }} · dikirim {{ $group['date']?->translatedFormat('d F Y') ?? '—' }}</h3>
        @if ($group['message'] !== '')<p class="pesan">Pesan dosen: {{ $group['message'] }}</p>@endif
        <table class="data">
            <thead>
                <tr><th style="width:7%">No</th><th style="width:8%">Hal</th><th>Komentar</th></tr>
            </thead>
            <tbody>
                @foreach ($group['rows'] as $row)
                    <tr><td>{{ $row['no'] }}</td><td>{{ $row['page'] ?? '—' }}</td><td>{!! nl2br(e($row['comment'])) !!}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <p class="catatan">Nomor halaman mengacu pada berkas tempat catatan dibuat. Dicetak {{ now()->translatedFormat('d F Y H:i') }}.</p>
</body>
</html>
