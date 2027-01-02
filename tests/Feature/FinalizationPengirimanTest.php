<?php

namespace Tests\Feature;

use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Satu berkas dapat ditolak lebih dari sekali. Keputusan dikelompokkan per
 * pengiriman (kiriman) sehingga mahasiswa melihat komentar kiriman terakhir
 * dan riwayat kiriman sebelumnya, bukan satu tumpukan keputusan datar.
 */
class FinalizationPengirimanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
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

    private function siapkan(): array
    {
        $student = $this->user('mahasiswa', 'Mahasiswa Uji');
        $p1 = $this->user('dosen', 'Dr. Sari');
        $p2 = $this->user('dosen', 'Dr. Budi');
        $ta = MahasiswaTa::create([
            'user_id' => $student->id,
            'jenis' => 'ta',
            'fase' => 'sidang',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'judul_ta' => 'Evaluasi emisi metana TPA',
            'target_sesi' => 7,
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = ThesisFinalization::create(['mahasiswa_ta_id' => $ta->id, 'keyword' => 'emisi, TPA']);

        return [$student, $p1, $p2, $ta, $f];
    }

    private function decision(ThesisFinalization $f, string $item, User $dosen, string $action, ?string $alasan = null, string $at = '2026-02-01 09:00:00'): FinalizationDecision
    {
        $decision = new FinalizationDecision([
            'finalization_id' => $f->id,
            'item' => $item,
            'user_id' => $dosen->id,
            'pelaku_nama' => $dosen->name,
            'action' => $action,
            'alasan' => $alasan,
        ]);
        $decision->created_at = Carbon::parse($at);
        $decision->updated_at = Carbon::parse($at);
        $decision->save();

        return $decision;
    }

    public function test_penolakan_menutup_pengiriman_dan_kiriman_berikutnya_dimulai_baru(): void
    {
        [, $p1, $p2, , $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $this->decision($f, 'keyword', $p2, FinalizationDecision::ACTION_REJECTED, 'Tambahkan istilah emisi.', '2026-02-04 09:00:00');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_APPROVED, null, '2026-02-06 09:00:00');

        $pengiriman = $f->fresh()->pengiriman('keyword');

        $this->assertSame([1, 2, 3], array_column($pengiriman, 'nomor'));
        $this->assertCount(1, $pengiriman[0]['decisions']);
        $this->assertSame('Kata kunci terlalu umum.', $pengiriman[0]['keputusan']->alasan);
        $this->assertSame('Tambahkan istilah emisi.', $pengiriman[1]['keputusan']->alasan);
        $this->assertSame(FinalizationDecision::ACTION_APPROVED, $pengiriman[2]['keputusan']->action);
        // Item lain tanpa keputusan tidak punya pengiriman.
        $this->assertSame([], $f->fresh()->pengiriman('abstrak'));
    }

    public function test_persetujuan_ditarik_tetap_di_pengiriman_yang_sama(): void
    {
        [, $p1, , , $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_APPROVED, null, '2026-02-02 09:00:00');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_APPROVAL_WITHDRAWN, null, '2026-02-03 09:00:00');
        $f->update(['keyword_status' => ThesisFinalization::STATUS_SUBMITTED, 'keyword_submitted_at' => Carbon::parse('2026-02-02 08:00:00')]);

        $pengiriman = $f->fresh()->pengiriman('keyword');

        $this->assertCount(1, $pengiriman);
        $this->assertCount(2, $pengiriman[0]['decisions']);
        $this->assertSame(FinalizationDecision::ACTION_APPROVAL_WITHDRAWN, $pengiriman[0]['keputusan']->action);
    }

    public function test_kiriman_baru_yang_belum_diputuskan_dihitung_sebagai_pengiriman_sendiri(): void
    {
        [, $p1, , , $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $f->update(['keyword_status' => ThesisFinalization::STATUS_REJECTED]);
        $this->assertCount(1, $f->fresh()->pengiriman('keyword'));

        $f->update(['keyword_status' => ThesisFinalization::STATUS_SUBMITTED, 'keyword_submitted_at' => Carbon::parse('2026-02-03 08:00:00')]);

        $pengiriman = $f->fresh()->pengiriman('keyword');
        $this->assertCount(2, $pengiriman);
        $this->assertSame(2, $pengiriman[1]['nomor']);
        $this->assertCount(0, $pengiriman[1]['decisions']);
        $this->assertSame('2026-02-03 08:00:00', $pengiriman[1]['dikirim_at']->format('Y-m-d H:i:s'));
        // Kiriman lama tidak membawa waktu kirim yang tidak tersimpan.
        $this->assertNull($pengiriman[0]['dikirim_at']);
    }

    public function test_halaman_mahasiswa_menampilkan_pengiriman_terakhir_dan_pengiriman_sebelumnya(): void
    {
        [$student, $p1, $p2, $ta, $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $this->decision($f, 'keyword', $p2, FinalizationDecision::ACTION_REVISION_REQUESTED, 'Tambahkan istilah emisi metana.', '2026-02-04 09:00:00');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Istilah belum sesuai pedoman.', '2026-02-06 09:15:00');
        $f->update([
            'keyword_status' => ThesisFinalization::STATUS_REJECTED,
            'keyword_submitted_at' => Carbon::parse('2026-02-06 08:00:00'),
        ]);

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Perlu perbaikan · Pengiriman ke-3 dari 3', $html);
        $this->assertStringContainsString('dikirim 06 Feb 2026 08:00 WIB', $html);
        $this->assertStringContainsString('Istilah belum sesuai pedoman.', $html);
        $this->assertStringContainsString('Pengiriman sebelumnya (2)', $html);
        $this->assertStringContainsString('data-decision-history', $html);
        $this->assertStringContainsString('Pengiriman ke-2', $html);
        $this->assertStringContainsString('Pengiriman ke-1', $html);
        $this->assertStringContainsString('Diminta revisi', $html);
        $this->assertStringContainsString('Tambahkan istilah emisi metana.', $html);
        $this->assertStringContainsString('Kata kunci terlalu umum.', $html);
        // Pengiriman lama tidak menampilkan waktu kirim yang tidak tersimpan.
        $this->assertStringNotContainsString('dikirim 02 Feb 2026', $html);
    }

    public function test_kiriman_baru_yang_menunggu_keputusan_menampilkan_pengiriman_sebelumnya(): void
    {
        [$student, $p1, , $ta, $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $f->update([
            'keyword_status' => ThesisFinalization::STATUS_SUBMITTED,
            'keyword_submitted_at' => Carbon::parse('2026-02-03 08:00:00'),
        ]);

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Menunggu keputusan', $html);
        $this->assertStringContainsString('Pengiriman sebelumnya (1)', $html);
        $this->assertStringContainsString('Pengiriman ke-1', $html);
        $this->assertStringContainsString('Kata kunci terlalu umum.', $html);
    }

    public function test_berkas_disetujui_setelah_dua_kali_ditolak_tetap_menyimpan_pengiriman_sebelumnya(): void
    {
        [$student, $p1, $p2, $ta, $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $this->decision($f, 'keyword', $p2, FinalizationDecision::ACTION_REJECTED, 'Tambahkan istilah emisi.', '2026-02-04 09:00:00');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_APPROVED, null, '2026-02-06 09:00:00');
        $f->update([
            'keyword_status' => ThesisFinalization::STATUS_APPROVED,
            'keyword_submitted_at' => Carbon::parse('2026-02-05 08:00:00'),
            'keyword_approved_by_id' => $p1->id,
            'keyword_first_approved_at' => Carbon::parse('2026-02-06 09:00:00'),
        ]);

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Disetujui oleh', $html);
        $this->assertStringContainsString('Pengiriman sebelumnya (2)', $html);
        $this->assertStringNotContainsString('Perlu perbaikan', $html);
    }

    public function test_kiriman_tunggal_tidak_menampilkan_riwayat_pengiriman_sebelumnya(): void
    {
        [$student, $p1, , $ta, $f] = $this->siapkan();

        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.', '2026-02-02 09:00:00');
        $f->update(['keyword_status' => ThesisFinalization::STATUS_REJECTED]);

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Perlu perbaikan · Pengiriman ke-1 dari 1', $html);
        $this->assertStringNotContainsString('Pengiriman sebelumnya', $html);
        $this->assertStringNotContainsString('data-decision-history', $html);
    }

    /** Data lama: cover dan lembar pengesahan diputuskan sendiri-sendiri, lalu digabung jadi satu item. */
    private function dataLamaTerpisah(ThesisFinalization $f, User $dosen): void
    {
        $this->decision($f, 'cover', $dosen, FinalizationDecision::ACTION_REJECTED, 'cek ulang', '2026-02-02 09:00:00');
        $this->decision($f, 'pengesahan', $dosen, FinalizationDecision::ACTION_REJECTED, 'belum lengkap', '2026-02-02 09:00:17');
        $this->decision($f, 'cover', $dosen, FinalizationDecision::ACTION_APPROVED, null, '2026-02-06 09:00:00');
        $this->decision($f, 'pengesahan', $dosen, FinalizationDecision::ACTION_REJECTED, 'tanda tangan kurang', '2026-02-06 09:00:37');
        $f->update([
            'cover_status' => ThesisFinalization::STATUS_REJECTED,
            'cover_submitted_at' => Carbon::parse('2026-02-05 08:00:00'),
            'cover_path' => 'finalisasi/cover.pdf',
            'cover_original_name' => 'sampul-depan.pdf',
            'pengesahan_path' => 'finalisasi/pengesahan.pdf',
            'pengesahan_original_name' => 'lembar-ttd.pdf',
        ]);
    }

    public function test_dua_keputusan_data_lama_untuk_satu_kiriman_dihitung_satu_pengiriman(): void
    {
        [, $p1, , , $f] = $this->siapkan();
        $this->dataLamaTerpisah($f, $p1);

        $pengiriman = $f->fresh()->pengiriman('cover');

        $this->assertSame([1, 2], array_column($pengiriman, 'nomor'));
        $this->assertCount(2, $pengiriman[0]['decisions']);
        $this->assertSame('tanda tangan kurang', $pengiriman[1]['keputusan']->alasan);
    }

    public function test_penolakan_tetap_jadi_keputusan_utama_bila_bagian_lain_disetujui_sesudahnya(): void
    {
        [, $p1, , , $f] = $this->siapkan();
        $this->decision($f, 'cover', $p1, FinalizationDecision::ACTION_REJECTED, 'cek ulang', '2026-02-02 09:00:00');
        $this->decision($f, 'pengesahan', $p1, FinalizationDecision::ACTION_APPROVED, null, '2026-02-02 09:00:20');

        $pengiriman = $f->fresh()->pengiriman('cover');

        $this->assertCount(1, $pengiriman);
        $this->assertSame('cek ulang', $pengiriman[0]['keputusan']->alasan);
    }

    public function test_keputusan_bagian_lain_dari_kiriman_berbeda_tidak_digabung(): void
    {
        [, $p1, , , $f] = $this->siapkan();
        // Berselang lebih dari satu jam.
        $this->decision($f, 'pengesahan', $p1, FinalizationDecision::ACTION_REJECTED, 'lama', '2026-02-02 09:00:00');
        $this->decision($f, 'cover', $p1, FinalizationDecision::ACTION_REJECTED, 'baru', '2026-02-03 09:00:00');
        $this->assertCount(2, $f->fresh()->pengiriman('cover'));

        // Berdekatan, tetapi ada kiriman baru di antaranya.
        FinalizationDecision::where('finalization_id', $f->id)->where('item', 'cover')
            ->update(['created_at' => '2026-02-02 09:10:00']);
        $f->update(['cover_status' => ThesisFinalization::STATUS_REJECTED, 'cover_submitted_at' => Carbon::parse('2026-02-02 09:05:00')]);
        $this->assertCount(2, $f->fresh()->pengiriman('cover'));
    }

    public function test_halaman_menyebut_bagian_mana_yang_disetujui_dan_ditolak(): void
    {
        [$student, $p1, , $ta, $f] = $this->siapkan();
        $this->dataLamaTerpisah($f, $p1);

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $teks = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringContainsString('Perlu perbaikan · Pengiriman ke-2 dari 2', $teks);
        $this->assertStringContainsString('Cover disetujui oleh '.$p1->name, $teks);
        $this->assertStringContainsString('Lembar pengesahan yang ditolak: lembar-ttd.pdf', $teks);
        $this->assertStringContainsString('Cover (sudah disetujui): sampul-depan.pdf', $teks);
        $this->assertStringNotContainsString('Berkas yang ditolak: sampul-depan.pdf', $teks);
        $this->assertStringNotContainsString('Berkas lama: lembar-ttd.pdf', $teks);
    }
}
