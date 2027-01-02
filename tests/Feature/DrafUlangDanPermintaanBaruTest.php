<?php

namespace Tests\Feature;

use App\Exports\MahasiswaTaExport;
use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Alur berulang mahasiswa: draf kedua, simpan draf berkali-kali, PDF pengganti,
 * dan permintaan dosen pada putaran berikutnya yang hanya ditandai di PDF.
 */
class DrafUlangDanPermintaanBaruTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Notification::fake();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->mhs = $this->user('mahasiswa');
        $this->dosen = $this->user('dosen');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id, 'jenis' => MahasiswaTa::JENIS_TA, 'fase' => 'proposal',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul uji', 'target_sesi' => 7,
        ]);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Uji', 'email' => uniqid($role).'@example.test',
            'password' => bcrypt('password'), 'registration_status' => 'active',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function pdf(string $isi): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($isi.'.pdf', "%PDF-1.4\n".$isi);
    }

    private function versions(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return ['content_version' => (int) $fresh->content_version, 'file_version' => (int) $fresh->file_version];
    }

    /** Kunci operasi yang akan dikirim wizard, dibaca dari halaman yang dirender. */
    private function operationKey(string $url, string $prefix): string
    {
        $html = $this->actingAs($this->mhs)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString("fd.set('operation_id', '".$prefix."' + draftOperationKey);", $html);
        $this->assertSame(1, preg_match('/var draftOperationKey = "([^"]+)";/', $html, $m));

        return $prefix.$m[1];
    }

    private function saveLogbookDraft(array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $data + [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik uji',
        ]);
    }

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 2): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), $this->versions($entry) + [
            'file_type' => PdfComment::FILE_TYPE_DRAFT, 'comment' => $text, 'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
        ])->assertCreated()->json();
    }

    /** Dosen menandai PDF lalu meminta revisi tanpa menulis pesan. */
    private function mintaRevisiLewatTanda(LogbookEntry $entry, string $text): LogbookEntry
    {
        $this->annotate($entry, $this->dosen, $text, 12);
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $entry->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), ['review_token' => $token])->assertOk();
        $entry = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $entry->status);
        $this->assertTrue(blank($entry->feedback_dosen));

        return $entry;
    }

    private function logbookTerkirim(): LogbookEntry
    {
        $entry = LogbookEntry::findOrFail($this->saveLogbookDraft(['lampiran' => $this->pdf('sesi')])->assertCreated()->json('entry_id'));
        $this->annotate($entry, $this->mhs, 'Catatan mahasiswa.');
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), $this->versions($entry))->assertOk();

        return $entry->fresh();
    }

    public function test_draf_logbook_kedua_dari_halaman_baru_tidak_bentrok_dengan_draf_pertama(): void
    {
        $first = $this->operationKey(route('logbook.create'), 'lb-logbook-draft-');
        $a = $this->saveLogbookDraft(['operation_id' => $first, 'topik' => 'Topik A', 'lampiran' => $this->pdf('a')])->assertCreated();

        $second = $this->operationKey(route('logbook.create'), 'lb-logbook-draft-');
        $this->assertNotSame($first, $second);
        $b = $this->saveLogbookDraft(['operation_id' => $second, 'topik' => 'Topik B', 'lampiran' => $this->pdf('b')])->assertCreated();
        $this->assertNotSame($a->json('entry_id'), $b->json('entry_id'));

        // Kirim ulang yang sama persis dari halaman yang sama tetap satu draf.
        $this->saveLogbookDraft(['operation_id' => $second, 'topik' => 'Topik B', 'lampiran' => $this->pdf('b')])
            ->assertOk()->assertJson(['entry_id' => $b->json('entry_id'), 'reused' => true]);
        $this->assertSame(2, $this->ta->entries()->count());

        // Isi berubah setelah draf telanjur tersimpan: pesannya memberi jalan keluar.
        $this->saveLogbookDraft(['operation_id' => $second, 'topik' => 'Topik C', 'lampiran' => $this->pdf('b')])
            ->assertStatus(409)->assertJson(['message' => LogbookEntry::DRAFT_RETRY_CONFLICT_MESSAGE]);
    }

    public function test_kunci_draf_revisi_juga_unik_tiap_halaman_dibuka(): void
    {
        $url = route('logbook.create-revisi', ['parent_entry_id' => $this->mintaRevisiLewatTanda($this->logbookTerkirim(), 'Lengkapi tabel 2.')->id]);

        $this->assertNotSame(
            $this->operationKey($url, 'lb-revisi-draft-'),
            $this->operationKey($url, 'lb-revisi-draft-')
        );
    }

    public function test_simpan_draf_berulang_memakai_versi_dari_simpanan_sebelumnya(): void
    {
        $draft = $this->saveLogbookDraft(['lampiran' => $this->pdf('a')])->assertCreated()->json();

        foreach (['Topik 1', 'Topik 2', 'Topik 3'] as $topik) {
            $draft = $this->saveLogbookDraft([
                'draft_id' => $draft['entry_id'], 'topik' => $topik,
                'content_version' => $draft['content_version'], 'file_version' => $draft['file_version'],
            ])->assertCreated()->json();
        }

        $this->assertSame('Topik 3', LogbookEntry::findOrFail($draft['entry_id'])->topik);
    }

    public function test_pdf_pengganti_di_draf_adalah_yang_terkirim_ke_dosen(): void
    {
        $entry = LogbookEntry::findOrFail($this->saveLogbookDraft(['lampiran' => $this->pdf('lama')])->assertCreated()->json('entry_id'));

        $this->saveLogbookDraft($this->versions($entry) + [
            'draft_id' => $entry->id, 'lampiran' => $this->pdf('baru'),
            'operation_id' => $this->operationKey(route('logbook.create', ['draft_id' => $entry->id]), 'lb-logbook-draft-'),
        ])->assertCreated();
        $this->annotate($entry, $this->mhs, 'Ditandai di PDF baru.');
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), $this->versions($entry))->assertOk();

        $entry->refresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->status);
        $this->assertSame('baru.pdf', $entry->lampiran_original_name);
        $this->assertSame("%PDF-1.4\nbaru", Storage::disk('local')->get($entry->lampiran_path));
    }

    public function test_permintaan_ronde_berikutnya_yang_hanya_ditandai_di_pdf_terlihat_mahasiswa(): void
    {
        $parent = $this->mintaRevisiLewatTanda($this->logbookTerkirim(), 'Lengkapi tabel 2.');
        $request = LogbookReviewRequest::where('logbook_entry_id', $parent->id)->firstOrFail();

        $revisi = LogbookEntry::findOrFail($this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id, 'tanggal_pengiriman' => now()->toDateString(), 'lampiran' => $this->pdf('revisi'),
        ])->assertCreated()->json('entry_id'));
        $row = $this->annotate($revisi, $this->mhs, 'Tabel 2 sudah dilengkapi.')['row'];
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $revisi->id), $this->versions($revisi) + [
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [array_merge($row, [
                'perbaikan' => 'Tabel 2 sudah dilengkapi.',
                'point_id' => (int) $request->point_id, 'review_request_id' => (int) $request->id,
            ])],
        ])->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $revisi->id), $this->versions($revisi))->assertOk();

        // Sebelum ada permintaan baru, permintaan induk tidak boleh tampil sebagai milik revisi ini.
        $this->actingAs($this->mhs)->get(route('logbook.show', $revisi))->assertOk()->assertDontSee('data-parent-request=', false);

        // Dosen membalas jawaban lama sekaligus menandai hal baru di PDF.
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $revisi->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.review-assessments.store', $revisi->id), [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'review_request_id' => $request->id,
            'note' => 'Satuan kolom 3 belum konsisten.', 'review_token' => $token,
        ])->assertOk();
        $this->mintaRevisiLewatTanda($revisi->fresh(), 'Cantumkan sumber data tabel 2.');
        $this->assertSame(2, LogbookReviewRequest::where('logbook_entry_id', $revisi->id)->count());

        $detail = $this->actingAs($this->mhs)->get(route('logbook.show', $revisi))->assertOk()
            ->assertSee('Permintaan perbaikan')->assertSee('Cantumkan sumber data tabel 2.')->assertSee('Lihat hal. 12')->getContent();
        $this->assertSame(1, substr_count($detail, 'data-parent-request="'), 'Hanya permintaan baru, bukan milik induk atau yang sudah ada di utas.');
        $this->assertSame(1, substr_count($detail, 'Satuan kolom 3 belum konsisten.'), 'Balasan atas poin lama cukup tampil di utas jawabannya.');

        $this->actingAs($this->mhs)->get(route('logbook.feedback'))->assertOk()
            ->assertSee('1. (Hal. 12) Satuan kolom 3 belum konsisten.')->assertSee('2. (Hal. 12) Cantumkan sumber data tabel 2.')
            ->assertSee('2 feedback · 1 revisi');
    }

    public function test_pesan_dosen_memuat_rangkaian_yang_permintaannya_hanya_tanda_di_pdf(): void
    {
        $entry = $this->logbookTerkirim();
        $this->actingAs($this->mhs)->get(route('logbook.feedback'))->assertOk()->assertSee('Belum ada riwayat umpan balik.');

        $this->mintaRevisiLewatTanda($entry, 'Lengkapi tabel 2.');

        $this->actingAs($this->mhs)->get(route('logbook.feedback'))->assertOk()
            ->assertSee('(Hal. 12) Lengkapi tabel 2.')->assertSee('1 feedback')->assertSee('Buat Revisi');
    }

    public function test_rekap_bimbingan_memuat_permintaan_yang_hanya_ditandai_di_pdf(): void
    {
        $tertulis = $this->logbookTerkirim();
        $entry = $this->mintaRevisiLewatTanda($this->logbookTerkirim(), 'Lengkapi tabel 2.');
        $tertulis->forceFill(['feedback_dosen' => 'Pesan tertulis dosen.'])->save();

        $rows = (new MahasiswaTaExport($this->ta))->collection();
        $this->assertTrue($rows->every(fn (LogbookEntry $e) => $e->relationLoaded('reviewRequests')));
        $this->assertSame(
            ['(Hal. 12) Lengkapi tabel 2.', 'Pesan tertulis dosen.'],
            [$rows->find($entry->id)->feedbackText(), $rows->find($tertulis->id)->feedbackText()]
        );
        $this->assertContains('(Hal. 12) Lengkapi tabel 2.', (new MahasiswaTaExport($this->ta))->map($rows->find($entry->id)));

        $html = view('exports.rekap-bimbingan', [
            'mahasiswaTa' => $this->ta->load(['mahasiswa', 'pembimbing1', 'pembimbing2']),
            'entries' => $rows, 'approved' => 0, 'target' => 7,
        ])->render();
        $this->assertStringContainsString('(Hal. 12) Lengkapi tabel 2.', $html);
        $this->assertStringContainsString('Pesan tertulis dosen.', $html);
    }

    public function test_permintaan_dari_siklus_review_lama_tidak_dianggap_umpan_balik_terbaru(): void
    {
        $entry = $this->mintaRevisiLewatTanda($this->logbookTerkirim(), 'Lengkapi tabel 2.');
        $this->assertSame('(Hal. 12) Lengkapi tabel 2.', $entry->feedbackText());

        // Membuka kembali entri yang sudah disetujui memulai siklus review baru.
        $entry->forceFill(['review_cycle' => $entry->review_cycle + 1])->save();
        $this->assertSame('', $entry->fresh()->feedbackText());
    }

    public function test_finalisasi_menyediakan_tempat_nama_berkas_yang_baru_dipilih(): void
    {
        $url = route('finalization.index', $this->ta);
        $this->actingAs($this->mhs)->get($url)->assertOk()
            ->assertSee('data-final-picked="full_file" data-max-mb="'.ThesisFinalization::MAX_MB['full_file'].'"', false)
            ->assertSee('data-final-pick-label="full_file"', false);

        ThesisFinalization::where('mahasiswa_ta_id', $this->ta->id)->firstOrFail()
            ->update(['full_file_status' => ThesisFinalization::STATUS_SUBMITTED, 'full_file_path' => 'final/a.pdf']);
        $this->actingAs($this->mhs)->get($url)->assertOk()
            ->assertDontSee('data-final-picked="full_file"', false)->assertSee('data-final-picked="cover"', false);
    }
}
