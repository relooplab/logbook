<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Satu ruang anotasi dosen untuk Buka PDF dan Buka Ruang Anotasi:
 * akses lintas peran, konfigurasi ruang yang sama, serta regresi URL kembali.
 */
class PintuAnotasiDosenTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $penguji;

    private User $dosenLuar;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = $this->makeUser('Mahasiswa Pintu', 'mahasiswa', ['nim' => 'PINTU'.substr(md5(uniqid()), 0, 7)]);
        $this->dosen = $this->makeUser('Dosen Pintu', 'dosen', ['nidn' => 'PINTU'.substr(md5(uniqid()), 0, 7)]);
        $this->penguji = $this->makeUser('Penguji Pintu', 'dosen', ['nidn' => 'PINTU'.substr(md5(uniqid()), 0, 7)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar Pintu', 'dosen', ['nidn' => 'PINTU'.substr(md5(uniqid()), 0, 7)]);

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul Pintu Anotasi',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ], $extra));
        $user->assignRole($role);

        return $user;
    }

    private function makeEntry(array $overrides = []): LogbookEntry
    {
        $path = 'lampiran/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji pintu\n");
        $nextSesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->max('sesi_ke') + 1;

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $nextSesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Pintu',
            'progres_kendala' => 'Ringkasan pintu.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'lampiran_path' => $path,
            'lampiran_original_name' => 'dokumen.pdf',
            'file_version' => 1,
            'content_version' => 1,
        ], $overrides));
    }

    private function addComment(LogbookEntry $entry, User $user, string $text = 'Catatan pengiriman awal.'): PdfComment
    {
        return $entry->comments()->create([
            'user_id' => $user->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'pos_x' => 0.15,
            'pos_y' => 0.2,
            'x2' => 0.55,
            'y2' => 0.26,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    private function configFromHtml(string $html, string $id = 'review-workspace-config'): array
    {
        $pattern = '/<script type="application\/json" id="'.preg_quote($id, '/').'">(.+?)<\/script>/s';
        $this->assertMatchesRegularExpression($pattern, $html);
        preg_match($pattern, $html, $match);

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_viewer_dosen_memakai_review_workspace_detail_yang_sama_dengan_halaman_detail(): void
    {
        $entry = $this->makeEntry();
        $comment = $this->addComment($entry, $this->mhs, 'Catatan pengiriman awal.');
        $entry->update(['riwayat_perbaikan' => [[
            'row_id' => 'baris-1',
            'anotasi_comment_id' => $comment->id,
            'komentar_dosen' => 'Catatan pengiriman awal.',
            'perbaikan' => 'Catatan pengiriman awal.',
            'status' => 'Sudah',
        ]]]);

        $showHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.show', $entry))
            ->assertOk()
            ->getContent();
        $viewerHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $entry))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $viewerHtml);
        $this->assertStringContainsString('id="review-workspace-config"', $viewerHtml);
        $this->assertStringNotContainsString('id="pdf-viewer-root"', $viewerHtml);

        $show = $this->configFromHtml($showHtml);
        $viewer = $this->configFromHtml($viewerHtml);

        $this->assertSame('detail', $viewer['mode']);
        $this->assertTrue($viewer['openRoom'] ?? false, 'Viewer langsung membuka ruang tanpa klik kedua.');
        $this->assertTrue($viewer['viewerEntry'] ?? false);
        $this->assertSame($show['projection'], $viewer['projection'], 'Proyeksi dan utas harus berasal dari data yang sama.');
        $this->assertNotEmpty($viewer['projection']['review']['threads'] ?? []);
        $this->assertSame($show['urls']['assessments'], $viewer['urls']['assessments']);
        $this->assertSame(route('logbook.show', $entry), $viewer['canonicalUrl'] ?? null);
        $this->assertSame($entry->status, $entry->fresh()->status, 'Membuka viewer tidak mengubah status.');
        $this->assertNotNull($entry->fresh()->review_opened_at);
        $this->assertSame($this->dosen->id, (int) $entry->fresh()->review_opened_by);
    }

    public function test_viewer_hanya_memakai_workspace_untuk_reviewer_dosen_entri_submitted_pdf(): void
    {
        $entry = $this->makeEntry();
        $this->addComment($entry, $this->mhs);

        // Mahasiswa pemilik: viewer lama, tanpa config reviewer.
        $mhsHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.pdf-viewer', $entry))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $mhsHtml);
        $this->assertStringNotContainsString('review-workspace-root', $mhsHtml);
        $this->assertStringNotContainsString('review-workspace-config', $mhsHtml);

        // Penguji program: boleh melihat tetapi bukan reviewer entri -> viewer lama.
        $pengujiHtml = $this->actingAs($this->penguji)
            ->get(route('logbook.pdf-viewer', $entry))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $pengujiHtml);
        $this->assertStringNotContainsString('review-workspace-root', $pengujiHtml);
        $this->assertStringNotContainsString('review-workspace-config', $pengujiHtml);

        // Pengguna tanpa akses entri: ditolak.
        $outer = $this->makeUser('Mahasiswa Luar Pintu', 'mahasiswa', ['nim' => 'OUT'.substr(md5(uniqid()), 0, 7)]);
        $this->actingAs($outer)
            ->get(route('logbook.pdf-viewer', $entry))
            ->assertForbidden();

        // Riwayat read-only (approved): bukan workspace reviewer.
        $approved = $this->makeEntry([
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
        $approvedHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $approved))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $approvedHtml);
        $this->assertStringNotContainsString('review-workspace-root', $approvedHtml);

        // Draf belum dikirim tetap tertutup untuk dosen; pemilik memakai viewer lama.
        $draft = $this->makeEntry([
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
        ]);
        $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $draft))
            ->assertForbidden();
        $draftHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.pdf-viewer', $draft))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('review-workspace-root', $draftHtml);
    }

    public function test_viewer_non_pdf_dan_lampiran_khusus_tetap_memakai_viewer_lama(): void
    {
        $nonPdf = $this->makeEntry(['lampiran_original_name' => 'lampiran.docx']);
        $this->addComment($nonPdf, $this->mhs);

        $nonPdfHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $nonPdf))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $nonPdfHtml);
        $this->assertStringContainsString('isDraftPdf: false', $nonPdfHtml);
        $this->assertStringNotContainsString('review-workspace-root', $nonPdfHtml);

        $catatanPath = 'lampiran/catatan-'.uniqid().'.pdf';
        Storage::disk('local')->put($catatanPath, "%PDF-1.4\n% catatan\n");
        $special = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Lampiran catatan',
            'progres_kendala' => 'Ringkasan.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'lampiran_path' => null,
            'catatan_perbaikan_path' => $catatanPath,
            'catatan_original_name' => 'catatan.pdf',
            'file_version' => 1,
            'content_version' => 1,
        ]);

        $specialHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $special))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $specialHtml);
        $this->assertStringContainsString('hasCatatan: true', $specialHtml);
        $this->assertStringContainsString(str_replace('/', '\/', route('logbook.catatan-pdf', $special)), $specialHtml);
        $this->assertStringNotContainsString('review-workspace-root', $specialHtml);
    }

    public function test_url_kembali_dan_flag_buka_ruang_terjaga(): void
    {
        $entry = $this->makeEntry();
        $this->addComment($entry, $this->mhs);

        // Viewer dari Quick Review: tujuan kembali item antrean, tetap 200.
        $quickHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', ['logbook' => $entry, 'quick_review' => 1]))
            ->assertOk()
            ->getContent();
        $quick = $this->configFromHtml($quickHtml);
        $this->assertSame(route('quick-review.index', ['item' => $entry->id]), $quick['returnUrl'] ?? null);
        $this->assertTrue($quick['openRoom'] ?? false);
        $this->assertStringContainsString(json_encode(route('quick-review.index', ['item' => $entry->id])), $quickHtml);

        // Viewer biasa: kembali ke detail entri, URL kanonik halaman detail.
        $plainHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', $entry))
            ->assertOk()
            ->getContent();
        $plain = $this->configFromHtml($plainHtml);
        $this->assertSame(route('logbook.show', $entry), $plain['returnUrl'] ?? null);
        $this->assertSame(route('logbook.show', $entry), $plain['canonicalUrl'] ?? null);

        // Halaman detail biasa tidak membuka ruang otomatis.
        $showHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.show', $entry))
            ->assertOk()
            ->getContent();
        $show = $this->configFromHtml($showHtml);
        $this->assertFalse($show['openRoom'] ?? false);
        $this->assertFalse($show['viewerEntry'] ?? false);

        // Flag buka langsung di halaman detail dikonsumsi; parameter lain dipertahankan.
        $flagHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.show', ['logbook' => $entry, 'buka_ruang' => 1, 'page' => 2]))
            ->assertOk()
            ->getContent();
        $flag = $this->configFromHtml($flagHtml);
        $this->assertTrue($flag['openRoom'] ?? false);
        $this->assertSame(route('logbook.show', $entry), $flag['canonicalUrl'] ?? null);

        // Viewer mahasiswa dengan quick_review tetap mengembalikan ke detail (perilaku lama).
        $mhsHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.pdf-viewer', ['logbook' => $entry, 'quick_review' => 1]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString(json_encode(route('logbook.show', $entry)), $mhsHtml);
        $this->assertStringNotContainsString('review-workspace-root', $mhsHtml);
    }

    public function test_presenter_menyertakan_tujuan_kembali_dan_url_catatan_hanya_untuk_konteks_viewer(): void
    {
        $entry = $this->makeEntry([
            'catatan_perbaikan_path' => 'lampiran/catatan.pdf',
            'catatan_original_name' => 'catatan.pdf',
        ]);
        Storage::disk('local')->put('lampiran/catatan.pdf', "%PDF-1.4\n% catatan\n");

        $showHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.show', $entry))
            ->assertOk()
            ->getContent();
        $show = $this->configFromHtml($showHtml);
        $this->assertSame(route('logbook.catatan-pdf', $entry), $show['urls']['catatanPdf'] ?? null);
        $this->assertSame(
            route('logbook.pdf-viewer', ['logbook' => $entry, 'file' => 'catatan']),
            $show['urls']['catatanViewer'] ?? null,
            'Menu Berkas catatan membuka viewer lama dalam mode catatan.'
        );

        $config = app(\App\Support\Logbook\ReviewWorkspacePresenter::class)->config(
            $entry,
            $this->dosen,
            'detail',
            [],
            ['legacyViewerKeys' => true, 'requestedFile' => 'catatan'],
        );

        $this->assertSame(route('logbook.catatan-pdf', $entry), $config['urls']['catatanPdf'] ?? null);
        $this->assertSame('catatan', $config['requestedFile'] ?? null);
        $this->assertArrayHasKey('feedbackSourcesUrl', $config['urls']);
        $this->assertArrayHasKey('feedbackDraftUrl', $config['urls']);
    }

    public function test_viewer_file_catatan_memakai_viewer_lama_dan_membawa_anotasinya(): void
    {
        $catatanPath = 'lampiran/catatan-'.uniqid().'.pdf';
        Storage::disk('local')->put($catatanPath, "%PDF-1.4\n% catatan\n");
        $entry = $this->makeEntry([
            'catatan_perbaikan_path' => $catatanPath,
            'catatan_original_name' => 'catatan.pdf',
        ]);
        $comment = $entry->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_CATATAN,
            'page_number' => 1,
            'pos_x' => 0.15,
            'pos_y' => 0.2,
            'x2' => 0.55,
            'y2' => 0.26,
            'comment' => 'Catatan perbaikan pada berkas catatan.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $html = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', ['logbook' => $entry, 'file' => 'catatan']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="pdf-viewer-root"', $html);
        $this->assertStringNotContainsString('review-workspace-root', $html);
        $this->assertStringNotContainsString('review-workspace-config', $html);
        $this->assertStringContainsString('hasCatatan: true', $html);
        $this->assertStringContainsString(str_replace('/', '\/', route('logbook.catatan-pdf', $entry)), $html);
        $this->assertStringContainsString(str_replace('/', '\/', route('logbook.pdf.comments', $entry)), $html);
        $this->assertStringContainsString('storeUrl:', $html);
        $this->assertSame($entry->status, $entry->fresh()->status, 'Membuka viewer catatan tidak mengubah status.');
        $this->assertSame($comment->id, (int) $entry->comments()->where('file_type', PdfComment::FILE_TYPE_CATATAN)->first()->id);

        // Permintaan yang sama dari mahasiswa/non-reviewer tetap viewer lama tanpa data reviewer.
        $mhsHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.pdf-viewer', ['logbook' => $entry, 'file' => 'catatan']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="pdf-viewer-root"', $mhsHtml);
        $this->assertStringContainsString('canReview: false', $mhsHtml);
        $this->assertStringNotContainsString('review-workspace-root', $mhsHtml);
        $this->assertStringNotContainsString('review-workspace-config', $mhsHtml);

        // Tanpa berkas catatan, parameter file=catatan tidak membajak pintu utama ruang terpadu.
        $plain = $this->makeEntry();
        $plainHtml = $this->actingAs($this->dosen)
            ->get(route('logbook.pdf-viewer', ['logbook' => $plain, 'file' => 'catatan']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="review-workspace-root"', $plainHtml);
        $this->assertStringNotContainsString('id="pdf-viewer-root"', $plainHtml);
    }
}
