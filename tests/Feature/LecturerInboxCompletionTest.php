<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\Sidang;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sisi dosen tahap penyelesaian: kotak masuk (finalisasi & hasil sidang),
 * panel status penyelesaian, dan field alasan pada pemilih fase.
 */
class LecturerInboxCompletionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        Notification::fake();
    }

    private function user(string $role, string $name = 'User'): User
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

    private function program(array $roles, string $fase = 'sidang', string $jenis = 'ta', string $status = 'aktif', ?User $student = null): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => ($student ?? $this->user('mahasiswa', 'Mahasiswa'))->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => $status,
            'target_sesi' => 7,
        ], $roles));
    }

    private function submission(MahasiswaTa $ta, array $attrs = []): SeminarSubmission
    {
        return SeminarSubmission::create($attrs + [
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->subDay()->toDateString(),
            'waktu' => '09:00',
            'undangan_path' => 'x.pdf',
            'undangan_original_name' => 'x.pdf',
            'undangan_kepada' => ['penguji_1'],
        ]);
    }

    public function test_kind_finalisasi_muncul_untuk_pembimbing_dan_hilang_setelah_disetujui(): void
    {
        $p1 = $this->user('dosen', 'Pembimbing Satu');
        $p2 = $this->user('dosen', 'Pembimbing Dua');
        $lain = $this->user('dosen', 'Dosen Lain');
        $student = $this->user('mahasiswa', 'Cronika Angelie');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ], 'sidang', 'ta', 'aktif', $student);

        $finalization = $ta->finalization()->create([
            'abstrak' => 'Abstrak uji',
            'abstrak_status' => 'submitted',
            'keyword' => 'uji',
            'keyword_status' => 'submitted',
        ]);
        foreach (['abstrak', 'keyword'] as $item) {
            FinalizationApproval::create([
                'finalization_id' => $finalization->id,
                'item' => $item,
                'pembimbing_id' => $p1->id,
                'status' => 'pending',
            ]);
        }

        $response = $this->actingAs($p1)->get(route('dashboard'))->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, $response->viewData('inboxCounts')['finalisasi']);
        $this->assertStringContainsString('data-inbox-kind="finalisasi"', $html);
        $this->assertStringContainsString('Finalisasi: '.$student->name, $html);
        $this->assertStringContainsString('2 berkas menunggu persetujuan Anda', $html);
        $this->assertStringContainsString('dikirim ', $html);
        $this->assertStringContainsString('Periksa', $html);
        $this->assertStringContainsString(route('finalization.review').'#finalisasi-'.$finalization->id, $html);

        // Kolom "Menunggu Anda" memakai hitungan yang sama dengan kotak masuk.
        $row = $response->viewData('roster')->firstWhere('ta.id', $ta->id);
        $this->assertSame(1, $row['waiting']['finalisasi']);
        $this->assertSame((int) array_sum($response->viewData('inboxCounts')), (int) array_sum($row['waiting']));

        // Pembimbing kedua (P2) juga harus menyetujui walau baris approval-nya belum ada.
        $p2Response = $this->actingAs($p2)->get(route('dashboard'))->assertOk();
        $this->assertSame(1, $p2Response->viewData('inboxCounts')['finalisasi']);
        $this->assertStringContainsString('2 berkas menunggu persetujuan Anda', $p2Response->getContent());

        // Dosen lain tidak melihat item ini.
        $lainResponse = $this->actingAs($lain)->get(route('dashboard'))->assertOk();
        $this->assertSame(0, $lainResponse->viewData('inboxCounts')['finalisasi']);
        $this->assertStringNotContainsString('data-inbox-kind="finalisasi"', $lainResponse->getContent());

        // Setelah satu pembimbing memutuskan, item langsung approved dan kotak masuk
        // hilang untuk SEMUA dosen terkait (bukan menunggu persetujuan kedua).
        foreach (['abstrak', 'keyword'] as $item) {
            $this->actingAs($p1)->post(route('finalization.approve', [$finalization, $item]))
                ->assertSessionHas('success');
        }
        foreach ([$p1, $p2] as $approver) {
            $after = $this->actingAs($approver)->get(route('dashboard'))->assertOk();
            $this->assertSame(0, $after->viewData('inboxCounts')['finalisasi']);
            $this->assertStringNotContainsString('data-inbox-kind="finalisasi"', $after->getContent());
            $this->assertArrayNotHasKey('finalisasi', $after->viewData('roster')->firstWhere('ta.id', $ta->id)['waiting']);
        }
        // Permintaan usang dari dosen lain ditolak dan tidak mengubah keputusan.
        $this->actingAs($p2)->post(route('finalization.approve', [$finalization, 'abstrak']))
            ->assertSessionHasErrors('item');
        $this->assertSame('approved', $finalization->fresh()->abstrak_status);
    }

    public function test_kind_hasil_sidang_muncul_setelah_tanggal_lewat_dan_hilang_setelah_hasil_dicatat(): void
    {
        $dosen = $this->user('dosen', 'Penguji Satu');
        $student = $this->user('mahasiswa', 'Sidang Mahasiswa');
        $ta = $this->program(['penguji_1_id' => $dosen->id], 'sidang', 'ta', 'aktif', $student);

        $lampau = $this->submission($ta, [
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'tanggal' => now()->subDays(2)->toDateString(),
        ]);
        // Hari ini, masa depan, dan jenis lain tidak dihitung.
        $this->submission($ta, ['jenis' => SeminarSubmission::JENIS_SIDANG, 'tanggal' => now()->toDateString()]);
        $this->submission($ta, ['jenis' => SeminarSubmission::JENIS_SIDANG, 'tanggal' => now()->addDays(3)->toDateString()]);
        $this->submission($ta, ['jenis' => SeminarSubmission::JENIS_PROPOSAL, 'tanggal' => now()->subDays(4)->toDateString()]);

        // Program yang sudah di fase akhir tidak dihitung.
        $selesai = $this->program(['pembimbing_1_id' => $dosen->id], 'achievement', 'ta', 'aktif', $this->user('mahasiswa', 'Sudah Selesai'));
        $this->submission($selesai, [
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'tanggal' => now()->subDays(5)->toDateString(),
        ]);

        $response = $this->actingAs($dosen)->get(route('dashboard'))->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, $response->viewData('inboxCounts')['hasil_sidang']);
        $this->assertStringContainsString('data-inbox-kind="hasil_sidang"', $html);
        $this->assertStringContainsString('Catat hasil sidang: '.$student->name, $html);
        $this->assertStringContainsString('sudah lewat 2 hari, hasil belum dicatat', $html);
        $this->assertStringContainsString(route('dosen-sidang.index', ['submission' => $lampau->id]), $html);

        $row = $response->viewData('roster')->firstWhere('ta.id', $ta->id);
        $this->assertSame(1, $row['waiting']['hasil_sidang']);
        $rosterWaitingTotal = $response->viewData('roster')->sum(fn ($r) => array_sum($r['waiting']));
        $this->assertSame((int) array_sum($response->viewData('inboxCounts')), (int) $rosterWaitingTotal);

        // Catat hasil sidang lewat form dosen-sidang (prefill dari bahan sidang).
        $this->actingAs($dosen)->post(route('dosen-sidang.store'), [
            'submission_id' => $lampau->id,
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => Sidang::JENIS_SIDANG,
            'tanggal' => now()->subDays(2)->toDateString(),
            'hasil' => Sidang::HASIL_LULUS,
            'penguji_id' => $dosen->id,
            'penguji_name' => $dosen->name,
        ])->assertRedirect(route('dosen-sidang.index'));

        $this->assertNotNull($lampau->fresh()->sidang_id);

        $after = $this->actingAs($dosen)->get(route('dashboard'))->assertOk();
        $this->assertSame(0, $after->viewData('inboxCounts')['hasil_sidang']);
        $this->assertStringNotContainsString('data-inbox-kind="hasil_sidang"', $after->getContent());
    }

    public function test_panel_status_penyelesaian_untuk_pembimbing_penguji_dan_mahasiswa_readonly(): void
    {
        $pembimbing = $this->user('dosen', 'Dr. Andi Pratama');
        $penguji = $this->user('dosen', 'Dr. Budi Santoso');
        $lain = $this->user('dosen', 'Dr. Ceri Lain');
        $student = $this->user('mahasiswa', 'Nadia Kusuma');
        $ta = $this->program([
            'pembimbing_1_id' => $pembimbing->id,
            'penguji_1_id' => $penguji->id,
        ], 'sidang', 'ta', 'aktif', $student);

        $finalization = $ta->finalization()->create([
            'abstrak' => 'Isi',
            'abstrak_status' => 'approved',
            'keyword' => 'k',
            'keyword_status' => 'approved',
        ]);

        $htmlPembimbing = $this->actingAs($pembimbing)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-completion-panel', $htmlPembimbing);
        $this->assertStringContainsString('Status penyelesaian', $htmlPembimbing);
        $this->assertStringContainsString('2 dari 5 berkas disetujui', $htmlPembimbing);
        $this->assertStringContainsString(route('finalization.review').'#finalisasi-'.$finalization->id, $htmlPembimbing);
        $this->assertStringContainsString(route('mahasiswa-ta.selesai', $ta), $htmlPembimbing);
        $this->assertStringContainsString('Tetapkan selesai', $htmlPembimbing);

        $htmlPenguji = $this->actingAs($penguji)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-completion-panel', $htmlPenguji);
        $this->assertStringContainsString(route('mahasiswa-ta.selesai', $ta), $htmlPenguji);
        // Penguji bukan pembimbing: tidak diberi tautan ke halaman review finalisasi.
        $this->assertStringNotContainsString(route('finalization.review').'#finalisasi-'.$finalization->id, $htmlPenguji);

        $this->actingAs($lain)->get(route('mahasiswa-ta.show', $ta))->assertForbidden();

        // Mahasiswa pemilik: belum selesai → panel tidak tampil.
        $htmlMahasiswa = $this->actingAs($student)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-completion-panel', $htmlMahasiswa);

        $this->actingAs($pembimbing)->post(route('mahasiswa-ta.selesai', $ta), [
            'catatan' => 'Revisi sudah diserahkan.',
        ])->assertSessionHas('success');
        $this->assertSame('achievement', $ta->fresh()->fase);

        // Mahasiswa pemilik: sudah selesai → info read-only tanpa form.
        $htmlMahasiswaSelesai = $this->actingAs($student)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-completion-panel', $htmlMahasiswaSelesai);
        $this->assertStringContainsString('Selesai sejak', $htmlMahasiswaSelesai);
        $this->assertStringContainsString('Selesai ditetapkan oleh '.$pembimbing->name, $htmlMahasiswaSelesai);
        $this->assertStringContainsString('Revisi sudah diserahkan.', $htmlMahasiswaSelesai);
        $this->assertStringNotContainsString('Batalkan status selesai', $htmlMahasiswaSelesai);
        $this->assertStringNotContainsString(route('mahasiswa-ta.selesai.batal', $ta), $htmlMahasiswaSelesai);

        // Pembimbing/penguji melihat form pembatalan.
        $htmlPembimbingSelesai = $this->actingAs($pembimbing)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Batalkan status selesai', $htmlPembimbingSelesai);
        $this->assertStringContainsString(route('mahasiswa-ta.selesai.batal', $ta), $htmlPembimbingSelesai);

        $this->actingAs($penguji)->delete(route('mahasiswa-ta.selesai.batal', $ta), [
            'catatan' => 'Revisi bab 4 belum lengkap.',
        ])->assertSessionHas('success');
        $this->assertSame('sidang', $ta->fresh()->fase);
    }

    public function test_form_fase_menampilkan_field_catatan_dan_alur_gagal_validasi_jelas(): void
    {
        $pembimbing = $this->user('dosen', 'Dr. Dedi Pembimbing');
        $ta = $this->program(
            ['pembimbing_1_id' => $pembimbing->id],
            'proposal',
            'ta',
            'aktif',
            $this->user('mahasiswa', 'Fajar Uji')
        );

        $html = $this->actingAs($pembimbing)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('data-fase-form', $html);
        $this->assertStringContainsString('Alasan menetapkan selesai', $html);
        $this->assertStringContainsString('name="catatan"', $html);
        $this->assertStringContainsString('data-fase-catatan', $html);
        $this->assertStringContainsString(route('mahasiswa-ta.fase', $ta), $html);

        $this->actingAs($pembimbing)->post(route('mahasiswa-ta.fase', $ta), ['fase' => 'achievement'])
            ->assertSessionHasErrors('catatan');
        $this->assertSame('proposal', $ta->fresh()->fase);

        $errorHtml = $this->actingAs($pembimbing)->get(route('mahasiswa-ta.show', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Tuliskan alasan karena berkas finalisasi belum semuanya disetujui.', $errorHtml);

        $workspaceHtml = $this->actingAs($pembimbing)->get(route('dosen.mahasiswa-saya'))->assertOk()->getContent();
        $this->assertStringContainsString('data-fase-form', $workspaceHtml);
        $this->assertStringContainsString('Alasan menetapkan selesai', $workspaceHtml);
        $this->assertStringContainsString('name="catatan"', $workspaceHtml);

        $this->actingAs($pembimbing)->post(route('mahasiswa-ta.fase', $ta), ['fase' => 'achievement'])
            ->assertSessionHasErrors('catatan');
        $workspaceError = $this->actingAs($pembimbing)->get(route('dosen.mahasiswa-saya'))->assertOk()->getContent();
        $this->assertStringContainsString('Perubahan fase belum tersimpan.', $workspaceError);
        $this->assertStringContainsString('Tuliskan alasan karena berkas finalisasi belum semuanya disetujui.', $workspaceError);

        $this->actingAs($pembimbing)->post(route('mahasiswa-ta.fase', $ta), [
            'fase' => 'achievement',
            'catatan' => 'Berkas fisik sudah diterima prodi.',
        ])->assertSessionHas('success');
        $this->assertSame('achievement', $ta->fresh()->fase);
    }
}
