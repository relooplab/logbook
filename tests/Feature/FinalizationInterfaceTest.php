<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * UI finalisasi tahap penyelesaian sesuai kontrak keputusan HQ 16 Des 2026:
 * - semua dosen terkait (P1/P2/penguji 1/2) adalah reviewer, satu keputusan per item;
 * - nama dosen pemutus + riwayat keputusan, tanpa chip pending usang;
 * - Minta perbaikan (unlock setelah berkas disetujui) hanya bila canReopen, dengan alasan dan dampak;
 * - nilai akhir hanya pembimbing;
 * - pengingat mahasiswa (POST /finalisasi/{id}/ingatkan) dengan cooldown 24 jam;
 * - program Selesai tidak menampilkan kirim/pengingat maupun approve/reject submitted;
 * - Petunjuk memuat aturan baru dan semua gambar yang dirujuk tersedia.
 */
class FinalizationInterfaceTest extends TestCase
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

    private function program(User $student, array $roles, string $fase = 'sidang', string $status = MahasiswaTa::STATUS_AKTIF): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $student->id,
            'jenis' => 'ta',
            'fase' => $fase,
            'status_ta' => $status,
            'judul_ta' => 'Evaluasi emisi metana TPA',
            'target_sesi' => 7,
        ], $roles));
    }

    private function approval(ThesisFinalization $f, string $item, User $dosen, string $status = 'pending', ?string $alasan = null): void
    {
        FinalizationApproval::create([
            'finalization_id' => $f->id,
            'item' => $item,
            'pembimbing_id' => $dosen->id,
            'status' => $status,
            'alasan' => $alasan,
        ]);
    }

    private function decision(ThesisFinalization $f, string $item, User $dosen, string $action, ?string $alasan = null): void
    {
        FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => $item,
            'user_id' => $dosen->id,
            'action' => $action,
            'alasan' => $alasan,
        ]);
    }

    private function statusAttributes(array $states): array
    {
        $attrs = [];
        foreach ($states as $item => $state) {
            $attrs[$item.'_status'] = $state;
            if (in_array($item, ThesisFinalization::FILE_ITEMS, true)) {
                $attrs[$item.'_path'] = 'finalization/x/'.$item.'.pdf';
            } else {
                $attrs[$item] = 'Isi '.$item;
            }
        }

        return $attrs;
    }

    public function test_index_menampilkan_nama_pemutus_riwayat_dan_pengingat_tanpa_chip_pending(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $u1 = $this->user('dosen', 'Dr. Penguji Satu');
        $student = $this->user('mahasiswa', 'Nadia Finalisasi');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $u1->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'rejected', 'cover' => 'submitted',
        ]));
        $f->update(['abstrak_approved_by_id' => $p2->id, 'abstrak_first_approved_at' => now()->subDays(3)]);

        $this->approval($f, 'abstrak', $p2, 'approved');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p1, 'rejected', 'Kata kunci terlalu umum.');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_REJECTED, 'Kata kunci terlalu umum.');
        foreach ([$p1, $p2, $u1] as $reviewer) {
            $this->approval($f, 'cover', $reviewer, 'pending');
        }

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Disetujui oleh', $html);
        $this->assertStringContainsString($p2->name, $html);
        $this->assertStringContainsString('Kata kunci terlalu umum.', $html);
        $this->assertStringContainsString($p1->name, $html);
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString('data-decision-history', $html);
        $this->assertStringContainsString('Menunggu keputusan', $html);
        // Chip pending lama (nama dosen · Menunggu) tidak boleh muncul, apalagi sesudah keputusan.
        $this->assertStringNotContainsString($p1->name.' · Menunggu', $html);
        $this->assertStringNotContainsString($p2->name.' · Menunggu', $html);
        // Pengingat manual mahasiswa memakai URL eksplisit (route name belum tentu ada di paralel).
        $this->assertStringContainsString(url('/finalisasi/'.$f->id.'/ingatkan'), $html);
        $this->assertStringContainsString('Ingatkan dosen', $html);
        $this->assertStringContainsString('data-remind-enabled', $html);
    }

    public function test_pengingat_cooldown_24_jam_dan_hilang_saat_selesai_atau_tanpa_submitted(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Siswa Pengingat');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create(array_merge(
            $this->statusAttributes(['abstrak' => 'submitted']),
            ['last_reminded_at' => now()->subHours(3)]
        ));
        $this->approval($f, 'abstrak', $p1, 'pending');

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString(url('/finalisasi/'.$f->id.'/ingatkan'), $html);
        $this->assertStringContainsString('Pengingat terakhir: 15 Jan 2026 06:00 WIB', $html);
        $this->assertStringContainsString('setelah 16 Jan 2026 06:00 WIB', $html);
        $this->assertStringContainsString('data-remind-disabled', $html);
        $this->assertStringNotContainsString('data-remind-enabled', $html);

        // Sesudah 24 jam, pengingat dapat dikirim lagi.
        $f->update(['last_reminded_at' => now()->subHours(25)]);
        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-remind-enabled', $html);
        $this->assertStringNotContainsString('data-remind-disabled', $html);

        // Program Selesai: tidak ada tombol kirim, form aksi, maupun pengingat.
        $studentFinal = $this->user('mahasiswa', 'Siswa Selesai');
        $finalTa = $this->program($studentFinal, ['pembimbing_1_id' => $p1->id], 'achievement');
        $finalTa->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $finalTa->finalization()->create($this->statusAttributes(['abstrak' => 'rejected', 'keyword' => 'submitted']));
        $html = $this->actingAs($studentFinal)->get(route('finalization.index', $finalTa))->assertOk()->getContent();
        $this->assertStringContainsString('data-final-status="selesai"', $html);
        $this->assertStringNotContainsString('Kirim untuk disetujui', $html);
        $this->assertStringNotContainsString('name="aksi"', $html);
        $this->assertStringNotContainsString('/ingatkan', $html);
        $this->assertStringNotContainsString('Ingatkan dosen', $html);
        $this->assertStringNotContainsString('finalisasi-input-abstrak', $html);
    }

    public function test_review_pembimbing_menampilkan_minta_perbaikan_bertenggat_dampak_dan_riwayat(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $u1 = $this->user('dosen', 'Dr. Penguji Satu');
        $student = $this->user('mahasiswa', 'Mhs Review');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $u1->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'submitted',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => Carbon::parse('2026-01-12 14:35:00'),
            'keyword_approved_by_id' => $p1->id,
            'keyword_first_approved_at' => Carbon::parse('2026-01-10 08:00:00'),
        ]);
        $this->approval($f, 'abstrak', $p2, 'approved');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p1, 'approved');
        $this->decision($f, 'keyword', $p1, FinalizationDecision::ACTION_APPROVED);
        foreach ([$p1, $p2, $u1] as $reviewer) {
            $this->approval($f, 'cover', $reviewer, 'pending');
        }

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();

        // Item approved oleh dosen lain → form Minta perbaikan dengan alasan wajib 5–1000.
        $this->assertStringContainsString(route('finalization.unlock', [$f, 'abstrak']), $html);
        $this->assertStringContainsString('Minta perbaikan', $html);
        $this->assertStringContainsString('name="alasan"', $html);
        $this->assertStringContainsString('minlength="5"', $html);
        $this->assertStringContainsString('maxlength="1000"', $html);
        $this->assertStringContainsString('required', $html);
        // Tenggat spesifik dengan jam & zona waktu aplikasi.
        $this->assertStringContainsString('12 Feb 2026 14:35 WIB', $html);
        // Dampak sebelum tombol.
        $this->assertStringContainsString('status Selesai dibatalkan', $html);
        $this->assertStringContainsString('kembali ke tahap Sidang', $html);
        // Item yang disetujui sendiri tidak punya form unlock, tampil keterangan + tenggat.
        $this->assertStringNotContainsString(route('finalization.unlock', [$f, 'keyword']), $html);
        $this->assertStringContainsString('Anda pemberi persetujuan', $html);
        $this->assertStringContainsString('10 Feb 2026 08:00 WIB', $html);
        // Istilah lama dan chip usang tidak muncul.
        $this->assertStringNotContainsString('Buka kembali', $html);
        $this->assertStringNotContainsString('Anda sudah menyetujui', $html);
        $this->assertStringNotContainsString($p2->name.' · Menunggu', $html);
        // Riwayat keputusan ringkas + nama pemutus.
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString('Disetujui oleh', $html);
        $this->assertStringContainsString($p2->name, $html);
        $this->assertStringContainsString($p1->name, $html);
        // Pembimbing tetap dapat mengisi nilai.
        $this->assertStringContainsString(route('finalization.nilai', $f), $html);
        $this->assertStringContainsString('Simpan Nilai', $html);
    }

    public function test_penguji_bisa_menemukan_review_detail_dan_aksi_tanpa_form_nilai(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $u1 = $this->user('dosen', 'Dr. Penguji');
        $student = $this->user('mahasiswa', 'Mhs Penguji');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'submitted', 'cover' => 'submitted',
        ]));
        foreach (['abstrak', 'cover'] as $item) {
            $this->approval($f, $item, $p1, 'pending');
            $this->approval($f, $item, $u1, 'pending');
        }

        $html = $this->actingAs($u1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringContainsString('Review Finalisasi', $html);
        $this->assertStringContainsString($student->name, $html);
        $this->assertStringContainsString(route('finalization.approve', [$f, 'abstrak']), $html);
        $this->assertStringContainsString(route('finalization.reject', [$f, 'abstrak']), $html);
        $this->assertStringContainsString('Setujui semua yang menunggu (2)', $html);
        $this->assertStringContainsString('Minta perbaikan', $html);
        // Nilai hanya pembimbing: penguji tidak melihat form nilai.
        $this->assertStringNotContainsString(route('finalization.nilai', $f), $html);
        $this->assertStringNotContainsString('Simpan Nilai', $html);

        // Tautan di detail mahasiswa juga tersedia untuk penguji.
        $detail = $this->actingAs($u1)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Lihat berkas finalisasi', $detail);
        $this->assertStringContainsString(route('finalization.review'), $detail);
    }

    public function test_review_saat_selesai_tanpa_approve_reject_submitted_tapi_minta_perbaikan_tetap_ada(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $student = $this->user('mahasiswa', 'Mhs Selesai');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ], 'achievement');
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'submitted',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => now()->subDays(3),
        ]);
        $this->approval($f, 'abstrak', $p2, 'approved');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p1, 'pending');
        $this->approval($f, 'keyword', $p2, 'pending');

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();

        $this->assertStringContainsString(route('finalization.unlock', [$f, 'abstrak']), $html);
        $this->assertStringContainsString('Minta perbaikan', $html);
        $this->assertStringContainsString('Program sudah Selesai', $html);
        $this->assertStringNotContainsString(route('finalization.approve', [$f, 'keyword']), $html);
        $this->assertStringNotContainsString(route('finalization.reject', [$f, 'keyword']), $html);
        $this->assertStringNotContainsString(route('finalization.approve-all', $f), $html);
        $this->assertStringNotContainsString('Setujui semua yang menunggu', $html);
    }

    public function test_review_menampilkan_pesan_kedaluwarsa_dan_data_legacy_tidak_membuka_jendela(): void
    {
        Carbon::setTestNow('2026-03-01 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $student = $this->user('mahasiswa', 'Mhs Kedaluwarsa');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'approved',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => Carbon::parse('2026-01-15 10:00:00'),
            'keyword_approved_by_id' => $p2->id,
            'keyword_first_approved_at' => null,
        ]);
        foreach (['abstrak', 'keyword'] as $item) {
            $this->approval($f, $item, $p2, 'approved');
            $this->decision($f, $item, $p2, FinalizationDecision::ACTION_APPROVED);
        }

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();

        $this->assertStringNotContainsString(route('finalization.unlock', [$f, 'abstrak']), $html);
        $this->assertStringNotContainsString(route('finalization.unlock', [$f, 'keyword']), $html);
        $this->assertStringNotContainsString('Minta perbaikan', $html);
        $this->assertStringContainsString('Permintaan revisi kedaluwarsa', $html);
        $this->assertStringContainsString('15 Feb 2026 10:00 WIB', $html);
        $this->assertStringContainsString('Tanggal persetujuan pertama tidak tersedia', $html);
    }

    public function test_riwayat_keputusan_lengkap_dan_pending_usang_tidak_tampil(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Lama Menolak');
        $p2 = $this->user('dosen', 'Dr. Pemutus Akhir');
        $student = $this->user('mahasiswa', 'Mhs Riwayat');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'submitted',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => now()->subDays(10),
        ]);
        // Riwayat lama: pernah disetujui, ditolak, lalu disetujui ulang; baris pending usang
        // sengaja ditinggal untuk memastikan UI tidak menampilkannya.
        $this->approval($f, 'abstrak', $p2, 'approved');
        $this->approval($f, 'abstrak', $p1, 'pending');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->decision($f, 'abstrak', $p1, FinalizationDecision::ACTION_REJECTED, 'Abstrak lama kurang lengkap.');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p1, 'pending');
        $this->approval($f, 'keyword', $p2, 'pending');

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString($p1->name, $html);
        $this->assertStringContainsString($p2->name, $html);
        $this->assertStringContainsString('Abstrak lama kurang lengkap.', $html);
        $this->assertStringContainsString('Disetujui oleh', $html);
        $this->assertStringNotContainsString($p1->name.' · Menunggu', $html);
        $this->assertStringNotContainsString($p2->name.' · Menunggu', $html);
        $this->assertStringNotContainsString('Anda sudah menyetujui', $html);
    }

    public function test_index_pending_names_memakai_dosen_terkait_aktual_bukan_approval_lama(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Aktif');
        $pOld = $this->user('dosen', 'Dr. Pembimbing Lama');
        $u1 = $this->user('dosen', 'Dr. Penguji Aktif');
        $student = $this->user('mahasiswa', 'Mhs Ganti Dosen');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes(['cover' => 'submitted']));
        // Baris pending usang milik dosen yang sudah diganti; dosen aktif belum punya baris approval.
        $this->approval($f, 'cover', $pOld, 'pending');

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('Menunggu keputusan: '.$p1->name, $html);
        $this->assertStringContainsString($u1->name, $html);
        $this->assertStringNotContainsString($pOld->name, $html);
    }

    public function test_index_selesai_override_menyembunyikan_kewajiban_dan_menampilkan_arsip(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $student = $this->user('mahasiswa', 'Mhs Selesai Override');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ], 'achievement');
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik sudah diterima.',
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'submitted', 'cover' => 'rejected',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p1->id,
            'abstrak_first_approved_at' => now()->subDays(5),
        ]);
        $this->approval($f, 'abstrak', $p1, 'approved');
        $this->decision($f, 'abstrak', $p1, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p1, 'pending');
        $this->approval($f, 'cover', $p2, 'rejected', 'Format cover lama.');
        $this->decision($f, 'cover', $p2, FinalizationDecision::ACTION_REJECTED, 'Format cover lama.');

        $html = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();

        $this->assertStringContainsString('data-final-status="selesai"', $html);
        $this->assertStringContainsString('Diarsipkan', $html);
        $this->assertStringContainsString('2 berkas diarsipkan', $html);
        $this->assertSame(2, substr_count($html, 'data-final-state-chip="archived"'));
        $this->assertStringNotContainsString('data-final-state-chip="submitted"', $html);
        $this->assertStringNotContainsString('data-final-state-chip="rejected"', $html);
        $this->assertStringNotContainsString('data-pending-reviewers', $html);
        $this->assertStringNotContainsString('Menunggu keputusan', $html);
        $this->assertStringNotContainsString('Menunggu persetujuan', $html);
        $this->assertStringNotContainsString('menunggu persetujuan', $html);
        $this->assertStringNotContainsString('Perlu diperbaiki', $html);
        $this->assertStringNotContainsString('perlu diperbaiki', $html);
        // Riwayat tetap tersimpan.
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString('Format cover lama.', $html);
        $this->assertStringContainsString($p2->name, $html);
        // Form kirim/pengingat tersembunyi.
        $this->assertStringNotContainsString('Kirim untuk disetujui', $html);
        $this->assertStringNotContainsString('name="aksi"', $html);
        $this->assertStringNotContainsString('finalisasi-input-', $html);
        $this->assertStringNotContainsString('/ingatkan', $html);
        $this->assertStringNotContainsString('Ingatkan dosen', $html);
        // Badge sidebar untuk sisa rejected tidak ditampilkan saat Selesai.
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringNotContainsString('bg-status-danger/15', $sidebar);
    }

    public function test_review_selesai_override_menampilkan_arsip_tanpa_form_keputusan(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $student = $this->user('mahasiswa', 'Mhs Review Selesai');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ], 'achievement');
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved', 'keyword' => 'rejected', 'cover' => 'submitted',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => now()->subDays(3),
        ]);
        $this->approval($f, 'abstrak', $p2, 'approved');
        $this->decision($f, 'abstrak', $p2, FinalizationDecision::ACTION_APPROVED);
        $this->approval($f, 'keyword', $p2, 'rejected', 'Perlu revisi format.');
        $this->decision($f, 'keyword', $p2, FinalizationDecision::ACTION_REJECTED, 'Perlu revisi format.');
        $this->approval($f, 'cover', $p1, 'pending');

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();

        $this->assertStringContainsString('data-final-state="selesai"', $html);
        $this->assertStringContainsString('data-review-archived', $html);
        $this->assertStringContainsString('Diarsipkan', $html);
        $this->assertStringContainsString('2 berkas diarsipkan', $html);
        $this->assertSame(2, substr_count($html, 'data-review-chip="archived"'));
        $this->assertStringNotContainsString('data-review-chip="submitted"', $html);
        $this->assertStringNotContainsString('data-review-chip="rejected"', $html);
        $this->assertStringNotContainsString('Perlu perbaikan oleh', $html);
        $this->assertStringNotContainsString('Program sudah Selesai; berkas yang masih menunggu', $html);
        $this->assertStringNotContainsString('data-review-pending', $html);
        $this->assertStringNotContainsString('data-review-rejection', $html);
        // Riwayat keputusan tetap tersimpan.
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString('Perlu revisi format.', $html);
        $this->assertStringContainsString($p2->name, $html);
        // Minta perbaikan untuk approved tetap ada, tetapi form keputusan submitted/rejected hilang.
        $this->assertStringContainsString(route('finalization.unlock', [$f, 'abstrak']), $html);
        $this->assertStringContainsString('Minta perbaikan', $html);
        $this->assertStringNotContainsString(route('finalization.approve', [$f, 'cover']), $html);
        $this->assertStringNotContainsString(route('finalization.reject', [$f, 'cover']), $html);
        $this->assertStringNotContainsString(route('finalization.approve-all', $f), $html);
        $this->assertStringNotContainsString('Setujui semua', $html);
        $this->assertStringContainsString('Program sudah Selesai', $html);
    }

    public function test_detail_mahasiswa_menghitung_arsip_hanya_submitted_dan_rejected(): void
    {
        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $student = $this->user('mahasiswa', 'Mhs Detail Arsip');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
        ], 'achievement');
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $ta->finalization()->create($this->statusAttributes([
            'abstrak' => 'approved',
            'keyword' => 'submitted',
            'cover' => 'rejected',
            'pengesahan' => 'draft',
            'full_file' => 'draft',
        ]));

        $html = $this->actingAs($p1)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();

        // Hanya submitted + rejected yang diarsipkan; empty/draft tidak dihitung.
        $this->assertStringContainsString('Sisa 2 berkas finalisasi diarsipkan', $html);
        $this->assertStringNotContainsString('Sisa 4 berkas finalisasi diarsipkan', $html);
    }

    public function test_tampilan_pelaku_riwayat_memakai_actor_name_accessor(): void
    {
        $indexView = (string) file_get_contents(resource_path('views/finalization/index.blade.php'));
        $reviewView = (string) file_get_contents(resource_path('views/finalization/review.blade.php'));
        $this->assertStringContainsString('->actorName()', $indexView);
        $this->assertStringContainsString('->actorName()', $reviewView);

        // Worktree UI berjalan sebelum accessor Worker ada: tampilan harus tetap
        // memakai fallback nama user dan tidak error. Bila accessor + kolom sudah
        // terintegrasi, verifikasi snapshot pelaku_nama setelah user dihapus.
        if (! method_exists(FinalizationDecision::class, 'actorName')
            || ! Schema::hasColumn('finalization_decisions', 'pelaku_nama')) {
            return;
        }

        Carbon::setTestNow('2026-01-15 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Snapshot');
        $p2 = $this->user('dosen', 'Dr. Pemutus Snapshot');
        $student = $this->user('mahasiswa', 'Mhs Snapshot');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $ta->finalization()->create($this->statusAttributes(['abstrak' => 'approved']));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => now()->subDay(),
        ]);
        $decision = FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $p2->id,
            'action' => FinalizationDecision::ACTION_APPROVED,
        ]);
        $decision->forceFill(['pelaku_nama' => 'Dr. Snapshot Permanen'])->save();
        $this->approval($f, 'abstrak', $p2, 'approved');
        $p2->delete();

        $indexHtml = $this->actingAs($student)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $reviewHtml = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $this->assertStringContainsString('Dr. Snapshot Permanen', $indexHtml);
        $this->assertStringContainsString('Dr. Snapshot Permanen', $reviewHtml);
    }

    public function test_petunjuk_b11_c13_memuat_aturan_baru_dan_semua_gambar_tersedia(): void
    {
        $student = $this->user('mahasiswa', 'Mhs Petunjuk');
        $dosen = $this->user('dosen', 'Dosen Petunjuk');

        $this->actingAs($student)->get('/petunjuk/b11')->assertOk()
            ->assertSee('satu keputusan')
            ->assertSee('satu bulan kalender')
            ->assertSee('tidak direset')
            ->assertSee('Ingatkan dosen')
            ->assertSee('H+3')
            ->assertSee('kembali aktif')
            ->assertSee('setiap jam')
            ->assertSee('minimal 72 jam')
            ->assertSee('jeda bersama')
            ->assertSee('≥72 jam')
            ->assertSee('memenuhi pengingat otomatis')
            ->assertSee('Nilai akhir hanya dapat diisi oleh pembimbing')
            ->assertDontSee('Opsi A');

        $this->actingAs($dosen)->get('/petunjuk/c13')->assertOk()
            ->assertSee('Minta perbaikan')
            ->assertSee('5–1000')
            ->assertSee('satu bulan kalender')
            ->assertSee('Riwayat keputusan')
            ->assertSee('setiap jam')
            ->assertSee('jeda bersama')
            ->assertSee('≥72 jam')
            ->assertSee('memenuhi pengingat otomatis')
            ->assertSee('Nilai akhir hanya dapat diisi oleh pembimbing')
            ->assertDontSee('Opsi A');

        $doc = (string) file_get_contents(base_path('docs/PETUNJUK.md'));
        $this->assertStringNotContainsString('Opsi A', $doc);
        $this->assertStringNotContainsString('Nilai akhir hanya pembimbing', $doc);
        preg_match_all('#\.\./public/images/petunjuk/([A-Za-z0-9._-]+)#', $doc, $matches);
        $referenced = array_values(array_unique($matches[1]));
        $this->assertNotEmpty($referenced);
        foreach ($referenced as $image) {
            $this->assertFileExists(public_path('images/petunjuk/'.$image), 'Gambar Petunjuk hilang: '.$image);
        }
    }
}
