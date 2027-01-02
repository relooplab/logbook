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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TanggapanLayarTest extends TestCase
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

        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->dosen = User::create([
            'name' => 'Dosen Layar '.$suffix,
            'email' => 'layar-dosen-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nidn' => 'LYR'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs Layar '.$suffix,
            'email' => 'layar-mhs-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'MLY'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Layar '.$suffix,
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
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeParent(?string $feedback, ?string $reviewedAt = null): LogbookEntry
    {
        $path = 'lampiran/induk-'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji\n");
        $sesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)->max('sesi_ke') + 1;

        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik induk layar',
            'progres_kendala' => 'Ringkasan awal.',
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => $feedback,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => $reviewedAt,
            'lampiran_path' => $path,
            'lampiran_original_name' => 'induk.pdf',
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

    public function test_fallback_revisi_dibungkus_satu_elemen_dan_tanpa_status(): void
    {
        $reviewedAt = Carbon::parse('2026-10-14 10:00:00', 'Asia/Jakarta');
        $feedback = "Perbaiki <b>tabel</b> distribusi.\nBaris kedua: cantumkan satuan.";
        $parent = $this->makeParent($feedback, $reviewedAt->toDateTimeString());
        $draft = $this->makeRevisionDraft($parent);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
        ]))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-server-fallback'));
        $this->assertStringContainsString('data-server-fallback', $html);
        $this->assertStringContainsString('id="student-workspace-root"', $html);
        $this->assertSame(1, substr_count($html, 'id="student-workspace-root"'));
        $this->assertStringContainsString('id="workspace-request-list"', $html);
        $this->assertStringContainsString('id="kartu-perbaikan"', $html);

        // Teks permintaan lama utuh, ter-escape, dengan atribusi.
        $this->assertStringContainsString('Perbaiki &lt;b&gt;tabel&lt;/b&gt; distribusi.', $html);
        $this->assertStringContainsString('Baris kedua: cantumkan satuan.', $html);
        $this->assertStringNotContainsString('Perbaiki <b>tabel</b> distribusi.', $html);
        $this->assertMatchesRegularExpression('/Dari '.preg_quote($this->dosen->name, '/').', 14\/10(\/2026)?/', $html);
        $this->assertStringContainsString('0 dari 1 ditanggapi', $html);
        $this->assertStringContainsString('Belum lengkap', $html);

        // Tanpa pilihan/status tanggapan di render awal.
        $this->assertStringNotContainsString('Status tanggapan', $html);
        $this->assertStringNotContainsString('Pilih status', $html);
        $this->assertStringNotContainsString('Alasan (wajib untuk Sebagian/Belum)', $html);
        $this->assertStringNotContainsString('data-card-status', $html);
    }

    public function test_judul_langkah_revisi_tanggapi_permintaan_dan_penjelasan_tanpa_status(): void
    {
        $parent = $this->makeParent('Perbaiki pembahasan.');
        $draft = $this->makeRevisionDraft($parent);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString('3. Tanggapi Permintaan', $html);
        $this->assertStringNotContainsString('3. Salin', $html);
        $this->assertStringContainsString('Tanggapi Permintaan', $html);
        $this->assertStringContainsString('Tanggapi permintaan di PDF', $html);
        $this->assertStringNotContainsString('Sudah, Sebagian, atau Belum', $html);
        $this->assertStringNotContainsString('pilih Sudah, Sebagian, atau Belum', $html);
        $this->assertStringNotContainsString('Status tanggapan', $html);
    }

    public function test_permintaan_terstruktur_fallback_tanpa_status_dan_konteks_lama(): void
    {
        $parent = $this->makeParent('Feedback lama yang tidak dipakai.');
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $parent->id,
            'created_by' => $this->dosen->id,
        ]);
        $sourceComment = $parent->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2,
            'comment' => 'Perbaiki satuan konsentrasi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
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
            'source_comment_id' => $sourceComment->id,
            'text_snapshot' => 'Perbaiki satuan konsentrasi.',
            'page_number' => 2,
            'published_at' => now(),
        ]);
        $draft = $this->makeRevisionDraft($parent);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
        ]))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-server-fallback'));
        $this->assertStringContainsString('Permintaan Wajib', $html);
        $this->assertStringContainsString('Perbaiki satuan konsentrasi.', $html);
        $this->assertStringContainsString('Konteks lama', $html);
        $this->assertStringContainsString('Belum lengkap', $html);
        $this->assertStringContainsString('0 dari 1 ditanggapi', $html);
        $this->assertStringNotContainsString('Status tanggapan', $html);
        $this->assertStringNotContainsString('Pilih status', $html);
    }

    public function test_fallback_logbook_baru_dibungkus_satu_elemen_tanpa_status(): void
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Logbook layar',
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf('logbook.pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($draft, 'Catatan progres pertama.', 2);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-server-fallback'));
        $this->assertStringContainsString('id="kartu-perbaikan"', $html);
        $this->assertStringContainsString('Catatan progres pertama.', $html);
        $this->assertStringContainsString('Anotasi hal. 2', $html);
        $this->assertStringContainsString('1 catatan', $html);
        $this->assertStringNotContainsString('Status tanggapan', $html);
        $this->assertStringNotContainsString('Pilih status', $html);
        $this->assertStringNotContainsString('data-card-status', $html);
    }
}
