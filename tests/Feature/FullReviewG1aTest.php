<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1a — fondasi pengiriman: draf fleksibel, bukti PDF, revisi umum,
 * sinkron satu isi, versi/konflik, idempotensi, dan perlindungan bukti.
 */
class FullReviewG1aTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = User::create([
            'name' => 'Dosen Satu', 'email' => 'g1a-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'NIDN'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->dosen2 = User::create([
            'name' => 'Dosen Dua', 'email' => 'g1a-dosen2-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'NIDN'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen2->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mahasiswa G1A', 'email' => 'g1a-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G1A'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul G1A',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function pdf(string $name = 'draft.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    /** Versi aktif entri untuk payload mutasi (kontrak G1a-R2). */
    private function versionsFor($target): array
    {
        $entry = $target instanceof \App\Models\LogbookEntry
            ? $target->fresh()
            : \App\Models\LogbookEntry::find($target->logbook_entry_id);
        $entry ??= $target->fresh();

        return [
            'content_version' => (int) ($entry->content_version ?? 1),
            'file_version' => (int) ($entry->file_version ?? 1),
        ];
    }

    private function createLogbookDraft(array $overrides = []): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik G1A',
            'lampiran' => $this->pdf(),
        ], $overrides))->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function createRevisiDraft(LogbookEntry $parent, array $overrides = []): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ], $overrides))->assertCreated();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function makeParentInRevisi(int $sesi = 1): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk revisi',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/parent.pdf',
            'lampiran_original_name' => 'parent.pdf',
        ]);
    }

    private function annotate(LogbookEntry $entry, string $text = 'Catatan mahasiswa.', int $page = 1, array $extra = []): array
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
            'content_version' => (int) ($entry->fresh()->content_version ?? 1),
            'file_version' => (int) ($entry->fresh()->file_version ?? 1),
        ], $extra))->assertCreated()->json();
    }

    private function directAnnotation(LogbookEntry $entry, string $text = 'Catatan langsung.', int $page = 1, ?User $user = null, string $type = PdfComment::FILE_TYPE_DRAFT): PdfComment
    {
        return $entry->comments()->create([
            'user_id' => ($user ?? $this->mhs)->id,
            'file_type' => $type,
            'page_number' => $page,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    public function test_draf_logbook_boleh_belum_lengkap_dan_anotasi_membuat_kartu_otomatis(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Draf fleksibel']);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->status);
        $this->assertSame([], $draft->riwayat_perbaikan ?? []);
        $this->assertSame(1, $draft->content_version);

        $created = $this->annotate($draft, 'Menambah penjelasan metode.', 3, ['kategori' => 'Progres']);
        $this->assertSame(3, $created['row']['halaman'] === 'Hal. 3' ? 3 : 0);
        $this->assertSame('Hal. 3', $created['row']['halaman']);
        $this->assertSame('Progres', $created['row']['kategori']);
        $this->assertSame(2, $created['content_version']);

        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame($created['id'], $rows[0]['anotasi_comment_id']);
        $this->assertSame('Menambah penjelasan metode.', $rows[0]['perbaikan']);
        $this->assertArrayNotHasKey('status', $rows[0], 'Logbook baru tidak boleh punya status fiktif.');
        $this->assertSame('', $rows[0]['komentar_dosen']);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $this->assertSame('Hal. 3', $draft->fresh()->riwayat_perbaikan[0]['halaman']);
    }

    public function test_logbook_baru_tidak_wajib_komentar_dosen_status_halaman_atau_uraian_terpisah(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Kirim manual minimal']);
        $a = $this->directAnnotation($draft, 'Catatan pertama.', 4);
        $b = $this->directAnnotation($draft, 'Catatan kedua.', 1);

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Kirim manual minimal',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a->id, 'perbaikan' => 'Uraian saya sendiri.'],
                ['anotasi_comment_id' => $b->id],
            ],
            'submit' => 1,
        ])->assertOk()->assertJsonPath('draft', false);

        $entry = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->status);
        $rows = $entry->riwayat_perbaikan;
        $this->assertCount(2, $rows);
        $this->assertSame('Hal. 4', $rows[0]['halaman']);
        $this->assertSame('Uraian saya sendiri.', $rows[0]['perbaikan']);
        $this->assertSame('Hal. 1', $rows[1]['halaman']);
        $this->assertSame('Catatan kedua.', $rows[1]['perbaikan']);
        $this->assertArrayNotHasKey('status', $rows[0]);
        $this->assertSame('', $rows[0]['komentar_dosen']);
        $this->assertNotEmpty($rows[0]['row_id']);
    }

    public function test_draf_revisi_umum_status_dan_alasan_divalidasi_saat_kirim(): void
    {
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);
        $created = $this->annotate($draft, 'Metode sudah diperbaiki.', 2);
        $rowId = $created['row']['row_id'];
        $this->assertSame('Draf', $created['row']['status']);

        // Draf masih Draf -> kirim ditolak.
        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);

        // Sebagian tanpa alasan (whitespace) -> ditolak.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'row_id' => $rowId,
                'anotasi_comment_id' => $created['id'],
                'perbaikan' => '   ',
                'status' => 'Sebagian',
            ]],
        ])->assertOk();

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()
            ->assertSessionHas('error', LogbookEntry::REVISI_REASON_REQUIRED_MESSAGE);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);

        // Sebagian dengan alasan sah -> bisa dikirim, tanpa mengetik pesan dosen.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'row_id' => $rowId,
                'anotasi_comment_id' => $created['id'],
                'perbaikan' => 'Sebagian sampel belum diperbarui.',
                'status' => 'Sebagian',
            ]],
        ])->assertOk();

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame('Sebagian', $row['status']);
        $this->assertSame('Sebagian sampel belum diperbarui.', $row['perbaikan']);
        $this->assertSame('', $row['komentar_dosen']);
    }

    public function test_revisi_umum_satu_tanggapan_sudah_cukup_tanpa_komentar_dosen(): void
    {
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);
        $created = $this->annotate($draft, 'Sudah sesuai arahan umum.', 1);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'row_id' => $created['row']['row_id'],
                'anotasi_comment_id' => $created['id'],
                'status' => 'Sudah',
            ]],
        ])->assertOk();

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $this->assertSame('Sudah sesuai arahan umum.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);
    }

    public function test_pesan_dosen_asli_dari_induk_bukan_komentar_dosen_buatan_mahasiswa(): void
    {
        $parent = $this->makeParentInRevisi();
        $source = $parent->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 3,
            'comment' => 'Perbaiki metodologi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $draft = $this->createRevisiDraft($parent);
        $created = $this->annotate($draft, 'Metodologi sudah diperbaiki.', 2);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $created['id'],
                'komentar_comment_id' => $source->id,
                'komentar_dosen' => 'PALSU dari mahasiswa',
                'perbaikan' => 'Metodologi sudah diperbaiki.',
                'status' => 'Sudah',
            ]],
        ])->assertOk();

        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame($source->id, $row['komentar_comment_id']);
        $this->assertSame('Perbaiki metodologi.', $row['komentar_dosen']);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_anotasi_lintas_pengguna_jenis_entri_atau_versi_ditolak_tanpa_mutasi(): void
    {
        Notification::fake();
        $draft = $this->createLogbookDraft(['topik' => 'Tolak lintas']);

        $other = User::create([
            'name' => 'Mhs Lain', 'email' => 'g1a-lain-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'LAIN'.substr(md5(uniqid()), 0, 6),
        ]);
        $other->assignRole('mahasiswa');
        $otherAnnotation = $this->directAnnotation($draft, 'Milik orang lain.', 1, $other);
        $catatanAnnotation = $this->directAnnotation($draft, 'Bukan bukti draf.', 1, $this->mhs, PdfComment::FILE_TYPE_CATATAN);

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tolak lintas',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $otherAnnotation->id, 'perbaikan' => 'Curi anotasi.'],
            ],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tolak lintas',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $catatanAnnotation->id, 'perbaikan' => 'Salah jenis.'],
            ],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');

        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_anotasi_duplikat_ditolak_tetapi_lokasi_berbeda_teks_sama_bukan_duplikat(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Lokasi beda']);
        $a = $this->directAnnotation($draft, 'Teks identik.', 1);
        $b = $this->directAnnotation($draft, 'Teks identik.', 2);

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Lokasi beda',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a->id],
                ['anotasi_comment_id' => $b->id],
                ['anotasi_comment_id' => $a->id],
            ],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Lokasi beda',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a->id],
                ['anotasi_comment_id' => $b->id],
            ],
            'submit' => 1,
        ])->assertOk();

        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(2, $rows);
        $this->assertSame('Hal. 1', $rows[0]['halaman']);
        $this->assertSame('Hal. 2', $rows[1]['halaman']);
        $this->assertSame('Teks identik.', $rows[0]['perbaikan']);
        $this->assertSame('Teks identik.', $rows[1]['perbaikan']);
    }

    public function test_ganti_dan_hapus_pdf_menginvalidasi_tautan_lama_tetapi_mempertahankan_teks(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Ganti PDF']);
        $created = $this->annotate($draft, 'Teks bukti lama.', 1);
        $oldAnnotationId = $created['id'];
        $oldRowId = $created['row']['row_id'];

        // Ganti PDF pada draf (target eksplisit + versi cocok).
        $before = $draft->fresh();
        $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ganti PDF',
            'content_version' => (int) $before->content_version,
            'file_version' => (int) $before->file_version,
            'lampiran' => $this->pdf('pengganti.pdf'),
        ])->assertRedirect();

        $fresh = $draft->fresh();
        $this->assertSame(2, $fresh->file_version);
        $rows = $fresh->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame('Teks bukti lama.', $rows[0]['perbaikan']);
        $this->assertSame($oldRowId, $rows[0]['row_id']);
        $this->assertArrayNotHasKey('anotasi_comment_id', $rows[0]);
        $this->assertNull($rows[0]['halaman']);

        // Anotasi versi lama tidak bisa ditarik ulang / dipakai bukti.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);

        // Menandai ulang teks yang sama dengan row_id eksplisit menautkan ulang baris lama, bukan salinan.
        $new = $this->annotate($draft, 'Teks bukti lama.', 2, ['row_id' => $oldRowId]);
        $this->assertNotSame($oldAnnotationId, $new['id']);
        $rowAfter = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rowAfter);
        $this->assertSame($oldRowId, $rowAfter[0]['row_id']);
        $this->assertSame($new['id'], $rowAfter[0]['anotasi_comment_id']);
        $this->assertSame('Hal. 2', $rowAfter[0]['halaman']);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);

        // Hapus PDF pada draf lain: teks tetap, bukti invalid, kirim ditolak.
        $draft2 = $this->createLogbookDraft(['topik' => 'Hapus PDF']);
        $this->annotate($draft2, 'Tetap disimpan.', 1);
        $beforeDelete = $draft2->fresh();
        $this->actingAs($this->mhs)->delete(route('logbook.remove-lampiran', $draft2), [
            'content_version' => (int) $beforeDelete->content_version,
            'file_version' => (int) $beforeDelete->file_version,
        ])->assertRedirect();
        $fresh2 = $draft2->fresh();
        $this->assertNull($fresh2->lampiran_path);
        $this->assertSame(2, $fresh2->file_version);
        $this->assertSame('Tetap disimpan.', $fresh2->riwayat_perbaikan[0]['perbaikan']);
        $this->assertArrayNotHasKey('anotasi_comment_id', $fresh2->riwayat_perbaikan[0]);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft2), $this->versionsFor($draft2))
            ->assertStatus(422)->assertJsonValidationErrors('lampiran');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft2->fresh()->status);
    }

    public function test_kirim_plus_ganti_pdf_dalam_satu_request_tidak_memvalidasi_bukti_versi_lama(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Kirim plus ganti']);
        $created = $this->annotate($draft, 'Bukti versi lama.', 1);

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Kirim plus ganti',
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $created['id'],
                'perbaikan' => 'Bukti versi lama.',
            ]],
            'lampiran' => $this->pdf('baru.pdf'),
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('lampiran');

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $fresh->status);
        $this->assertSame(1, $fresh->file_version);
        $this->assertSame($created['id'], $fresh->riwayat_perbaikan[0]['anotasi_comment_id']);
    }

    public function test_versi_stale_menghasilkan_409_json_dan_tidak_menimpa_autosave_tab_lain(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Versi awal']);
        $v1 = $draft->content_version;

        // Tab A menyimpan lebih dulu.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Versi dari tab A',
            'content_version' => $v1,
        ])->assertOk()->assertJsonPath('content_version', $v1 + 1);

        // Tab B masih memegang versi lama -> 409, data tab A tidak tertimpa.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Versi basi tab B',
            'content_version' => $v1,
        ])->assertStatus(409)->assertJsonPath('conflict', true);

        $this->assertSame('Versi dari tab A', $draft->fresh()->topik);
        $this->assertSame($v1 + 1, $draft->fresh()->content_version);

        // Form biasa: redirect dengan error, bukan 409 mentah, dan tanpa mutasi.
        $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Basi lewat form',
            'content_version' => $v1,
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('Versi dari tab A', $draft->fresh()->topik);

        // Versi berkas basi pada autosave JSON -> 409.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'File basi',
            'file_version' => 99,
        ])->assertStatus(409)->assertJsonPath('conflict', true);
    }

    public function test_retry_anotasi_dan_submit_idempoten_tanpa_duplikasi(): void
    {
        Notification::fake();
        $draft = $this->createLogbookDraft(['topik' => 'Idempoten']);

        $first = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satu anotasi.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'operation_id' => 'op-annotasi-1',
            'kategori' => 'Kendala',
        ])->assertCreated()->json();

        $second = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            'content_version' => 1,
            'file_version' => 1,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satu anotasi.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'operation_id' => 'op-annotasi-1',
            'kategori' => 'Kendala',
        ])->assertSuccessful()->json();

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, $draft->comments()->count());
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);
        $this->assertSame(2, $draft->fresh()->content_version);

        // Retry pull tetap idempoten.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        Notification::assertSentToTimes($this->dosen, ActivityNotification::class, 1);
        Notification::assertSentToTimes($this->dosen2, ActivityNotification::class, 1);

        // Kirim ulang tidak menambah mutasi/notifikasi.
        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertForbidden();
        Notification::assertSentToTimes($this->dosen, ActivityNotification::class, 1);
        Notification::assertSentToTimes($this->dosen2, ActivityNotification::class, 1);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);

        // Retry create draf dengan operation_id yang sama memakai baris yang sama.
        $c = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Retry create',
            'operation_id' => 'op-create-1',
            'lampiran' => $this->pdf(),
        ])->assertOk()->json('entry_id');
        $d = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Retry create',
            'operation_id' => 'op-create-1',
            'lampiran' => $this->pdf(),
        ])->assertOk()->json('entry_id');
        $this->assertSame($c, $d);
    }

    public function test_edit_anotasi_dan_edit_kartu_menyinkronkan_satu_isi_tanpa_mengubah_geometri(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Sinkron teks']);
        $payload = [
            '@context' => 'http://www.w3.org/ns/anno.jsonld',
            'type' => 'Annotation',
            'motivation' => 'commenting',
            'body' => [[
                'type' => 'TextualBody', 'value' => 'Teks awal W3C.',
                'purpose' => 'commenting', 'resolved' => false,
            ]],
            'target' => [
                'type' => 'SpecificResource',
                'selector' => [
                    'type' => 'FragmentSelector',
                    'conformsTo' => 'http://www.w3.org/TR/media-frags/',
                    'value' => 'page=3&xywh=normalized:0.100000,0.200000,0.300000,0.400000',
                ],
            ],
        ];

        $created = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $payload,
        ])->assertCreated()->json();

        $comment = PdfComment::findOrFail($created['id']);
        $this->assertSame('Teks awal W3C.', $comment->comment);
        $this->assertSame(3, (int) $comment->page_number);
        $this->assertSame('Teks awal W3C.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);

        // Edit anotasi -> komentar, payload W3C, dan baris ikut berubah.
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            ...$this->versionsFor($comment),
            'comment' => 'Teks diubah dari anotasi.',
        ])->assertOk()->assertJsonPath('content_version', 3);

        $comment->refresh();
        $this->assertSame('Teks diubah dari anotasi.', $comment->comment);
        $this->assertSame('Teks diubah dari anotasi.', $comment->payload['body'][0]['value']);
        $this->assertSame(3, (int) $comment->page_number);
        $this->assertSame(0.1, $comment->pos_x);
        $this->assertSame(0.3, $comment->x2);
        $this->assertSame('Teks diubah dari anotasi.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);

        // Edit kartu -> anotasi + payload ikut berubah, geometri tetap.
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $row['perbaikan'] = 'Teks diubah dari kartu.';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sinkron teks',
            'riwayat_perbaikan' => [$row],
        ])->assertOk();

        $comment->refresh();
        $this->assertSame('Teks diubah dari kartu.', $comment->comment);
        $this->assertSame('Teks diubah dari kartu.', $comment->payload['body'][0]['value']);
        $this->assertSame(3, (int) $comment->page_number);
        $this->assertSame(0.2, $comment->pos_y);
        $this->assertSame('Teks diubah dari kartu.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);

        // Klien tidak bisa memalsukan pemilik anotasi.
        $fake = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi klaim dosen.',
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'user_id' => $this->dosen->id,
        ])->assertCreated()->json();
        $this->assertSame($this->mhs->id, (int) PdfComment::findOrFail($fake['id'])->user_id);
    }

    public function test_draf_lama_dengan_dua_teks_berbeda_tidak_disinkronkan_diam_diam_saat_autosave(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Konflik teks lama']);
        $ann = $this->directAnnotation($draft, 'Teks anotasi B.', 1);
        $rowId = (string) \Illuminate\Support\Str::uuid();
        $draft->update(['riwayat_perbaikan' => [[
            'row_id' => $rowId,
            'halaman' => 'Hal. 1',
            'komentar_dosen' => '',
            'perbaikan' => 'Teks kartu A.',
            'anotasi_comment_id' => $ann->id,
        ]]]);

        // Autosave mengirim ulang baris yang tidak diubah: kedua teks dipertahankan.
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konflik teks lama',
            'riwayat_perbaikan' => [$row],
        ])->assertOk();

        $this->assertSame('Teks anotasi B.', $ann->fresh()->comment);
        $this->assertSame('Teks kartu A.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);
        $this->assertSame($rowId, $draft->fresh()->riwayat_perbaikan[0]['row_id']);

        // Edit eksplisit kartu -> sinkron ke anotasi.
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $row['perbaikan'] = 'Teks kartu C.';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konflik teks lama',
            'riwayat_perbaikan' => [$row],
        ])->assertOk();
        $this->assertSame('Teks kartu C.', $ann->fresh()->comment);
        $this->assertSame('Teks kartu C.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);
    }

    public function test_fallback_komentar_comment_id_lama_hanya_sah_bila_cocok_pemilik_jenis_dan_versi(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Fallback lama']);
        $own = $this->directAnnotation($draft, 'Bukti lama.', 2);
        $draft->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 2',
            'komentar_dosen' => 'Perbaiki.',
            'perbaikan' => 'Bukti lama.',
            'status' => 'Sudah',
            'komentar_comment_id' => $own->id,
        ]]]);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame($own->id, $row['anotasi_comment_id']);

        // ID anotasi milik orang lain pada entri yang sama -> ditolak.
        $draft2 = $this->createLogbookDraft(['topik' => 'Fallback salah']);
        $other = User::create([
            'name' => 'Orang Lain', 'email' => 'g1a-fb-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'FB'.substr(md5(uniqid()), 0, 6),
        ]);
        $other->assignRole('mahasiswa');
        $otherAnn = $this->directAnnotation($draft2, 'Bukan milikmu.', 1, $other);
        $draft2->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 1',
            'perbaikan' => 'Bukan milikmu.',
            'komentar_comment_id' => $otherAnn->id,
        ]]]);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft2), $this->versionsFor($draft2))
            ->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft2->fresh()->status);
    }

    public function test_bukti_terkirim_tidak_bisa_diubah_atau_dihapus_tetapi_diskusi_tetap_jalan(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Bukti terkunci']);
        $created = $this->annotate($draft, 'Bukti final.', 1);
        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $entry = $draft->fresh();
        $comment = PdfComment::findOrFail($created['id']);

        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            ...$this->versionsFor($comment),
            'comment' => 'Menimpa bukti.',
        ])->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), $this->versionsFor($comment))->assertForbidden();
        $this->actingAs($this->dosen)->deleteJson(route('pdf-comments.destroy', $comment), $this->versionsFor($comment))->assertForbidden();
        $this->assertSame('Bukti final.', $comment->fresh()->comment);
        $this->assertCount(1, $entry->fresh()->riwayat_perbaikan);

        // Mahasiswa tidak bisa menambah anotasi bukti baru pada entri terkirim.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), [
            ...$this->versionsFor($entry),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi baru.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertForbidden();

        // Diskusi dosen tetap bisa: tambah komentar, balas, resolve, hapus komentar sendiri.
        $dosenJson = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry), [
            ...$this->versionsFor($entry),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Diskusi dosen.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertCreated()->json();

        $this->actingAs($this->mhs)->postJson(route('pdf-comments.reply', $dosenJson['id']), [
            'reply' => 'Baik, terima kasih.',
        ])->assertOk()->assertJsonPath('resolution_status', PdfComment::STATUS_ADDRESSED);

        $this->actingAs($this->dosen)->postJson(route('pdf-comments.resolve', $dosenJson['id']))
            ->assertOk()->assertJsonPath('resolution_status', PdfComment::STATUS_RESOLVED);

        $this->actingAs($this->dosen)->deleteJson(route('pdf-comments.destroy', $dosenJson['id']))
            ->assertOk();
        $this->assertCount(1, $entry->fresh()->riwayat_perbaikan);
    }

    public function test_draf_revisi_terkirim_dan_induk_terkunci_tidak_bisa_dibuka_lewat_draf(): void
    {
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);

        // Tandai sudah pernah dikirim: draf revision_in_progress basi harus ditolak.
        $draft->update(['submitted_at' => now()]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ])->assertNotFound();

        // Induk yang sudah disetujui tidak boleh dibuka kembali oleh draf yatim.
        $approved = $this->makeParentInRevisi(2);
        $approved->update(['status' => LogbookEntry::STATUS_APPROVED, 'reviewed_at' => now()]);
        $orphan = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran_path' => 'lampiran/orphan.pdf',
            'lampiran_original_name' => 'orphan.pdf',
            'file_version' => 1,
        ]);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            ...$this->versionsFor($orphan),
            'draft_id' => $orphan->id,
            'parent_entry_id' => $approved->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');

        $this->assertNull($orphan->fresh()->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $approved->fresh()->status);
    }

    public function test_anggota_kelompok_kp_dapat_menganotasi_dan_mengirim_tetapi_bukan_dari_program_lain(): void
    {
        $member = User::create([
            'name' => 'Anggota KP', 'email' => 'g1a-kp-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'KP'.substr(md5(uniqid()), 0, 6),
        ]);
        $member->assignRole('mahasiswa');

        $kp = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_KP,
            'pembimbing_1_id' => $this->dosen->id,
            'tempat_kp' => 'PT G1A',
            'judul_ta' => 'KP G1A',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'pelaksanaan',
            'target_sesi' => 7,
        ]);
        \Illuminate\Support\Facades\DB::table('mahasiswa_ta_members')->insert([
            'mahasiswa_ta_id' => $kp->id,
            'user_id' => $member->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Anggota membuat draf KP + anotasi pada draf tersebut.
        $response = $this->actingAs($member)->postJson(route('logbook.store'), [
            'program' => 'kp',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi kelompok',
            'lampiran' => $this->pdf(),
        ])->assertOk();
        $entry = LogbookEntry::findOrFail($response->json('entry_id'));
        $this->assertSame($kp->id, $entry->mahasiswa_ta_id);

        $this->actingAs($member)->postJson(route('logbook.pdf.store-comment', $entry), [
            ...$this->versionsFor($entry),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Catatan anggota.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertCreated();

        $this->actingAs($member)->post(route('logbook.submit', $entry), $this->versionsFor($entry))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);

        // Mahasiswa program TA tidak bisa menggunakan anotasi milik program KP.
        $taDraft = $this->createLogbookDraft(['topik' => 'TA beda program']);
        $kpAnn = $entry->comments()->firstOrFail();
        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            ...$this->versionsFor($taDraft),
            'draft_id' => $taDraft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'TA beda program',
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $kpAnn->id, 'perbaikan' => 'Curi lintas program.'],
            ],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $taDraft->fresh()->status);
    }

    public function test_kirim_langsung_dari_draf_endpoint_menempelkan_sesi_dan_menolak_teks_kosong_sengaja(): void
    {
        $created = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf endpoint langsung',
            'lampiran' => $this->pdf(),
        ])->assertCreated()->json();
        $draft = LogbookEntry::findOrFail($created['entry_id']);
        $this->assertNull($draft->sesi_ke);

        $this->annotate($draft, 'Catatan dari draf endpoint.', 2);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertSame(1, $fresh->sesi_ke);
        $this->assertSame('Hal. 2', $fresh->riwayat_perbaikan[0]['halaman']);

        // Field perbaikan dikirim kosong sengaja: jangan fallback ke teks anotasi.
        $draft2 = $this->createLogbookDraft(['topik' => 'Teks kosong sengaja']);
        $ann = $this->annotate($draft2, 'Teks anotasi awal.', 1);
        $row = $draft2->fresh()->riwayat_perbaikan[0];
        $row['perbaikan'] = '';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft2), [
            ...$this->versionsFor($draft2),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Teks kosong sengaja',
            'riwayat_perbaikan' => [$row],
        ])->assertOk();

        $this->assertSame('', $draft2->fresh()->riwayat_perbaikan[0]['perbaikan']);
        $this->assertSame('', PdfComment::findOrFail($ann['id'])->comment);

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft2), $this->versionsFor($draft2))
            ->assertRedirect()
            ->assertSessionHas('error', LogbookEntry::ANOTASI_EMPTY_MESSAGE);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft2->fresh()->status);
    }

    public function test_urut_ulang_baris_mempertahankan_reply_ack_dan_sumber_dosen(): void
    {
        $parent = $this->makeParentInRevisi();
        $source = $parent->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 3,
            'comment' => 'Perbaiki metodologi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $draft = $this->createRevisiDraft($parent);
        $a = $this->annotate($draft, 'Tanggapan A.', 1);
        $b = $this->annotate($draft, 'Tanggapan B.', 1);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'row_id' => $a['row']['row_id'],
                    'anotasi_comment_id' => $a['id'],
                    'komentar_comment_id' => $source->id,
                    'perbaikan' => 'Tanggapan A.',
                    'status' => 'Sudah',
                ],
                [
                    'row_id' => $b['row']['row_id'],
                    'anotasi_comment_id' => $b['id'],
                    'perbaikan' => 'Tanggapan B.',
                    'status' => 'Sebagian',
                ],
            ],
        ])->assertOk();

        // Dosen membalas + menandai baris A, lalu mahasiswa mengurutkan ulang.
        $rows = $draft->fresh()->riwayat_perbaikan;
        $rows[0]['dosen_reply'] = 'Bagus, A diterima.';
        $rows[0]['dosen_reply_at'] = now()->toIso8601String();
        $rows[0]['dosen_reply_ack'] = true;
        $rows[0]['dosen_reply_ack_at'] = now()->toIso8601String();
        $draft->update(['riwayat_perbaikan' => $rows]);

        $rows = $draft->fresh()->riwayat_perbaikan;
        $reordered = [
            [
                'row_id' => $rows[1]['row_id'],
                'anotasi_comment_id' => $rows[1]['anotasi_comment_id'],
                'perbaikan' => 'Tanggapan B.',
                'status' => 'Sebagian',
            ],
            [
                'row_id' => $rows[0]['row_id'],
                'anotasi_comment_id' => $rows[0]['anotasi_comment_id'],
                'komentar_comment_id' => $source->id,
                'perbaikan' => 'Tanggapan A.',
                'status' => 'Sudah',
            ],
        ];
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $reordered,
        ])->assertOk();

        $after = $draft->fresh()->riwayat_perbaikan;
        $this->assertSame($b['row']['row_id'], $after[0]['row_id']);
        $this->assertSame($a['row']['row_id'], $after[1]['row_id']);
        $this->assertSame('Bagus, A diterima.', $after[1]['dosen_reply']);
        $this->assertTrue($after[1]['dosen_reply_ack']);
        $this->assertSame($source->id, $after[1]['komentar_comment_id']);
        $this->assertSame('Perbaiki metodologi.', $after[1]['komentar_dosen']);
        $this->assertArrayNotHasKey('dosen_reply', $after[0]);
    }

    public function test_payload_flat_legacy_diterima_dan_membuat_kartu(): void
    {
        $draft = $this->createLogbookDraft(['topik' => 'Payload flat']);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => [
                'type' => 'highlight',
                'page' => 2,
                'comment' => 'Catatan flat legacy.',
                'pos_x' => 0.11, 'pos_y' => 0.22, 'x2' => 0.33, 'y2' => 0.44,
            ],
        ])->assertCreated();

        $comment = $draft->comments()->firstOrFail();
        $this->assertSame('Catatan flat legacy.', $comment->comment);
        $this->assertSame(2, (int) $comment->page_number);
        $this->assertSame(0.11, $comment->pos_x);
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame($comment->id, $row['anotasi_comment_id']);
        $this->assertSame('Catatan flat legacy.', $row['perbaikan']);
        $this->assertSame('Hal. 2', $row['halaman']);
    }

    public function test_sumber_dosen_dari_entri_yang_salah_ditolak(): void
    {
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);
        $ann = $this->annotate($draft, 'Tanggapan mahasiswa.', 1);

        // Komentar dosen pada berkas anak bukan sumber masukan induk yang sah.
        $wrongSource = $draft->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Bukan dari induk.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $ann['id'],
                'komentar_comment_id' => $wrongSource->id,
                'perbaikan' => 'Tanggapan mahasiswa.',
                'status' => 'Sudah',
            ]],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');

        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
    }
}
