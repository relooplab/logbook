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

/**
 * Revisi 5 mahasiswa: permintaan dosen lama (sebelum tabel
 * logbook_review_requests) selalu terlihat di ruang anotasi revisi.
 */
class PermintaanLamaMahasiswaTest extends TestCase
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

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen Lama Revisi', 'dosen');
        $this->mhs = $this->makeUser('Mhs Lama Revisi', 'mahasiswa');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Permintaan Lama',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $user = User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
        ]);
        $user->assignRole($role);

        return $user;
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 2): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeSubmittedLogbook(): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik lama '.uniqid(),
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($entry, $this->mhs, 'Pertanyaan awal mahasiswa.');
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        return $entry->fresh();
    }

    private function legacyParent(string $feedback, ?string $reviewedAt = null): LogbookEntry
    {
        $parent = $this->makeSubmittedLogbook();
        $parent->update([
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => $feedback,
            'reviewed_at' => $reviewedAt,
            'file_version' => 2,
        ]);

        return $parent->fresh();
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

    private function configFromHtml(string $html): array
    {
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html, $m);

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_induk_lama_tanpa_request_menampilkan_legacy_request_di_halaman_dan_endpoint(): void
    {
        $feedback = "Perbaiki tabel distribusi.\n\nBaris kedua: cantumkan satuan.\n- poin a\n- poin b";
        $reviewedAt = now()->subDay()->startOfSecond();
        $parent = $this->legacyParent($feedback, $reviewedAt);
        $draft = $this->makeRevisionDraft($parent);

        $requestsBefore = LogbookReviewRequest::count();
        $pointsBefore = LogbookReviewPoint::count();

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
        ]))->assertOk()->getContent();
        $config = $this->configFromHtml($html);

        $this->assertArrayHasKey('legacyRequest', $config);
        $legacy = $config['legacyRequest'];
        $this->assertIsArray($legacy);
        $this->assertSame((int) $parent->id, $legacy['source_entry_id']);
        $this->assertSame($feedback, $legacy['text']);
        $this->assertSame($this->dosen->name, $legacy['author_name']);
        $this->assertSame($reviewedAt->toIso8601String(), $legacy['reviewed_at']);
        $this->assertNotNull($legacy['viewer_url']);
        $this->assertStringContainsString(route('logbook.pdf-viewer', $parent), $legacy['viewer_url']);
        $parts = parse_url($legacy['viewer_url']);
        parse_str($parts['query'] ?? '', $query);
        $this->assertSame('2', (string) ($query['v'] ?? ''));

        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))
            ->assertOk()->json();
        $this->assertSame($legacy, $json['legacyRequest']);
        $this->assertSame($feedback, $json['legacyRequest']['text']);

        // Membuka halaman/endpoint hanya membaca: tidak menulis request/point.
        $this->assertSame($requestsBefore, LogbookReviewRequest::count());
        $this->assertSame($pointsBefore, LogbookReviewPoint::count());

        // Sumber tanpa lampiran: viewer_url null, teks tetap utuh.
        $parent->update(['lampiran_path' => null]);
        $noFile = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))
            ->assertOk()->json();
        $this->assertNotNull($noFile['legacyRequest']);
        $this->assertSame($feedback, $noFile['legacyRequest']['text']);
        $this->assertNull($noFile['legacyRequest']['viewer_url']);
    }

    public function test_induk_dengan_request_baru_tetap_null_walau_feedback_terisi(): void
    {
        $parent = $this->legacyParent('Feedback lama masih tersimpan.');
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $parent->id,
            'created_by' => $this->dosen->id,
        ]);
        LogbookReviewRequest::create([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => $this->ta->id,
            'logbook_entry_id' => $parent->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'author_id' => $this->dosen->id,
            'author_name' => $this->dosen->name,
            'round' => 1,
            'cycle' => 1,
            'kind' => LogbookReviewRequest::KIND_PERBAIKAN,
            'status' => LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => 'Permintaan terstruktur baru.',
            'published_at' => now(),
        ]);
        $draft = $this->makeRevisionDraft($parent);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();
        $this->assertNull($this->configFromHtml($html)['legacyRequest']);

        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))
            ->assertOk()->json();
        $this->assertArrayHasKey('legacyRequest', $json);
        $this->assertNull($json['legacyRequest']);
    }

    public function test_feedback_kosong_atau_spasi_saja_tidak_menghasilkan_legacy_request(): void
    {
        $parent = $this->legacyParent("   \n\t  ");
        $draft = $this->makeRevisionDraft($parent);

        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))
            ->assertOk()->json();
        $this->assertArrayHasKey('legacyRequest', $json);
        $this->assertNull($json['legacyRequest']);
    }

    public function test_logbook_tanpa_induk_tidak_memiliki_legacy_request(): void
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Logbook tanpa induk',
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($res->json('entry_id'));

        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();
        $this->assertArrayHasKey('legacyRequest', $this->configFromHtml($html));
        $this->assertNull($this->configFromHtml($html)['legacyRequest']);

        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))
            ->assertOk()->json();
        $this->assertArrayHasKey('legacyRequest', $json);
        $this->assertNull($json['legacyRequest']);
    }

    public function test_mahasiswa_program_lain_tetap_ditolak(): void
    {
        $parent = $this->legacyParent("Permintaan dosen untuk mahasiswa pemilik.\nBaris kedua.");
        $draft = $this->makeRevisionDraft($parent);

        $outsider = $this->makeUser('Mhs Program Lain', 'mahasiswa');
        $dosenLain = $this->makeUser('Dosen Program Lain', 'dosen');
        MahasiswaTa::create([
            'user_id' => $outsider->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $dosenLain->id,
            'judul_ta' => 'Judul Program Lain',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);

        $this->actingAs($outsider)->getJson(route('logbook.workspace-data', $draft))
            ->assertForbidden();
        $page = $this->actingAs($outsider)->get(route('logbook.create-revisi', ['draft_id' => $draft->id]));
        $this->assertContains($page->status(), [403, 404]);
    }
}
