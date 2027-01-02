<?php

namespace Tests\Feature;

use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\FinalizationReviewRequested;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * QA integrasi G3+G4 PR 57: mempertemukan UI finalisasi (Builder 2),
 * pengingat manual/otomatis (Builder 1), dan keputusan finalisasi (core)
 * lewat HTTP sungguhan pada halaman hasil merge.
 *
 * Semua email/notifikasi dicegah dengan Notification::fake() dan Storage::fake()
 * sehingga tidak ada pengiriman keluar atau berkas nyata.
 */
class FinalizationVote57IntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        Notification::fake();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $id = uniqid();
        $user = User::create([
            'name' => $name.' '.$id,
            'email' => $id.'@t.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$id : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$id : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(User $student, array $roles, string $fase = 'sidang', string $status = MahasiswaTa::STATUS_AKTIF): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $student->id,
            'jenis' => 'ta',
            'fase' => $fase,
            'status_ta' => $status,
            'judul_ta' => 'Evaluasi integrasi finalisasi',
            'target_sesi' => 7,
        ], $roles));
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    private function submit(MahasiswaTa $ta, array $payload): void
    {
        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), array_merge(['aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN)], $payload))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    private function xpathQuery(string $html, string $xpath): \DOMNodeList
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return (new \DOMXPath($doc))->query($xpath);
    }

    private function formAction(string $html, string $formAttribute): string
    {
        $nodes = $this->xpathQuery($html, '//form[@'.$formAttribute.']');
        $this->assertGreaterThan(0, $nodes->length, "Form dengan atribut {$formAttribute} tidak ditemukan.");

        return $nodes->item(0)->getAttribute('action');
    }

    private function formActionFor(string $html, string $action): string
    {
        foreach ($this->xpathQuery($html, '//form[@action]') as $form) {
            if ($form->getAttribute('action') === $action) {
                return $action;
            }
        }
        $this->fail("Form dengan action {$action} tidak ditemukan.");
    }

    /** @return array<int, string> */
    private function submittedItemKeys(string $html): array
    {
        $keys = [];
        foreach ($this->xpathQuery($html, '//*[@data-final-item and @data-state="submitted"]') as $node) {
            $keys[] = $node->getAttribute('data-final-item');
        }

        return $keys;
    }

    /** @return array<int, object> */
    private function reminderNotifications(User $user): array
    {
        return Notification::sent($user, FinalizationReviewRequested::class)
            ->filter(fn ($n) => $n->reminder === true)
            ->values()
            ->all();
    }

    // ---------------------------------------------------------------- 1. Pengingat manual via form

    public function test_pengingat_dari_form_finalisasi_mahasiswa_lewat_route_integrasi_dan_cooldown_24_jam(): void
    {
        Carbon::setTestNow('2026-05-04 08:30:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Pengingat');
        $u1 = $this->user('dosen', 'Dr. Penguji Pengingat');
        $student = $this->user('mahasiswa', 'Mhs Integrasi Pengingat');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);

        $this->submit($ta, [
            'abstrak' => 'Abstrak siap diperiksa.',
            'keyword' => 'emisi, TPA',
        ]);
        $f = $ta->finalization()->firstOrFail();

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Ingatkan dosen', $html);
        $action = $this->formAction($html, 'data-reminder-form');
        $this->assertSame(route('finalization.remind', $f), $action);
        $displayed = $this->submittedItemKeys($html);
        $this->assertSame(['abstrak', 'keyword'], $displayed);
        $this->assertCount(0, $this->reminderNotifications($p1), 'Belum ada pengingat sebelum form dikirim.');

        // POST ke URL action form hasil render → route finalization.remind.
        $this->actingAs($student)
            ->post($action)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengingat finalisasi dikirim ke 2 dosen.');
        $this->assertNotNull($f->fresh()->last_reminded_at);

        $reminders = $this->reminderNotifications($p1);
        $this->assertCount(1, $reminders);
        $notification = $reminders[0];
        $this->assertSame($displayed, $notification->items);
        $this->assertSame($f->id, $notification->finalization->id);
        $this->assertSame(['database', 'mail'], $notification->channels);
        $this->assertSame(route('finalization.review').'#finalisasi-'.$f->id, $notification->url);
        $this->assertCount(1, $this->reminderNotifications($u1));

        // Cooldown <24 jam: tombol tidak ditawarkan (disabled) dan POST kedua ditolak.
        $htmlCooldown = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Ingatkan dosen', $htmlCooldown);
        $this->assertStringContainsString('Pengingat berikutnya dapat dikirim setelah', $htmlCooldown);
        $disabled = $this->xpathQuery($htmlCooldown, '//form[@data-reminder-form]//button[@data-remind-disabled]');
        $this->assertSame(1, $disabled->length);
        $this->assertTrue($disabled->item(0)->hasAttribute('disabled'));
        $this->assertSame(0, $this->xpathQuery($htmlCooldown, '//form[@data-reminder-form]//button[@data-remind-enabled]')->length);

        $lastBefore = $f->fresh()->last_reminded_at->format('Y-m-d H:i:s');
        $this->actingAs($student)->post($action)->assertRedirect()->assertSessionHasErrors('finalization');
        $this->assertSame($lastBefore, $f->fresh()->last_reminded_at->format('Y-m-d H:i:s'));
        $this->assertCount(1, $this->reminderNotifications($p1), 'POST kedua dalam cooldown tidak mengirim notifikasi.');

        // Tepat 24 jam kemudian: tombol aktif lagi dan POST diterima.
        Carbon::setTestNow('2026-05-05 08:30:00');
        $htmlAvailable = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-remind-enabled', $htmlAvailable);
        $this->assertStringNotContainsString('data-remind-disabled', $htmlAvailable);

        $this->actingAs($student)
            ->post($this->formAction($htmlAvailable, 'data-reminder-form'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertCount(2, $this->reminderNotifications($p1));
        $this->assertSame('2026-05-05 08:30:00', $f->fresh()->last_reminded_at->format('Y-m-d H:i:s'));
        $second = $this->reminderNotifications($p1)[1];
        $this->assertSame($displayed, $second->items);
    }

    // ---------------------------------------------------------------- 2. Keputusan lewat review

    public function test_persetujuan_pembimbing_lewat_halaman_review_menghilangkan_antrean_penguji_dan_menampilkan_riwayat(): void
    {
        Carbon::setTestNow('2026-05-06 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Pemberi Keputusan');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Pendamping');
        $u1 = $this->user('dosen', 'Dr. Penguji Penunggu Antrean');
        $student = $this->user('mahasiswa', 'Mhs Alur Keputusan');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $u1->id,
        ]);

        $this->submit($ta, ['abstrak' => 'Abstrak untuk alur keputusan.']);
        $f = $ta->finalization()->firstOrFail();

        // Sebelum keputusan: penguji melihat antrean dan form Setujui.
        $before = $this->actingAs($u1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringContainsString(route('finalization.approve', [$f, 'abstrak']), $before);
        $this->assertStringContainsString('Menunggu keputusan Anda.', $before);
        $this->assertSame(['abstrak'], $f->fresh()->itemsAwaiting($u1));

        // Ambil action form Setujui dari halaman review pembimbing, lalu POST.
        $p1Html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $approveUrl = $this->formActionFor($p1Html, route('finalization.approve', [$f, 'abstrak']));
        $this->actingAs($p1)
            ->post($approveUrl)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('approved', $fresh->abstrak_status);
        $this->assertSame($p1->id, (int) $fresh->abstrak_approved_by_id);
        $this->assertNotNull($fresh->abstrak_first_approved_at);
        $this->assertDatabaseHas('finalization_decisions', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $p1->id,
            'action' => FinalizationDecision::ACTION_APPROVED,
        ]);

        // Antrean item hilang untuk penguji dan semua reviewer.
        $this->assertSame([], $fresh->itemsAwaiting($u1));
        $this->assertSame([], $fresh->itemsAwaiting($p1));
        $this->assertCount(0, ThesisFinalization::awaitingFor($u1));
        $this->assertSame(0, \App\Support\DosenInbox::for($u1)->counts()['finalisasi']);

        // Halaman review hasil integrasi: nama pemutus, riwayat, tanpa chip Menunggu.
        $afterU1 = $this->actingAs($u1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertSame(1, $this->xpathQuery($afterU1, '//*[@data-review-item="abstrak" and @data-state="approved"]')->length);
        $this->assertSame(1, $this->xpathQuery($afterU1, '//*[@data-review-item="abstrak"]//*[@data-review-chip="approved"]')->length);
        $this->assertSame(0, $this->xpathQuery($afterU1, '//*[@data-review-chip="submitted"]')->length);
        $this->assertStringNotContainsString('data-review-pending', $afterU1);
        $this->assertStringNotContainsString('Menunggu persetujuan', $afterU1);
        $this->assertStringNotContainsString('Menunggu keputusan Anda.', $afterU1);
        $this->assertStringNotContainsString(route('finalization.approve', [$f, 'abstrak']), $afterU1);
        $this->assertStringNotContainsString(route('finalization.reject', [$f, 'abstrak']), $afterU1);
        $this->assertStringNotContainsString($p1->name.' · Menunggu', $afterU1);

        $decider = $this->xpathQuery($afterU1, '//*[@data-review-item="abstrak"]//*[@data-review-decider]');
        $this->assertSame(1, $decider->length);
        $this->assertStringContainsString($p1->name, $decider->item(0)->textContent);
        $this->assertStringContainsString('Disetujui oleh', $decider->item(0)->textContent);

        $history = $this->xpathQuery($afterU1, '//*[@data-review-item="abstrak"]//*[@data-review-history]');
        $this->assertSame(1, $history->length);
        $this->assertStringContainsString('Riwayat keputusan', $history->item(0)->textContent);
        $this->assertStringContainsString($p1->name, $history->item(0)->textContent);
        $this->assertStringContainsString('Disetujui', $history->item(0)->textContent);

        // Halaman pembimbing juga tidak menawarkan aksi keputusan lagi untuk item ini.
        $afterP1 = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('finalization.approve', [$f, 'abstrak']), $afterP1);
        $this->assertStringContainsString('Disetujui oleh', $afterP1);
        $this->assertStringContainsString('Riwayat keputusan', $afterP1);
    }

    // ---------------------------------------------------------------- 3. Selesai otomatis + arsip

    public function test_selesai_otomatis_dan_arsip_sisa_berkas_tanpa_form_kirim_atau_pengingat(): void
    {
        Carbon::setTestNow('2026-05-07 09:00:00');

        // (a) Selesai otomatis nyata: semua 4 item disetujui lewat halaman review.
        $p1 = $this->user('dosen', 'Dr. Pembimbing Selesai Otomatis');
        $u1 = $this->user('dosen', 'Dr. Penguji Selesai Otomatis');
        $student = $this->user('mahasiswa', 'Mhs Selesai Otomatis');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);
        $this->submit($ta, [
            'abstrak' => 'Abstrak siap.',
            'keyword' => 'finalisasi, integrasi',
            'cover' => $this->pdf('cover.pdf'),
            'full_file' => $this->pdf('full.pdf'),
        ]);
        $f = $ta->finalization()->firstOrFail();

        $p1Html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $approveAllUrl = $this->formActionFor($p1Html, route('finalization.approve-all', $f));
        $this->assertStringContainsString('Setujui semua yang menunggu (4)', $p1Html);
        $this->actingAs($p1)
            ->post($approveAllUrl)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $taFresh = $ta->fresh();
        $this->assertTrue($f->fresh()->allItemsApproved());
        $this->assertSame('achievement', $taFresh->fase);
        $this->assertSame(MahasiswaTa::SELESAI_FINALISASI, $taFresh->selesai_cara);
        $this->assertSame($p1->id, (int) $taFresh->selesai_oleh_id);

        $autoHtml = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-final-status="selesai"', $autoHtml);
        $this->assertStringContainsString('Otomatis setelah semua berkas disetujui', $autoHtml);
        $this->assertStringContainsString('Semua berkas sudah disetujui', $autoHtml);
        $this->assertStringNotContainsString('Kirim untuk disetujui', $autoHtml);
        $this->assertStringNotContainsString('name="aksi"', $autoHtml);
        $this->assertStringNotContainsString('finalisasi-input-', $autoHtml);
        $this->assertStringNotContainsString('/ingatkan', $autoHtml);
        $this->assertStringNotContainsString('Ingatkan dosen', $autoHtml);
        $this->assertSame(0, $this->xpathQuery($autoHtml, '//*[@data-final-state-chip="archived"]')->length);

        // (b) Selesai dengan sisa berkas: penetapan selesai saat masih ada
        // submitted/rejected (jalur nyata yang menyisakan arsip).
        $p2 = $this->user('dosen', 'Dr. Pembimbing Arsip Sisa');
        $student2 = $this->user('mahasiswa', 'Mhs Selesai Arsip Sisa');
        $ta2 = $this->program($student2, ['pembimbing_1_id' => $p2->id]);
        $this->submit($ta2, [
            'abstrak' => 'Abstrak sudah disetujui.',
            'keyword' => 'kata kunci perlu revisi',
            'cover' => $this->pdf('cover-sisa.pdf'),
        ]);
        $f2 = $ta2->finalization()->firstOrFail();

        $this->actingAs($p2)
            ->post(route('finalization.approve', [$f2, 'abstrak']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->actingAs($p2)
            ->post(route('finalization.reject', [$f2, 'keyword']), ['alasan' => 'Kata kunci masih terlalu umum.'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->actingAs($p2)
            ->post(route('mahasiswa-ta.selesai', $ta2), ['catatan' => 'Berkas fisik sudah diterima.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('achievement', $ta2->fresh()->fase);
        $this->assertSame(MahasiswaTa::SELESAI_DITETAPKAN, $ta2->fresh()->selesai_cara);

        $archiveHtml = $this->actingAs($student2)->get(route('finalization.index', $ta2))->assertOk()->getContent();
        $this->assertStringContainsString('data-final-status="selesai"', $archiveHtml);
        $this->assertStringContainsString('Diarsipkan', $archiveHtml);
        $this->assertStringContainsString('2 berkas diarsipkan', $archiveHtml);
        $this->assertSame(2, $this->xpathQuery($archiveHtml, '//*[@data-final-state-chip="archived"]')->length);
        $this->assertSame(1, $this->xpathQuery($archiveHtml, '//*[@data-final-item="keyword" and @data-state="rejected" and @data-archived]')->length);
        $this->assertSame(1, $this->xpathQuery($archiveHtml, '//*[@data-final-item="cover" and @data-state="submitted" and @data-archived]')->length);
        $this->assertSame(0, $this->xpathQuery($archiveHtml, '//*[@data-final-state-chip="submitted"]')->length);
        $this->assertSame(0, $this->xpathQuery($archiveHtml, '//*[@data-final-state-chip="rejected"]')->length);
        $this->assertStringNotContainsString('data-pending-reviewers', $archiveHtml);
        $this->assertStringNotContainsString('Menunggu keputusan', $archiveHtml);
        $this->assertStringNotContainsString('Menunggu persetujuan', $archiveHtml);
        $this->assertStringContainsString('Kata kunci masih terlalu umum.', $archiveHtml);
        $this->assertStringContainsString($p2->name, $archiveHtml);
        $this->assertStringContainsString('Pengiriman ke-1 dari 1', $archiveHtml);
        $this->assertStringNotContainsString('Kirim untuk disetujui', $archiveHtml);
        $this->assertStringNotContainsString('name="aksi"', $archiveHtml);
        $this->assertStringNotContainsString('finalisasi-input-', $archiveHtml);
        $this->assertStringNotContainsString('/ingatkan', $archiveHtml);
        $this->assertStringNotContainsString('Ingatkan dosen', $archiveHtml);
    }

    // ---------------------------------------------------------------- 4. Unlock setelah Selesai

    public function test_minta_perbaikan_setelah_selesai_lewat_unlock_mengembalikan_finalisasi_dan_mengirim_notifikasi(): void
    {
        Carbon::setTestNow('2026-05-08 08:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Pemberi Persetujuan');
        $u1 = $this->user('dosen', 'Dr. Penguji Peminta Perbaikan');
        $student = $this->user('mahasiswa', 'Mhs Revisi Setelah Selesai');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);

        $this->submit($ta, [
            'abstrak' => 'Abstrak versi pertama.',
            'keyword' => 'kata kunci tetap',
        ]);
        $f = $ta->finalization()->firstOrFail();

        $this->actingAs($p1)
            ->post(route('finalization.approve', [$f, 'abstrak']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $firstApprovedAt = $f->fresh()->abstrak_first_approved_at;
        $this->assertNotNull($firstApprovedAt);

        // Program Selesai lebih dulu (masih ada keyword submitted → arsip).
        $this->actingAs($p1)
            ->post(route('mahasiswa-ta.selesai', $ta), ['catatan' => 'Sisa berkas diarsipkan.'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('achievement', $ta->fresh()->fase);

        $before = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-final-status="selesai"', $before);
        $this->assertSame(1, $this->xpathQuery($before, '//*[@data-final-item="keyword" and @data-archived]')->length);
        $this->assertStringNotContainsString('Kirim untuk disetujui', $before);
        $this->assertStringNotContainsString('/ingatkan', $before);

        // Form Minta perbaikan dari halaman review penguji (hasil integrasi).
        $reviewHtml = $this->actingAs($u1)->get(route('finalization.review'))->assertOk()->getContent();
        $unlockUrl = $this->formAction($reviewHtml, 'data-reopen-form');
        $this->assertSame(route('finalization.unlock', [$f, 'abstrak']), $unlockUrl);
        $this->assertStringContainsString('status Selesai dibatalkan', $reviewHtml);

        $alasan = 'Abstrak perlu diperbaiki setelah sidang.';
        $this->actingAs($u1)
            ->post($unlockUrl, ['alasan' => $alasan])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $taFresh = $ta->fresh();
        $this->assertSame('sidang', $taFresh->fase);
        $this->assertNull($taFresh->selesai_at);
        $this->assertNull($taFresh->selesai_oleh_id);
        $this->assertNull($taFresh->selesai_cara);

        $fresh = $f->fresh();
        $this->assertSame('rejected', $fresh->abstrak_status);
        $this->assertNull($fresh->abstrak_approved_by_id);
        $this->assertEquals($firstApprovedAt, $fresh->abstrak_first_approved_at);
        $this->assertSame('submitted', $fresh->keyword_status, 'item lain utuh');
        $this->assertDatabaseHas('finalization_decisions', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $u1->id,
            'action' => FinalizationDecision::ACTION_REVISION_REQUESTED,
            'alasan' => $alasan,
        ]);
        $this->assertSame(2, FinalizationDecision::where('finalization_id', $f->id)->count());

        $revisi = Notification::sent($student, ActivityNotification::class)
            ->filter(fn ($n) => str_contains($n->message, 'meminta revisi'))
            ->values();
        $this->assertCount(1, $revisi);
        $this->assertSame(['database', 'mail'], $revisi[0]->channels);
        $this->assertStringContainsString($u1->name, $revisi[0]->message);
        $this->assertStringContainsString('Abstrak', $revisi[0]->message);
        $this->assertStringContainsString($alasan, $revisi[0]->message);
        $this->assertStringContainsString('Status Selesai ikut dibatalkan', $revisi[0]->message);
        $this->assertSame(route('finalization.index', $ta), $revisi[0]->url);

        // Halaman Finalisasi mahasiswa: arsip hilang, item kembali dapat diperbaiki.
        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-final-status="selesai"', $html);
        $this->assertStringNotContainsString('Diarsipkan', $html);
        $this->assertSame(0, $this->xpathQuery($html, '//*[@data-archived]')->length);
        $this->assertSame(0, $this->xpathQuery($html, '//*[@data-final-state-chip="archived"]')->length);
        $this->assertSame(1, $this->xpathQuery($html, '//*[@data-final-item="abstrak" and @data-state="rejected"]')->length);
        $this->assertSame(1, $this->xpathQuery($html, '//*[@data-final-item="abstrak"]//textarea[@name="abstrak"]')->length);
        $this->assertSame(1, $this->xpathQuery($html, '//*[@data-final-item="keyword" and @data-state="submitted"]')->length);
        $this->assertSame(0, $this->xpathQuery($html, '//*[@data-final-item="keyword"]//textarea[@name="keyword"]')->length);
        $this->assertStringContainsString('Perlu diperbaiki', $html);
        $this->assertStringContainsString('Kirim untuk disetujui', $html);
        $this->assertStringContainsString(route('finalization.store', $ta), $html);

        // Kirim versi perbaikan abstrak berhasil; riwayat dan jejak approval pertama tetap.
        $this->actingAs($student)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
                'abstrak' => 'Abstrak versi perbaikan.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $afterResubmit = $f->fresh();
        $this->assertSame('submitted', $afterResubmit->abstrak_status);
        $this->assertEquals($firstApprovedAt, $afterResubmit->abstrak_first_approved_at);
        $this->assertSame('submitted', $afterResubmit->keyword_status);
        $this->assertSame(2, FinalizationDecision::where('finalization_id', $f->id)->count());
    }

    // ---------------------------------------------------------------- 5. Nilai akhir

    public function test_nilai_akhir_hanya_pembimbing_mendapat_form_dan_penguji_tidak_mendapat_aksi_nilai(): void
    {
        Carbon::setTestNow('2026-05-09 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Pengisi Nilai');
        $u1 = $this->user('dosen', 'Dr. Penguji Tanpa Aksi Nilai');
        $student = $this->user('mahasiswa', 'Mhs Nilai Akhir');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);
        $this->submit($ta, ['abstrak' => 'Abstrak untuk nilai akhir.']);
        $f = $ta->finalization()->firstOrFail();

        $pengujiHtml = $this->actingAs($u1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('finalization.nilai', $f), $pengujiHtml);
        $this->assertStringNotContainsString('Simpan Nilai', $pengujiHtml);
        $this->assertStringNotContainsString('name="nilai"', $pengujiHtml);
        $this->assertStringContainsString('Nilai akhir hanya dapat diisi oleh pembimbing', $pengujiHtml);
        $this->actingAs($u1)
            ->post(route('finalization.nilai', $f), ['nilai' => 90])
            ->assertForbidden();
        $this->assertNull($f->fresh()->nilai);

        $pembimbingHtml = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringContainsString(route('finalization.nilai', $f), $pembimbingHtml);
        $this->assertStringContainsString('Simpan Nilai', $pembimbingHtml);
        $this->assertStringContainsString('name="nilai"', $pembimbingHtml);
        $this->assertStringContainsString('id="nilai-'.$f->id.'"', $pembimbingHtml);

        $this->actingAs($p1)
            ->post(route('finalization.nilai', $f), ['nilai' => 88.5])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame('88.5', (string) $f->fresh()->nilai);

        $indexHtml = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Nilai Akhir', $indexHtml);
        $this->assertStringContainsString('88.50', $indexHtml);
    }
}
