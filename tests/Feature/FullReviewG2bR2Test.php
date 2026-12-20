<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G2b-R2 — I1: tombol lama "Pakai pesan ini" (use-last-feedback) dari partial
 * context tidak boleh tampil di luar <noscript> saat ruang kerja review ada,
 * tetapi tetap dirender + berfungsi pada halaman tanpa workspace.
 */
class FullReviewG2bR2Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen R2', 'dosen');
        $this->mhs = $this->makeUser('Mhs R2', 'mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul R2',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $extra = $role === 'mahasiswa'
            ? ['nim' => 'R2'.substr(md5(uniqid()), 0, 8)]
            : ['nidn' => 'R2'.substr(md5(uniqid()), 0, 8)];

        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ], $extra));
        $user->assignRole($role);

        return $user;
    }

    private function plainSubmitted(string $topik, array $extra = []): LogbookEntry
    {
        $n = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $n,
            'topik' => $topik,
            'progres_kendala' => 'Progres R2.',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(10),
            'lampiran_path' => 'lampiran/r2-'.$n.'.pdf',
        ], $extra));
    }

    /**
     * Entri revisi submitted yang induknya punya feedback_dosen terisi —
     * memicu tombol "Pakai pesan ini" di partial context.
     */
    private function revisionChild(): LogbookEntry
    {
        $parent = $this->plainSubmitted('Induk R2', [
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => 'Pesan induk R2 yang memicu tombol pakai pesan ini.',
            'reviewed_at' => now()->subHour(),
            'submitted_at' => now()->subHours(2),
        ]);

        return $this->plainSubmitted('Revisi R2', [
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'parent_entry_id' => $parent->id,
            'submitted_at' => now()->subMinutes(5),
        ]);
    }

    private function stripNoscript(string $html): string
    {
        return preg_replace('/<noscript\b[^>]*>.*?<\/noscript>/is', '', $html) ?? $html;
    }

    public function test_detail_workspace_tidak_merender_tombol_pakai_pesan_ini_di_luar_noscript(): void
    {
        $child = $this->revisionChild();

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $child))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $html);
        // Riwayat pesan induk tetap tampil sebagai konteks.
        $this->assertStringContainsString('Pesan induk R2 yang memicu tombol pakai pesan ini.', $html);

        $outside = $this->stripNoscript($html);
        $this->assertStringNotContainsString('use-last-feedback', $outside, 'Tombol lama "Pakai pesan ini" masih tampil di luar <noscript> pada detail ber-workspace.');
        $this->assertStringNotContainsString('Pakai pesan ini', $outside, 'Teks tombol lama masih tampil di luar <noscript> pada detail ber-workspace.');
    }

    public function test_quick_review_workspace_tidak_merender_tombol_pakai_pesan_ini_di_luar_noscript(): void
    {
        $child = $this->revisionChild();

        $html = $this->actingAs($this->dosen)
            ->get(route('quick-review.index', ['item' => $child->id]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $html);
        $this->assertStringContainsString('aria-label="Navigasi antrean review"', $html);
        $this->assertStringContainsString('Pesan induk R2 yang memicu tombol pakai pesan ini.', $html);

        $outside = $this->stripNoscript($html);
        $this->assertStringNotContainsString('use-last-feedback', $outside, 'Tombol lama "Pakai pesan ini" masih tampil di luar <noscript> pada Quick Review ber-workspace.');
        $this->assertStringNotContainsString('Pakai pesan ini', $outside, 'Teks tombol lama masih tampil di luar <noscript> pada Quick Review ber-workspace.');
    }

    public function test_detail_workspace_dengan_last_feedback_berbeda_tidak_merender_tombol(): void
    {
        $entry = $this->plainSubmitted('Terakhir R2', [
            'feedback_dosen' => 'Pesan terakhir berbeda R2 yang juga memicu tombol.',
        ]);

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $entry))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="review-workspace-root"', $html);
        $this->assertStringContainsString('Pesan terakhir berbeda R2 yang juga memicu tombol.', $html);

        $outside = $this->stripNoscript($html);
        $this->assertStringNotContainsString('use-last-feedback', $outside);
        $this->assertStringNotContainsString('Pakai pesan ini', $outside);
    }

    public function test_tanpa_workspace_tombol_pakai_pesan_ini_tetap_dirender_dan_script_di_luar_noscript(): void
    {
        $child = $this->revisionChild();

        $this->withViewErrors([]);
        $html = (string) $this->actingAs($this->dosen)->view('logbook.show', [
            'logbook' => $child,
            'draftPdf' => null,
            'catatanPdf' => null,
            'templates' => collect(),
            'lastFeedback' => null,
            'otherPendingRevisions' => collect(),
            'reviewDraft' => null,
            'reviewWorkspace' => null,
        ]);

        $this->assertStringNotContainsString('<noscript', $html);
        $outside = $this->stripNoscript($html);
        $this->assertStringContainsString('use-last-feedback', $outside);
        $this->assertStringContainsString('Pakai pesan ini', $outside);
        $this->assertStringContainsString('Pesan induk R2 yang memicu tombol pakai pesan ini.', $outside);
        // Listener pengisi form tetap dimuat di luar <noscript> pada fallback.
        $this->assertStringContainsString("querySelectorAll('.use-last-feedback')", $outside);
        $this->assertStringContainsString('id="feedback_dosen"', $outside);
    }
}
