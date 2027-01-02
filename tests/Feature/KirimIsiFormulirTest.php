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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Kontrak POST /logbook/{id}/submit: isi formulir opsional yang dikirim
 * bersama Kirim disimpan dalam transaksi yang sama dengan status.
 */
class KirimIsiFormulirTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $mhsLain;

    private User $dosen;

    private User $dosen2;

    private User $penguji;

    private User $dosenLuar;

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

        $this->dosen = $this->makeUser('Dosen Formulir', 'dosen', ['nidn' => 'FORM'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Formulir Dua', 'dosen', ['nidn' => 'FORM'.substr(md5(uniqid()), 0, 8)]);
        $this->penguji = $this->makeUser('Penguji Formulir', 'dosen', ['nidn' => 'FORM'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar Formulir', 'dosen', ['nidn' => 'FORM'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Formulir', 'mahasiswa', ['nim' => 'FORM'.substr(md5(uniqid()), 0, 8)]);
        $this->mhsLain = $this->makeUser('Mhs Lain Formulir', 'mahasiswa', ['nim' => 'FORM'.substr(md5(uniqid()), 0, 8)]);

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul Formulir Kirim',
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 1): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeLogbookDraft(array $overrides = []): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Lama Logbook',
            'progres_kendala' => 'Pesan lama logbook.',
            'addressed_dosen_id' => $this->dosen->id,
            'lampiran' => $this->pdf(),
        ], $overrides))->assertCreated();

        $entry = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($entry, $this->mhs, 'Bukti awal logbook.');

        return $entry->fresh();
    }

    private function makeRevisiDraft(array $overrides = []): array
    {
        $nextSesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->max('sesi_ke') + 1;

        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $nextSesi,
            'dosen_id' => $this->dosen->id,
            'topik' => 'Topik Induk Revisi',
            'tanggal_bimbingan' => now()->toDateString(),
            'progres_kendala' => 'Pesan induk revisi.',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now(),
            'reviewed_at' => now(),
            'content_version' => 1,
            'file_version' => 1,
        ]);

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'progres_kendala' => 'Pesan lama revisi.',
            'addressed_dosen_id' => $this->dosen->id,
            'lampiran' => $this->pdf('revisi.pdf'),
        ], $overrides))->assertCreated();

        $entry = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($entry, $this->mhs, 'Perbaikan awal revisi.', 2);

        return [$entry->fresh(), $parent->fresh()];
    }

    private function submit(LogbookEntry $entry, array $payload = [], ?User $actor = null)
    {
        return $this->actingAs($actor ?? $this->mhs)
            ->postJson(route('logbook.submit', $entry->id), array_merge($this->versions($entry), $payload));
    }

    private function assertLogbookDraftUnchanged(LogbookEntry $entry, array $expected): void
    {
        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $fresh->status);
        $this->assertNull($fresh->submitted_at);
        $this->assertSame($expected['topik'], $fresh->topik);
        $this->assertSame($expected['progres_kendala'], $fresh->progres_kendala);
        $this->assertSame($expected['tanggal_bimbingan'], $fresh->tanggal_bimbingan?->format('Y-m-d'));
        $this->assertSame($expected['dosen_id'], (int) $fresh->dosen_id);
        $this->assertSame($expected['content_version'], (int) $fresh->content_version);
    }

    public function test_logbook_menyimpan_pesan_topik_tanggal_dan_penerima_saat_terkirim(): void
    {
        $draft = $this->makeLogbookDraft();
        $before = (int) $draft->content_version;
        $tanggal = now()->subDay()->toDateString();

        $res = $this->submit($draft, [
            'progres_kendala' => 'Pesan baru logbook.',
            'topik' => 'Topik Baru Logbook',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertFalse($res->json('draft'));
        $this->assertSame('Pesan baru logbook.', $fresh->progres_kendala);
        $this->assertSame('Topik Baru Logbook', $fresh->topik);
        $this->assertSame($tanggal, $fresh->tanggal_bimbingan?->format('Y-m-d'));
        $this->assertSame($this->penguji->id, (int) $fresh->dosen_id);
        $this->assertSame($before + 1, (int) $fresh->content_version);
        $this->assertSame($before + 1, (int) $res->json('content_version'));
    }

    public function test_revisi_menyimpan_pesan_tanggal_dan_penerima_saat_terkirim(): void
    {
        [$draft, $parent] = $this->makeRevisiDraft();
        $before = (int) $draft->content_version;
        $tanggal = now()->subDays(2)->toDateString();

        $this->submit($draft, [
            'progres_kendala' => 'Pesan baru revisi.',
            'tanggal_pengiriman' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertSame('Pesan baru revisi.', $fresh->progres_kendala);
        $this->assertSame($tanggal, $fresh->tanggal_pengiriman?->format('Y-m-d'));
        $this->assertSame($this->penguji->id, (int) $fresh->dosen_id);
        $this->assertSame($before + 1, (int) $fresh->content_version);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);
        Notification::assertSentTo($this->penguji, ActivityNotification::class);
    }

    public function test_tanpa_field_isi_lama_logbook_dan_revisi_tetap_utuh(): void
    {
        $logbook = $this->makeLogbookDraft();
        $oldLogbook = [
            'topik' => $logbook->topik,
            'progres_kendala' => $logbook->progres_kendala,
            'tanggal_bimbingan' => $logbook->tanggal_bimbingan?->format('Y-m-d'),
            'dosen_id' => (int) $logbook->dosen_id,
        ];
        $logbookVersion = (int) $logbook->content_version;

        $this->submit($logbook)->assertOk();

        $freshLogbook = $logbook->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $freshLogbook->status);
        $this->assertSame($oldLogbook['topik'], $freshLogbook->topik);
        $this->assertSame($oldLogbook['progres_kendala'], $freshLogbook->progres_kendala);
        $this->assertSame($oldLogbook['tanggal_bimbingan'], $freshLogbook->tanggal_bimbingan?->format('Y-m-d'));
        $this->assertSame($oldLogbook['dosen_id'], (int) $freshLogbook->dosen_id);
        $this->assertSame($logbookVersion + 1, (int) $freshLogbook->content_version);

        [$revisi, $parent] = $this->makeRevisiDraft();
        $oldRevisi = [
            'progres_kendala' => $revisi->progres_kendala,
            'tanggal_pengiriman' => $revisi->tanggal_pengiriman?->format('Y-m-d'),
            'dosen_id' => (int) $revisi->dosen_id,
            'topik' => $revisi->topik,
        ];
        $revisiVersion = (int) $revisi->content_version;

        $this->submit($revisi)->assertOk();

        $freshRevisi = $revisi->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $freshRevisi->status);
        $this->assertSame($oldRevisi['progres_kendala'], $freshRevisi->progres_kendala);
        $this->assertSame($oldRevisi['tanggal_pengiriman'], $freshRevisi->tanggal_pengiriman?->format('Y-m-d'));
        $this->assertSame($oldRevisi['dosen_id'], (int) $freshRevisi->dosen_id);
        $this->assertSame($oldRevisi['topik'], $freshRevisi->topik);
        $this->assertSame($revisiVersion + 1, (int) $freshRevisi->content_version);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);
    }

    public function test_pesan_kosong_mengosongkan_pesan_logbook_dan_revisi(): void
    {
        $logbook = $this->makeLogbookDraft(['progres_kendala' => 'Masih ada isinya.']);
        $this->submit($logbook, ['progres_kendala' => ''])->assertOk();
        $this->assertTrue(blank($logbook->fresh()->progres_kendala));

        [$revisi] = $this->makeRevisiDraft(['progres_kendala' => 'Masih ada isinya.']);
        $this->submit($revisi, ['progres_kendala' => ''])->assertOk();
        $this->assertTrue(blank($revisi->fresh()->progres_kendala));
    }

    public function test_validasi_logbook_422_tidak_menyimpan_satu_field_pun(): void
    {
        $draft = $this->makeLogbookDraft();
        $expected = [
            'topik' => $draft->topik,
            'progres_kendala' => $draft->progres_kendala,
            'tanggal_bimbingan' => $draft->tanggal_bimbingan?->format('Y-m-d'),
            'dosen_id' => (int) $draft->dosen_id,
            'content_version' => (int) $draft->content_version,
        ];
        $tanggalBaru = now()->subDay()->toDateString();

        $this->submit($draft, [
            'topik' => '',
            'progres_kendala' => 'Diubah',
            'tanggal_bimbingan' => $tanggalBaru,
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('topik')
            ->assertJsonPath('errors.topik.0', 'Isi topik.');
        $this->assertLogbookDraftUnchanged($draft, $expected);

        $this->submit($draft, [
            'topik' => 'Diubah',
            'progres_kendala' => str_repeat('a', 501),
            'tanggal_bimbingan' => $tanggalBaru,
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('progres_kendala')
            ->assertJsonPath('errors.progres_kendala.0', 'Pesan untuk dosen maksimal 500 karakter.');
        $this->assertLogbookDraftUnchanged($draft, $expected);

        $this->submit($draft, [
            'topik' => 'Diubah',
            'progres_kendala' => 'Diubah',
            'tanggal_bimbingan' => now()->addDay()->toDateString(),
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('tanggal_bimbingan')
            ->assertJsonPath('errors.tanggal_bimbingan.0', 'Tanggal jangan hari esok.');
        $this->assertLogbookDraftUnchanged($draft, $expected);

        $this->submit($draft, [
            'topik' => 'Diubah',
            'progres_kendala' => 'Diubah',
            'tanggal_bimbingan' => $tanggalBaru,
            'addressed_dosen_id' => $this->dosenLuar->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('addressed_dosen_id')
            ->assertJsonPath('errors.addressed_dosen_id.0', 'Pilih pembimbing atau penguji programmu.');
        $this->assertLogbookDraftUnchanged($draft, $expected);
    }

    public function test_validasi_revisi_422_tidak_menyimpan_satu_field_pun(): void
    {
        [$draft] = $this->makeRevisiDraft();
        $expected = [
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'progres_kendala' => $draft->progres_kendala,
            'tanggal_pengiriman' => $draft->tanggal_pengiriman?->format('Y-m-d'),
            'dosen_id' => (int) $draft->dosen_id,
            'content_version' => (int) $draft->content_version,
        ];
        $tanggalBaru = now()->subDay()->toDateString();

        $this->submit($draft, [
            'progres_kendala' => str_repeat('b', 501),
            'tanggal_pengiriman' => $tanggalBaru,
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('progres_kendala')
            ->assertJsonPath('errors.progres_kendala.0', 'Pesan maks. 500 huruf.');

        $this->submit($draft, [
            'progres_kendala' => 'Diubah',
            'tanggal_pengiriman' => now()->addDay()->toDateString(),
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('tanggal_pengiriman')
            ->assertJsonPath('errors.tanggal_pengiriman.0', 'Tanggal jangan hari esok.');

        $this->submit($draft, [
            'progres_kendala' => 'Diubah',
            'tanggal_pengiriman' => '',
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('tanggal_pengiriman')
            ->assertJsonPath('errors.tanggal_pengiriman.0', 'Isi tanggal kirim.');

        $this->submit($draft, [
            'progres_kendala' => 'Diubah',
            'tanggal_pengiriman' => $tanggalBaru,
            'addressed_dosen_id' => $this->dosenLuar->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('addressed_dosen_id')
            ->assertJsonPath('errors.addressed_dosen_id.0', 'Pilih pembimbing atau penguji programmu.');

        $fresh = $draft->fresh();
        $this->assertSame($expected['status'], $fresh->status);
        $this->assertNull($fresh->submitted_at);
        $this->assertSame($expected['progres_kendala'], $fresh->progres_kendala);
        $this->assertSame($expected['tanggal_pengiriman'], $fresh->tanggal_pengiriman?->format('Y-m-d'));
        $this->assertSame($expected['dosen_id'], (int) $fresh->dosen_id);
        $this->assertSame($expected['content_version'], (int) $fresh->content_version);
    }

    public function test_versi_basi_409_dan_isi_lama_utuh(): void
    {
        $draft = $this->makeLogbookDraft();
        $before = $draft->fresh();
        $stale = $this->versions($draft);
        $stale['content_version'] = max(1, (int) $before->content_version - 1);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft->id), array_merge($stale, [
            'progres_kendala' => 'Tidak boleh tersimpan.',
            'topik' => 'Topik Tidak Boleh Tersimpan',
            'tanggal_bimbingan' => now()->subDay()->toDateString(),
            'addressed_dosen_id' => $this->penguji->id,
        ]))->assertStatus(409)->assertJsonPath('conflict', true);

        $this->assertLogbookDraftUnchanged($draft, [
            'topik' => $before->topik,
            'progres_kendala' => $before->progres_kendala,
            'tanggal_bimbingan' => $before->tanggal_bimbingan?->format('Y-m-d'),
            'dosen_id' => (int) $before->dosen_id,
            'content_version' => (int) $before->content_version,
        ]);
    }

    public function test_replay_operation_id_tidak_mengubah_isi_walau_field_berbeda(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();

        $first = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft->id), array_merge($versions, [
            'operation_id' => 'kirim-formulir-replay-1',
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ]))->assertOk();

        $saved = $draft->fresh();
        $this->assertSame('Pesan pertama.', $saved->progres_kendala);
        $this->assertSame('Topik Pertama', $saved->topik);
        $this->assertSame((int) $first->json('content_version'), (int) $saved->content_version);

        $second = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft->id), array_merge($versions, [
            'operation_id' => 'kirim-formulir-replay-1',
            'progres_kendala' => 'Pesan kedua berbeda.',
            'topik' => 'Topik Kedua Berbeda',
            'tanggal_bimbingan' => now()->subDays(3)->toDateString(),
            'addressed_dosen_id' => $this->dosen2->id,
        ]))->assertStatus(409)
            ->assertJsonPath('code', 'already_submitted')
            ->assertJsonPath('show_url', route('logbook.show', $draft->id, false));

        $afterReplay = $draft->fresh();
        $this->assertSame($saved->progres_kendala, $afterReplay->progres_kendala);
        $this->assertSame($saved->topik, $afterReplay->topik);
        $this->assertSame($saved->tanggal_bimbingan?->format('Y-m-d'), $afterReplay->tanggal_bimbingan?->format('Y-m-d'));
        $this->assertSame((int) $saved->dosen_id, (int) $afterReplay->dosen_id);
        $this->assertSame((int) $saved->content_version, (int) $afterReplay->content_version);

        $third = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft->id), array_merge($versions, [
            'operation_id' => 'kirim-formulir-replay-1',
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ]))->assertOk()->assertJsonPath('reused', true);
        $this->assertSame((int) $first->json('content_version'), (int) $third->json('content_version'));
    }

    public function test_topik_pada_revisi_diabaikan_dan_tidak_disimpan(): void
    {
        [$draft] = $this->makeRevisiDraft();
        $topikAwal = $draft->topik;

        $this->submit($draft, [
            'topik' => '',
            'progres_kendala' => 'Pesan revisi baru.',
        ])->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertSame($topikAwal, $fresh->topik);
        $this->assertSame('Pesan revisi baru.', $fresh->progres_kendala);
    }

    public function test_pengguna_lain_403_tetap_tanpa_membocorkan_validasi_dosen(): void
    {
        $draft = $this->makeLogbookDraft();
        $before = $draft->fresh();

        $this->actingAs($this->mhsLain)->postJson(route('logbook.submit', $draft->id), array_merge(
            $this->versions($draft),
            [
                'topik' => 'Coba Curi',
                'progres_kendala' => 'Coba Curi',
                'tanggal_bimbingan' => now()->subDay()->toDateString(),
                'addressed_dosen_id' => $this->dosenLuar->id,
            ]
        ))->assertForbidden();

        $this->assertLogbookDraftUnchanged($draft, [
            'topik' => $before->topik,
            'progres_kendala' => $before->progres_kendala,
            'tanggal_bimbingan' => $before->tanggal_bimbingan?->format('Y-m-d'),
            'dosen_id' => (int) $before->dosen_id,
            'content_version' => (int) $before->content_version,
        ]);
    }

    public function test_notifikasi_dikirim_ke_penerima_baru(): void
    {
        $draft = $this->makeLogbookDraft(['addressed_dosen_id' => $this->dosen->id]);

        $this->submit($draft, [
            'addressed_dosen_id' => $this->penguji->id,
        ])->assertOk();

        $this->assertSame($this->penguji->id, (int) $draft->fresh()->dosen_id);
        Notification::assertSentTo($this->penguji, ActivityNotification::class);
    }
}
