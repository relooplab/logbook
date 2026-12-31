<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;

class RevisionWorkflowTest extends AuditSmokeTest
{
    use DatabaseTransactions;

    private function makeAnnotation(LogbookEntry $entry, string $text = 'Catatan perbaikan.', int $page = 2): PdfComment
    {
        return $entry->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => $page,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    /** Buat anotasi pada draf lalu tarik: kembalikan [comment, row lengkap siap kirim]. */
    private function annotateDraftAndRow(LogbookEntry $draft, string $text = 'Catatan perbaikan.', int $page = 2, array $overrides = []): array
    {
        $comment = $this->makeAnnotation($draft, $text, $page);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();
        $row = ($draft->fresh()->riwayat_perbaikan ?? [])[0] ?? ['anotasi_comment_id' => $comment->id];
        $row['komentar_dosen'] = $overrides['komentar_dosen'] ?? 'Perbaiki bagian ini.';
        $row['perbaikan'] = $overrides['perbaikan'] ?? $row['perbaikan'];
        $row['status'] = $overrides['status'] ?? 'Sudah';
        return [$comment, $row];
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

    public function test_create_workspaces_render_with_one_file_input_each(): void
    {
        $logbook = $this->actingAs($this->mhs)->get(route('logbook.create'));
        $logbook->assertOk()
            ->assertSee('Tambah Entri Logbook')
            ->assertDontSee('Ringkasan Entri')
            ->assertSee('Simpan Draf', false)
            ->assertSee('Info Bimbingan')
            ->assertSee('3. Jawaban')
            ->assertDontSee('lanjut-tanpa-anotasi', false)
            ->assertDontSee('Tambah manual', false)
            // Autosave browser senyap: kartu status tidak lagi dirender.
            ->assertDontSee('Hanya di perangkat ini', false);

        // Wizard revisi butuh target: buat induk yang diminta revisi dulu.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $revisi = $this->actingAs($this->mhs)->get(route('revisi.create'));
        $revisi->assertOk()
            ->assertDontSee('Ringkasan Revisi')
            ->assertSee('Simpan Draf', false)
            ->assertDontSee('Hanya di perangkat ini', false)
            ->assertDontSee('data-autosave-mini="lb-revisi"', false)
            ->assertSee('data-step-status="4"', false);

        foreach ([$logbook, $revisi] as $response) {
            $this->assertSame(1, preg_match_all('/<input\s+type="file"(?=\s|>)/', $response->getContent()));
        }
    }

    public function test_create_revisi_shows_empty_state_when_nothing_to_answer(): void
    {
        // Isolasi penuh: program baru tanpa entri revisi/draf apa pun.
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Kosong', 'email' => 'isolasi-kosong@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI007',
        ]);
        $freshMhs->assignRole('mahasiswa');
        \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Kosong',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);

        $this->actingAs($freshMhs)->get(route('logbook.create-revisi'))
            ->assertOk()
            ->assertSee('Tidak ada yang perlu direvisi', false)
            ->assertSee('Buat Sesi', false)
            ->assertSee('Lihat semua entri', false)
            ->assertDontSee('id="revisi-form"', false);
    }

    public function test_create_wizard_requires_upload_and_resumes_draft(): void
    {
        // Tanpa file: ditolak dengan pesan wajib unggah.
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik tanpa file',
            'progres_kendala' => 'Ringkasan.',
        ])->assertSessionHasErrors('lampiran');

        // Alur draf-cepat: simpan draf berfile, lanjutkan di wizard.
        $draftResponse = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik draf wizard',
            'progres_kendala' => 'Ringkasan draf.',
            'confirm_new_despite_revision' => '1',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draftResponse->assertStatus(201);
        $draftId = $draftResponse->json('entry_id');

        $this->actingAs($this->mhs)
            ->get(route('logbook.create', ['draft_id' => $draftId]))
            ->assertOk()
            ->assertSee('Melanjutkan draf #'.$draftId, false)
            ->assertSee('name="draft_id" value="'.$draftId.'"', false)
            ->assertSee('Sudah diunggah', false)
            // Tombol + stempel simpanan server (bukan autosave browser).
            ->assertSee('Simpan Draf', false)
            ->assertSee('data-draf-saved-at', false)
            ->assertSee('Terakhir disimpan', false)
            ->assertSee('data-status-combined', false)
            ->assertSee('belum dikirim', false)
            ->assertDontSee('Simpan Draft', false)
            ->assertDontSee('Disimpan di server', false);

        // Form baru tanpa draf: tombol ada, elemen stempel server kosong
        // dan tersembunyi (teks 'Terakhir disimpan' lain milik autosave browser).
        $freshHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.create'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Simpan Draf', $freshHtml);
        $this->assertStringContainsString('<p data-draf-saved-at class="hidden"></p>', $freshHtml);
        // Draf #id masih bisa dilanjutkan: status gabungan menawarkan draf itu,
        // bukan mengaku "Belum ada simpanan".
        $this->assertStringContainsString('Draf #'.$draftId.' tersimpan', $freshHtml);
        $this->assertStringNotContainsString('Belum ada simpanan — mulai mengisi', $freshHtml);
        $this->assertStringNotContainsString('Disimpan di server', $freshHtml);

        // Kirim tanpa upload ulang: file draf dipakai, tanpa baris baru.
        // Step 3 memakai kartu jawaban: kirim wajib minimal 1 kartu dari anotasi.
        $before = LogbookEntry::where('mahasiswa_ta_id', LogbookEntry::findOrFail($draftId)->mahasiswa_ta_id)->count();
        $draftModel = LogbookEntry::findOrFail($draftId);
        [$comment, $row] = $this->annotateDraftAndRow($draftModel, 'Perjelas metode', 1, [
            'komentar_dosen' => 'Perjelas metode',
            'perbaikan' => 'Menambah penjelasan metode',
        ]);
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik draf wizard',
            'progres_kendala' => 'Ringkasan final.',
            'riwayat_perbaikan' => [$row],
            'confirm_new_despite_revision' => '1',
            'submit' => '1',
        ])->assertRedirect(route('logbook.index'));
        $this->assertSame($before, LogbookEntry::where('mahasiswa_ta_id', LogbookEntry::findOrFail($draftId)->mahasiswa_ta_id)->count());
        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draftId,
            'status' => LogbookEntry::STATUS_SUBMITTED,
        ]);

        // Viewer dari wizard create kembali ke langkah 3 dengan autopull.
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik viewer',
            'progres_kendala' => 'Ringkasan viewer.',
            'confirm_new_despite_revision' => '1',
            'lampiran' => UploadedFile::fake()->create('v.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $fresh = LogbookEntry::where('topik', 'Topik viewer')->firstOrFail();
        $viewerUrl = route('logbook.pdf-viewer', ['logbook' => $fresh->id, 'from' => 'create-logbook']);
        $this->actingAs($this->mhs)->get($viewerUrl)->assertOk()
            ->assertSee('step', false)
            ->assertSee('autopull', false);
    }

    public function test_revision_is_linked_to_parent_and_copies_review_assignment(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => 'Perbaiki metodologi dan jelaskan hasil pengujian dengan lebih rinci.',
            'reviewed_at' => now(),
        ]);

        $response = $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Metodologi dan hasil pengujian sudah diperbaiki.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                ],
            ],
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('logbook_entries', [
            'parent_entry_id' => $this->entrySubmitted->id,
            'revision_round' => 1,
            'dosen_id' => $this->dosen->id,
            'topik' => $this->entrySubmitted->topik,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ]);
    }

    public function test_only_one_active_revision_is_allowed_per_parent(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $payload = [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan dengan ringkasan yang jelas.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                ],
            ],
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ];

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $payload)->assertRedirect();
        // Submit ulang sebelum dikirim memakai ulang draf yang sama
        // (tetap satu revisi aktif per induk, tanpa duplikat).
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $payload)->assertRedirect();
        $this->assertEquals(1, LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->count());
    }

    public function test_new_manual_card_defaults_to_draft_status(): void
    {
        // Desain G2a: tidak ada select status manual kartu; status tanggapan
        // dipilih pada panel workspace (bukan default "Draf").
        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="Draf"', $html);
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][status]"', $html);
        $this->assertStringContainsString('Tidak ada yang perlu direvisi', $html);
    }

    public function test_submit_without_reupload_keeps_draft_file(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $draftResponse = $this->actingAs($this->mhs)->post(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draftResponse->assertStatus(201);
        $draftId = $draftResponse->json('entry_id');
        $draftFile = LogbookEntry::findOrFail($draftId)->lampiran_path;
        $this->assertNotNull($draftFile);
        $draftModel = LogbookEntry::findOrFail($draftId);
        [$comment, $row] = $this->annotateDraftAndRow($draftModel, 'Metodologi sudah diperbaiki.', 3, [
            'komentar_dosen' => 'Perbaiki metodologi.',
            'perbaikan' => 'Metodologi sudah diperbaiki.',
        ]);

        // Kirim tanpa upload ulang (simulasi refresh wizard): file draf dipakai.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row],
            'submit' => '1',
        ])->assertRedirect(route('logbook.show', $draftId));

        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draftId,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'lampiran_path' => $draftFile,
        ]);
        $this->assertNotEmpty(LogbookEntry::findOrFail($draftId)->riwayat_perbaikan);
    }

    public function test_edit_save_button_is_inside_update_form(): void
    {
        // Satu pintu editor: /logbook/{id}/edit untuk draf logbook kini
        // redirect ke wizard create (?draft_id=), bukan halaman edit lama.
        // Isolasi ke mahasiswa+program baru: gerbang revisi-pending tidak ikut.
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Edit', 'email' => 'isolasi-edit@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI002',
        ]);
        $freshMhs->assignRole('mahasiswa');
        \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Edit',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $this->actingAs($freshMhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik draf berfile',
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->where('status', LogbookEntry::STATUS_DRAFT)->latest('id')->firstOrFail();
        $this->assertNotNull($draft->lampiran_path);

        $this->actingAs($freshMhs)->get(route('logbook.edit', $draft))
            ->assertRedirect(route('logbook.create', ['draft_id' => $draft->id, 'program' => $draft->fresh()->mahasiswaTa->jenis]));

        // Wizard memuat draf + kartu Kelola Draf menawarkannya kembali.
        $html = $this->actingAs($freshMhs)
            ->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Melanjutkan draf #'.$draft->id, $html);
        $this->assertStringContainsString('Kelola Draf', $html);
        $this->assertStringContainsString('Sedang dibuka', $html);

        // Tepat satu draf dan tidak melanjutkan: banner cukup, kartu disembunyikan.
        $freshHtml = $this->actingAs($freshMhs)
            ->get(route('logbook.create'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Lanjutkan draf terakhir', $freshHtml);
        $this->assertStringNotContainsString('Kelola Draf', $freshHtml);

        // Menghapus draf yang sedang dibuka tidak mendarat ke ?draft_id= yatim
        // (404), melainkan ke wizard bersih dengan pesan yang jelas.
        $this->actingAs($freshMhs)
            ->from(route('logbook.create', ['draft_id' => $draft->id]))
            ->post(route('logbook.bulk-destroy'), ['ids' => [$draft->id]])
            ->assertRedirect(route('logbook.create'))
            ->assertSessionHas('success');
        $this->actingAs($freshMhs)->get(route('logbook.create'))->assertOk();
        $this->assertDatabaseMissing('logbook_entries', ['id' => $draft->id]);
    }

    public function test_edit_flags_incomplete_rows_and_allows_completion_then_submit(): void
    {
        // Skenario entri 32: baris ada tapi tak lengkap. Draf revisi kini
        // dilengkapi lewat wizard (edit redirect), simpan via PUT tetap jalan.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $comment = $this->makeAnnotation($draft, 'pas mantap', 1);
        $draft->update(['riwayat_perbaikan' => [
            ['halaman' => 'Hal. 1', 'komentar_dosen' => 'pas mantap', 'perbaikan' => null, 'status' => 'Draf', 'anotasi_comment_id' => $comment->id],
        ]]);

        // Wizard menampilkan tabel draf + penanda belum lengkap.
        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()
            ->assertSee('Melanjutkan draf #'.$draft->id, false);

        // Lengkapi lalu simpan → kirim ke dosen berhasil.
        $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['halaman' => 'Hal. 1', 'komentar_dosen' => 'pas mantap', 'perbaikan' => 'Sudah ditambahkan.', 'status' => 'Sudah', 'anotasi_comment_id' => $comment->id],
            ],
        ])->assertRedirect(route('logbook.show', $draft));
        $this->assertSame(1, $draft->fresh()->completePerbaikanRows()->count());

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_deleting_active_child_restores_parent_to_revisi(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $child = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $this->entrySubmitted->fresh()->status);

        $this->actingAs($this->mhs)->delete(route('logbook.destroy', $child))
            ->assertRedirect(route('logbook.index'));
        $this->assertSame(LogbookEntry::STATUS_REVISI, $this->entrySubmitted->fresh()->status);

        // Induk pulih: tombol buat revisi muncul lagi.
        $this->actingAs($this->mhs)->get(route('logbook.show', $this->entrySubmitted->id))
            ->assertOk()
            ->assertSee('Kirim Perbaikan', false);
    }

    public function test_bulk_delete_restores_stranded_parent(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $child = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)->post(route('logbook.bulk-destroy'), ['ids' => [$child->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $this->entrySubmitted->fresh()->status);
    }

    public function test_show_lists_resume_cta_for_editable_child(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $child = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)->get(route('logbook.show', $this->entrySubmitted->id))
            ->assertOk()
            ->assertSee('Lanjutkan draf', false)
            ->assertSee(route('logbook.edit', $child), false);
    }

    public function test_repair_service_fixes_stranded_row(): void
    {
        // Simulasi warisan: anak dihapus langsung tanpa pemulihan induk.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $childId = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail()->id;
        LogbookEntry::whereKey($childId)->delete();
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $this->entrySubmitted->fresh()->status);

        $this->assertSame(1, \App\Services\RestoreStrandedParents::run());
        $this->assertSame(LogbookEntry::STATUS_REVISI, $this->entrySubmitted->fresh()->status);
        // Idempoten: jalan kedua tidak mengubah apa-apa.
        $this->assertSame(0, \App\Services\RestoreStrandedParents::run());
    }

    public function test_submit_with_comment_status_marks_comments_addressed(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $comment = $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2,
            'comment' => 'Perjelas rumusan masalah.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftResp->json('entry_id'));
        $draftComment = $this->makeAnnotation($draft, 'Rumusan masalah diperjelas.', 1);

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'addressed_comment_status' => [$comment->id => 'Sebagian'],
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 1',
                    'komentar_dosen' => 'Perjelas rumusan masalah.',
                    'perbaikan' => 'Rumusan masalah diperjelas.',
                    'status' => 'Sebagian',
                    'anotasi_comment_id' => $draftComment->id,
                ],
            ],
            'submit' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('pdf_comments', [
            'id' => $comment->id,
            'resolution_status' => PdfComment::STATUS_ADDRESSED,
        ]);
    }

    public function test_comment_status_rejects_unknown_value(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'addressed_comment_status' => [999 => 'Ngawur'],
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('addressed_comment_status.999');
    }

    public function test_create_revisi_renders_comment_status_radios_and_three_status_options(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $comment = $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 3,
            'comment' => 'Tambahkan sitasi primer.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftResp->json('entry_id'));
        $this->makeAnnotation($draft, 'Tambahkan sitasi primer.', 3);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();

        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()
            ->getContent();

        // Desain G2a: radio status komentar manual diganti panel tanggapan
        // workspace dengan tiga status (Sudah/Sebagian/Belum) dan anotasi PDF baru.
        $this->assertStringNotContainsString('name="addressed_comment_status[', $html);
        $this->assertStringContainsString('id="student-workspace-root"', $html);
        $this->assertStringContainsString('Sudah', $html);
        $this->assertStringContainsString('Sebagian', $html);
        $this->assertStringContainsString('Belum', $html);
        $this->assertStringContainsString('Tambahkan sitasi primer', $html);
        $this->assertStringNotContainsString('<option value="Draf"', $html);
        $this->assertStringContainsString('Anotasi hal. 3', $html);
    }

    public function test_edit_redirects_both_draft_kinds_to_wizard(): void
    {
        // Draf revisi → wizard.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)->get(route('logbook.edit', $draft))
            ->assertRedirect(route('logbook.create-revisi', ['draft_id' => $draft->id, 'program' => $draft->fresh()->mahasiswaTa->jenis]));

        // Draf logbook biasa → wizard create (?draft_id=).
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik draf logbook',
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
            'program' => $draft->fresh()->mahasiswaTa->jenis,
        ])->assertRedirect();
        $logbookDraft = LogbookEntry::where('mahasiswa_ta_id', $this->entrySubmitted->mahasiswa_ta_id)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)->where('status', LogbookEntry::STATUS_DRAFT)
            ->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)->get(route('logbook.edit', $logbookDraft))
            ->assertRedirect(route('logbook.create', ['draft_id' => $logbookDraft->id, 'program' => $logbookDraft->fresh()->mahasiswaTa->jenis]));
    }

    public function test_wizard_loads_draft_table_and_file(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Pesan draf.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $draft->update(['riwayat_perbaikan' => [
            ['halaman' => 'Hal. 2', 'komentar_dosen' => 'Perbaiki kutipan.', 'perbaikan' => null, 'status' => 'Belum'],
        ]]);

        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id, 'program' => $draft->fresh()->mahasiswaTa->jenis]))
            ->assertOk()
            ->assertSee('Melanjutkan draf #'.$draft->id, false)
            ->assertSee('Perbaiki kutipan.', false)
            ->assertSee('name="draft_id" value="'.$draft->id.'"', false);
    }

    public function test_submit_with_draft_id_updates_mandiri_draft_without_new_row_or_file(): void
    {
        // Draf mandiri (tanpa induk) + file.
        $draftResponse = $this->actingAs($this->mhs)->post(route('logbook.store-revisi-draft'), [
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draftResponse->assertStatus(201);
        $draftId = $draftResponse->json('entry_id');
        $draftFile = LogbookEntry::findOrFail($draftId)->lampiran_path;
        $taId = LogbookEntry::findOrFail($draftId)->mahasiswa_ta_id;
        $before = LogbookEntry::where('mahasiswa_ta_id', $taId)->count();
        $draft = LogbookEntry::findOrFail($draftId);
        $comment = $this->makeAnnotation($draft, 'Latar diperbaiki.', 1);

        // Kirim tanpa induk tetap ditolak: revisi wajib menempel ke satu entri.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 1',
                    'komentar_dosen' => 'Perbaiki latar.',
                    'perbaikan' => 'Latar diperbaiki.',
                    'status' => 'Sudah',
                    'anotasi_comment_id' => $comment->id,
                ],
            ],
            'submit' => '1',
        ])->assertSessionHasErrors('parent_entry_id');

        // Tautkan ke induk yang meminta revisi, kirim tanpa upload ulang:
        // draf dipakai ulang (tanpa baris/file baru).
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 1',
                    'komentar_dosen' => 'Perbaiki latar.',
                    'perbaikan' => 'Latar diperbaiki.',
                    'status' => 'Sudah',
                    'anotasi_comment_id' => $comment->id,
                ],
            ],
            'submit' => '1',
        ])->assertRedirect(route('logbook.show', $draftId));

        $this->assertSame($before, LogbookEntry::where('mahasiswa_ta_id', $taId)->count());
        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draftId,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'lampiran_path' => $draftFile,
        ]);
    }

    public function test_unknown_draft_id_is_rejected(): void
    {
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'draft_id' => 999999,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('draft_id');
    }

    public function test_comment_options_are_scoped_to_selected_parent(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $commentA = $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1, 'comment' => 'Komentar induk A unik.',
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $other = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->entrySubmitted->mahasiswa_ta_id, 'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => (int) LogbookEntry::where('mahasiswa_ta_id', $this->entrySubmitted->mahasiswa_ta_id)->max('sesi_ke') + 1,
            'topik' => 'Topik lain',
            'tanggal_bimbingan' => now(), 'status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now(),
        ]);
        $other->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2, 'comment' => 'Komentar induk B unik.',
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);

        // Mandiri (tanpa induk): tidak ada opsi komentar id.
        $mandiri = $this->actingAs($this->mhs)->get(route('logbook.create-revisi'))->assertOk()->getContent();
        $doc = new \DOMDocument;
        @$doc->loadHTML($mandiri);
        $xpath = new \DOMXPath($doc);
        $this->assertSame(0, $xpath->query('//option[@data-comment-id]')->length);

        // Induk A terpilih: hanya komentar A di select kartu.
        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftResp->json('entry_id'));
        $this->makeAnnotation($draft, 'Anotasi draf untuk kartu.', 1);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();

        $scoped = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();
        $doc2 = new \DOMDocument;
        @$doc2->loadHTML($scoped);
        $xpath2 = new \DOMXPath($doc2);
        // Desain G2a: konteks induk terpilih menampilkan komentar induk itu saja.
        $this->assertStringContainsString('data-parent-feedback="'.$this->entrySubmitted->id.'"', $scoped);
        $this->assertStringContainsString('Komentar induk A unik.', $scoped);
        $this->assertStringNotContainsString('Komentar induk B unik.', $scoped);
        $this->assertSame(0, $xpath2->query('//option[@data-comment-id]')->length);
    }

    public function test_open_draft_is_excluded_from_parent_dropdown(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()
            ->assertDontSee('<option value="'.$draft->id.'" data-dosen-id', false);
    }

    public function test_step_two_no_longer_offers_manual_skip_anotasi(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi'))
            ->assertOk()
            ->assertDontSee('id="lanjut-tanpa-anotasi"', false)
            ->assertDontSee('Lewati &amp; isi manual', false);
    }

    public function test_show_places_feedback_card_above_compact_revision_notes(): void
    {
        $this->entryRevisi->update([
            'dosen_id' => $this->dosen->id,
            'feedback_dosen' => 'Perbaiki Bab 3 dengan tajam dan rinci.',
            'reviewed_at' => now(),
            'riwayat_perbaikan' => [
                ['halaman' => 'Bab 3', 'komentar_dosen' => 'Perbaiki.', 'perbaikan' => 'Diperbaiki.', 'status' => 'Sudah'],
            ],
        ]);
        $manual = $this->entryRevisi->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2, 'comment' => 'Catatan manual dosen.',
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $manual->replies()->create(['user_id' => $this->mhs->id, 'body' => 'Siap, segera diperbaiki.']);
        $this->entryRevisi->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 9, 'comment' => 'Komentar anotasi berhalaman.',
            'payload' => ['type' => 'highlight', 'page' => 9],
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $this->entryRevisi))
            ->assertOk()->getContent();

        $fb = strpos($html, 'Pesan Dosen');
        $ct = strpos($html, '>Jawaban</h2>');
        $this->assertNotFalse($fb);
        $this->assertNotFalse($ct);
        $this->assertTrue($fb < $ct, 'Pesan dosen harus di atas jawaban.');
        $this->assertStringContainsString('Perbaiki Bab 3 dengan tajam dan rinci.', $html);
        // Daftar manual: tanpa Hal., plus balasan; anotasi berhalaman tidak ikut.
        $this->assertStringContainsString('Catatan manual dosen.', $html);
        $this->assertMatchesRegularExpression('/student-detail-who--student">Anda.*?Siap, segera diperbaiki\./s', $html);
        $this->assertStringNotContainsString('Komentar anotasi berhalaman.', $html);
    }

    public function test_pull_is_idempotent_and_includes_member_annotations(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $mk = function ($userId, $text) use ($draft) {
            return $draft->comments()->create([
                'user_id' => $userId, 'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'page_number' => 4, 'comment' => $text,
                'payload' => ['type' => 'highlight', 'page' => 4],
                'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
            ]);
        };
        $mk($this->mhs->id, 'Anotasi pemilik.');
        $member = \App\Models\User::create(['name' => 'Anggota Kelompok', 'email' => 'anggota-kelompok@test.com',
            'password' => bcrypt('password'), 'nim' => 'A002']);
        $member->assignRole('mahasiswa');
        $draft->mahasiswaTa->members()->attach($member->id);
        $mk($member->id, 'Anotasi anggota.');

        // Pull pertama menarik milik pemilik + anggota; pull kedua tidak duplikat.
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();
        $this->assertSame(2, $first->json('pulled'));
        $second = $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();
        $this->assertSame(0, $second->json('pulled'));
        $this->assertCount(2, array_filter($draft->fresh()->riwayat_perbaikan ?? []));
    }

    public function test_sidebar_badge_counts_threads_and_links_to_filtered_list(): void
    {
        // Isolasi penuh (DB test dipakai bersama).
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Thread', 'email' => 'isolasi-thread@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI006',
        ]);
        $freshMhs->assignRole('mahasiswa');
        $fresh = \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Thread',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $root = LogbookEntry::create([
            'mahasiswa_ta_id' => $fresh->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'dosen_id' => $this->dosen->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Akar isolasi',
            'progres_kendala' => 'Progres.',
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
        ]);
        // Rantai 2 tingkat: induk revisi + anak revisi = 1 thread, bukan 2.
        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $fresh->id,
            'parent_entry_id' => $root->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
            'tanggal_pengiriman' => now()->toDateString(),
        ]);

        $threads = LogbookEntry::pendingRevisionThreadsFor($fresh);
        $this->assertSame(1, $threads->count());
        $this->assertSame($root->id, $threads->first()['root']->id);
        $this->assertTrue($threads->first()['items']->contains('id', $child->id));

        // Sidebar: badge = jumlah thread + link ke daftar terfilter revisi.
        $html = $this->actingAs($freshMhs)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('status=revisi', $html);
    }

    public function test_wizard_dropdown_labels_revision_chain_by_session(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
            'tanggal_pengiriman' => now()->toDateString(),
        ]);

        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()->getContent();
        // Anak revisi dilabeli sesi induknya agar bisa ditemukan.
        $this->assertStringContainsString('Jawaban Sesi '.$this->entrySubmitted->sesi_ke, $html);
    }

    public function test_new_logbook_is_rejected_while_revision_pending_without_confirmation(): void
    {
        // Dosen meminta revisi pada entri yang sudah dikirim.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        // Tanpa centang konfirmasi: sesi logbook baru ditolak agar jawaban
        // revisi tidak dikirim diam-diam lewat thread baru.
        $response = $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi baru penghindar revisi',
            'progres_kendala' => 'Isi revisi yang seharusnya lewat jalur revisi.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $response->assertSessionHasErrors('confirm_new_despite_revision');

        // Form create menampilkan banner + tombol Lanjutkan/Buat Revisi.
        $this->actingAs($this->mhs)->get(route('logbook.create'))
            ->assertOk()
            ->assertSee('revisi menunggu jawabanmu', false)
            ->assertSee('confirm_new_despite_revision', false);

        // Profil lengkap → dashboard gaya baru (bukan tampilan onboarding).
        $this->mhs->forceFill(['whatsapp' => '6281234567890'])->save();

        // Dashboard mengangkat CTA revisi jadi tugas utama.
        $this->actingAs($this->mhs)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-next-step="revision"', false)
            ->assertSee('Kirim Perbaikan');

        // Daftar logbook menampilkan banner yang sama.
        $this->actingAs($this->mhs)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee('revisi menunggu jawabanmu', false);
    }

    public function test_pending_banner_wording_distinguishes_draft_and_parent(): void
    {
        // Isolasi penuh: program baru dengan satu induk diminta revisi.
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Banner', 'email' => 'isolasi-banner@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI004',
        ]);
        $freshMhs->assignRole('mahasiswa');
        $freshTa = \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Banner',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $freshTa->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_REVISI,
            'sesi_ke' => 4,
            'reviewed_at' => now(),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk banner',
        ]);

        // Tanpa draf: kalimat untuk induk.
        $this->actingAs($freshMhs)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee('Sesi 4 diminta revisi — jawab sekarang', false);

        // Dengan draf revisi: kalimat untuk lanjutan draf.
        LogbookEntry::create([
            'mahasiswa_ta_id' => $freshTa->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Jawaban banner',
        ]);
        $this->actingAs($freshMhs)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee('belum dikirim — lanjutkan sekarang', false);
    }

    public function test_draft_submit_is_blocked_while_revision_pending(): void
    {
        // Isolasi penuh: mahasiswa + program + induk baru (DB test dipakai bersama).
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Bypass', 'email' => 'isolasi-bypass@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI003',
        ]);
        $freshMhs->assignRole('mahasiswa');
        $fresh = \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Bypass',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $fresh->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'dosen_id' => $this->dosen->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk isolasi',
            'progres_kendala' => 'Progres.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subDay(),
        ]);

        // Bypass: simpan draf dulu (tanpa submit), lalu kirim belakangan
        // saat revisi lain belum dijawab — harus ditolak juga.
        $store = $this->actingAs($freshMhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf sesi baru',
            'progres_kendala' => 'Progres sesi baru.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $store->assertRedirect();
        $store->assertSessionHasNoErrors();
        $draft = LogbookEntry::where('topik', 'Draf sesi baru')->firstOrFail();

        $parent->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($freshMhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_new_logbook_passes_with_explicit_new_session_confirmation(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        // Dengan pernyataan eksplisit "sesi baru": sesi bimbingan yang sah
        // tetap bisa dibuat (gerbang lunak, bukan blokir keras).
        $this->actingAs($this->mhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Bimbingan bab baru yang sah',
            'progres_kendala' => 'Bimbingan baru, bukan jawaban revisi.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
            'confirm_new_despite_revision' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('logbook_entries', ['topik' => 'Bimbingan bab baru yang sah']);
    }

    public function test_new_logbook_passes_when_no_revision_pending(): void
    {
        // Isolasi: mahasiswa + program baru tanpa entri apa pun.
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Gate', 'email' => 'isolasi-gate@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI001',
        ]);
        $freshMhs->assignRole('mahasiswa');
        $fresh = \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Gate',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);

        // Tanpa revisi pending: tidak ada syarat konfirmasi tambahan.
        $response = $this->actingAs($freshMhs)->post(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi normal',
            'progres_kendala' => 'Progres normal.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('logbook_entries', [
            'mahasiswa_ta_id' => $fresh->id,
            'topik' => 'Sesi normal',
        ]);
    }

    public function test_submit_revision_requires_parent_but_draft_may_be_orphan(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $row = [[
            'halaman' => 'Bab 3',
            'komentar_dosen' => 'Perbaiki metodologi.',
            'perbaikan' => 'Metodologi sudah diperbaiki.',
            'status' => 'Sudah',
        ]];

        // Draf yatim (tanpa induk, tanpa submit): tetap lolos agar alur
        // anotasi-dulu tidak rusak.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Draf pribadi dulu.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $orphan = LogbookEntry::where('jenis', LogbookEntry::JENIS_REVISI)
            ->whereNull('parent_entry_id')->latest('id')->firstOrFail();

        // Kirim draf yatim tanpa induk: ditolak dengan pesan pemilihan induk.
        $comment = $this->makeAnnotation($orphan, 'Metodologi sudah diperbaiki.', 3);
        $row[0]['anotasi_comment_id'] = $comment->id;
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($orphan),
            'draft_id' => $orphan->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan.',
            'riwayat_perbaikan' => $row,
            'submit' => '1',
        ])->assertSessionHasErrors('parent_entry_id');

        // Tautkan ke induk lalu kirim: lolos, ronde terhitung, induk terkunci.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($orphan),
            'draft_id' => $orphan->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan.',
            'riwayat_perbaikan' => $row,
            'submit' => '1',
        ])->assertRedirect();
        $orphan->refresh();
        $this->assertSame($this->entrySubmitted->id, $orphan->parent_entry_id);
        $this->assertSame(1, $orphan->revision_round);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $orphan->status);

        // Wizard mode lanjutkan draf yatim menampilkan banner penautan.
        $freshOrphan = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran_path' => 'lampiran/orphan.pdf',
        ]);
        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $freshOrphan->id]))
            ->assertOk()
            ->assertSee('Draf ini belum menjawab entri mana pun', false);
    }

    public function test_approving_child_closes_parent_chain(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('revisi.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draftId = $draftResp->json('entry_id');
        $draft = LogbookEntry::findOrFail($draftId);
        $comment = $this->makeAnnotation($draft, 'Metodologi sudah diperbaiki.', 3);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan dengan ringkasan yang jelas.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                    'anotasi_comment_id' => $comment->id,
                ],
            ],
            'submit' => '1',
        ])->assertRedirect();
        $child = LogbookEntry::findOrFail($draftId);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $child->status);

        $this->actingAs($this->dosen)->post(route('logbook.approve', $child), [
            'feedback_dosen' => 'Sudah baik, lanjutkan.',
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $child->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $this->entrySubmitted->fresh()->status);
    }

    public function test_repair_service_closes_completed_threads_and_clears_banner(): void
    {
        // Simulasi warisan 11/13: induk revisi + anak approved, tanpa rekonsiliasi.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->entrySubmitted->mahasiswa_ta_id,
            'dosen_id' => $this->dosen->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'status' => LogbookEntry::STATUS_APPROVED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subDay(),
            'tanggal_pengiriman' => now()->subDay()->toDateString(),
        ]);

        // Banner masih menuntut jawaban (false positive).
        $this->assertTrue(LogbookEntry::pendingRevisionsFor($this->ta)->contains('id', $this->entrySubmitted->id));

        $this->assertSame(1, \App\Services\ReconcileApprovedParents::run());
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $this->entrySubmitted->fresh()->status);
        $this->assertFalse(LogbookEntry::pendingRevisionsFor($this->ta)->contains('id', $this->entrySubmitted->id));
        $this->assertSame(0, \App\Services\ReconcileApprovedParents::run());
    }

    public function test_parent_with_active_child_is_not_closed(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->entrySubmitted->mahasiswa_ta_id,
            'dosen_id' => $this->dosen->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'tanggal_pengiriman' => now()->toDateString(),
        ]);

        $this->assertSame(0, \App\Services\ReconcileApprovedParents::run());
        $this->assertSame(LogbookEntry::STATUS_REVISI, $this->entrySubmitted->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $child->fresh()->status);
    }

    public function test_parent_dropdown_shows_topik_and_status(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi'))
            ->assertOk()
            ->assertSee($this->entrySubmitted->topik, false)
            ->assertSee('Revisi Diminta', false);
    }

    public function test_wizard_draft_then_submit_reuses_draft_instead_of_conflict(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draftId = $draftResp->json('entry_id');
        $this->assertNotNull($draftId);
        $draft = LogbookEntry::findOrFail($draftId);
        $comment = $this->makeAnnotation($draft, 'Metodologi sudah diperbaiki.', 3);

        // Langkah 4: kirim dengan induk yang sama → draf eksplisit dipakai ulang, bukan error.
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan dengan ringkasan yang jelas.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                    'anotasi_comment_id' => $comment->id,
                ],
            ],
            'submit' => '1',
        ])->assertRedirect(route('logbook.show', $draftId));

        $this->assertEquals(1, LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->count());
        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draftId,
            'status' => LogbookEntry::STATUS_SUBMITTED,
        ]);

        // Kirim ulang setelah submitted → ditolak dengan pesan actionable.
        $retry = $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                ],
            ],
            'lampiran' => UploadedFile::fake()->create('revisi2.pdf', 100, 'application/pdf'),
            'submit' => '1',
        ]);
        $retry->assertSessionHasErrors('parent_entry_id');
        $this->assertStringContainsString('draf #'.$draftId, session('errors')->get('parent_entry_id')[0]);
    }

    public function test_active_revision_conflict_names_draft_and_offers_resume_link(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $payload = [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sudah dikerjakan dengan ringkasan yang jelas.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Perbaiki metodologi.',
                    'perbaikan' => 'Metodologi sudah diperbaiki.',
                    'status' => 'Sudah',
                ],
            ],
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ];

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $payload)->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $comment = $this->makeAnnotation($draft, 'Metodologi sudah diperbaiki.', 3);
        $payload['riwayat_perbaikan'][0]['anotasi_comment_id'] = $comment->id;

        // Induk terkunci: halaman create-revisi langsung menawarkan "Lanjutkan draf".
        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()
            ->assertSee('Lanjutkan draf #'.$draft->id, false);

        // Setelah draf dikirim eksplisit, submit baru ditolak dengan pesan menyebut draf.
        $payload['submit'] = '1';
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), array_merge($payload, [
            'draft_id' => $draft->id,
        ]))->assertRedirect();
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $payload)
            ->assertSessionHasErrors('parent_entry_id');
        $this->assertStringContainsString(
            'draf #'.$draft->id,
            session('errors')->get('parent_entry_id')[0]
        );
        $this->assertEquals($draft->id, session('active_revision')['id']);

        // Kotak aksi kini menjelaskan draf menunggu review (tidak bisa dilanjutkan).
        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()
            ->assertSee('menunggu review', false);
    }

    public function test_revision_draft_can_be_saved_without_table_then_pulled_from_annotations(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        // 1) Draf tersimpan tanpa tabel perbaikan (alur anotasi-dulu).
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Draf tanpa tabel, mau anotasi dulu.',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $this->assertNull($draft->riwayat_perbaikan);

        // 2) Mahasiswa membuat anotasi perbaikan di PDF drafnya.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Bagian metode sudah dilengkapi.',
            'page_number' => 3,
            'pos_x' => 0.1,
            'pos_y' => 0.1,
            'x2' => 0.4,
            'y2' => 0.2,
        ])->assertCreated();

        // 3) Anotasi endpoint otomatis membuat kartu; pull tetap idempoten.
        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame('Hal. 3', $rows[0]['halaman']);
        $this->assertSame('Bagian metode sudah dilengkapi.', $rows[0]['perbaikan']);

        // 4) Idempoten: pull pertama dan kedua sama-sama tidak menggandakan baris.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);
    }

    public function test_revision_draft_redirects_to_edit_for_annotation_flow(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $response = $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);

        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('logbook.edit', $draft));
        $this->assertNull($draft->riwayat_perbaikan);
    }

    public function test_viewer_back_button_returns_to_wizard_when_from_create_revisi(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        // Dari wizard create: kembali ke wizard langkah 3 + autopull (konteks tidak hilang).
        // @json meng-escape slash (\/); cocokkan bentuk escape-nya.
        $wizardBase = str_replace('/', '\/', route('logbook.create-revisi', [], false));
        $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', ['logbook' => $draft, 'from' => 'create-revisi']))
            ->assertOk()
            ->assertSee($wizardBase, false)
            ->assertSee('step', false)
            ->assertSee('autopull', false)
            ->assertSee('Kembali \u0026 Lengkapi', false);

        // Tanpa param: tetap ke detail entri seperti sebelumnya.
        $showUrl = str_replace('/', '\/', route('logbook.show', $draft, false));
        $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', $draft))
            ->assertOk()
            ->assertSee($showUrl, false);
    }

    private function viewerField(string $html, string $field): mixed
    {
        $pattern = '/\b'.preg_quote($field, '/').':\s*("(?:[^"\\\\]|\\\\.)*"|true|false|null)/';
        $this->assertSame(1, preg_match($pattern, $html, $matches), $field);

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_viewer_honors_explicit_internal_return_to_and_rejects_external(): void
    {
        $origin = '/logbook/create-revisi?draft_id=64&program=ta&step=1';
        $response = $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', [
            'logbook' => $this->entrySubmitted->id,
            'return_to' => $origin,
        ]))->assertOk();
        $html = $response->getContent();
        $this->assertSame(url($origin), $this->viewerField($html, 'returnUrl'));
        $this->assertSame('Kembali ke Kirim Perbaikan', $this->viewerField($html, 'backLabel'));
        $this->assertFalse($this->viewerField($html, 'fromCreateRevisi'));

        $external = $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', [
            'logbook' => $this->entrySubmitted->id,
            'return_to' => 'https://evil.example/logbook/create-revisi',
        ]))->assertOk();
        $this->assertSame(route('logbook.show', $this->entrySubmitted), $this->viewerField($external->getContent(), 'returnUrl'));
    }

    public function test_create_revisi_supports_step_and_autopull_deep_link(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id, 'step' => 3, 'autopull' => 1]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('var initialStep = 3', $html);
        $this->assertStringContainsString('var autoPullOnLoad = true', $html);
    }

    public function test_logbook_draft_requires_file_and_is_idempotent(): void
    {
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Tandai', 'email' => 'isolasi-tandai@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI004',
        ]);
        $freshMhs->assignRole('mahasiswa');
        \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Tandai',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $payload = [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi bertanda',
            'operation_id' => 'op-draft-sesi-bertanda',
            'lampiran' => UploadedFile::fake()->create('sesi.pdf', 100, 'application/pdf'),
        ];
        $this->actingAs($freshMhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi bertanda',
        ])->assertUnprocessable();
        $this->assertSame(0, LogbookEntry::where('topik', 'Sesi bertanda')->count());
        $first = $this->actingAs($freshMhs)->postJson(route('logbook.store-draft'), $payload)
            ->assertCreated()->assertJsonPath('ok', true);
        $draftId = $first->json('entry_id');
        $this->assertNotNull($draftId);
        $this->assertNull(LogbookEntry::findOrFail($draftId)->sesi_ke);
        $this->assertStringContainsString('/pdf/viewer', $first->json('viewer_url'));
        $this->assertStringContainsString('/annotations/pull', $first->json('pull_url'));
        $second = $this->actingAs($freshMhs)->postJson(route('logbook.store-draft'), $payload)
            ->assertOk()->assertJsonPath('reused', true);
        $this->assertSame($draftId, $second->json('entry_id'));
    }

    public function test_logbook_pull_fills_cards_and_submit_attaches_session(): void
    {
        $freshMhs = \App\Models\User::create([
            'name' => 'Mhs Isolasi Salin', 'email' => 'isolasi-salin@test.com',
            'password' => bcrypt('password'), 'nim' => 'ISOLASI005',
        ]);
        $freshMhs->assignRole('mahasiswa');
        \App\Models\MahasiswaTa::create([
            'user_id' => $freshMhs->id,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Isolasi Salin',
            'jenis' => \App\Models\MahasiswaTa::JENIS_TA,
            'status_ta' => \App\Models\MahasiswaTa::STATUS_AKTIF,
        ]);
        $draftId = $this->actingAs($freshMhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi salin',
            'lampiran' => UploadedFile::fake()->create('sesi.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('entry_id');
        $draft = LogbookEntry::findOrFail($draftId);
        $draft->comments()->create([
            'user_id' => $freshMhs->id, 'file_type' => \App\Models\PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2, 'comment' => 'Bagian latar kurang contoh.',
            'payload' => ['type' => 'highlight', 'page' => 2],
            'resolution_status' => \App\Models\PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $this->actingAs($freshMhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 1)->assertJsonPath('rows.0.halaman', 'Hal. 2');
        $rows = $draft->fresh()->riwayat_perbaikan ?? [];
        $this->assertNotEmpty($rows);
        $this->assertStringContainsString('Bagian latar kurang contoh.', $rows[0]['perbaikan'] ?? '');
        // Kartu pull berstatus Draf + komentar manual kosong: lengkapi dulu.
        $rows[0]['komentar_dosen'] = 'Perjelas latar dengan contoh';
        $rows[0]['status'] = 'Sudah';
        $this->actingAs($freshMhs)->post(route('logbook.store'), [
            ...$this->versionsForId($draftId),
            'draft_id' => $draftId,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi salin',
            'riwayat_perbaikan' => $rows,
            'submit' => '1',
        ])->assertRedirect();
        $draft->refresh();
        $this->assertSame(1, $draft->sesi_ke);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->status);
    }

    public function test_logbook_draft_respects_revision_gate(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi bypass',
            'lampiran' => UploadedFile::fake()->create('sesi.pdf', 100, 'application/pdf'),
        ])->assertUnprocessable();
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi bypass',
            'confirm_new_despite_revision' => '1',
            'lampiran' => UploadedFile::fake()->create('sesi.pdf', 100, 'application/pdf'),
        ])->assertCreated();
    }

    public function test_draft_endpoint_saves_file_and_returns_viewer_urls(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);

        $response->assertCreated()->assertJsonPath('ok', true);
        $entryId = $response->json('entry_id');
        $this->assertNotNull($entryId);
        $this->assertStringContainsString('/pdf/viewer', $response->json('viewer_url'));
        $this->assertStringContainsString('/annotations/pull', $response->json('pull_url'));
        $this->assertDatabaseHas('logbook_entries', ['id' => $entryId, 'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
        $this->assertNotNull(LogbookEntry::find($entryId)->lampiran_path);

        // Wizard create memakai tombol Lanjut-ke-anotasi (bukan wizard-next biasa).
        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="lanjut-anotasi"', $html);
        $this->assertStringContainsString('Lanjut menandai', $html);
    }

    public function test_draft_endpoint_requires_file(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ])->assertUnprocessable();
    }

    public function test_draft_endpoint_reuses_recent_draft_for_double_tab(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $payload = [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'operation_id' => 'op-rev-double-tab-1',
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ];

        $first = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertCreated()->assertJsonPath('ok', true);
        // Tab kedua menekan Lanjut lagi → pakai ulang draf (200 + reused), bukan entri baru.
        $second = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('reused', true);

        $this->assertSame($first->json('entry_id'), $second->json('entry_id'));
        $this->assertSame(1, LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->count());
    }

    public function test_viewer_flags_non_pdf_for_download_notice(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();
        $draft->update(['lampiran_original_name' => 'revisi.docx']);

        $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', $draft))
            ->assertOk()->assertSee('isDraftPdf: false', false);
    }

    public function test_audit_fixes_single_complete_definition_and_honest_wizard(): void
    {
        // FIX 2: helper tunggal - kartu kosong TIDAK lengkap; status tidak
        // lagi menjadi syarat (Draf pun lengkap bila halaman/komentar/isi ada).
        $this->assertFalse(LogbookEntry::isPerbaikanRowComplete([
            'halaman' => 'Hal. 1', 'komentar_dosen' => 'X', 'perbaikan' => '', 'status' => LogbookEntry::PERBAIKAN_SUDAH,
        ]));
        $this->assertTrue(LogbookEntry::isPerbaikanRowComplete([
            'halaman' => 'Hal. 1', 'komentar_dosen' => 'X', 'perbaikan' => 'Y', 'status' => LogbookEntry::PERBAIKAN_DRAF,
        ]));
        $this->assertTrue(LogbookEntry::isPerbaikanRowComplete([
            'halaman' => 'Hal. 1', 'komentar_dosen' => 'X', 'perbaikan' => 'Y', 'status' => LogbookEntry::PERBAIKAN_SUDAH,
        ]));

        // FIX 1: wizard create tidak menjanjikan tombol aktif tanpa draf.
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="student-workspace-root"', $html);
        $this->assertStringContainsString('Draf tersimpan sendiri', $html);

        // FIX 5: gate kirim nonaktif sejak muat (bukan menunggu ketikan).
        $this->assertStringContainsString('id="btn-kirim"', $html);
        $this->assertStringContainsString('id="kirim-hint"', $html);

        // Tombol Lanjut langkah 1 terkabel + ada peringatan bila belum memilih.
        $this->assertStringContainsString('class="wizard-next ', $html);
        $this->assertStringContainsString('id="step1-hint"', $html);
        $this->assertStringContainsString('tryAdvance', $html);
    }

    public function test_review_round3_field_order_copy_and_readiness(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftResp->json('entry_id'));
        $this->makeAnnotation($draft, 'Catatan urutan kolom.', 2);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))->assertOk();
        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();

        // Desain G2a: tidak ada input manual kartu; ruang kerja workspace menggantinya.
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][komentar_dosen]"', $html);
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][perbaikan]"', $html);
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][status]"', $html);
        $this->assertStringContainsString('id="student-workspace-root"', $html);
        $this->assertStringContainsString('data-server-fallback', $html);

        // F3: panel review read-only + tombol Ubah kembali ke langkah 3.
        $this->assertStringContainsString('Pesan untuk Dosen', $html);
        $this->assertStringContainsString('data-ubah-pesan', $html);

        // R3+R4: heading hasil + anchor kartu.
        $this->assertStringContainsString('3. Tanggapi Permintaan</h2>', $html);
        $this->assertStringContainsString('id="kartu-perbaikan"', $html);
        $this->assertStringContainsString('id="workspace-request-list"', $html);

        // R5: label tanggal jujur + R8 live-region + F5 gerbang kirim.
        $this->assertStringContainsString('Tanggal revisi', $html);
        $this->assertStringContainsString('Belum lengkap', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('badge-pending', $html);
        $this->assertStringContainsString('Anotasi hal.', $html);

        // R1: kunci draf ganda + R9: guard nomor langkah.
        $this->assertStringContainsString('savingDraft', $html);
        $this->assertStringContainsString('loader-circle', $html);
    }

    public function test_pull_reports_skipped_empty_annotations(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        // Anotasi kosong: ditandai + dilaporkan, tidak mengganda.
        $empty = $draft->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => '',
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0)->assertJsonPath('skipped_empty', 1);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0)->assertJsonPath('skipped_empty', 0);
        $this->assertTrue((bool) $empty->fresh()->payload['pulled_to_riwayat']);
    }

    public function test_pulled_rows_have_no_draft_status_and_can_submit(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Perbaiki bagian ini.',
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.3, 'y2' => 0.2,
        ])->assertCreated();

        // Anotasi endpoint draf langsung membuat kartu; pull tidak menggandakan.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);

        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertArrayNotHasKey('status', $rows[0]);
        $this->assertNull(LogbookEntry::perbaikanStatus($rows[0]));

        // Tanpa status Draf, baris beranotasi sah cukup untuk dikirim.
        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_double_pull_does_not_duplicate_annotation_row(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ]);
        $draft = LogbookEntry::where('parent_entry_id', $this->entrySubmitted->id)->latest('id')->firstOrFail();

        $comment = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satu anotasi.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.3, 'y2' => 0.2,
        ])->assertCreated()->json();

        // Tarikan ganda (auto-pull + klik Salin) tidak boleh menggandakan baris.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);

        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $this->assertSame($comment['id'], $rows[0]['anotasi_comment_id']);
        $this->assertSame('Satu anotasi.', $rows[0]['perbaikan']);
    }

    public function test_submitted_revision_with_open_dosen_feedback_is_answerable(): void
    {
        // TA fresh agar kebal polusi antar-test: hanya baris milik TA ini.
        $mhs = \App\Models\User::create([
            'name' => 'Mhs FollowUp', 'email' => 'followup-mhs@test.com',
            'password' => bcrypt('password'), 'nim' => 'F001',
        ]);
        $mhs->assignRole('mahasiswa');
        $ta = \App\Models\MahasiswaTa::create([
            'user_id' => $mhs->id, 'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'TA FollowUp', 'status_ta' => 'aktif',
        ]);
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id, 'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1, 'dosen_id' => $this->dosen->id,
            'tanggal_bimbingan' => now(), 'topik' => 'sesi followup',
            'progres_kendala' => 'progres', 'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        // Jawaban revisi terkirim + feedback dosen terbuka tanpa keputusan
        // formal: tidak buntu — masuk pending, ada aksi, ada tombol.
        $answer = LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'parent_entry_id' => $parent->id,
            'revision_round' => 1,
            'sesi_ke' => null,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $this->dosen->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'submitted_at' => now(),
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ]);
        $answer->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Perjelas bagian ini.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'published_at' => now(),
        ]);

        $this->assertTrue($answer->fresh()->needsFollowUpAnswer());
        $pending = LogbookEntry::pendingRevisionsFor($ta);
        $this->assertTrue($pending->contains('id', $answer->id));

        $action = LogbookEntry::pendingRevisionActionFor($ta);
        $this->assertSame('parent', $action['kind']);
        $this->assertStringContainsString('parent_entry_id='.$answer->id, $action['url']);

        $this->actingAs($mhs)->get(route('logbook.show', $answer))
            ->assertOk()
            ->assertSee('Kirim Perbaikan', false);

        // Guard: ada anak revisi aktif -> tidak eligible lagi.
        LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'parent_entry_id' => $answer->id,
            'revision_round' => 2,
            'sesi_ke' => null,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $this->dosen->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ]);
        $this->assertFalse($answer->fresh()->needsFollowUpAnswer());
        $this->assertFalse(LogbookEntry::pendingRevisionsFor($ta)->contains('id', $answer->id));
    }

    public function test_revision_submit_requires_complete_table(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);

        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->entrySubmitted->mahasiswa_ta_id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'revision_round' => 1,
            'sesi_ke' => null,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $this->dosen->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ]);

        // Draf tanpa tabel tidak boleh dikirim ke dosen.
        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
    }

    public function test_saving_revision_draft_does_not_mark_comments_addressed(): void
    {
        $this->entrySubmitted->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now()]);
        $comment = $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Tambahkan penjelasan pada bagian ini.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'addressed_comment_status' => [$comment->id => 'Sebagian'],
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Perbaikan sedang disiapkan dalam draft.',
            'riwayat_perbaikan' => [
                [
                    'halaman' => 'Bab 3',
                    'komentar_dosen' => 'Tambahkan penjelasan pada bagian ini.',
                    'perbaikan' => 'Penjelasan sedang disiapkan.',
                    'status' => 'Sebagian',
                ],
            ],
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $this->assertDatabaseHas('pdf_comments', [
            'id' => $comment->id,
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);
    }

    public function test_comment_moves_from_open_to_addressed_then_resolved(): void
    {
        $comment = $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Jelaskan sumber data pada halaman ini.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
            // Komentar lama yang sudah terbit tetap bisa dibuka/dijawab.
            'published_at' => now(),
        ]);

        $this->actingAs($this->mhs)
            ->postJson(route('pdf-comments.resolve', $comment))
            ->assertForbidden();
        $this->assertSame(PdfComment::STATUS_OPEN, $comment->fresh()->resolution_status);

        // Status "addressed" datang dari Kirim Perbaikan, bukan dari viewer.
        $comment->update(['resolution_status' => PdfComment::STATUS_ADDRESSED]);

        $this->actingAs($this->dosen)
            ->postJson(route('pdf-comments.resolve', $comment))
            ->assertJsonPath('resolution_status', PdfComment::STATUS_RESOLVED);
    }

    public function test_create_revisi_prefills_rows_from_parent_comments(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
        ]);

        $this->entrySubmitted->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 3,
            'comment' => 'Perbaiki diagram pada bab ini.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $this->entrySubmitted->id]))
            ->assertOk()
            ->assertSee('Hal. 3')
            ->assertSee('Perbaiki diagram pada bab ini.');
    }

    public function test_submit_revisi_without_pesan_does_not_500(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
        ]);

        // "Pesan untuk Dosen" (progres_kendala) opsional — dikosongkan.
        $draftResp = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftResp->json('entry_id'));
        $comment = $this->makeAnnotation($draft, 'Sudah.', 3);
        $response = $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => '',
            'riwayat_perbaikan' => [
                ['halaman' => 'Hal. 3', 'komentar_dosen' => 'Perbaiki diagram.', 'perbaikan' => 'Sudah.', 'status' => 'Sudah', 'anotasi_comment_id' => $comment->id],
            ],
            'submit' => '1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draft->id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'progres_kendala' => null,
        ]);
    }

    public function test_update_revisi_without_pesan_does_not_500(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
        ]);

        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->entrySubmitted->mahasiswa_ta_id,
            'parent_entry_id' => $this->entrySubmitted->id,
            'revision_round' => 1,
            'sesi_ke' => null, // revisi: sesi tidak dipakai (null)
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $this->dosen->id,
            'topik' => $this->entrySubmitted->topik,
            'progres_kendala' => 'Pesan awal',
            'tanggal_pengiriman' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ]);

        $response = $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => '',
            'riwayat_perbaikan' => [
                ['halaman' => 'Hal. 3', 'komentar_dosen' => 'Perbaiki diagram.', 'perbaikan' => 'Sudah.', 'status' => 'Sudah'],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('logbook_entries', [
            'id' => $draft->id,
            'progres_kendala' => null,
        ]);
    }

    public function test_revision_feedback_must_be_meaningful(): void
    {
        $this->actingAs($this->dosen)
            ->post(route('logbook.request-revisi', $this->entrySubmitted), ['feedback_dosen' => 'Perbaiki.'])
            ->assertSessionHasErrors('feedback_dosen');
    }

    public function test_dosen_can_reopen_approved_to_submitted(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($this->dosen)
            ->post(route('logbook.reopen', $this->entrySubmitted))
            ->assertRedirect();

        $this->assertDatabaseHas('logbook_entries', [
            'id' => $this->entrySubmitted->id,
            'status' => LogbookEntry::STATUS_SUBMITTED,
        ]);
        $this->assertNull($this->entrySubmitted->fresh()->reviewed_at);
    }

    public function test_dosen_can_request_revisi_again_on_approved(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);

        $feedback = 'Ternyata masih ada bagian metodologi yang perlu diperbaiki lagi dengan detail.';

        $this->actingAs($this->dosen)
            ->post(route('logbook.reopen-revisi', $this->entrySubmitted), ['feedback_dosen' => $feedback])
            ->assertRedirect();

        $this->assertDatabaseHas('logbook_entries', [
            'id' => $this->entrySubmitted->id,
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => $feedback,
        ]);
    }

    public function test_reopen_revisi_requires_meaningful_feedback(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($this->dosen)
            ->post(route('logbook.reopen-revisi', $this->entrySubmitted), ['feedback_dosen' => 'Perbaiki.'])
            ->assertSessionHasErrors('feedback_dosen');
    }

    public function test_mahasiswa_cannot_reopen_approved(): void
    {
        $this->entrySubmitted->update([
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($this->mhs)
            ->post(route('logbook.reopen', $this->entrySubmitted))
            ->assertForbidden();

        $this->actingAs($this->mhs)
            ->post(route('logbook.reopen-revisi', $this->entrySubmitted), ['feedback_dosen' => 'Mahasiswa mencoba membuka kembali entri yang disetujui.'])
            ->assertForbidden();
    }

    public function test_reopen_only_from_approved_status(): void
    {
        // entrySubmitted masih berstatus submitted → reopen harus 403 via policy.
        $this->actingAs($this->dosen)
            ->post(route('logbook.reopen', $this->entrySubmitted))
            ->assertForbidden();
    }
}
