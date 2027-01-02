<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1a-R3 — penutupan tiga masalah HTTP: hak create program terminal,
 * versi file eksplisit diskusi dosen, dan retry create sesudah lampiran berubah.
 */
class FullReviewG1aR3Test extends TestCase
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

        $this->dosen = User::create([
            'name' => 'Dosen R3', 'email' => 'r3-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'R3'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mahasiswa R3', 'email' => 'r3-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'R3'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul R3',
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
            'topik' => 'Topik R3',
            'lampiran' => $this->pdf(),
        ], $overrides))->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function annotate(LogbookEntry $entry, string $text = 'Catatan R3.', int $page = 1, array $extra = []): array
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
            'topik' => 'Induk R3 '.$sesi,
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/parent.pdf',
            'lampiran_original_name' => 'parent.pdf',
            'content_version' => 1,
            'file_version' => 1,
        ], $overrides));
    }

    private function discussionPayload(string $comment, array $extra = []): array
    {
        return array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $comment,
            'page_number' => 1,
            'pos_x' => 3 / 30, 'pos_y' => 1 / 30, 'x2' => 6 / 39, 'y2' => 10 / 39,
        ], $extra);
    }

    private function makeStudent(string $name = 'Mahasiswa Lain'): User
    {
        $user = User::create([
            'name' => $name, 'email' => 'r3-other-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'R3O'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $user->assignRole('mahasiswa');

        return $user;
    }

    // =============================================================== 1

    public function test_r3_1_terminal_program_rejects_all_create_doors_and_replays_without_write(): void
    {
        $parent = $this->makeParent(201, ['status' => LogbookEntry::STATUS_REVISI]);
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_TAMAT]);
        $ta = $this->ta->fresh();
        $this->assertSame(MahasiswaTa::STATUS_TAMAT, $ta->status_ta);
        $this->assertFalse($this->mhs->can('create', [LogbookEntry::class, $ta]));

        $entriesBefore = LogbookEntry::count();
        $commentsBefore = PdfComment::count();
        $filesBefore = Storage::disk('local')->allFiles('lampiran');
        $parentStatusBefore = $parent->fresh()->status;

        $doors = [
            'store' => [
                'route' => 'logbook.store',
                'payload' => fn (string $suffix) => [
                    'program' => 'ta',
                    'tanggal_bimbingan' => now()->toDateString(),
                    'topik' => 'Tamat store '.$suffix,
                    'confirm_new_despite_revision' => 1,
                    'lampiran' => $this->pdfBytes('tamat-store-'.$suffix.'.pdf', 'TAMAT-STORE-'.$suffix),
                ],
            ],
            'store-draft' => [
                'route' => 'logbook.store-draft',
                'payload' => fn (string $suffix) => [
                    'program' => 'ta',
                    'tanggal_bimbingan' => now()->toDateString(),
                    'topik' => 'Tamat draft '.$suffix,
                    'confirm_new_despite_revision' => 1,
                    'lampiran' => $this->pdfBytes('tamat-draft-'.$suffix.'.pdf', 'TAMAT-DRAFT-'.$suffix),
                ],
            ],
            'store-revisi' => [
                'route' => 'logbook.store-revisi',
                'payload' => fn (string $suffix) => [
                    'program' => 'ta',
                    'parent_entry_id' => $parent->id,
                    'tanggal_pengiriman' => now()->toDateString(),
                    'lampiran' => $this->pdfBytes('tamat-revisi-'.$suffix.'.pdf', 'TAMAT-REVISI-'.$suffix),
                ],
            ],
            'store-revisi-draft' => [
                'route' => 'logbook.store-revisi-draft',
                'payload' => fn (string $suffix) => [
                    'program' => 'ta',
                    'parent_entry_id' => $parent->id,
                    'tanggal_pengiriman' => now()->toDateString(),
                    'lampiran' => $this->pdfBytes('tamat-rev-draft-'.$suffix.'.pdf', 'TAMAT-REVDRAFT-'.$suffix),
                ],
            ],
        ];

        // Dengan operation_id baru.
        foreach ($doors as $name => $door) {
            $payload = array_merge($door['payload']('op'), ['operation_id' => 'r3-tamat-op-'.$name]);
            $this->actingAs($this->mhs)->postJson(route($door['route']), $payload)->assertStatus(403);
            $this->assertSame($entriesBefore, LogbookEntry::count(), $name.' dengan kunci menulis entri');
            $this->assertSame($commentsBefore, PdfComment::count());
            $this->assertSame($filesBefore, Storage::disk('local')->allFiles('lampiran'));
            $this->assertSame($parentStatusBefore, $parent->fresh()->status, $name.' mengubah induk');
            $this->assertSame(0, LogbookEntry::where('operation_id', 'r3-tamat-op-'.$name)->count());
        }

        // Tanpa operation_id.
        foreach ($doors as $name => $door) {
            $this->actingAs($this->mhs)->postJson(route($door['route']), $door['payload']('nop'))
                ->assertStatus(403);
            $this->assertSame($entriesBefore, LogbookEntry::count(), $name.' tanpa kunci menulis entri');
            $this->assertSame($commentsBefore, PdfComment::count());
            $this->assertSame($filesBefore, Storage::disk('local')->allFiles('lampiran'));
            $this->assertSame($parentStatusBefore, $parent->fresh()->status);
        }

        // Status terminal lain: nonaktif dan ditolak juga ditolak tanpa tulis.
        foreach ([MahasiswaTa::STATUS_NONAKTIF, MahasiswaTa::STATUS_DITOLAK] as $status) {
            $this->ta->update(['status_ta' => $status]);
            $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $doors['store-draft']['payload']('n_'.$status))
                ->assertStatus(403);
            $this->assertSame($entriesBefore, LogbookEntry::count());
        }

        // Replay kunci create yang dibuat saat aktif, sesudah TA tamat:
        // wajib ditolak tanpa menulis, bukan mengembalikan sukses lama.
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_AKTIF]);
        $replayPayload = [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Kunci sebelum tamat',
            'confirm_new_despite_revision' => 1,
            'operation_id' => 'r3-op-replay-before-tamat',
            'lampiran' => $this->pdfBytes('replay.pdf', 'REPLAY-ASLI-1'),
        ];
        $createdId = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $replayPayload)
            ->assertCreated()->json('entry_id');
        $created = LogbookEntry::findOrFail($createdId);
        $entrySnapshot = [
            'topik' => $created->topik, 'content_version' => (int) $created->content_version,
            'file_version' => (int) $created->file_version, 'lampiran_path' => $created->lampiran_path,
            'status' => $created->status, 'operation_id' => $created->operation_id,
        ];
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_TAMAT]);
        $countWithReplay = LogbookEntry::count();
        $filesWithReplay = Storage::disk('local')->allFiles('lampiran');

        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($replayPayload, [
            'lampiran' => $this->pdfBytes('replay.pdf', 'REPLAY-ASLI-1'),
        ]))->assertStatus(403);

        $this->assertSame($countWithReplay, LogbookEntry::count());
        $this->assertSame($filesWithReplay, Storage::disk('local')->allFiles('lampiran'));
        $fresh = LogbookEntry::findOrFail($createdId);
        $this->assertSame($entrySnapshot['topik'], $fresh->topik);
        $this->assertSame($entrySnapshot['content_version'], (int) $fresh->content_version);
        $this->assertSame($entrySnapshot['file_version'], (int) $fresh->file_version);
        $this->assertSame($entrySnapshot['lampiran_path'], $fresh->lampiran_path);
        $this->assertSame($entrySnapshot['status'], $fresh->status);
        $this->assertSame($entrySnapshot['operation_id'], $fresh->operation_id);
        Notification::assertNothingSent();
    }

    public function test_r3_1_active_pending_kp_member_allowed_and_invalid_recipient_rejected(): void
    {
        // Aktif.
        $active = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Aktif boleh',
            'operation_id' => 'r3-pos-active',
            'lampiran' => $this->pdfBytes('aktif.pdf', 'AKTIF-1'),
        ])->assertCreated()->json();
        $this->assertSame($this->ta->id, (int) LogbookEntry::findOrFail($active['entry_id'])->mahasiswa_ta_id);

        // Pending approval tetap boleh membuat (create biasa).
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]);
        $pending = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Pending boleh',
            'lampiran' => $this->pdfBytes('pending.pdf', 'PENDING-1'),
        ])->assertOk()->json();
        $this->assertSame($this->ta->id, (int) LogbookEntry::findOrFail($pending['entry_id'])->mahasiswa_ta_id);

        // Penerima eksplisit tidak sah ditolak validasi tanpa tulis.
        $this->ta->update(['status_ta' => MahasiswaTa::STATUS_AKTIF]);
        $beforeInvalid = LogbookEntry::count();
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Penerima liar',
            'addressed_dosen_id' => 999999,
            'operation_id' => 'r3-pos-invalid-recipient',
            'lampiran' => $this->pdfBytes('invalid-dosen.pdf', 'INV-1'),
        ])->assertStatus(422)->assertJsonValidationErrors('addressed_dosen_id');
        $this->assertSame($beforeInvalid, LogbookEntry::count());

        // Penerima eksplisit sah (penguji program) tetap diterima.
        $penguji = User::create([
            'name' => 'Penguji R3', 'email' => 'r3-penguji-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'R3P'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $penguji->assignRole('dosen');
        $this->ta->update(['penguji_1_id' => $penguji->id]);
        $explicit = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Penerima sah',
            'addressed_dosen_id' => $penguji->id,
            'operation_id' => 'r3-pos-valid-recipient',
            'lampiran' => $this->pdfBytes('valid-dosen.pdf', 'VAL-1'),
        ])->assertCreated()->json();
        $this->assertSame($penguji->id, (int) LogbookEntry::findOrFail($explicit['entry_id'])->dosen_id);

        // Anggota pivot kelompok KP boleh membuat logbook program KP.
        $owner = $this->makeStudent('Pemilik KP');
        $kp = MahasiswaTa::create([
            'user_id' => $owner->id,
            'jenis' => MahasiswaTa::JENIS_KP,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul KP',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        DB::table('mahasiswa_ta_members')->insert([
            'mahasiswa_ta_id' => $kp->id,
            'user_id' => $this->mhs->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertTrue($this->mhs->can('create', [LogbookEntry::class, $kp->fresh()]));

        $kpResponse = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'program' => 'kp',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Sesi kelompok R3',
            'operation_id' => 'r3-pos-kp',
            'lampiran' => $this->pdfBytes('kp.pdf', 'KP-1'),
        ])->assertOk()->json();
        $this->assertSame($kp->id, (int) LogbookEntry::findOrFail($kpResponse['entry_id'])->mahasiswa_ta_id);
    }

    // =============================================================== 2

    public function test_r3_2_dosen_stale_explicit_file_version_rejected_without_side_effect_and_valid_discussions_allowed(): void
    {
        $draft = $this->createDraft(['topik' => 'Versi PDF dosen']);
        $this->replacePdf($draft, 'versi2.pdf');
        $this->annotate($draft, 'Anotasi mahasiswa v2.', 1);
        $this->assertSame(2, (int) $draft->fresh()->file_version);
        $this->submitJson($draft)->assertOk();

        $entry = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->status);
        $cv = (int) $entry->content_version;
        $fv = (int) $entry->file_version;
        $this->assertSame(2, $fv);

        $commentsBefore = $entry->comments()->count();
        $notifBefore = count(Notification::sentNotifications());

        // file_version basi dengan content_version aktual, tanpa content_version,
        // dengan dan tanpa operation_id; serta content_version basi dengan file benar.
        $staleCases = [
            ['content_version' => $cv, 'file_version' => 1],
            ['file_version' => 1],
            ['content_version' => $cv, 'file_version' => 1, 'operation_id' => 'r3-dosen-stale-a'],
            ['file_version' => 1, 'operation_id' => 'r3-dosen-stale-b'],
            ['content_version' => $cv - 1, 'file_version' => $fv],
            ['content_version' => $cv + 1, 'file_version' => $fv],
        ];
        foreach ($staleCases as $i => $extra) {
            $response = $this->actingAs($this->dosen)->postJson(
                route('logbook.pdf.store-comment', $entry),
                $this->discussionPayload('Catatan basi '.$i, $extra)
            );
            $response->assertStatus(409)
                ->assertJsonPath('conflict', true)
                ->assertJsonPath('entry_id', $entry->id)
                ->assertJsonPath('content_version', $cv)
                ->assertJsonPath('file_version', $fv);
        }

        $this->assertSame($commentsBefore, $entry->comments()->count());
        $fresh = $entry->fresh();
        $this->assertSame($cv, (int) $fresh->content_version);
        $this->assertSame($fv, (int) $fresh->file_version);
        $this->assertSame($notifBefore, count(Notification::sentNotifications()));
        $this->assertSame(0, PdfComment::where('operation_id', 'like', 'r3-dosen-stale-%')->count());

        // Diskusi dosen sah: tanpa field versi.
        $okNoVer = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $entry),
            $this->discussionPayload('Diskusi tanpa versi.')
        )->assertCreated()->json();
        $this->assertSame($fv, (int) PdfComment::findOrFail($okNoVer['id'])->file_version);

        // Diskusi dosen sah dengan dua versi benar.
        $okBoth = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $entry),
            $this->discussionPayload('Diskusi versi benar.', ['content_version' => $cv, 'file_version' => $fv])
        )->assertCreated()->json();
        $this->assertSame($fv, (int) PdfComment::findOrFail($okBoth['id'])->file_version);

        // Tipe file lain: catatan tanpa versi boleh; versi basi ditolak; versi cocok boleh.
        $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $entry),
            $this->discussionPayload('Catatan tanpa versi.', ['file_type' => PdfComment::FILE_TYPE_CATATAN])
        )->assertCreated();

        $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $entry),
            $this->discussionPayload('Catatan versi basi.', [
                'file_type' => PdfComment::FILE_TYPE_CATATAN,
                'content_version' => $cv,
                'file_version' => 1,
            ])
        )->assertStatus(409);

        $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $entry),
            $this->discussionPayload('Catatan versi benar.', [
                'file_type' => PdfComment::FILE_TYPE_CATATAN,
                'content_version' => $cv,
                'file_version' => $fv,
            ])
        )->assertCreated();

        $this->assertSame($commentsBefore + 4, $entry->comments()->count());
        $this->assertSame($cv, (int) $entry->fresh()->content_version);
        $this->assertSame($fv, (int) $entry->fresh()->file_version);
    }

    public function test_r3_2_dosen_discussion_reuse_checks_file_version_and_student_retry_kept(): void
    {
        $draft = $this->createDraft(['topik' => 'Reuse versi dosen']);
        $this->replacePdf($draft, 'v2.pdf');

        // Retry anotasi mahasiswa dengan kedua versi aslinya tetap sah.
        $annPayload = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Anotasi retry mahasiswa.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'content_version' => 2,
            'file_version' => 2,
            'operation_id' => 'r3-student-ann-retry',
        ];
        $annFirst = $this->actingAs($this->mhs)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $annPayload
        )->assertCreated()->json();
        $this->assertSame(3, (int) $draft->fresh()->content_version);
        $this->assertSame(1, $draft->comments()->count());

        $annRetry = $this->actingAs($this->mhs)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $annPayload
        )->assertOk()->json();
        $this->assertSame($annFirst['id'], $annRetry['id']);
        $this->assertSame(3, (int) $draft->fresh()->content_version);
        $this->assertSame(1, $draft->comments()->count());

        // Diskusi dosen hanya untuk entri terkirim; bagian draf mahasiswa selesai.
        $draft->update([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
        $draft = $draft->fresh();

        // Diskusi dosen tanpa field versi + operation_id: retry persis tetap sah.
        $noVerPayload = $this->discussionPayload('Diskusi no versi retry.', [
            'operation_id' => 'r3-dosen-novers-retry',
        ]);
        $noVerFirst = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $noVerPayload
        )->assertCreated()->json();
        $this->assertSame(2, (int) PdfComment::findOrFail($noVerFirst['id'])->file_version);
        $noVerRetry = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $noVerPayload
        )->assertOk()->json();
        $this->assertSame($noVerFirst['id'], $noVerRetry['id']);
        $this->assertSame(2, $draft->comments()->count());

        // Diskusi dosen dengan kedua versi benar + operation_id: retry persis sah.
        $bothPayload = $this->discussionPayload('Diskusi dua versi retry.', [
            'operation_id' => 'r3-dosen-both-retry',
            'content_version' => 3,
            'file_version' => 2,
        ]);
        $bothFirst = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $bothPayload
        )->assertCreated()->json();
        $bothRetry = $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $bothPayload
        )->assertOk()->json();
        $this->assertSame($bothFirst['id'], $bothRetry['id']);
        $this->assertSame(3, $draft->comments()->count());
        $this->assertSame(3, (int) $draft->fresh()->content_version);

        // Retry kunci yang sama dengan file_version basi -> konflik tanpa komentar baru.
        $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            array_merge($bothPayload, ['file_version' => 1])
        )->assertStatus(409);
        $this->assertSame(3, $draft->comments()->count());

        // PDF diganti ke v3: retry diskusi lama ditolak.
        $v3 = $draft->fresh();
        $v3->update([
            'lampiran_path' => 'lampiran/'.$v3->id.'/v3.pdf',
            'lampiran_original_name' => 'v3.pdf',
            'file_version' => ((int) $v3->file_version) + 1,
            'content_version' => ((int) $v3->content_version) + 1,
        ]);
        $this->assertSame(3, (int) $draft->fresh()->file_version);
        $this->actingAs($this->dosen)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $noVerPayload
        )->assertStatus(409);
        $this->assertSame(3, $draft->comments()->count());
        $this->assertSame(3, (int) $draft->fresh()->file_version);
    }

    // =============================================================== 3

    public function test_r3_3_create_retry_after_attachment_removed_or_changed_rejected_and_immediate_retry_ok(): void
    {
        // Reproduksi persis: create -> retry -> lepas lampiran -> retry create asli.
        $payload = [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Retry unggahan',
            'operation_id' => 'r3-op-remove',
            'lampiran' => $this->pdfBytes('asli.pdf', 'ISI-ASLI-1'),
        ];
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $payload)
            ->assertCreated()
            ->assertJson(['ok' => true, 'reused' => false, 'content_version' => 1, 'file_version' => 1])
            ->json();
        $entryId = $first['entry_id'];
        $entry = LogbookEntry::findOrFail($entryId);
        $this->assertNotNull($entry->lampiran_path);
        $countBefore = LogbookEntry::count();

        $immediate = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('asli.pdf', 'ISI-ASLI-1'),
        ]))->assertOk()
            ->assertJson(['ok' => true, 'reused' => true, 'entry_id' => $entryId, 'content_version' => 1, 'file_version' => 1])
            ->json();
        $this->assertSame($entryId, $immediate['entry_id']);
        $this->assertSame($countBefore, LogbookEntry::count());

        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $entry), [
            'content_version' => 1,
            'file_version' => 1,
        ])->assertOk()->assertJson(['content_version' => 2, 'file_version' => 2]);

        $entry->refresh();
        $this->assertNull($entry->lampiran_path);
        $this->assertSame(2, (int) $entry->content_version);
        $this->assertSame(2, (int) $entry->file_version);
        $filesBeforeLate = Storage::disk('local')->allFiles('lampiran');

        $late = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('asli.pdf', 'ISI-ASLI-1'),
        ]));
        $late->assertStatus(409)->assertJson(['ok' => false, 'conflict' => true]);
        $this->assertStringContainsString('Muat ulang', (string) $late->json('message'));

        $this->assertSame($countBefore, LogbookEntry::count());
        $this->assertSame($filesBeforeLate, Storage::disk('local')->allFiles('lampiran'));
        $entry->refresh();
        $this->assertNull($entry->lampiran_path);
        $this->assertSame(2, (int) $entry->content_version);
        $this->assertSame(2, (int) $entry->file_version);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $entry->status);
        $this->assertSame('r3-op-remove', $entry->operation_id);

        // Kunci lama tidak dihapus: retry berulang tetap konflik, tanpa duplikat.
        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('asli.pdf', 'ISI-ASLI-1'),
        ]))->assertStatus(409);
        $this->assertSame($countBefore, LogbookEntry::count());

        // Varian: penggantian file sesudah create biasa (store) sebelum retry.
        $storePayload = [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Retry ganti file',
            'operation_id' => 'r3-op-replace',
            'lampiran' => $this->pdfBytes('ganti-a.pdf', 'GANTI-A'),
        ];
        $storeFirst = $this->actingAs($this->mhs)->postJson(route('logbook.store'), $storePayload)
            ->assertOk()->json('entry_id');
        $storeRetry = $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge($storePayload, [
            'lampiran' => $this->pdfBytes('ganti-a.pdf', 'GANTI-A'),
        ]))->assertOk()->assertJson(['reused' => true, 'entry_id' => $storeFirst])->json();
        $this->assertSame($storeFirst, $storeRetry['entry_id']);

        $storeEntry = LogbookEntry::findOrFail($storeFirst);
        $this->updateJson($storeEntry, ['lampiran' => $this->pdfBytes('ganti-b.pdf', 'GANTI-B')])->assertOk();
        $replaced = $storeEntry->fresh();
        $this->assertSame(2, (int) $replaced->file_version);
        $this->assertSame(2, (int) $replaced->content_version);
        $countAfterReplace = LogbookEntry::count();
        $filesAfterReplace = Storage::disk('local')->allFiles('lampiran');

        $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge($storePayload, [
            'lampiran' => $this->pdfBytes('ganti-a.pdf', 'GANTI-A'),
        ]))->assertStatus(409);

        $this->assertSame($countAfterReplace, LogbookEntry::count());
        $this->assertSame($filesAfterReplace, Storage::disk('local')->allFiles('lampiran'));
        $replacedAgain = $storeEntry->fresh();
        $this->assertSame($replaced->lampiran_path, $replacedAgain->lampiran_path);
        $this->assertSame(2, (int) $replacedAgain->file_version);
        $this->assertSame(2, (int) $replacedAgain->content_version);
        $this->assertSame('r3-op-replace', $replacedAgain->operation_id);

        // Varian: perubahan isi sesudah create sebelum retry.
        $contentPayload = [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konten awal',
            'operation_id' => 'r3-op-content',
            'lampiran' => $this->pdfBytes('konten.pdf', 'KONTEN-1'),
        ];
        $contentId = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $contentPayload)
            ->assertCreated()->json('entry_id');
        $contentEntry = LogbookEntry::findOrFail($contentId);
        $this->updateJson($contentEntry, ['topik' => 'Konten diubah'])->assertOk();
        $this->assertSame(2, (int) $contentEntry->fresh()->content_version);
        $this->assertSame(1, (int) $contentEntry->fresh()->file_version);
        $countAfterContent = LogbookEntry::count();

        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($contentPayload, [
            'lampiran' => $this->pdfBytes('konten.pdf', 'KONTEN-1'),
        ]))->assertStatus(409);

        $this->assertSame($countAfterContent, LogbookEntry::count());
        $contentFresh = $contentEntry->fresh();
        $this->assertSame('Konten diubah', $contentFresh->topik);
        $this->assertSame(2, (int) $contentFresh->content_version);
        $this->assertSame(1, (int) $contentFresh->file_version);

        // Varian: entri sudah dikirim sebelum retry create.
        $submitPayload = [
            'program' => 'ta',
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Akan dikirim',
            'operation_id' => 'r3-op-submit',
            'lampiran' => $this->pdfBytes('kirim.pdf', 'KIRIM-1'),
        ];
        $submitId = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), $submitPayload)
            ->assertCreated()->json('entry_id');
        $submitEntry = LogbookEntry::findOrFail($submitId);
        $this->annotate($submitEntry, 'Bukti untuk kirim.', 1);
        $this->submitJson($submitEntry)->assertOk()->assertJsonPath('draft', false);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $submitEntry->fresh()->status);
        $countAfterSubmit = LogbookEntry::count();
        $notifAfterSubmit = count(Notification::sentNotifications());

        $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge($submitPayload, [
            'lampiran' => $this->pdfBytes('kirim.pdf', 'KIRIM-1'),
        ]))->assertStatus(409);

        $this->assertSame($countAfterSubmit, LogbookEntry::count());
        $this->assertSame($notifAfterSubmit, count(Notification::sentNotifications()));
        $submitFresh = $submitEntry->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $submitFresh->status);
        $this->assertNotNull($submitFresh->submitted_at);
    }

    public function test_r3_3_revisi_create_retry_positive_and_invalid_after_changes_rejected(): void
    {
        $parent = $this->makeParent(210, ['status' => LogbookEntry::STATUS_REVISI]);
        $payload = [
            'program' => 'ta',
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'operation_id' => 'r3-op-revisi-draft',
            'lampiran' => $this->pdfBytes('revisi.pdf', 'REV-1'),
        ];
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertCreated()
            ->assertJson(['ok' => true, 'reused' => false, 'content_version' => 1, 'file_version' => 1])
            ->json();
        $childId = $first['entry_id'];
        $child = LogbookEntry::findOrFail($childId);
        $this->assertSame($parent->id, (int) $child->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('revisi.pdf', 'REV-1'),
        ]))->assertOk()
            ->assertJson(['ok' => true, 'reused' => true, 'entry_id' => $childId, 'content_version' => 1, 'file_version' => 1]);
        $this->assertSame(1, LogbookEntry::where('parent_entry_id', $parent->id)->count());
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);

        // Ganti file revisi -> retry create asli ditolak, entri dan induk tidak berubah.
        $this->updateJson($child, ['lampiran' => $this->pdfBytes('revisi2.pdf', 'REV-2')])->assertOk();
        $childReplaced = $child->fresh();
        $this->assertSame(2, (int) $childReplaced->file_version);
        $this->assertSame(2, (int) $childReplaced->content_version);
        $countAfterChange = LogbookEntry::count();
        $filesAfterChange = Storage::disk('local')->allFiles('lampiran');

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge($payload, [
            'lampiran' => $this->pdfBytes('revisi.pdf', 'REV-1'),
        ]))->assertStatus(409);

        $this->assertSame($countAfterChange, LogbookEntry::count());
        $this->assertSame($filesAfterChange, Storage::disk('local')->allFiles('lampiran'));
        $childFresh = $child->fresh();
        $this->assertSame($parent->id, (int) $childFresh->parent_entry_id);
        $this->assertSame($childReplaced->lampiran_path, $childFresh->lampiran_path);
        $this->assertSame(2, (int) $childFresh->file_version);
        $this->assertSame(2, (int) $childFresh->content_version);
        $this->assertSame('r3-op-revisi-draft', $childFresh->operation_id);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);

        // Create biasa revisi (store-revisi tanpa draft_id): retry segera sah.
        $parent2 = $this->makeParent(211, ['status' => LogbookEntry::STATUS_REVISI]);
        $payload2 = [
            'program' => 'ta',
            'parent_entry_id' => $parent2->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'operation_id' => 'r3-op-revisi-create',
            'lampiran' => $this->pdfBytes('revisi-b.pdf', 'REV-B'),
        ];
        $c1 = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), $payload2)
            ->assertOk()->json('entry_id');
        $c2 = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge($payload2, [
            'lampiran' => $this->pdfBytes('revisi-b.pdf', 'REV-B'),
        ]))->assertOk()->assertJson(['reused' => true, 'entry_id' => $c1])->json();
        $this->assertSame($c1, $c2['entry_id']);
        $this->assertSame(1, LogbookEntry::where('parent_entry_id', $parent2->id)->count());
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent2->fresh()->status);

        // Isolasi aktor: pengguna lain dengan operation_id sama membuat entri sendiri.
        $other = $this->makeStudent('Mahasiswa Aktor Lain');
        $ta2 = MahasiswaTa::create([
            'user_id' => $other->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Aktor Lain',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $otherId = $this->actingAs($other)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Aktor lain',
            'operation_id' => 'r3-op-revisi-draft',
            'lampiran' => $this->pdfBytes('revisi.pdf', 'REV-1'),
        ])->assertCreated()->assertJson(['reused' => false])->json('entry_id');
        $this->assertNotSame($childId, $otherId);
        $this->assertSame($ta2->id, (int) LogbookEntry::findOrFail($otherId)->mahasiswa_ta_id);
    }
}
