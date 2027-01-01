<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\SeminarAnnotation;
use App\Models\SeminarAnnotationFile;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Notifications\SeminarSubmissionNotification;
use App\Services\MahasiswaDashboardService;
use App\Services\MaterialsReviewQueue;
use App\Services\SeminarAnnotationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Anotasi pribadi dosen pada materi seminar, dan jembatannya ke sistem revisi.
 */
class SeminarAnnotationTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $pembimbing;

    private User $pembimbing2;

    private User $penguji;

    private User $luar;

    private User $admin;

    private MahasiswaTa $ta;

    private SeminarSubmission $submission;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = $this->user('mahasiswa', 'Mhs Anotasi');
        $this->pembimbing = $this->user('dosen', 'Pembimbing Satu');
        $this->pembimbing2 = $this->user('dosen', 'Pembimbing Dua');
        $this->penguji = $this->user('dosen', 'Penguji Satu');
        $this->luar = $this->user('dosen', 'Dosen Luar');
        $this->admin = $this->user('admin', 'Admin Prodi');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'judul_ta' => 'Judul uji anotasi',
            'pembimbing_1_id' => $this->pembimbing->id,
            'pembimbing_2_id' => $this->pembimbing2->id,
            'penguji_1_id' => $this->penguji->id,
            'target_sesi' => 7,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
        ]);

        $path = 'seminar-materials/'.$this->ta->id.'/materi.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 versi pertama');
        $this->submission = SeminarSubmission::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'tanggal' => now()->addDays(3)->toDateString(),
            'waktu' => '09:00',
            'lokasi' => 'Ruang A',
            'undangan_path' => 'seminar-materials/'.$this->ta->id.'/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
            'materi_path' => $path,
            'materi_original_name' => 'proposal.pdf',
            'catatan_hardcopy' => '',
            'catatan_keterangan' => '',
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);
    }

    private function user(string $role, string $name): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $role.'-'.uniqid('', true).'@t.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ] + ($role === 'mahasiswa'
            ? ['nim' => 'N'.substr(md5(uniqid('', true)), 0, 9), 'whatsapp' => '6281234567890']
            : ['nidn' => 'D'.substr(md5(uniqid('', true)), 0, 9)]));
        $user->assignRole($role);

        return $user;
    }

    private function payload(int $page = 1): array
    {
        return [
            'type' => 'Annotation',
            'body' => [['type' => 'TextualBody', 'value' => '', 'purpose' => 'commenting']],
            'target' => [
                'type' => 'SpecificResource',
                'source' => 'urn:logbook-ta:entry:0:materi',
                'selector' => [
                    'type' => 'FragmentSelector',
                    'value' => "page={$page}&xywh=normalized:0.1,0.2,0.5,0.25",
                ],
            ],
        ];
    }

    private function openPage(User $dosen): TestResponse
    {
        return $this->actingAs($dosen)->get(route('seminar-annotation.show', $this->submission));
    }

    private function currentFile(): SeminarAnnotationFile
    {
        return app(SeminarAnnotationService::class)->currentSnapshot($this->submission->fresh());
    }

    private function addNote(User $dosen, string $text, ?SeminarAnnotationFile $file = null, int $page = 1): SeminarAnnotation
    {
        $file ??= $this->currentFile();
        $response = $this->actingAs($dosen)->postJson(route('seminar-annotation.store', [$this->submission, $file]), [
            'payload' => $this->payload($page),
            'comment' => $text,
        ])->assertCreated();

        return SeminarAnnotation::findOrFail($response->json('id'));
    }

    private function send(User $dosen, array $notes, string $message = ''): TestResponse
    {
        return $this->actingAs($dosen)->postJson(
            route('seminar-annotation.send', [$this->submission, $notes[0]->seminar_annotation_file_id]),
            ['note_ids' => array_map(fn ($n) => $n->id, $notes), 'message' => $message],
        );
    }

    private function rootEntry(): LogbookEntry
    {
        return LogbookEntry::where('seminar_submission_id', $this->submission->id)->whereNull('parent_entry_id')->latest('id')->firstOrFail();
    }

    /**
     * Mahasiswa menjawab revisi lewat halaman Revisi (simpan draf, lalu kirim);
     * penerima sengaja dipilih dosen lain.
     */
    private function answer(LogbookEntry $parent, User $chosen): LogbookEntry
    {
        $data = [
            'parent_entry_id' => $parent->id,
            'addressed_dosen_id' => $chosen->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Sudah diperbaiki sesuai catatan.',
            'riwayat_perbaikan' => [[
                'halaman' => 'Hal. 1',
                'komentar_dosen' => 'Catatan dosen.',
                'perbaikan' => 'Sudah diperbaiki.',
                'status' => 'Sudah',
            ]],
        ];
        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $data + [
            'lampiran' => UploadedFile::fake()->create('perbaikan.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $draft = LogbookEntry::where('parent_entry_id', $parent->id)->firstOrFail();

        // Aturan lama: setiap jawaban berasal dari tanda mahasiswa di PDF barunya.
        $mark = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            'file_type' => 'draft',
            'comment' => 'Sudah diperbaiki.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.4, 'y2' => 0.2,
            'content_version' => $draft->content_version,
            'file_version' => $draft->file_version,
        ])->assertSuccessful();
        $draft = $draft->fresh();
        $data['riwayat_perbaikan'][0]['anotasi_comment_id'] = $mark->json('id') ?? $mark->json('comment.id');
        $data['riwayat_perbaikan'][0]['review_request_id'] = LogbookReviewRequest::where('source_entry_id', $parent->id)->value('id');

        $this->actingAs($this->mhs)->post(route('logbook.store-revisi'), $data + [
            'draft_id' => $draft->id,
            'content_version' => $draft->content_version,
            'file_version' => $draft->file_version,
            'submit' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $draft->fresh();
    }

    public function test_hanya_dosen_terkait_yang_membuka_halaman_anotasi(): void
    {
        $this->openPage($this->pembimbing)->assertOk()->assertSee('seminar-annotator-root', false);
        $this->openPage($this->penguji)->assertOk();
        $this->openPage($this->mhs)->assertForbidden();
        $this->openPage($this->admin)->assertForbidden();
        $this->openPage($this->luar)->assertForbidden();

        $file = $this->currentFile();
        $this->assertSame(1, SeminarAnnotationFile::where('seminar_submission_id', $this->submission->id)->count());
        Storage::disk('local')->assertExists($file->path);
        $this->actingAs($this->penguji)->get(route('seminar-annotation.pdf', [$this->submission, $file]))->assertOk();
        $this->actingAs($this->mhs)->get(route('seminar-annotation.pdf', [$this->submission, $file]))->assertForbidden();
    }

    public function test_program_belum_disetujui_diarahkan_ke_persetujuan(): void
    {
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]);

        $this->openPage($this->pembimbing)->assertRedirect(route('approval.index'));
    }

    public function test_catatan_pribadi_tidak_terlihat_dan_tidak_bisa_disentuh_pihak_lain(): void
    {
        $note = $this->addNote($this->pembimbing, 'RAHASIA metode sampling lemah');
        $file = $note->file;

        $this->openPage($this->pembimbing)->assertSee('RAHASIA metode sampling lemah');
        $this->openPage($this->pembimbing2)->assertOk()->assertDontSee('RAHASIA');
        $this->assertSame(0, PdfComment::where('user_id', $this->pembimbing->id)->count());

        $url = route('seminar-annotation.update', [$this->submission, $file, $note]);
        $this->actingAs($this->pembimbing2)->patchJson($url, ['comment' => 'diubah'])->assertNotFound();
        $this->actingAs($this->pembimbing2)->deleteJson($url)->assertNotFound();
        $this->actingAs($this->admin)->patchJson($url, ['comment' => 'diubah'])->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson($url)->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('seminar-annotation.store', [$this->submission, $file]), [
            'payload' => $this->payload(), 'comment' => 'x',
        ])->assertForbidden();
        $this->send($this->pembimbing2, [$note])->assertStatus(422);
        $this->assertSame('RAHASIA metode sampling lemah', $note->fresh()->comment);

        $this->actingAs($this->pembimbing)->patchJson($url, ['comment' => 'Sudah diperjelas'])->assertOk()
            ->assertJsonPath('comment', 'Sudah diperjelas')
            ->assertJsonPath('payload.body.0.value', 'Sudah diperjelas');
        $this->actingAs($this->pembimbing)->deleteJson($url)->assertOk();
        $this->assertNull($note->fresh());
    }

    public function test_lokasi_catatan_yang_tidak_sah_ditolak(): void
    {
        $payload = $this->payload();
        $payload['target']['selector']['value'] = 'page=1&xywh=normalized:0.1,0.2,7,0.25';

        $this->actingAs($this->pembimbing)->postJson(
            route('seminar-annotation.store', [$this->submission, $this->currentFile()]),
            ['payload' => $payload, 'comment' => 'x'],
        )->assertStatus(422);
    }

    public function test_catatan_tetap_pada_versi_lama_saat_materi_diganti(): void
    {
        $note = $this->addNote($this->pembimbing, 'Catatan versi pertama');
        $old = $note->file;

        Storage::disk('local')->put($this->submission->materi_path, '%PDF-1.4 versi kedua');
        $current = $this->currentFile();

        $this->assertNotSame($old->id, $current->id);
        $this->assertSame('%PDF-1.4 versi pertama', Storage::disk('local')->get($old->path));
        $this->openPage($this->pembimbing)->assertOk()
            ->assertDontSee('Catatan versi pertama')
            ->assertSee('Versi lama');
        $this->actingAs($this->pembimbing)
            ->get(route('seminar-annotation.show', ['submission' => $this->submission, 'berkas' => $old->id]))
            ->assertOk()->assertSee('Catatan versi pertama');
        // Dosen tanpa catatan di versi lama tidak melihat versi itu.
        $this->actingAs($this->pembimbing2)->get(route('seminar-annotation.pdf', [$this->submission, $old]))->assertNotFound();
    }

    public function test_hanya_catatan_terpilih_menjadi_permintaan_revisi(): void
    {
        $kirim = $this->addNote($this->penguji, 'Perjelas metode sampling', page: 2);
        $simpan = $this->addNote($this->penguji, 'Catatan untuk diri sendiri');

        $this->send($this->penguji, [$kirim])->assertOk()->assertJsonPath('ok', true);

        $entry = $this->rootEntry();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $entry->status);
        $this->assertSame(LogbookEntry::JENIS_REVISI, $entry->jenis);
        $this->assertSame($this->penguji->id, (int) $entry->dosen_id);
        $this->assertSame('Catatan Seminar Proposal', $entry->shortTitle());
        $this->assertSame('%PDF-1.4 versi pertama', Storage::disk('local')->get($entry->lampiran_path));

        $comments = PdfComment::where('logbook_entry_id', $entry->id)->get();
        $this->assertSame(['Perjelas metode sampling'], $comments->pluck('comment')->all());
        $this->assertNotNull($comments->first()->published_at);
        $this->assertSame(2, $comments->first()->page_number);
        $this->assertTrue($kirim->fresh()->isSent());
        $this->assertFalse($simpan->fresh()->isSent());

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', ['parent_entry_id' => $entry->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('Perjelas metode sampling', $html);
        $this->assertStringContainsString('data-dosen-tetap', $html);
        $this->assertStringContainsString('Untuk Catatan Seminar Proposal', $html);
        $this->assertStringNotContainsString('Catatan untuk diri sendiri', $html);
        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))->assertOk()
            ->assertDontSee('Catatan untuk diri sendiri');

        // Mahasiswa tidak dapat menghapus atau mengubah entri buatan dosen.
        $this->actingAs($this->mhs)->delete(route('logbook.destroy', $entry));
        $this->assertNotNull($entry->fresh());
        $this->assertFalse($this->mhs->can('update', $entry->fresh()));

        // Catatan terkirim terkunci.
        $url = route('seminar-annotation.update', [$this->submission, $kirim->seminar_annotation_file_id, $kirim->id]);
        $this->actingAs($this->penguji)->patchJson($url, ['comment' => 'ganti'])->assertStatus(422);
        $this->actingAs($this->penguji)->deleteJson($url)->assertStatus(422);
        $this->send($this->penguji, [$kirim])->assertStatus(422);
    }

    public function test_kirim_tanpa_catatan_atau_program_tidak_aktif_ditolak(): void
    {
        $note = $this->addNote($this->pembimbing, 'Catatan');
        $url = route('seminar-annotation.send', [$this->submission, $note->seminar_annotation_file_id]);

        $this->actingAs($this->pembimbing)->postJson($url, ['note_ids' => []])->assertStatus(422);
        $this->ta->update(['status_ta' => 'selesai']);
        $this->send($this->pembimbing, [$note])->assertForbidden();
        $this->assertSame(0, LogbookEntry::where('seminar_submission_id', $this->submission->id)->count());
    }

    public function test_jawaban_dikunci_ke_dosen_pemberi_catatan_sampai_disetujui(): void
    {
        $note = $this->addNote($this->penguji, 'Perjelas metode');
        $this->send($this->penguji, [$note])->assertOk();
        $root = $this->rootEntry();

        $child = $this->answer($root, chosen: $this->pembimbing);

        $this->assertSame($this->penguji->id, (int) $child->dosen_id);
        $this->assertSame($this->submission->id, (int) $child->seminar_submission_id);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $child->status);
        $this->assertSame('Jawaban Catatan Seminar Proposal', $child->shortTitle());

        $queue = app(MaterialsReviewQueue::class);
        $this->assertTrue($queue->pendingLogbook($this->penguji)->contains('id', $child->id));
        $this->assertFalse($queue->pendingLogbook($this->pembimbing)->contains('id', $child->id));

        $this->assertFalse($this->pembimbing->can('review', $child));
        $this->assertTrue($this->pembimbing->can('view', $child));
        $this->actingAs($this->pembimbing)->post(route('logbook.approve', $child), ['feedback_dosen' => 'ok']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $child->fresh()->status);

        // Catatan baru tidak boleh membuka entri kedua selagi jawaban menunggu.
        $baru = $this->addNote($this->penguji, 'Tambahan');
        $this->send($this->penguji, [$baru])->assertStatus(422);
        $this->openPage($this->penguji)->assertSee('answerUrl', false);

        $this->assertTrue($this->penguji->can('review', $child->fresh()));
        $this->actingAs($this->penguji)->post(route('logbook.approve', $child), [
            'review_token' => app(\App\Services\Logbook\ReviewRoundService::class)->token($child->fresh()),
            'confirm_unreviewed' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $child->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $root->fresh()->status);

        $this->send($this->penguji, [$baru])->assertOk();
    }

    public function test_aturan_biasa_berlaku_bila_dosen_pemberi_catatan_diganti(): void
    {
        $note = $this->addNote($this->penguji, 'Perjelas metode');
        $this->send($this->penguji, [$note])->assertOk();
        $child = $this->answer($this->rootEntry(), chosen: $this->penguji);

        $this->ta->update(['penguji_1_id' => null]);

        $this->assertTrue($this->pembimbing->can('review', $child->fresh()));
        $this->assertTrue(app(MaterialsReviewQueue::class)->pendingLogbook($this->pembimbing)->contains('id', $child->id));
    }

    public function test_entri_pembuka_tidak_dihitung_sebagai_aktivitas_mahasiswa(): void
    {
        $note = $this->addNote($this->pembimbing, 'Perjelas metode');
        $this->send($this->pembimbing, [$note])->assertOk();

        $entries = $this->ta->entries()->get();
        $service = app(MahasiswaDashboardService::class);
        $stats = $service->buildStats($this->ta, $entries);

        $this->assertSame(0, $stats['streak']);
        $this->assertSame(0, $stats['ratioRevisi']);
        $this->assertNull($stats['avgWait']);
        // Tetap tampil sebagai revisi yang perlu dijawab.
        $this->assertSame(1, $stats['revisi']);
        $heatmap = $service->buildHeatmap($this->ta, $entries);
        $this->assertSame(0, collect($heatmap)->flatten(2)->sum(fn ($day) => is_array($day) ? ($day['count'] ?? 0) : 0));
    }

    public function test_tombol_di_halaman_seminar_dan_email_hanya_untuk_dosen_terkait(): void
    {
        $url = route('seminar-annotation.show', $this->submission);
        $show = route('seminar-submission.show', $this->submission);

        $this->actingAs($this->pembimbing)->get($show)->assertOk()->assertSee($url, false);
        $this->actingAs($this->mhs)->get($show)->assertOk()->assertDontSee($url, false);
        $this->actingAs($this->admin)->get($show)->assertOk()->assertDontSee($url, false);

        $mail = fn (User $to, string $role) => (string) (new SeminarSubmissionNotification($this->submission, $role))->toMail($to)->render();
        $this->assertStringContainsString($url, $mail($this->pembimbing, 'dosen'));
        $this->assertStringNotContainsString($url, $mail($this->mhs, 'mahasiswa'));
    }
}
