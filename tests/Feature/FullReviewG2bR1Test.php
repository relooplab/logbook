<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G2b-R1 — perbaikan temuan review G2b:
 * H1 satu ruang kerja (form lama hanya di <noscript> saat workspace ada,
 * fallback tanpa workspace tetap form lama),
 * H3 pratinjau batch: baris dilewati tanpa token & id tak ditemukan tetap baris,
 * summary selalu sama dengan jumlah baris.
 */
class FullReviewG2bR1Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private User $dosenLuar;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen R1', 'dosen');
        $this->dosen2 = $this->makeUser('Dosen Dua R1', 'dosen');
        $this->dosenLuar = $this->makeUser('Dosen Luar R1', 'dosen');
        $this->mhs = $this->makeUser('Mhs R1', 'mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul R1',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $extra = $role === 'mahasiswa'
            ? ['nim' => 'R1'.substr(md5(uniqid()), 0, 8)]
            : ['nidn' => 'R1'.substr(md5(uniqid()), 0, 8)];

        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ], $extra));
        $user->assignRole($role);

        return $user;
    }

    private function plainSubmitted(string $topik = 'Polos R1', $submittedAt = null, array $extra = []): LogbookEntry
    {
        $n = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $n,
            'topik' => $topik,
            'progres_kendala' => 'Progres R1.',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => $submittedAt ?? now()->subMinutes(10),
            'lampiran_path' => 'lampiran/r1-'.$n.'.pdf',
        ], $extra));
    }

    private function structuredEntry(User $assessor, string $decision, ?string $note = null): array
    {
        $entry = $this->plainSubmitted('Terstruktur R1');
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $entry->id,
            'created_by' => $assessor->id,
        ]);
        $assessment = LogbookReviewAssessment::create([
            'logbook_entry_id' => $entry->id,
            'cycle' => max(1, (int) ($entry->review_cycle ?? 1)),
            'point_id' => $point->id,
            'reviewer_id' => $assessor->id,
            'decision' => $decision,
            'note' => $note,
        ]);

        return [$entry->fresh(), $point, $assessment];
    }

    private function freshToken(LogbookEntry $entry, User $user): string
    {
        return $this->actingAs($user)->getJson(route('logbook.review-data', $entry->id))
            ->assertOk()->json('entry.review_token');
    }

    private function stripNoscript(string $html): string
    {
        return preg_replace('/<noscript\b[^>]*>.*?<\/noscript>/is', '', $html) ?? $html;
    }

    // ------------------------------------------------------------------ H1

    public function test_detail_reviewer_workspace_menyembunyikan_form_lama_dalam_noscript(): void
    {
        $entry = $this->plainSubmitted('Detail R1');

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $entry))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $html);
        // Markup lama tetap ada sebagai fallback tanpa-JS, tetapi hanya di dalam <noscript>.
        $this->assertMatchesRegularExpression(
            '/<noscript\b[^>]*>(?:(?!<\/noscript>).)*id="review-decision-form"(?:(?!<\/noscript>).)*<\/noscript>/is',
            $html
        );
        $outside = $this->stripNoscript($html);
        foreach ([
            'id="review-decision-form"',
            'id="decision-heading"',
            'id="feedback_dosen"',
            'id="archive_reason"',
            'id="review-decision-submit"',
            'name="review_decision"',
            "getElementById('review-decision-form')",
        ] as $needle) {
            $this->assertStringNotContainsString($needle, $outside, 'Kontrol keputusan lama muncul di luar <noscript>: '.$needle);
        }
    }

    public function test_quick_review_workspace_nav_halaman_tetap_dan_form_lama_dalam_noscript(): void
    {
        $entry = $this->plainSubmitted('Quick R1', now()->subMinutes(5));
        $next = $this->plainSubmitted('Quick R1 berikut', now()->addMinute());

        $html = $this->actingAs($this->dosen)
            ->get(route('quick-review.index', ['item' => $entry->id]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $html);
        // Nav halaman (satu-satunya navigasi antrean) tetap dirender.
        $this->assertStringContainsString('aria-label="Navigasi antrean review"', $html);
        $this->assertStringContainsString('quick-review-navigation', $html);
        $this->assertStringContainsString('1 dari 2', $html);
        $this->assertStringContainsString('Simpan &amp; Berikutnya', $html);

        $this->assertMatchesRegularExpression(
            '/<noscript\b[^>]*>(?:(?!<\/noscript>).)*id="review-decision-form"(?:(?!<\/noscript>).)*<\/noscript>/is',
            $html
        );
        $outside = $this->stripNoscript($html);
        foreach ([
            'id="review-decision-form"',
            'id="decision-heading"',
            'id="feedback_dosen"',
            'id="review-decision-submit"',
            'name="review_decision"',
            "getElementById('review-decision-form')",
        ] as $needle) {
            $this->assertStringNotContainsString($needle, $outside, 'Kontrol keputusan lama muncul di luar <noscript>: '.$needle);
        }
        // Config Quick tetap membawa meta antrean + URL aksi.
        $this->assertStringContainsString('id="review-workspace-config"', $html);
        $this->assertStringContainsString(route('quick-review.index', ['item' => $next->id]), $html);
    }

    public function test_tanpa_workspace_form_lama_tetap_merender_biasa(): void
    {
        $entry = $this->plainSubmitted('Fallback R1');

        $this->withViewErrors([]);
        $html = (string) $this->actingAs($this->dosen)->view('logbook.show', [
            'logbook' => $entry,
            'draftPdf' => null,
            'catatanPdf' => null,
            'templates' => collect(),
            'lastFeedback' => null,
            'otherPendingRevisions' => collect(),
            'reviewDraft' => null,
            'reviewWorkspace' => null,
            'lecturerDetail' => app(\App\Support\Logbook\LecturerDetailPresenter::class)->data($entry, $this->dosen, [], [], collect()),
        ]);

        $this->assertStringContainsString('id="review-decision-form"', $html);
        $this->assertStringContainsString('id="decision-heading"', $html);
        $this->assertStringNotContainsString('review-workspace-root', $html);
        $this->assertStringNotContainsString('<noscript', $html);

        // Mahasiswa (non-reviewer) tidak mendapat ruang kerja ataupun form keputusan.
        $studentHtml = $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString('review-workspace-root', $studentHtml);
        $this->assertStringNotContainsString('id="review-decision-form"', $studentHtml);
    }

    // ------------------------------------------------------------------ H3

    public function test_bulk_preview_dilewati_tanpa_token_dan_id_hilang_punya_baris(): void
    {
        $siap = $this->plainSubmitted('Siap R1', now()->subMinutes(40));
        [$confirm, $pointC] = $this->structuredEntry($this->dosen, LogbookReviewAssessment::DECISION_TINJAU_NANTI);
        [$blocked, $pointB] = $this->structuredEntry($this->dosen2, LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'Perbaiki.');
        $sudah = $this->plainSubmitted('Sudah R1', now()->subMinutes(50), [
            'status' => LogbookEntry::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);

        $taLain = MahasiswaTa::create([
            'user_id' => $this->makeUser('Mhs Lain R1', 'mahasiswa')->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenLuar->id,
            'judul_ta' => 'Lain R1',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $milikOrang = LogbookEntry::create([
            'mahasiswa_ta_id' => $taLain->id,
            'dosen_id' => $this->dosenLuar->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'topik' => 'Bukan kewenangan R1',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(30),
        ]);

        $ids = [$siap->id, $confirm->id, $blocked->id, $sudah->id, $milikOrang->id, 999999];
        $res = $this->actingAs($this->dosen)
            ->postJson(route('materials-review.bulk-preview'), ['ids' => $ids])
            ->assertOk()->json();

        $this->assertTrue($res['ok']);
        $this->assertSame(1, $res['summary']['siap']);
        $this->assertSame(1, $res['summary']['perlu_konfirmasi']);
        $this->assertSame(1, $res['summary']['terblokir']);
        $this->assertSame(3, $res['summary']['dilewati']);
        $this->assertCount(count($ids), $res['entries'], 'Setiap id harus punya tepat satu baris.');

        // summary selalu sama dengan jumlah baris entries per status.
        $counts = ['siap' => 0, 'perlu_konfirmasi' => 0, 'terblokir' => 0, 'dilewati' => 0];
        foreach ($res['entries'] as $row) {
            $this->assertArrayHasKey($row['status'], $counts);
            $counts[$row['status']]++;
        }
        $this->assertSame($counts, $res['summary']);

        $byId = collect($res['entries'])->keyBy('id');
        $this->assertSame('siap', $byId[$siap->id]['status']);
        $this->assertSame('perlu_konfirmasi', $byId[$confirm->id]['status']);
        $this->assertSame([$pointC->id], $byId[$confirm->id]['pending_point_ids']);
        $this->assertSame('terblokir', $byId[$blocked->id]['status']);
        $this->assertSame([$pointB->id], $byId[$blocked->id]['blocking_point_ids']);

        // Kontrak entri non-dilewati tidak berubah: token terkini tetap ada.
        foreach ([$siap, $confirm, $blocked] as $e) {
            $this->assertNotEmpty($byId[$e->id]['review_token'] ?? null);
            $this->assertArrayHasKey('review_state_version', $byId[$e->id]);
            $this->assertArrayHasKey('review_cycle', $byId[$e->id]);
        }
        $this->assertSame($this->freshToken($confirm, $this->dosen), $byId[$confirm->id]['review_token']);

        // Baris dilewati: tanpa token/state/cycle, alasan + arrays kosong.
        foreach ([$sudah->id, $milikOrang->id, 999999] as $dilewatiId) {
            $row = $byId[$dilewatiId];
            $this->assertSame('dilewati', $row['status']);
            $this->assertArrayNotHasKey('review_token', $row);
            $this->assertArrayNotHasKey('review_state_version', $row);
            $this->assertArrayNotHasKey('review_cycle', $row);
            $this->assertSame([], $row['point_ids']);
            $this->assertSame([], $row['blocking_point_ids']);
            $this->assertSame([], $row['pending_point_ids']);
            $this->assertSame([], $row['accepted_point_ids']);
            $this->assertNotEmpty($row['alasan']);
        }
        $this->assertSame('entri tidak ditemukan', $byId[999999]['alasan']);

        // Non-dosen tetap 403.
        $this->actingAs($this->mhs)->postJson(route('materials-review.bulk-preview'), ['ids' => [$siap->id]])
            ->assertForbidden();
    }

    public function test_bulk_preview_non_reviewer_semua_dilewati_tanpa_token(): void
    {
        $entry = $this->plainSubmitted('Bukan kewenangan R1');

        $res = $this->actingAs($this->dosenLuar)
            ->postJson(route('materials-review.bulk-preview'), ['ids' => [$entry->id, 999998]])
            ->assertOk()->json();

        $this->assertSame(2, $res['summary']['dilewati']);
        $this->assertCount(2, $res['entries']);
        $byId = collect($res['entries'])->keyBy('id');
        foreach ([$entry->id, 999998] as $id) {
            $this->assertSame('dilewati', $byId[$id]['status']);
            $this->assertArrayNotHasKey('review_token', $byId[$id]);
        }
        $this->assertSame('entri tidak ditemukan', $byId[999998]['alasan']);
    }
}
