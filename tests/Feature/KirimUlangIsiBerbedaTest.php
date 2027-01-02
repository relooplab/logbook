<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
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
 * Kiriman ulang dengan operation_id yang sama setelah sukses tidak boleh
 * melaporkan berhasil bila isi formulir yang dikirim berbeda dari tersimpan.
 */
class KirimUlangIsiBerbedaTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private User $penguji;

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

        $this->dosen = $this->makeUser('Dosen Kirim Ulang', 'dosen', ['nidn' => 'KIRIM'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Kirim Ulang Dua', 'dosen', ['nidn' => 'KIRIM'.substr(md5(uniqid()), 0, 8)]);
        $this->penguji = $this->makeUser('Penguji Kirim Ulang', 'dosen', ['nidn' => 'KIRIM'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Kirim Ulang', 'mahasiswa', ['nim' => 'KIRIM'.substr(md5(uniqid()), 0, 8)]);

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul Kirim Ulang',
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

    private function annotate(LogbookEntry $entry, string $text, int $page = 1): array
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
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
        $this->annotate($entry, 'Bukti awal logbook.');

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
        $this->annotate($entry, 'Perbaikan awal revisi.', 2);

        return [$entry->fresh(), $parent->fresh()];
    }

    private function notificationCount(): int
    {
        $total = 0;
        foreach (Notification::sentNotifications() as $byNotifiable) {
            foreach ($byNotifiable as $byNotification) {
                foreach ($byNotification as $list) {
                    $total += count($list);
                }
            }
        }

        return $total;
    }

    private function snapshot(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return [
            'status' => $fresh->status,
            'topik' => $fresh->topik,
            'progres_kendala' => $fresh->progres_kendala,
            'tanggal_bimbingan' => $fresh->tanggal_bimbingan?->format('Y-m-d'),
            'tanggal_pengiriman' => $fresh->tanggal_pengiriman?->format('Y-m-d'),
            'dosen_id' => (int) $fresh->dosen_id,
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
            'submitted_at' => $fresh->submitted_at?->format('Y-m-d H:i:s'),
            'operation_id' => $fresh->operation_id,
            'operation_hash' => $fresh->operation_hash,
            'riwayat_perbaikan' => $fresh->riwayat_perbaikan,
            'notifications' => $this->notificationCount(),
        ];
    }

    private function assertSnapshotSame(array $expected, LogbookEntry $entry): void
    {
        $this->assertSame($expected, $this->snapshot($entry));
    }

    private function submitWithOperation(LogbookEntry $entry, array $versions, string $operationId, array $fields)
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge(
            $versions,
            ['operation_id' => $operationId],
            $fields,
        ));
    }

    private function assertReused(array $expected, LogbookEntry $entry, $response): void
    {
        $response->assertOk()->assertJsonPath('reused', true);
        $this->assertSame($expected['content_version'], (int) $response->json('content_version'));
        $this->assertSnapshotSame($expected, $entry);
    }

    private function assertAlreadySubmitted(array $expected, LogbookEntry $entry, $response, bool $revisi = false): void
    {
        $message = ($revisi ? 'Revisi ini' : 'Logbook ini')
            .' sudah terkirim. Perubahan terakhir Anda tidak ikut tersimpan.';

        $response->assertStatus(409)->assertExactJson([
            'code' => 'already_submitted',
            'message' => $message,
            'show_url' => route('logbook.show', $entry->id, false),
        ]);
        $this->assertSnapshotSame($expected, $entry);
    }

    public function test_logbook_kirim_ulang_sama_persis_dan_tanpa_isian_diterima_tanpa_mutasi(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-logbook-sama', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $same = $this->submitWithOperation($draft, $versions, 'op-logbook-sama', $fields);
        $this->assertReused($expected, $draft, $same);

        $withoutFields = $this->submitWithOperation($draft, $versions, 'op-logbook-sama', []);
        $this->assertReused($expected, $draft, $withoutFields);
    }

    public function test_logbook_kirim_ulang_spasi_tepi_dianggap_sama(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-logbook-spasi', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $response = $this->submitWithOperation($draft, $versions, 'op-logbook-spasi', [
            'progres_kendala' => '  Pesan pertama.  ',
            'topik' => '  Topik Pertama  ',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => (string) $this->penguji->id,
        ]);
        $this->assertReused($expected, $draft, $response);
    }

    public function test_logbook_kirim_ulang_kosong_dan_null_dianggap_sama(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);

        $this->submitWithOperation($draft, $versions, 'op-logbook-kosong', [
            'progres_kendala' => '',
            'topik' => 'Topik Tetap',
            'tanggal_bimbingan' => now()->subDay()->toDateString(),
        ])->assertOk();
        $expected = $this->snapshot($draft);
        $this->assertNull($expected['progres_kendala']);

        $response = $this->submitWithOperation($draft, $versions, 'op-logbook-kosong', [
            'progres_kendala' => null,
            'topik' => 'Topik Tetap',
            'tanggal_bimbingan' => now()->subDay()->toDateString(),
        ]);
        $this->assertReused($expected, $draft, $response);
    }

    public function test_logbook_kirim_ulang_pesan_topik_tanggal_penerima_berbeda_ditolak_409(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-logbook-beda', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $cases = [
            ['progres_kendala' => 'Pesan kedua berbeda.'] + $fields,
            ['topik' => 'Topik Kedua Berbeda'] + $fields,
            ['tanggal_bimbingan' => now()->subDays(3)->toDateString()] + $fields,
            ['addressed_dosen_id' => $this->dosen2->id] + $fields,
        ];

        foreach ($cases as $changed) {
            $response = $this->submitWithOperation($draft, $versions, 'op-logbook-beda', $changed);
            $this->assertAlreadySubmitted($expected, $draft, $response);
        }
    }

    public function test_revisi_kirim_ulang_sama_persis_tanpa_isian_dan_spasi_dianggap_sama(): void
    {
        [$draft] = $this->makeRevisiDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan revisi pertama.',
            'tanggal_pengiriman' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-revisi-sama', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $this->assertReused($expected, $draft, $this->submitWithOperation($draft, $versions, 'op-revisi-sama', $fields));
        $this->assertReused($expected, $draft, $this->submitWithOperation($draft, $versions, 'op-revisi-sama', []));
        $this->assertReused($expected, $draft, $this->submitWithOperation($draft, $versions, 'op-revisi-sama', [
            'progres_kendala' => '  Pesan revisi pertama.  ',
            'tanggal_pengiriman' => $tanggal,
            'addressed_dosen_id' => (string) $this->penguji->id,
        ]));
        // Topik tidak ditangani lbSubmitContentFields untuk revisi.
        $this->assertReused($expected, $draft, $this->submitWithOperation($draft, $versions, 'op-revisi-sama', $fields + [
            'topik' => 'Topik Diabaikan',
        ]));
    }

    public function test_revisi_kirim_ulang_kosong_dan_null_dianggap_sama(): void
    {
        [$draft] = $this->makeRevisiDraft();
        $versions = $this->versions($draft);

        $this->submitWithOperation($draft, $versions, 'op-revisi-kosong', [
            'progres_kendala' => '',
            'tanggal_pengiriman' => now()->subDay()->toDateString(),
        ])->assertOk();
        $expected = $this->snapshot($draft);
        $this->assertNull($expected['progres_kendala']);

        $response = $this->submitWithOperation($draft, $versions, 'op-revisi-kosong', [
            'progres_kendala' => null,
            'tanggal_pengiriman' => now()->subDay()->toDateString(),
        ]);
        $this->assertReused($expected, $draft, $response);
    }

    public function test_revisi_kirim_ulang_pesan_tanggal_penerima_berbeda_ditolak_409(): void
    {
        [$draft] = $this->makeRevisiDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan revisi pertama.',
            'tanggal_pengiriman' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-revisi-beda', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $cases = [
            ['progres_kendala' => 'Pesan revisi kedua berbeda.'] + $fields,
            ['tanggal_pengiriman' => now()->subDays(3)->toDateString()] + $fields,
            ['addressed_dosen_id' => $this->dosen2->id] + $fields,
        ];

        foreach ($cases as $changed) {
            $response = $this->submitWithOperation($draft, $versions, 'op-revisi-beda', $changed);
            $this->assertAlreadySubmitted($expected, $draft, $response, true);
        }
    }

    public function test_kirim_ulang_berbeda_non_json_mengikuti_penanganan_konflik(): void
    {
        $draft = $this->makeLogbookDraft();
        $versions = $this->versions($draft);
        $tanggal = now()->subDay()->toDateString();
        $fields = [
            'progres_kendala' => 'Pesan pertama.',
            'topik' => 'Topik Pertama',
            'tanggal_bimbingan' => $tanggal,
            'addressed_dosen_id' => $this->penguji->id,
        ];

        $this->submitWithOperation($draft, $versions, 'op-logbook-nonjson', $fields)->assertOk();
        $expected = $this->snapshot($draft);

        $response = $this->actingAs($this->mhs)
            ->from(route('logbook.show', $draft->id))
            ->post(route('logbook.submit', $draft->id), array_merge(
                $versions,
                ['operation_id' => 'op-logbook-nonjson'],
                ['progres_kendala' => 'Pesan kedua berbeda.'] + $fields,
            ));

        $response->assertRedirect(route('logbook.show', $draft->id))
            ->assertSessionHas('error', 'Logbook ini sudah terkirim. Perubahan terakhir Anda tidak ikut tersimpan.');
        $this->assertSnapshotSame($expected, $draft);
    }
}
