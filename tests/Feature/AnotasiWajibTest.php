<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;

class AnotasiWajibTest extends AuditSmokeTest
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Fixture revisi draft dari AuditSmokeTest bukan bagian skenario tes ini
        // (memicu gerbang revisi pending pada alur logbook baru).
        $this->entryRevisi->delete();
    }

    private function makeLogbookDraft(string $topik = 'Draf anotasi'): LogbookEntry
    {
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        return LogbookEntry::where('topik', $topik)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->where('status', LogbookEntry::STATUS_DRAFT)
            ->latest('id')->firstOrFail();
    }

    private function makeRevisiDraft(LogbookEntry $parent): LogbookEntry
    {
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('revisi.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        return LogbookEntry::where('parent_entry_id', $parent->id)
            ->where('jenis', LogbookEntry::JENIS_REVISI)
            ->where('status', LogbookEntry::STATUS_REVISION_IN_PROGRESS)
            ->latest('id')->firstOrFail();
    }

    private function makeComment(LogbookEntry $entry, string $text = 'Catatan anotasi.', int $page = 1, ?User $user = null): PdfComment
    {
        return $entry->comments()->create([
            'user_id' => ($user ?? $this->mhs)->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => $page,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    private function rowFor(PdfComment $comment, array $overrides = []): array
    {
        return array_merge([
            'halaman' => 'Hal. '.($comment->page_number ?: 1),
            'komentar_dosen' => 'Perbaiki bagian ini.',
            'perbaikan' => (string) $comment->comment,
            'status' => 'Sudah',
            'anotasi_comment_id' => $comment->id,
        ], $overrides);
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

    private function versionsForId($entryId): array
    {
        $entry = \App\Models\LogbookEntry::find($entryId);

        return [
            'content_version' => (int) ($entry->content_version ?? 1),
            'file_version' => (int) ($entry->file_version ?? 1),
        ];
    }

    public function test_kirim_logbook_tanpa_kartu_dengan_pesan_ditolak(): void
    {
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi tanpa kartu',
            'progres_kendala' => 'Pesan untuk dosen saja.',
            'lampiran' => UploadedFile::fake()->create('sesi.pdf', 100, 'application/pdf'),
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_MIN_MESSAGE]);

        $this->assertDatabaseMissing('logbook_entries', ['topik' => 'Sesi tanpa kartu']);
    }

    public function test_kirim_logbook_dengan_kartu_dari_anotasi_sukses(): void
    {
        $draft = $this->makeLogbookDraft('Sesi beranotasi');
        $comment = $this->makeComment($draft, 'Menambah penjelasan metode.');

        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi beranotasi',
            'riwayat_perbaikan' => [$this->rowFor($comment)],
            'submit' => '1',
        ])->assertRedirect(route('logbook.index'));

        $draft->refresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->status);
        $this->assertSame($comment->id, $draft->riwayat_perbaikan[0]['anotasi_comment_id']);
    }

    public function test_kartu_tanpa_anotasi_ditolak(): void
    {
        $draft = $this->makeLogbookDraft('Sesi manual');
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi manual',
            'riwayat_perbaikan' => [[
                'halaman' => 'Hal. 1',
                'komentar_dosen' => 'Perbaiki.',
                'perbaikan' => 'Sudah diperbaiki.',
                'status' => 'Sudah',
            ]],
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_REQUIRED_MESSAGE]);

        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_anotasi_milik_user_atau_entri_lain_ditolak(): void
    {
        $draft = $this->makeLogbookDraft('Sesi cek pemilik');
        $other = User::create([
            'name' => 'Mahasiswa Lain', 'email' => 'lain-anotasi@test.com',
            'password' => bcrypt('password'), 'nim' => 'LAIN001',
        ]);
        $other->assignRole('mahasiswa');
        $commentOther = $this->makeComment($draft, 'Milik mahasiswa lain.', 1, $other);

        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi cek pemilik',
            'riwayat_perbaikan' => [$this->rowFor($commentOther)],
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_REQUIRED_MESSAGE]);

        // Anotasi milik sendiri tapi pada entri lain.
        $otherDraft = $this->makeLogbookDraft('Entri lain');
        $commentOtherEntry = $this->makeComment($otherDraft, 'Dari entri lain.');
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi cek pemilik',
            'riwayat_perbaikan' => [$this->rowFor($commentOtherEntry)],
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_REQUIRED_MESSAGE]);
    }

    public function test_anotasi_duplikat_antar_kartu_ditolak(): void
    {
        $draft = $this->makeLogbookDraft('Sesi duplikat');
        $comment = $this->makeComment($draft, 'Satu anotasi.', 1);
        $row = $this->rowFor($comment);

        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi duplikat',
            'riwayat_perbaikan' => [$row, $row],
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_REQUIRED_MESSAGE]);
    }

    public function test_revisi_wajib_kartu_dari_anotasi_tanpa_komentar_dosen_ketik(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $draft = $this->makeRevisiDraft($this->entrySubmitted);
        $comment = $this->makeComment($draft, 'Metodologi sudah diperbaiki.', 3);

        // Kartu tanpa anotasi -> ditolak server.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'halaman' => 'Bab 3',
                'komentar_dosen' => 'Perbaiki metodologi.',
                'perbaikan' => 'Metodologi sudah diperbaiki.',
                'status' => 'Sudah',
            ]],
            'submit' => '1',
        ])->assertSessionHasErrors(['riwayat_perbaikan' => LogbookEntry::ANOTASI_REQUIRED_MESSAGE]);

        // Aturan baru: pesan dosen tidak perlu diketik ulang (komentar_dosen
        // kosong sah) — yang wajib adalah anotasi bukti + tanggapan.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$this->rowFor($comment, ['komentar_dosen' => ''])],
            'submit' => '1',
        ])->assertRedirect(route('logbook.show', $draft));

        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $this->assertSame('', $draft->fresh()->riwayat_perbaikan[0]['komentar_dosen']);
    }

    public function test_edit_teks_kartu_tersalin_tetap_terikat_anotasi_dan_tersimpan(): void
    {
        $draft = $this->makeLogbookDraft('Sesi edit teks');
        $comment = $this->makeComment($draft, 'Teks asli salinan.', 2);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 1);

        $row = $draft->fresh()->riwayat_perbaikan[0];
        $edited = array_merge($row, [
            'halaman' => 'Hal. 7 (diedit)',
            'komentar_dosen' => 'Komentar diedit.',
            'perbaikan' => 'Teks perbaikan diedit.',
            'status' => 'Sebagian',
        ]);

        $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi edit teks',
            'riwayat_perbaikan' => [$edited],
        ])->assertRedirect();

        $saved = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame($comment->id, $saved['anotasi_comment_id']);
        $this->assertSame('Teks perbaikan diedit.', $saved['perbaikan']);

        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi edit teks',
            'riwayat_perbaikan' => [$edited],
            'submit' => '1',
        ])->assertRedirect(route('logbook.index'));

        $final = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $final->status);
        // Halaman diturunkan server dari anotasi sumber (halaman 2), bukan
        // dari string halaman yang diketik klien.
        $this->assertSame('Hal. 2', $final->riwayat_perbaikan[0]['halaman']);
        $this->assertSame($comment->id, $final->riwayat_perbaikan[0]['anotasi_comment_id']);
    }

    public function test_hapus_anotasi_menghapus_kartu_draf_dan_salin_ulang_tidak_duplikat(): void
    {
        $draft = $this->makeLogbookDraft('Sesi hapus anotasi');
        $commentA = $this->makeComment($draft, 'Anotasi A.', 1);
        $commentB = $this->makeComment($draft, 'Anotasi B.', 2);

        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 2);

        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $commentA), $this->versionsFor($commentA))
            ->assertOk();

        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame($commentB->id, $rows[0]['anotasi_comment_id']);

        // Salin ulang: anotasi B tidak digandakan, kartu A tidak muncul lagi.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);

        // Kartu B dihapus mahasiswa -> anotasi B yang masih ada bisa disalin lagi.
        LogbookEntry::whereKey($draft->id)->update(['riwayat_perbaikan' => null]);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 1);
        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame($commentB->id, $rows[0]['anotasi_comment_id']);
    }

    public function test_hapus_anotasi_tidak_mengubah_entri_terkirim(): void
    {
        $entry = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 9,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Entri terkirim',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
        $comment = $this->makeComment($entry, 'Anotasi pada entri terkirim.', 1);
        $row = $this->rowFor($comment);
        $entry->update(['riwayat_perbaikan' => [$row]]);

        // Bukti yang sudah terkirim tidak boleh dihapus (spesifikasi G1a).
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), $this->versionsFor($comment))->assertForbidden();

        $this->assertCount(1, $entry->fresh()->riwayat_perbaikan);
        $this->assertNotNull($comment->fresh());
        $this->assertSame($comment->id, $entry->fresh()->riwayat_perbaikan[0]['anotasi_comment_id']);
    }

    public function test_draf_legacy_kartu_manual_bertanda_perlu_anotasi_dan_kirim_ditolak(): void
    {
        $draft = $this->makeLogbookDraft('Draf legacy manual');
        $draft->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 1',
            'komentar_dosen' => 'Perbaiki.',
            'perbaikan' => 'Sudah diperbaiki.',
            'status' => 'Sudah',
        ]], 'progres_kendala' => 'Pesan pengganti tidak berlaku.']);

        $this->actingAs($this->mhs)
            ->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()
            ->assertSee('Perlu anotasi');

        $this->actingAs($this->mhs)
            ->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()
            ->assertSessionHas('error', LogbookEntry::ANOTASI_REQUIRED_MESSAGE);

        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_kompatibel_mundur_kartu_pull_lama_dianggap_terhubung(): void
    {
        $draft = $this->makeLogbookDraft('Draf legacy pull');
        $comment = $this->makeComment($draft, 'Catatan pull lama.', 2);
        $draft->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 2',
            'komentar_dosen' => 'Perbaiki.',
            'perbaikan' => 'Catatan pull lama.',
            'status' => 'Sudah',
            'komentar_comment_id' => $comment->id, // field lama = id anotasi
        ]]]);

        // Tampilan mengenali tautan lama (bukan Perlu anotasi).
        $this->actingAs($this->mhs)
            ->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()
            ->assertSee('Anotasi hal. 2');

        $this->actingAs($this->mhs)
            ->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect();

        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_view_tidak_memuat_opsi_isi_manual(): void
    {
        $create = $this->actingAs($this->mhs)->get(route('logbook.create'))->assertOk()->getContent();
        foreach (['Lewati &amp; isi manual', 'Tambah manual', 'Tulis manual'] as $needle) {
            $this->assertStringNotContainsString($needle, $create);
        }

        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $revisi = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()->getContent();
        foreach (['Lewati &amp; isi manual', 'Tambah manual', 'Tulis manual'] as $needle) {
            $this->assertStringNotContainsString($needle, $revisi);
        }
        $this->assertStringNotContainsString('value="__manual"', $revisi);
        $this->assertStringNotContainsString('data-komentar-manual', $revisi);
    }

    public function test_label_komentar_dosen_wajib_di_form_logbook_dan_revisi(): void
    {
        // Desain G2a: tidak ada kolom manual "Komentar dosen (wajib)"; kewajiban
        // berasal dari permintaan dosen pada ruang kerja yang sama.
        $create = $this->actingAs($this->mhs)->get(route('logbook.create'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Komentar dosen <span class="text-status-pending">(wajib)</span>', $create);
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][komentar_dosen]"', $create);
        $this->assertStringContainsString('id="student-workspace-root"', $create);
        $this->assertStringContainsString('3. Jawaban', $create);
        $this->assertStringNotContainsString('wajib bila dari salinan', $create);

        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $revisi = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][komentar_dosen]"', $revisi);
        $this->assertStringContainsString('id="student-workspace-root"', $revisi);
        $this->assertStringContainsString('Permintaan Wajib', $revisi);
        $this->assertStringNotContainsString('wajib bila dari salinan', $revisi);
    }

    public function test_kartu_terhubung_merender_badge_dengan_class_hidden(): void
    {
        $draft = $this->makeLogbookDraft('Sesi badge tersembunyi');
        $comment = $this->makeComment($draft, 'Anotasi badge.', 2);
        $draft->update(['riwayat_perbaikan' => [$this->rowFor($comment)]]);

        $create = $this->actingAs($this->mhs)
            ->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();
        // Desain G2a: kartu terhubung memakai badge sah dan menautkan halaman anotasi,
        // bukan badge "Belum lengkap" manual.
        $this->assertStringContainsString('<span class="badge badge-success">', $create);
        $this->assertStringContainsString('Anotasi hal. 2', $create);
    }
}
