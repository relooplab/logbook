<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pratinjau persetujuan massal harus menghitung catatan PDF dosen yang
 * belum dikirim (autoRequestComments), sama seperti ReviewDecisionService.
 */
class BulkCatatanKonfirmasiTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Notification::fake();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = $this->makeUser('Mhs Bulk Konfirmasi', 'mahasiswa', ['nim' => 'NIM'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen = $this->makeUser('Dosen Bulk Konfirmasi', 'dosen', ['nidn' => 'NIDN'.substr(md5(uniqid()), 0, 10)]);
        $this->dosen2 = $this->makeUser('Dosen Dua Bulk Konfirmasi', 'dosen', ['nidn' => 'NIDN'.substr(md5(uniqid()), 0, 10)]);

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'target_sesi' => 7,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
        ]);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
            'whatsapp' => '62812'.random_int(100000, 999999),
            'registration_status' => 'active',
        ], $extra));
        $user->assignRole($role);

        return $user;
    }

    private function entry(array $extra = []): LogbookEntry
    {
        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1,
            'topik' => 'Topik bimbingan',
            'progres_kendala' => 'Progres.',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subHours(2),
            'file_version' => 1,
        ], $extra));
    }

    private function commentFor(LogbookEntry $entry, User $author, string $text = 'Perbaiki bagian ini.'): PdfComment
    {
        return PdfComment::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $author->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => 1,
            'page_number' => 2,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);
    }

    private function preview(array $ids, ?User $reviewer = null): array
    {
        return $this->actingAs($reviewer ?? $this->dosen)
            ->postJson(route('materials-review.bulk-preview'), ['ids' => $ids])
            ->assertOk()
            ->json();
    }

    private function row(array $preview, int $id): array
    {
        return collect($preview['entries'])->keyBy('id')->get($id);
    }

    public function test_catatan_dosen_belum_dikirim_memerlukan_konfirmasi_dan_bisa_disetujui_dengan_token(): void
    {
        $entry = $this->entry();
        $comment = $this->commentFor($entry, $this->dosen);

        $preview = $this->preview([$entry->id]);
        $row = $this->row($preview, $entry->id);
        $this->assertSame('perlu_konfirmasi', $row['status']);
        $this->assertSame(1, $row['note_count']);
        $this->assertStringContainsString('1 catatan PDF', (string) $row['alasan']);
        $this->assertStringContainsString('belum dikirim', (string) $row['alasan']);
        $this->assertNotEmpty($row['review_token']);

        // Tanpa confirmations: tidak disetujui dan komentar tetap terbuka.
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$entry->id],
            'versions' => [$entry->id => $row['review_token']],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('perlu_konfirmasi', $results[$entry->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);
        $this->assertSame(PdfComment::STATUS_OPEN, $comment->fresh()->resolution_status);

        // Dengan confirmations + token: disetujui.
        $preview2 = $this->preview([$entry->id]);
        $row2 = $this->row($preview2, $entry->id);
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$entry->id],
            'confirmations' => [$entry->id => true],
            'versions' => [$entry->id => $row2['review_token']],
        ])->assertRedirect();
        $results2 = session('bulk_review_results');
        $this->assertSame('diproses', $results2[$entry->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
        $this->assertSame(PdfComment::STATUS_RESOLVED, $comment->fresh()->resolution_status);
    }

    public function test_entri_bersih_tetap_siap_dan_langsung_disetujui(): void
    {
        $entry = $this->entry();

        $preview = $this->preview([$entry->id]);
        $row = $this->row($preview, $entry->id);
        $this->assertSame('siap', $row['status']);
        $this->assertNull($row['alasan']);

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$entry->id],
            'versions' => [$entry->id => $row['review_token']],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('diproses', $results[$entry->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
    }

    public function test_poin_perlu_perbaikan_dan_catatan_tetap_terblokir(): void
    {
        $entry = $this->entry();
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $entry->id,
            'created_by' => $this->dosen->id,
        ]);
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $entry->id,
            'cycle' => 1,
            'point_id' => $point->id,
            'reviewer_id' => $this->dosen->id,
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Perbaiki.',
        ]);
        $this->commentFor($entry, $this->dosen);

        $preview = $this->preview([$entry->id]);
        $row = $this->row($preview, $entry->id);
        $this->assertSame('terblokir', $row['status']);
        $this->assertSame(1, $row['blocking_count']);

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$entry->id],
            'confirmations' => [$entry->id => true],
            'versions' => [$entry->id => $row['review_token']],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('diblokir', $results[$entry->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);
    }

    public function test_catatan_milik_dosen_lain_tidak_membuat_entri_dosen_ini_butuh_konfirmasi(): void
    {
        $entry = $this->entry();
        $this->commentFor($entry, $this->dosen2, 'Catatan pembimbing dua.');

        // Bagi dosen ini tidak ada catatan miliknya yang belum dikirim.
        $preview = $this->preview([$entry->id], $this->dosen);
        $row = $this->row($preview, $entry->id);
        $this->assertSame('siap', $row['status']);

        // Bagi dosen pemilik catatan, entri memang perlu konfirmasi.
        $previewOther = $this->preview([$entry->id], $this->dosen2);
        $rowOther = $this->row($previewOther, $entry->id);
        $this->assertSame('perlu_konfirmasi', $rowOther['status']);
        $this->assertSame(1, $rowOther['note_count']);

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$entry->id],
            'versions' => [$entry->id => $row['review_token']],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('diproses', $results[$entry->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
    }

    public function test_poin_pending_dan_catatan_menggabungkan_alasan_dan_menyertakan_note_count(): void
    {
        $entry = $this->entry();
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $entry->id,
            'created_by' => $this->dosen->id,
        ]);
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $entry->id,
            'cycle' => 1,
            'point_id' => $point->id,
            'reviewer_id' => $this->dosen->id,
            'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
        ]);
        $this->commentFor($entry, $this->dosen);

        $preview = $this->preview([$entry->id]);
        $row = $this->row($preview, $entry->id);
        $this->assertSame('perlu_konfirmasi', $row['status']);
        $this->assertSame(1, $row['pending_count']);
        $this->assertSame(1, $row['note_count']);
        $this->assertStringContainsString('1 poin', (string) $row['alasan']);
        $this->assertStringContainsString('1 catatan PDF', (string) $row['alasan']);
    }
}
