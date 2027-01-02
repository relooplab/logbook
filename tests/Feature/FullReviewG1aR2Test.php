<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1a-R2 — integritas rantai revisi, identitas operasi, kontrak versi,
 * dan kanonisasi payload anotasi untuk viewer.
 */
class FullReviewG1aR2Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = User::create([
            'name' => 'Dosen R2', 'email' => 'r2-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'R2'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mahasiswa R2', 'email' => 'r2-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'R2'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul R2',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    // ------------------------------------------------------------ helpers

    private function pdf(string $name = 'draft.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    /** PDF sintetis dengan byte nyata (isi berbeda bisa dibedakan). */
    private function pdfBytes(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".$bytes);
    }

    private function createDraft(array $overrides = []): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik R2',
            'lampiran' => $this->pdf(),
        ], $overrides))->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function annotate(LogbookEntry $entry, string $text = 'Catatan R2.', int $page = 1, array $extra = []): array
    {
        $fresh = $entry->fresh();

        return $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ], $extra))->assertCreated()->json();
    }

    private function replacePdf(LogbookEntry $entry, string $name = 'pengganti.pdf'): void
    {
        $fresh = $entry->fresh();
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $entry), [
            'tanggal_bimbingan' => $fresh->tanggal_bimbingan?->toDateString() ?? now()->toDateString(),
            'topik' => $fresh->topik,
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
            'lampiran' => $this->pdf($name),
        ])->assertOk();
    }

    private function updateJson(LogbookEntry $entry, array $extra = []): TestResponse
    {
        $fresh = $entry->fresh();
        $base = $fresh->jenis === LogbookEntry::JENIS_REVISI
            ? ['tanggal_pengiriman' => now()->toDateString()]
            : ['tanggal_bimbingan' => now()->toDateString(), 'topik' => $fresh->topik];

        return $this->actingAs($this->mhs)->putJson(route('logbook.update', $entry), array_merge($base, [
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ], $extra));
    }

    private function submitJson(LogbookEntry $entry, array $extra = []): TestResponse
    {
        $fresh = $entry->fresh();

        return $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry), array_merge([
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ], $extra));
    }

    private function vers(LogbookEntry $entry, array $extra = []): array
    {
        $fresh = $entry->fresh();

        return array_merge([
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ], $extra);
    }

    private function makeParent(int $sesi = 99, array $overrides = []): LogbookEntry
    {
        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk R2 '.$sesi,
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/parent.pdf',
            'lampiran_original_name' => 'parent.pdf',
            'content_version' => 1,
            'file_version' => 1,
        ], $overrides));
    }

    private function createRevisiDraft(?LogbookEntry $parent, array $overrides = []): LogbookEntry
    {
        $payload = array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ], $overrides);
        if ($parent !== null) {
            $payload = array_merge(['parent_entry_id' => $parent->id], $payload);
        }
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertCreated();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function revisiRow(array $ann, string $status = 'Sudah', string $text = 'Tanggapan.'): array
    {
        return [
            'row_id' => $ann['row']['row_id'] ?? (string) Str::uuid(),
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => $text,
            'status' => $status,
        ];
    }

    private function fragment(int $page, array $coords): string
    {
        return 'page='.$page.'&xywh=normalized:'.implode(',', $coords);
    }

    private function w3cPayload(string $text, int $page, array $coords, ?array $native = null, ?string $source = null, string $type = 'Annotation'): array
    {
        $selector = [
            'type' => 'FragmentSelector',
            'conformsTo' => 'http://www.w3.org/TR/media-frags/',
            'value' => $this->fragment($page, $coords),
        ];
        if ($native !== null) {
            $selector['native'] = $native;
        }
        $target = ['type' => 'SpecificResource', 'selector' => $selector];
        if ($source !== null) {
            $target['source'] = $source;
        }

        return [
            '@context' => 'http://www.w3.org/ns/anno.jsonld',
            'type' => $type,
            'motivation' => 'commenting',
            'body' => [[
                'type' => 'TextualBody', 'value' => $text, 'purpose' => 'commenting', 'resolved' => false,
            ]],
            'target' => $target,
        ];
    }

    private function expectedSource(LogbookEntry $entry, string $fileType = PdfComment::FILE_TYPE_DRAFT): string
    {
        return 'urn:logbook-ta:entry:'.$entry->id.':'.$fileType;
    }

    // =============================================================== A

    public function test_a_self_unsubmitted_draft_and_cycle_parents_are_rejected(): void
    {
        $parent = $this->makeParent();

        // Draf revisi yatim (belum terikat).
        $orphan = $this->createRevisiDraft(null, ['lampiran' => $this->pdf('orphan.pdf')]);
        $this->assertNull($orphan->fresh()->parent_entry_id);

        // Draf tidak boleh menjadi induk dirinya sendiri (submit & endpoint draf).
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            'draft_id' => $orphan->id,
            'parent_entry_id' => $orphan->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertNull($orphan->fresh()->parent_entry_id);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'draft_id' => $orphan->id,
            'parent_entry_id' => $orphan->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ], $this->vers($orphan)))->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertNull($orphan->fresh()->parent_entry_id);

        // Anak revisi yang belum pernah dikirim (revision_in_progress + submitted_at null)
        // tidak boleh dipakai sebagai induk.
        $child = $this->createRevisiDraft($parent);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->status);
        $this->assertNull($child->submitted_at);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            'parent_entry_id' => $child->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('anak-dari-draf.pdf'),
            'riwayat_perbaikan' => [['perbaikan' => 'x']],
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $child->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('anak-dari-draf2.pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(0, LogbookEntry::where('parent_entry_id', $child->id)->count());

        // Draf yatim yang punya anak (induk dikunci oleh guard policy) tidak
        // bisa diubah untuk membentuk siklus: ditolak 404 sebelum validasi.
        $p2 = $this->makeParent(100);
        $p2->update(['parent_entry_id' => $orphan->id]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge([
            'draft_id' => $orphan->id,
            'parent_entry_id' => $p2->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ], $this->vers($orphan)))->assertNotFound();
        $this->assertNull($orphan->fresh()->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $p2->fresh()->status);

        // Rantai induk siklik di data lama (P <-> Q) ditolak penelusuran terbatas.
        $orphan2 = $this->createRevisiDraft(null, ['lampiran' => $this->pdf('orphan2.pdf')]);
        $cycA = $this->makeParent(103);
        $cycB = $this->makeParent(104);
        $cycA->update(['parent_entry_id' => $cycB->id]);
        $cycB->update(['parent_entry_id' => $cycA->id]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge([
            'draft_id' => $orphan2->id,
            'parent_entry_id' => $cycA->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ], $this->vers($orphan2)))->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertNull($orphan2->fresh()->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $cycA->fresh()->status);
    }

    public function test_a_explicit_parent_mismatch_rejected_on_draft_endpoint_and_submit(): void
    {
        $p1 = $this->makeParent(101);
        $p2 = $this->makeParent(102);
        $draft = $this->createRevisiDraft($p1);
        $originalPath = $draft->lampiran_path;

        // Endpoint draf dengan induk eksplisit berbeda.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'draft_id' => $draft->id,
            'parent_entry_id' => $p2->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('pindah.pdf'),
        ], $this->vers($draft)))->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame($p1->id, $draft->fresh()->parent_entry_id);
        $this->assertSame($originalPath, $draft->fresh()->lampiran_path);
        $this->assertSame(1, (int) $draft->fresh()->file_version);

        // Endpoint simpan revisi dengan induk eksplisit berbeda.
        $ann = $this->annotate($draft, 'Tanggapan eksplisit.', 1);
        $rows = [$this->revisiRow($ann, 'Sudah', 'Tanggapan eksplisit.')];
        $this->updateJson($draft, ['riwayat_perbaikan' => $rows])->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge([
            'draft_id' => $draft->id,
            'parent_entry_id' => $p2->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->vers($draft)))->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame($p1->id, $draft->fresh()->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);

        // Endpoint submit dengan induk eksplisit berbeda.
        $this->submitJson($draft, [
            'parent_entry_id' => $p2->id,
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->submitted_at);

        // Induk eksplisit yang cocok tetap diterima.
        $this->submitJson($draft, [
            'parent_entry_id' => $p1->id,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $this->assertSame($p1->id, $draft->fresh()->parent_entry_id);
    }

    public function test_a_two_level_chain_round_limit_and_wrong_round(): void
    {
        $l = $this->makeParent(110);
        $r1 = $this->createRevisiDraft($l);
        $this->assertSame(1, (int) $r1->fresh()->revision_round);

        $a = $this->annotate($r1, 'Tahap satu.', 1);
        $rows = [$this->revisiRow($a, 'Sudah', 'Tahap satu.')];
        $this->updateJson($r1, ['riwayat_perbaikan' => $rows])->assertOk();
        $this->submitJson($r1)->assertOk();
        $r1 = $r1->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->status);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $l->fresh()->status);

        // Dosen meminta revisi atas kiriman R1 (putaran kedua).
        $r1->update(['status' => LogbookEntry::STATUS_REVISI, 'reviewed_at' => now(), 'submitted_at' => now()]);
        $r2 = $this->createRevisiDraft($r1);
        $this->assertSame($r1->id, $r2->fresh()->parent_entry_id);
        $this->assertSame(2, (int) $r2->fresh()->revision_round);

        // Simpan baris dengan putaran benar terlebih dahulu (masih draf).
        $b = $this->annotate($r2, 'Tahap dua.', 2);
        $rows2 = [$this->revisiRow($b, 'Sudah', 'Tahap dua.')];
        $this->updateJson($r2, ['riwayat_perbaikan' => $rows2])->assertOk();

        // Putaran salah (tidak sama dengan induk + 1) ditolak saat simpan & kirim.
        $r2->update(['revision_round' => 1]);
        $this->updateJson($r2, ['riwayat_perbaikan' => $rows2])
            ->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->submitJson($r2)
            ->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $r2->fresh()->status);

        // Setelah putaran benar, kiriman lolos.
        $r2->update(['revision_round' => 2]);
        $this->submitJson($r2)->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r2->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $r1->fresh()->status);

        // Batas putaran: induk di MAX_REVISION_ROUND tidak boleh menerima anak baru.
        $limit = $this->makeParent(111, [
            'status' => LogbookEntry::STATUS_REVISI,
            'revision_round' => LogbookEntry::MAX_REVISION_ROUND,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $limit->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('lewat-batas.pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(0, LogbookEntry::where('parent_entry_id', $limit->id)->count());
    }

    public function test_a_orphan_draft_can_be_saved_then_bound_to_valid_parent(): void
    {
        $parent = $this->makeParent(120);
        $orphan = $this->createRevisiDraft(null, ['lampiran' => $this->pdf('yatim.pdf')]);
        $this->assertNull($orphan->fresh()->parent_entry_id);

        // Masih yatim: boleh disimpan sebagai draf (draft endpoint) tanpa induk.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'draft_id' => $orphan->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ], $this->vers($orphan)))->assertStatus(200);
        $this->assertNull($orphan->fresh()->parent_entry_id);

        // Diikat sah lewat endpoint draf: putaran 1, induk masuk revision_in_progress.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'draft_id' => $orphan->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ], $this->vers($orphan)))->assertStatus(200);
        $this->assertSame($parent->id, $orphan->fresh()->parent_entry_id);
        $this->assertSame(1, (int) $orphan->fresh()->revision_round);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);
    }

    // =============================================================== B

    public function test_b_operation_identity_covers_action_target_content_file_bytes_and_zero_id(): void
    {
        // Idempoten create logbook dengan isi byte sama.
        $payload = [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Operasi identik',
            'operation_id' => 'op-r2-create-1',
            'lampiran' => $this->pdfBytes('sama.pdf', 'ISI-A-123'),
        ];
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.store'), $payload)
            ->assertOk()->json('entry_id');
        $retry = $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('sama.pdf', 'ISI-A-123'),
        ]))->assertOk()->assertJsonPath('reused', true)->json('entry_id');
        $this->assertSame($first, $retry);
        $this->assertSame(1, LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->count());

        // Topik berbeda dengan kunci sama -> konflik.
        $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge($payload, [
            'topik' => 'Topik berubah',
            'lampiran' => $this->pdfBytes('sama.pdf', 'ISI-A-123'),
        ]))->assertStatus(409);
        $this->assertSame('Operasi identik', LogbookEntry::findOrFail($first)->topik);
        $this->assertSame(1, LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->count());

        // Byte PDF berbeda dengan nama & ukuran sama -> konflik.
        $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('sama.pdf', 'ISI-B-999'),
        ]))->assertStatus(409);
        $this->assertSame(1, LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->count());

        // Kunci sama dijalankan pada aksi/endpoint lain -> konflik.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Aksi lain',
            'operation_id' => 'op-r2-create-1',
            'lampiran' => $this->pdfBytes('sama.pdf', 'ISI-A-123'),
        ])->assertStatus(409);

        // operation_id='0' ditolak validasi, bukan dilewati diam-diam.
        $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Id nol',
            'operation_id' => '0',
            'lampiran' => $this->pdf('nol.pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('operation_id');

        // Endpoint draf: retry create idempoten; kunci milik entri lain ditolak.
        $draftPayload = [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf operasi',
            'operation_id' => 'op-r2-draft-1',
            'lampiran' => $this->pdfBytes('draf.pdf', 'ISI-D-1'),
        ];
        $d1 = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $draftPayload)
            ->assertCreated()->json('entry_id');
        $d2 = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $draftPayload)
            ->assertOk()->assertJsonPath('reused', true)->json('entry_id');
        $this->assertSame($d1, $d2);

        // Topik berbeda dengan kunci sama pada retry draf -> konflik, bukan sukses semu.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($draftPayload, [
            'topik' => 'Draf isi beda',
        ]))->assertStatus(409);
        $this->assertSame('Draf operasi', LogbookEntry::findOrFail($d1)->topik);

        // Draft_id lain memakai kunci milik entri lain -> konflik; draf target tidak tersentuh.
        $other = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf lain',
            'status' => LogbookEntry::STATUS_DRAFT,
            'lampiran_path' => 'lampiran/lain.pdf',
            'content_version' => 1,
            'file_version' => 1,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge([
            'draft_id' => $other->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Coba pakai kunci entri lain',
            'operation_id' => 'op-r2-draft-1',
        ], $this->vers($other)))->assertStatus(409);
        $this->assertSame('Draf lain', $other->fresh()->topik);
        $this->assertNull($other->fresh()->operation_id);

        // Update draf ber-operation_id sama dengan isi berbeda -> konflik.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge([
            'draft_id' => $d1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ubah isi draf',
            'operation_id' => 'op-r2-draft-1',
        ], $this->vers(LogbookEntry::findOrFail($d1))))->assertStatus(409);
        $this->assertSame('Draf operasi', LogbookEntry::findOrFail($d1)->topik);
    }

    public function test_b_annotation_retry_with_both_original_versions_returns_same_result_without_mutation(): void
    {
        Notification::fake();
        $draft = $this->createDraft(['topik' => 'Retry anotasi versi asli']);
        $payload = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi idempoten.',
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'kategori' => 'Kendala',
            'content_version' => 1,
            'file_version' => 1,
            'operation_id' => 'op-r2-ann-1',
        ];

        $first = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertCreated()->json();
        $this->assertSame(2, $first['content_version']);
        $snapshot = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $snapshot);

        // Respons hilang -> klien mengirim ulang payload persis dengan versi asli.
        $retry = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertOk()->json();
        $this->assertSame($first['id'], $retry['id']);
        $this->assertSame($first['row']['row_id'], $retry['row']['row_id']);
        $this->assertSame(2, $retry['content_version']);
        $this->assertSame(1, $draft->comments()->count());
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);
        $this->assertSame(2, (int) $draft->fresh()->content_version);
        $this->assertSame($snapshot, $draft->fresh()->riwayat_perbaikan);
        Notification::assertNothingSent();

        // Retry dengan isi/kategori/lokasi/row_id berbeda -> konflik tanpa mutasi.
        foreach ([
            ['comment' => 'Teks berbeda.'],
            ['kategori' => 'Progres'],
            ['x2' => 0.5],
            ['row_id' => (string) Str::uuid()],
            ['content_version' => 2],
            ['file_version' => 2],
        ] as $change) {
            $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), array_merge($payload, $change))
                ->assertStatus(409);
        }
        $this->assertSame(1, $draft->comments()->count());
        $this->assertSame(2, (int) $draft->fresh()->content_version);
        $this->assertSame($snapshot, $draft->fresh()->riwayat_perbaikan);

        // Tanpa kedua versi asli -> bukan retry yang sah.
        $noVersions = $payload;
        unset($noVersions['content_version'], $noVersions['file_version']);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $noVersions)
            ->assertStatus(409);

        // Setelah ada perubahan lain (dokumen berubah), retry lama ditolak.
        $this->annotate($draft, 'Anotasi kedua.', 3);
        $this->assertSame(3, (int) $draft->fresh()->content_version);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertStatus(409);
        $this->assertSame(2, $draft->comments()->count());
        $this->assertSame(3, (int) $draft->fresh()->content_version);

        // Retry pada entri lain dengan kunci sama -> konflik.
        $other = $this->createDraft(['topik' => 'Entri lain']);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $other), array_merge($payload, [
            'content_version' => 1,
            'file_version' => 1,
        ]))->assertStatus(409);
        $this->assertSame(0, $other->comments()->count());
    }

    public function test_b_annotation_retry_rejected_after_pdf_replaced_removed_or_submitted_and_for_reviewer_no_extra_notification(): void
    {
        Notification::fake();
        $draft = $this->createDraft(['topik' => 'Retry setelah dokumen berubah']);
        $payload = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi versi satu.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'content_version' => 1,
            'file_version' => 1,
            'operation_id' => 'op-r2-ann-doc',
        ];
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertCreated()->json();

        // PDF diganti -> retry lama ditolak, tidak ada kartu/versi tambahan.
        $this->replacePdf($draft, 'versi2.pdf');
        $afterReplace = $draft->fresh();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertStatus(409);
        $this->assertSame($afterReplace->content_version, $draft->fresh()->content_version);
        $this->assertSame($afterReplace->file_version, $draft->fresh()->file_version);
        $this->assertSame(1, $draft->comments()->count());

        // PDF dihapus -> retry ditolak.
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), $this->vers($draft))
            ->assertOk();
        $this->assertNull($draft->fresh()->lampiran_path);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
            ->assertStatus(409);
        $this->assertSame(1, $draft->comments()->count());

        // Setelah dikirim, sesi buat anotasi mahasiswa tidak lagi sah.
        $draft2 = $this->createDraft(['topik' => 'Retry setelah kirim']);
        $p2 = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi sebelum kirim.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'content_version' => 1,
            'file_version' => 1,
            'operation_id' => 'op-r2-ann-submit',
        ];
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), $p2)->assertCreated();
        $this->submitJson($draft2)->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), $p2)
            ->assertForbidden();
        $this->assertSame(1, $draft2->comments()->count());

        // Retry anotasi dosen (diskusi) pada entri terkirim: tanpa notifikasi/versi tambahan.
        $submitted = $draft2->fresh();
        $versionAtStart = (int) $submitted->content_version;
        $dosenPayload = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Diskusi dosen idempoten.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'content_version' => $versionAtStart,
            'file_version' => 1,
            'operation_id' => 'op-r2-dosen-ann-1',
        ];
        $d1 = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $submitted), $dosenPayload)
            ->assertCreated()->json();
        $sentAfterFirst = count(Notification::sentNotifications());

        $d2 = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $submitted), $dosenPayload)
            ->assertOk()->json();
        $this->assertSame($d1['id'], $d2['id']);
        $this->assertSame($versionAtStart, (int) $submitted->fresh()->content_version);
        $this->assertSame($dosenPayload['content_version'], $d2['content_version']);
        $this->assertSame($sentAfterFirst, count(Notification::sentNotifications()));
        $this->assertNotNull(PdfComment::find($first['id']));
    }

    // =============================================================== C

    public function test_c_missing_null_invalid_and_stale_versions_are_rejected_consistently(): void
    {
        Notification::fake();
        $draft = $this->createDraft(['topik' => 'Kontrak versi ketat']);
        $ann = $this->annotate($draft, 'Bukti versi awal.', 1);
        $fresh = $draft->fresh();
        $this->assertSame(2, (int) $fresh->content_version);
        $v = (int) $fresh->content_version;
        $comment = PdfComment::findOrFail($ann['id']);
        $rows = $fresh->riwayat_perbaikan;

        // Field hilang pada data yang sudah berubah -> 409, bukan pintasan.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tulis tanpa versi',
        ])->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame('Kontrak versi ketat', $draft->fresh()->topik);
        $this->assertSame($v, (int) $draft->fresh()->content_version);

        // Bentuk invalid (null / nol / bukan angka) -> 422.
        foreach ([null, 0, 'abc', -1, 1.5] as $bad) {
            $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
                'tanggal_bimbingan' => now()->toDateString(),
                'topik' => 'Versi invalid',
                'content_version' => $bad,
            ])->assertStatus(422);
        }
        $this->assertSame('Kontrak versi ketat', $draft->fresh()->topik);

        // Stale -> 409.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Versi stale',
            'content_version' => 1,
        ])->assertStatus(409);
        $this->assertSame('Kontrak versi ketat', $draft->fresh()->topik);

        // Simpan sah dengan versi cocok.
        $this->updateJson($draft, ['topik' => 'Topik tersimpan'])->assertOk();
        $this->assertSame('Topik tersimpan', $draft->fresh()->topik);
        $fresh = $draft->fresh();

        // Pull basi/hilang/invalid ditolak.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft))->assertStatus(409);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), ['content_version' => null])
            ->assertStatus(422);
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), ['content_version' => 2])
            ->assertStatus(409);

        // PATCH anotasi tanpa versi / null / stale ditolak; sukses mengembalikan dua versi.
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), ['comment' => 'Tanpa versi.'])
            ->assertStatus(409);
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Versi null.', 'content_version' => null,
        ])->assertStatus(422);
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Versi stale.', 'content_version' => 2, 'file_version' => 1,
        ])->assertStatus(409);
        $this->assertSame('Bukti versi awal.', $comment->fresh()->comment);

        $patched = $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Teks baru sah.',
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ])->assertOk()->json();
        $persisted = $draft->fresh();
        $this->assertSame((int) $persisted->content_version, (int) $patched['content_version']);
        $this->assertSame((int) $persisted->file_version, (int) $patched['file_version']);
        $this->assertSame('Teks baru sah.', $comment->fresh()->comment);
        $this->assertGreaterThan((int) $fresh->content_version, (int) $persisted->content_version);

        // DELETE anotasi tanpa versi ditolak; sukses mengembalikan dua versi pasca-simpan.
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment))->assertStatus(409);
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), ['file_version' => null])
            ->assertStatus(422);
        $this->assertNotNull(PdfComment::find($comment->id));
        $deleted = $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), $this->vers($draft))
            ->assertOk()->json();
        $persisted = $draft->fresh();
        $this->assertSame((int) $persisted->content_version, (int) $deleted['content_version']);
        $this->assertSame((int) $persisted->file_version, (int) $deleted['file_version']);
        $this->assertNull(PdfComment::find($comment->id));

        // Submit tanpa versi / stale ditolak tanpa notifikasi atau perubahan status.
        $draft2 = $this->createDraft(['topik' => 'Submit versi ketat']);
        $this->annotate($draft2, 'Bukti submit.', 1);
        Notification::fake();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft2))->assertStatus(409);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft2), [
            'content_version' => 1,
            'file_version' => 1,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft2->fresh()->status);
        Notification::assertNothingSent();
        $this->submitJson($draft2)->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft2->fresh()->status);

        // Remove lampiran tanpa versi pada data berubah -> 409.
        $draft3 = $this->createDraft(['topik' => 'Hapus versi ketat']);
        $this->annotate($draft3, 'Bukti hapus.', 1);
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft3))->assertStatus(409);
        $this->assertNotNull($draft3->fresh()->lampiran_path);
    }

    public function test_c_legacy_v1_callers_remain_compatible_and_invalid_version_on_update_does_not_leak(): void
    {
        // Draf awal v1: pemanggil legacy tanpa versi masih boleh menyimpan.
        $draft = $this->createDraft(['topik' => 'Legacy v1']);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Legacy v1 disimpan',
        ])->assertOk();
        $this->assertSame('Legacy v1 disimpan', $draft->fresh()->topik);
        $this->assertSame(2, (int) $draft->fresh()->content_version);

        // Anotasi mahasiswa pada draf v1 tanpa content_version masih diterima.
        $draft2 = $this->createDraft(['topik' => 'Legacy anotasi']);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Legacy v1 tanpa versi.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertCreated();
        $this->assertSame(2, (int) $draft2->fresh()->content_version);
    }

    public function test_c_pdf_replaced_or_removed_requires_active_file_version_even_when_path_null(): void
    {
        $draft = $this->createDraft(['topik' => 'Ganti/lepas file']);
        $this->annotate($draft, 'Bukti seputar file.', 1);

        // Lepas PDF (file_version 2, path null).
        $removed = $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), $this->vers($draft))
            ->assertOk()->json();
        $fresh = $draft->fresh();
        $this->assertNull($fresh->lampiran_path);
        $this->assertSame(2, (int) $fresh->file_version);
        $this->assertSame((int) $fresh->content_version, (int) $removed['content_version']);
        $this->assertSame(2, (int) $removed['file_version']);

        // Ganti file saat path null tetap wajib file_version aktif.
        $withFileOnly = array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Isi file lagi',
            'content_version' => (int) $fresh->content_version,
            'lampiran' => $this->pdf('balik.pdf'),
        ]);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), $withFileOnly)->assertStatus(409);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge($withFileOnly, [
            'file_version' => 1,
        ]))->assertStatus(409);
        $this->assertNull($draft->fresh()->lampiran_path);
        $this->assertSame(2, (int) $draft->fresh()->file_version);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge($withFileOnly, [
            'file_version' => 2,
        ]))->assertOk();
        $fresh = $draft->fresh();
        $this->assertNotNull($fresh->lampiran_path);
        $this->assertSame(3, (int) $fresh->file_version);
        $this->assertTrue(Storage::disk('local')->exists($fresh->lampiran_path));

        // Anotasi mahasiswa pada file_version > 1 wajib kedua versi; tanpa PDF -> 422.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tanpa file_version.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'content_version' => (int) $fresh->content_version,
        ])->assertStatus(409);
        $this->annotate($draft, 'Anotasi versi tiga.', 2);

        // Lepas lagi: wajib file_version 3; versi lama ditolak.
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), [
            'content_version' => (int) $draft->fresh()->content_version,
        ])->assertStatus(409);
        $removed2 = $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), $this->vers($draft))
            ->assertOk()->json();
        $this->assertSame(4, (int) $removed2['file_version']);
        $this->assertNull($draft->fresh()->lampiran_path);

        // Anotasi mahasiswa tanpa PDF -> 422 (bukan 409).
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tanpa PDF aktif.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ]))->assertStatus(422);
    }

    public function test_c_draft_endpoint_without_pdf_never_writes_then_422(): void
    {
        $draft = $this->createDraft(['topik' => 'Draf tanpa PDF']);
        $this->annotate($draft, 'Bukti awal.', 1);
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), $this->vers($draft))->assertOk();
        $before = $draft->fresh();
        $this->assertNull($before->lampiran_path);
        $rowsBefore = $before->riwayat_perbaikan;

        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $this->vers($before, [
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tidak boleh tersimpan',
        ]));
        $response->assertStatus(422)->assertJsonValidationErrors('lampiran');

        $after = $draft->fresh();
        $this->assertSame($before->content_version, $after->content_version);
        $this->assertSame($before->file_version, $after->file_version);
        $this->assertSame('Draf tanpa PDF', $after->topik);
        $this->assertSame($rowsBefore, $after->riwayat_perbaikan);
        $this->assertNull($after->lampiran_path);

        // Draf revisi tanpa PDF juga ditolak sebelum menulis apa pun.
        $orphan = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'tanggal_pengiriman' => now()->subDay()->toDateString(),
            'content_version' => 1,
            'file_version' => 1,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $this->vers($orphan, [
            'draft_id' => $orphan->id,
            'tanggal_pengiriman' => now()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors('lampiran');
        $afterOrphan = $orphan->fresh();
        $this->assertSame(1, (int) $afterOrphan->content_version);
        $this->assertSame(now()->subDay()->toDateString(), $afterOrphan->tanggal_pengiriman?->toDateString());
        $this->assertNull($afterOrphan->lampiran_path);
    }

    public function test_c_submitted_at_not_null_blocks_mutations_even_when_status_is_draft(): void
    {
        $draft = $this->createDraft(['topik' => 'Status draft tapi terkirim']);
        $ann = $this->annotate($draft, 'Bukti akan dikunci.', 1);
        $comment = PdfComment::findOrFail($ann['id']);
        $draft->update(['submitted_at' => now()]); // status sengaja tetap draft
        $before = $draft->fresh();

        $this->updateJson($draft, ['topik' => 'Coba ubah'])->assertForbidden();
        $this->submitJson($draft, ['riwayat_perbaikan' => [$this->revisiRow($ann)]])->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi baru.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ]))->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->vers($draft))
            ->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft), $this->vers($draft))
            ->assertForbidden();
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), $this->vers($draft, [
            'comment' => 'Coba edit.',
        ]))->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), $this->vers($draft))
            ->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $this->vers($draft, [
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Coba autosave',
        ]))->assertNotFound();
        $this->actingAs($this->mhs)->postJson(route('logbook.store'), $this->vers($draft, [
            'draft_id' => $draft->id,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Coba simpan',
        ]))->assertNotFound();

        $after = $draft->fresh();
        $this->assertSame($before->topik, $after->topik);
        $this->assertSame($before->content_version, $after->content_version);
        $this->assertSame($before->file_version, $after->file_version);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $after->status);
        $this->assertSame(1, $draft->comments()->count());
        $this->assertSame('Bukti akan dikunci.', $comment->fresh()->comment);
    }

    public function test_c_addressed_comment_status_only_touches_valid_active_dosen_source(): void
    {
        $parent = $this->makeParent(130, ['file_version' => 2]);
        $active = $parent->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 2,
            'page_number' => 1, 'comment' => 'Aktif.', 'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $oldVersion = $parent->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 1,
            'page_number' => 1, 'comment' => 'Versi lama.', 'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $resolved = $parent->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 2,
            'page_number' => 1, 'comment' => 'Sudah selesai.', 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        $studentOwn = $parent->comments()->create([
            'user_id' => $this->mhs->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 2,
            'page_number' => 1, 'comment' => 'Milik mahasiswa.', 'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $otherEntry = $this->makeParent(131);
        $otherComment = $otherEntry->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 1,
            'page_number' => 1, 'comment' => 'Entri lain.', 'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);

        $draft = $this->createRevisiDraft($parent);
        $ann = $this->annotate($draft, 'Jawaban atas permintaan aktif.', 1);
        $row = $this->revisiRow($ann, 'Sudah', 'Jawaban atas permintaan aktif.');
        $row['komentar_comment_id'] = $active->id;

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), $this->vers($draft, [
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row],
            'submit' => 1,
            'addressed_comment_status' => [
                $active->id => 'Sudah',
                $oldVersion->id => 'Sudah',
                $resolved->id => 'Sudah',
                $studentOwn->id => 'Sudah',
                $otherComment->id => 'Sudah',
            ],
        ]))->assertOk();

        $this->assertSame(PdfComment::STATUS_ADDRESSED, $active->fresh()->resolution_status);
        $this->assertFalse((bool) $active->fresh()->is_resolved);
        $this->assertSame(PdfComment::STATUS_OPEN, $oldVersion->fresh()->resolution_status);
        $this->assertSame(PdfComment::STATUS_RESOLVED, $resolved->fresh()->resolution_status);
        $this->assertTrue((bool) $resolved->fresh()->is_resolved);
        $this->assertSame(PdfComment::STATUS_OPEN, $studentOwn->fresh()->resolution_status);
        $this->assertSame(PdfComment::STATUS_OPEN, $otherComment->fresh()->resolution_status);
    }

    public function test_c_version_field_on_non_evidence_comment_does_not_bypass_permissions(): void
    {
        $draft = $this->createDraft(['topik' => 'Diskusi izin']);
        $this->annotate($draft, 'Bukti.', 1);
        $this->submitJson($draft)->assertOk();
        $entry = $draft->fresh();
        $before = $entry->comments()->count();

        // Mahasiswa mencoba menulis komentar jenis catatan pada entri terkirim,
        // dengan field versi yang cocok -> tetap 403.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), $this->vers($entry, [
            'file_type' => PdfComment::FILE_TYPE_CATATAN,
            'comment' => 'Bypass izin?',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ]))->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), [
            'file_type' => PdfComment::FILE_TYPE_CATATAN,
            'comment' => 'Bypass tanpa versi?',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertForbidden();
        $this->assertSame($before, $entry->comments()->count());

        // Diskusi dosen tetap boleh tanpa field versi.
        $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Diskusi sah.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertCreated();
        $this->assertSame($before + 1, $entry->comments()->count());
    }

    public function test_c_failed_mutations_leave_no_orphan_file_and_no_partial_state(): void
    {
        Notification::fake();
        $draft = $this->createDraft(['topik' => 'Atomik gagal']);
        $ann = $this->annotate($draft, 'Bukti atomik.', 1);
        $before = $draft->fresh();
        $filesBefore = Storage::disk('local')->allFiles('lampiran');

        // Penggantian dengan baris invalid -> gagal; file baru tidak boleh yatim.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), $this->vers($before, [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ganti dengan baris invalid',
            'riwayat_perbaikan' => [[
                'row_id' => (string) Str::uuid(),
                'anotasi_comment_id' => 999999,
                'perbaikan' => 'Tidak ada anotasinya.',
            ]],
            'lampiran' => $this->pdfBytes('gagal.pdf', 'ISI-GAGAL'),
        ]))->assertStatus(422);
        $after = $draft->fresh();
        $this->assertSame($before->lampiran_path, $after->lampiran_path);
        $this->assertSame((int) $before->file_version, (int) $after->file_version);
        $this->assertSame((int) $before->content_version, (int) $after->content_version);
        $this->assertSame($before->riwayat_perbaikan, $after->riwayat_perbaikan);
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles('lampiran'));

        // Penggantian dengan versi basi -> gagal tanpa file yatim.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ganti stale',
            'content_version' => 1,
            'file_version' => 1,
            'lampiran' => $this->pdfBytes('gagal2.pdf', 'ISI-GAGAL-2'),
        ])->assertStatus(409);
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles('lampiran'));

        // Submit stale/gagal -> tanpa notifikasi, status tetap.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), [
            'content_version' => 1,
            'file_version' => 1,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        Notification::assertNothingSent();
    }

    // =============================================================== D

    public function test_d_viewer_area_and_multiline_payload_canonicalized_and_preserved_across_text_edit(): void
    {
        $draft = $this->createDraft(['topik' => 'Payload viewer']);

        // Area: bbox == rects == fragmen.
        $area = $this->w3cPayload('Area penting.', 2, [0.1, 0.2, 0.3, 0.4], [
            'type' => 'area',
            'boundingRect' => ['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.3, 'y2' => 0.4],
            'rects' => [['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.3, 'y2' => 0.4]],
        ], $this->expectedSource($draft));
        $a = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $area,
        ]))->assertCreated()->json();
        $ca = PdfComment::findOrFail($a['id']);
        $this->assertSame($this->expectedSource($draft), $ca->payload['target']['source']);
        $this->assertSame('area', $ca->payload['target']['selector']['native']['type']);
        $this->assertEqualsWithDelta(0.1, $ca->payload['target']['selector']['native']['boundingRect']['x1'], 0.000001);
        $this->assertCount(1, $ca->payload['target']['selector']['native']['rects']);
        $this->assertSame('Area penting.', $ca->payload['body'][0]['value']);

        // Multiline text: rects berbeda di dalam bounding box, selectedText ikut.
        $multi = $this->w3cPayload('Tabel hasil uji.', 4, [0.1, 0.2, 0.5, 0.3], [
            'type' => 'text',
            'boundingRect' => ['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3],
            'rects' => [
                ['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.24],
                ['x1' => 0.1, 'y1' => 0.26, 'x2' => 0.3, 'y2' => 0.3],
            ],
            'selectedText' => 'Tabel hasil uji',
        ], $this->expectedSource($draft));
        $b = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $multi,
        ]))->assertCreated()->json();
        $cb = PdfComment::findOrFail($b['id']);
        $native = $cb->payload['target']['selector']['native'];
        $this->assertSame('text', $native['type']);
        $this->assertCount(2, $native['rects']);
        $this->assertSame('Tabel hasil uji', $native['selectedText']);
        $this->assertNotEquals($native['rects'][0], $native['rects'][1]);
        $this->assertEqualsWithDelta(0.2, $native['boundingRect']['y1'], 0.000001);
        $this->assertEqualsWithDelta(0.3, $native['boundingRect']['y2'], 0.000001);

        // Edit teks: lokasi, native, dan kutipan tidak berubah.
        $beforeNative = $cb->payload['target']['selector']['native'];
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $cb), $this->vers($draft, [
            'comment' => 'Tabel hasil uji (revisi teks).',
        ]))->assertOk();
        $cb->refresh();
        $this->assertSame('Tabel hasil uji (revisi teks).', $cb->comment);
        $this->assertSame('Tabel hasil uji (revisi teks).', $cb->payload['body'][0]['value']);
        $this->assertSame($beforeNative, $cb->payload['target']['selector']['native']);
        $this->assertSame(4, (int) $cb->page_number);
        $this->assertSame(0.1, $cb->pos_x);

        // Endpoint baca viewer: payload aman & sumber benar.
        $comments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', $draft))->assertOk()->json();
        $byId = collect($comments)->keyBy('id');
        $this->assertSame($this->expectedSource($draft), $byId[$cb->id]['payload']['target']['source']);
        $this->assertSame('Tabel hasil uji', $byId[$cb->id]['payload']['target']['selector']['native']['selectedText']);
        $this->assertCount(2, $byId[$cb->id]['payload']['target']['selector']['native']['rects']);
        foreach ($byId[$cb->id]['payload']['target']['selector']['native']['rects'] as $rect) {
            foreach (['x1', 'y1', 'x2', 'y2'] as $k) {
                $this->assertIsNumeric($rect[$k]);
            }
        }
    }

    public function test_d_payload_without_native_and_legacy_flat_supported_but_wrong_source_rejected(): void
    {
        $draft = $this->createDraft(['topik' => 'Tanpa native']);
        $source = $this->expectedSource($draft);

        // Payload W3C tanpa native -> dibentuk native area yang aman.
        $noNative = $this->w3cPayload('Tanpa native.', 2, [0.2, 0.2, 0.4, 0.4], null, $source);
        $created = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $noNative,
        ]))->assertCreated()->json();
        $c = PdfComment::findOrFail($created['id']);
        $native = $c->payload['target']['selector']['native'];
        $this->assertSame('area', $native['type']);
        $this->assertEqualsWithDelta(0.2, $native['boundingRect']['x1'], 0.000001);
        $this->assertEqualsWithDelta(0.4, $native['boundingRect']['x2'], 0.000001);
        $this->assertCount(1, $native['rects']);

        // Format lama tanpa sumber -> sumber diisi nilai aman.
        $noSource = $this->w3cPayload('Tanpa sumber.', 3, [0.2, 0.2, 0.4, 0.4]);
        $created2 = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $noSource,
        ]))->assertCreated()->json();
        $this->assertSame($source, PdfComment::findOrFail($created2['id'])->payload['target']['source']);

        // Sumber menunjuk dokumen/jenis berkas lain -> ditolak tanpa menulis.
        $count = $draft->comments()->count();
        $version = (int) $draft->fresh()->content_version;
        $wrongEntry = $this->w3cPayload('Dokumen lain.', 2, [0.2, 0.2, 0.4, 0.4], null,
            'urn:logbook-ta:entry:'.($draft->id + 999).':draft');
        $wrongType = $this->w3cPayload('Jenis lain.', 2, [0.2, 0.2, 0.4, 0.4], null,
            'urn:logbook-ta:entry:'.$draft->id.':catatan');
        foreach ([$wrongEntry, $wrongType] as $payload) {
            $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'payload' => $payload,
            ]))->assertStatus(422);
        }
        $this->assertSame($count, $draft->comments()->count());
        $this->assertSame($version, (int) $draft->fresh()->content_version);

        // Flat legacy tetap didukung.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => [
                'type' => 'highlight', 'page' => 2, 'comment' => 'Flat lama.',
                'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            ],
        ]))->assertCreated();
        $this->assertSame($count + 1, $draft->comments()->count());
    }

    public function test_d_invalid_native_rects_bbox_selected_text_and_type_rejected_without_write(): void
    {
        $draft = $this->createDraft(['topik' => 'Native rusak']);
        $source = $this->expectedSource($draft);
        $count = $draft->comments()->count();
        $version = (int) $draft->fresh()->content_version;
        $rows = $draft->fresh()->riwayat_perbaikan;

        $base = ['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3];
        $cases = [
            // rect null di dalam daftar -> viewer akan error.
            ['type' => 'text', 'boundingRect' => $base, 'rects' => [null]],
            // rect tanpa koordinat.
            ['type' => 'text', 'boundingRect' => $base, 'rects' => [['x1' => 0.1, 'y1' => 0.2]]],
            // rect terbalik.
            ['type' => 'area', 'boundingRect' => $base, 'rects' => [['x1' => 0.5, 'y1' => 0.2, 'x2' => 0.1, 'y2' => 0.3]]],
            // rect di luar bounding box.
            ['type' => 'text', 'boundingRect' => $base, 'rects' => [['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.9, 'y2' => 0.3]]],
            // bounding box tidak sama dengan fragmen.
            ['type' => 'area', 'boundingRect' => ['x1' => 0.2, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3],
                'rects' => [['x1' => 0.2, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3]]],
            // koordinat bukan angka / tak hingga.
            ['type' => 'area', 'boundingRect' => ['x1' => 'abc', 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3],
                'rects' => [['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3]]],
            // tipe native tidak dikenal.
            ['type' => 'gambar', 'boundingRect' => $base, 'rects' => [$base]],
            // selectedText bukan teks.
            ['type' => 'text', 'boundingRect' => $base, 'rects' => [$base], 'selectedText' => ['bukan teks']],
            // rects bukan array.
            ['type' => 'text', 'boundingRect' => $base, 'rects' => 'null'],
        ];

        foreach ($cases as $i => $native) {
            $payload = $this->w3cPayload('Payload rusak '.$i, 2, [0.1, 0.2, 0.5, 0.3], $native, $source);
            $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'payload' => $payload,
            ]))->assertStatus(422);
        }

        // Native rusak pada kolom payload terpisah juga ditolak.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Payload native string.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.5, 'y2' => 0.3,
            'payload' => ['native' => 'rusak'],
        ]))->assertStatus(422);

        $this->assertSame($count, $draft->comments()->count());
        $this->assertSame($version, (int) $draft->fresh()->content_version);
        $this->assertSame($rows, $draft->fresh()->riwayat_perbaikan);
    }

    public function test_d_bbox_rounding_tolerance_accepted_and_wrong_document_on_submit_rejected(): void
    {
        $draft = $this->createDraft(['topik' => 'Toleransi pembulatan']);
        $source = $this->expectedSource($draft);

        // Selisih pembulatan kecil (<= 0.005) masih diterima.
        $rounded = $this->w3cPayload('Toleransi.', 3, [0.1, 0.2, 0.5, 0.3], [
            'type' => 'area',
            'boundingRect' => ['x1' => 0.1004, 'y1' => 0.2003, 'x2' => 0.4997, 'y2' => 0.2998],
            'rects' => [['x1' => 0.1004, 'y1' => 0.2003, 'x2' => 0.4997, 'y2' => 0.2998]],
        ], $source);
        $created = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $this->vers($draft, [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $rounded,
        ]))->assertCreated()->json();

        // Payload tersimpan rusak (sumber dokumen salah / native rusak) ditolak saat submit.
        $comment = PdfComment::findOrFail($created['id']);
        $payload = $comment->payload;
        $payload['target']['source'] = 'urn:logbook-ta:entry:'.($draft->id + 1).':draft';
        $comment->update(['payload' => $payload]);
        $draft->update(['riwayat_perbaikan' => [[
            'row_id' => (string) Str::uuid(),
            'anotasi_comment_id' => $comment->id,
            'perbaikan' => 'Toleransi.',
        ]]]);

        $this->submitJson($draft)->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->submitted_at);

        // Perbaiki sumber; rusakkan native -> tetap ditolak.
        $payload['target']['source'] = $source;
        $payload['target']['selector']['native']['rects'] = [null];
        $comment->update(['payload' => $payload]);
        $this->submitJson($draft)->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);

        // Pulihkan native valid -> submit lolos.
        $payload['target']['selector']['native']['rects'] = [['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.5, 'y2' => 0.3]];
        $comment->update(['payload' => $payload]);
        $this->submitJson($draft)->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_d_legacy_broken_stored_payload_is_read_safely_for_viewer(): void
    {
        $draft = $this->createDraft(['topik' => 'Histori aman']);
        $source = $this->expectedSource($draft);

        // Komentar lama dengan native rusak & tanpa sumber.
        $broken = $draft->comments()->create([
            'user_id' => $this->mhs->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 1,
            'page_number' => 2, 'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'comment' => 'Payload lama rusak.',
            'payload' => [
                '@context' => 'http://www.w3.org/ns/anno.jsonld',
                'type' => 'Annotation',
                'body' => [['type' => 'TextualBody', 'value' => 'Payload lama rusak.']],
                'target' => [
                    'type' => 'SpecificResource',
                    'selector' => [
                        'type' => 'FragmentSelector',
                        'value' => $this->fragment(2, [0.1, 0.2, 0.3, 0.4]),
                        'native' => ['type' => 'text', 'boundingRect' => ['x1' => 0.1], 'rects' => [null], 'selectedText' => 123],
                    ],
                ],
            ],
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        // Komentar lama tanpa payload sama sekali.
        $noPayload = $draft->comments()->create([
            'user_id' => $this->mhs->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'file_version' => 1,
            'page_number' => 3, 'pos_x' => 0.2, 'pos_y' => 0.2, 'x2' => 0.4, 'y2' => 0.4,
            'comment' => 'Tanpa payload.',
            'payload' => null,
            'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);

        $comments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', $draft))->assertOk()->json();
        $byId = collect($comments)->keyBy('id');

        // Native rusak dibentuk ulang aman dari fragmen; sumber diisi; teks kutipan dibuang.
        $p = $byId[$broken->id]['payload'];
        $native = $p['target']['selector']['native'];
        $this->assertSame($source, $p['target']['source']);
        $this->assertContains($native['type'], ['area', 'text']);
        $this->assertCount(1, $native['rects']);
        foreach (['x1', 'y1', 'x2', 'y2'] as $k) {
            $this->assertIsNumeric($native['boundingRect'][$k]);
            $this->assertIsNumeric($native['rects'][0][$k]);
        }
        $this->assertArrayNotHasKey('selectedText', $native);
        $this->assertEqualsWithDelta(0.1, $native['boundingRect']['x1'], 0.000001);
        $this->assertEqualsWithDelta(0.4, $native['boundingRect']['y2'], 0.000001);

        // Payload kosong dibangun dari kolom (termasuk native aman).
        $p2 = $byId[$noPayload->id]['payload'];
        $this->assertSame('Annotation', $p2['type']);
        $this->assertSame('Tanpa payload.', $p2['body'][0]['value']);
        $this->assertSame($source, $p2['target']['source']);
        $this->assertIsNumeric($p2['target']['selector']['native']['boundingRect']['x1']);
        $this->assertCount(1, $p2['target']['selector']['native']['rects']);
    }
}
