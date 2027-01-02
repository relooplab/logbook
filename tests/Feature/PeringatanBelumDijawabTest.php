<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeringatanBelumDijawabTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->dosen = User::create([
            'name' => 'Dosen Peringatan '.$suffix,
            'email' => 'peringatan-dosen-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nidn' => 'DSN'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs Peringatan '.$suffix,
            'email' => 'peringatan-mhs-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'MHS'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Peringatan '.$suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function pdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    private function versions(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return [
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ];
    }

    private function annotate(LogbookEntry $entry, string $text, int $page = 2): array
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeParent(?string $feedback = 'Perbaiki pembahasan hasil pengujian.'): LogbookEntry
    {
        $path = 'lampiran/induk-'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji\n");

        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik induk',
            'progres_kendala' => 'Ringkasan awal.',
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => $feedback,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => $path,
            'lampiran_original_name' => 'induk.pdf',
        ]);
    }

    private function addRequest(LogbookEntry $parent, string $text): LogbookReviewRequest
    {
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $parent->id,
            'created_by' => $this->dosen->id,
        ]);

        return LogbookReviewRequest::create([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => $this->ta->id,
            'logbook_entry_id' => $parent->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'author_id' => $this->dosen->id,
            'author_name' => $this->dosen->name,
            'round' => 0,
            'cycle' => max(1, (int) ($parent->review_cycle ?? 1)),
            'kind' => LogbookReviewRequest::KIND_PERBAIKAN,
            'status' => LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => $text,
            'published_at' => now(),
        ]);
    }

    private function makeRevisionDraft(LogbookEntry $parent): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();

        return LogbookEntry::findOrFail($res->json('entry_id'));
    }

    private function saveRows(LogbookEntry $entry, array $rows): LogbookEntry
    {
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $entry), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->versions($entry)))->assertOk();

        return $entry->fresh();
    }

    private function answerRow(LogbookEntry $entry, LogbookReviewRequest $request, string $text, int $page = 2): array
    {
        $ann = $this->annotate($entry, $text, $page);

        return [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => $text,
            'halaman' => 'Hal. '.$page,
            'point_id' => $request->point_id,
            'review_request_id' => $request->id,
        ];
    }

    private function assertNoBelumDijawabWarning(string $html): void
    {
        $this->assertStringNotContainsString('permintaan belum dijawab', $html);
        $this->assertStringNotContainsString('jawaban belum lengkap', $html);
        $this->assertStringNotContainsString('baris belum lengkap', $html);
    }

    public function test_semua_permintaan_dijawab_dan_dikirim_komentar_dosen_kosong_tidak_memberi_peringatan_dosen(): void
    {
        $parent = $this->makeParent();
        $requests = collect([
            $this->addRequest($parent, 'Perbaiki satuan tabel.'),
            $this->addRequest($parent, 'Cantumkan sumber data.'),
            $this->addRequest($parent, 'Lengkapi simpulan.'),
        ]);
        $draft = $this->makeRevisionDraft($parent);

        $rows = [];
        foreach ($requests as $i => $request) {
            $rows[] = $this->answerRow($draft, $request, 'Jawaban '.($i + 1).' sudah diperbaiki.', 2 + $i);
        }
        $draft = $this->saveRows($draft, $rows);
        $this->assertTrue(collect($draft->riwayat_perbaikan)->every(fn ($row) => blank($row['komentar_dosen'] ?? null)));

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();
        $submitted = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $submitted->status);

        $detail = $this->actingAs($this->dosen)->get(route('logbook.show', $submitted))
            ->assertOk()->assertSee('3 dari 3 ditanggapi')->getContent();
        $this->assertNoBelumDijawabWarning($detail);

        $quick = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $submitted->id]))
            ->assertOk()->assertSee('3 dari 3 ditanggapi')->getContent();
        $this->assertNoBelumDijawabWarning($quick);
    }

    public function test_draf_sebagian_menampilkan_peringatan_dan_tautan_lengkapi_untuk_pemilik(): void
    {
        $parent = $this->makeParent();
        $req1 = $this->addRequest($parent, 'Perbaiki satuan tabel.');
        $this->addRequest($parent, 'Cantumkan sumber data.');
        $draft = $this->makeRevisionDraft($parent);

        $draft = $this->saveRows($draft, [
            $this->answerRow($draft, $req1, 'Satuan sudah diperbaiki.', 2),
        ]);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $draft))
            ->assertOk()
            ->assertSee('1 dari 2 dijawab')
            ->assertSee('Belum dijawab')
            ->assertSee('Cantumkan sumber data.')
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-unanswered-request='));
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('logbook.edit', $draft), '/').'"[^>]*>Jawab<\/a>/', $html);
    }

    public function test_permintaan_umum_format_lama_yang_sudah_dijawab_tidak_menampilkan_peringatan(): void
    {
        $parent = $this->makeParent('Perbaiki seluruh pembahasan hasil pengujian.');
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, 'Pembahasan sudah diperbaiki seluruhnya.', 2);

        $draft = $this->saveRows($draft, [[
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Pembahasan sudah diperbaiki seluruhnya.',
            'halaman' => 'Hal. 2',
        ]]);

        $ownerHtml = $this->actingAs($this->mhs)->get(route('logbook.show', $draft))
            ->assertOk()->assertSee('Pembahasan sudah diperbaiki seluruhnya.')->assertDontSee('data-unanswered-request', false)->getContent();
        $this->assertNoBelumDijawabWarning($ownerHtml);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();
        $submitted = $draft->fresh();

        $detail = $this->actingAs($this->dosen)->get(route('logbook.show', $submitted))
            ->assertOk()->assertSee('1 dari 1 ditanggapi')->getContent();
        $this->assertNoBelumDijawabWarning($detail);

        $quick = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $submitted->id]))
            ->assertOk()->assertSee('1 dari 1 ditanggapi')->getContent();
        $this->assertNoBelumDijawabWarning($quick);
    }

    public function test_draf_dengan_semua_permintaan_dijawab_tidak_menampilkan_peringatan(): void
    {
        $parent = $this->makeParent();
        $req1 = $this->addRequest($parent, 'Perbaiki satuan tabel.');
        $req2 = $this->addRequest($parent, 'Cantumkan sumber data.');
        $draft = $this->makeRevisionDraft($parent);

        $draft = $this->saveRows($draft, [
            $this->answerRow($draft, $req1, 'Satuan sudah diperbaiki.', 2),
            $this->answerRow($draft, $req2, 'Sumber sudah dicantumkan.', 3),
        ]);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $draft))
            ->assertOk()->assertSee('Sumber sudah dicantumkan.')->assertDontSee('data-unanswered-request', false)->getContent();
        $this->assertNoBelumDijawabWarning($html);
    }
}
