<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\FinalizationReviewRequested;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Alur finalisasi per berkas: simpan draf, kirim bertahap, persetujuan yang
 * sudah ada tetap tersimpan, notifikasi dua arah, approve-all, review dosen,
 * dan menu sidebar.
 */
class FinalizationFlowTest extends TestCase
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

    private function program(array $roles, string $fase = 'sidang', string $jenis = 'ta', string $status = 'aktif'): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->user('mahasiswa', 'Mhs')->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => $status,
            'target_sesi' => 7,
        ], $roles));
    }

    private function submission(MahasiswaTa $ta, string $jenis = SeminarSubmission::JENIS_SIDANG, string $status = SeminarSubmission::STATUS_SUBMITTED): void
    {
        SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => $jenis,
            'status' => $status,
            'tanggal' => now()->addDays(5),
            'waktu' => '10:00',
            'lokasi' => 'Ruang A',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);
    }

    private function pdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    // ---------------------------------------------------------------- Simpan draf & kirim per berkas

    public function test_simpan_draf_per_berkas_menyimpan_nilai_dan_status_draft(): void
    {
        $ta = $this->program([]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'draft',
                'abstrak' => 'Abstrak awal penelitian.',
                'keyword' => 'emisi, TPA',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $f = $ta->finalization()->firstOrFail();
        $this->assertSame('Abstrak awal penelitian.', $f->abstrak);
        $this->assertSame('emisi, TPA', $f->keyword);
        $this->assertSame('draft', $f->abstrak_status);
        $this->assertSame('draft', $f->keyword_status);
        $this->assertSame('empty', $f->itemState('cover'));
        $this->assertDatabaseCount('finalization_approvals', 0);
        Notification::assertNothingSent();
    }

    public function test_mengganti_berkas_menghapus_berkas_lama_setelah_tersimpan(): void
    {
        $ta = $this->program([]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'draft',
                'cover' => $this->pdf('cover-lama.pdf'),
            ])
            ->assertSessionHas('success');

        $f = $ta->finalization()->firstOrFail();
        $oldPath = $f->cover_path;
        $this->assertNotNull($oldPath);
        Storage::disk('local')->assertExists($oldPath);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'draft',
                'cover' => $this->pdf('cover-baru.pdf'),
            ])
            ->assertSessionHas('success');

        $f->refresh();
        $this->assertNotSame($oldPath, $f->cover_path);
        $this->assertSame('cover-baru.pdf', $f->cover_original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($f->cover_path);
    }

    public function test_kirim_sebagian_hanya_mengirim_item_terisi_dan_notifikasi_pembimbing(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $p2 = $this->user('dosen', 'Dr. Budi');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
                'abstrak' => 'Isi abstrak lengkap.',
                'cover' => $this->pdf('cover.pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $f = $ta->finalization()->firstOrFail();
        $this->assertSame('submitted', $f->abstrak_status);
        $this->assertSame('submitted', $f->cover_status);
        $this->assertSame('draft', $f->keyword_status);
        $this->assertSame('empty', $f->itemState('keyword'));
        $this->assertSame('empty', $f->itemState('full_file'));

        foreach (['abstrak', 'cover'] as $item) {
            foreach ([$p1->id, $p2->id] as $pid) {
                $this->assertDatabaseHas('finalization_approvals', [
                    'finalization_id' => $f->id,
                    'item' => $item,
                    'pembimbing_id' => $pid,
                    'status' => 'pending',
                ]);
            }
        }
        $this->assertDatabaseCount('finalization_approvals', 4);

        $url = route('finalization.review').'#finalisasi-'.$f->id;
        foreach ([$p1, $p2] as $pembimbing) {
            Notification::assertSentTo($pembimbing, FinalizationReviewRequested::class, function ($n) use ($ta, $url) {
                return $n->message === $ta->mahasiswa->name.' mengirim 2 berkas finalisasi untuk disetujui: Abstrak, Cover & lembar pengesahan.'
                    && $n->url === $url
                    && $n->subject === 'Finalisasi menunggu persetujuan';
            });
        }
    }

    public function test_kirim_ulang_item_rejected_tidak_mengubah_item_approved_dan_approvalnya(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak lama',
            'abstrak_status' => 'approved',
            'keyword' => 'kata kunci lama',
            'keyword_status' => 'rejected',
        ]);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'approved']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'keyword', 'pembimbing_id' => $p1->id, 'status' => 'rejected', 'alasan' => 'Kata kunci kurang spesifik.']);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
                'keyword' => 'kata kunci baru',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $f->refresh();
        $this->assertSame('Abstrak lama', $f->abstrak);
        $this->assertSame('approved', $f->abstrak_status);
        $this->assertSame('kata kunci baru', $f->keyword);
        $this->assertSame('submitted', $f->keyword_status);

        $this->assertDatabaseHas('finalization_approvals', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'pembimbing_id' => $p1->id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('finalization_approvals', [
            'finalization_id' => $f->id,
            'item' => 'keyword',
            'pembimbing_id' => $p1->id,
            'status' => 'pending',
            'alasan' => null,
        ]);

        Notification::assertSentTo($p1, FinalizationReviewRequested::class, function ($n) {
            return str_contains($n->message, 'mengirim 1 berkas finalisasi untuk disetujui: Kata kunci.');
        });
    }

    public function test_input_untuk_item_approved_diabaikan(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak terkunci',
            'abstrak_status' => 'approved',
            'cover_path' => 'finalization/lama/cover.pdf',
            'cover_original_name' => 'cover-lama.pdf',
            'cover_status' => 'approved',
        ]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'draft',
                'abstrak' => 'Coba menimpa abstrak',
                'cover' => $this->pdf('cover-baru.pdf'),
            ])
            ->assertRedirect();

        $f->refresh();
        $this->assertSame('Abstrak terkunci', $f->abstrak);
        $this->assertSame('approved', $f->abstrak_status);
        $this->assertSame('finalization/lama/cover.pdf', $f->cover_path);
        $this->assertSame('cover-lama.pdf', $f->cover_original_name);
        $this->assertSame('approved', $f->cover_status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_kirim_gagal_bila_tidak_ada_berkas_yang_bisa_dikirim(): void
    {
        $ta = $this->program(['pembimbing_1_id' => $this->user('dosen')->id]);

        $response = $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), ['aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN)]);

        $response->assertSessionHasErrors('aksi');
        $this->assertSame('Belum ada berkas yang bisa dikirim.', session('errors')->first('aksi'));
        $this->assertDatabaseCount('finalization_approvals', 0);
    }

    // ---------------------------------------------------------------- Notifikasi & persetujuan

    public function test_notifikasi_ke_mahasiswa_saat_item_ditolak(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'submitted',
        ]);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);

        $this->actingAs($p1)
            ->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Abstrak kurang lengkap.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, function ($n) use ($p1, $ta) {
            return $n->message === $p1->name.' meminta perbaikan Abstrak: Abstrak kurang lengkap.'
                && $n->url === route('finalization.index', $ta)
                && $n->subject === 'Berkas finalisasi perlu diperbaiki';
        });
    }

    public function test_approve_item_mengirim_notifikasi_database_saja_bila_belum_semua_approved(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'submitted',
        ]);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);

        $this->actingAs($p1)
            ->post(route('finalization.approve', [$f, 'abstrak']))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $f->fresh()->abstrak_status);
        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, function ($n) use ($p1) {
            return $n->message === 'Abstrak disetujui '.$p1->name.'.'
                && $n->channels === ['database'];
        });
        $this->assertSame('sidang', $ta->fresh()->fase);
    }

    public function test_approve_all_menyetujui_semua_item_dan_selesai_otomatis(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'approved',
            'keyword' => 'K', 'keyword_status' => 'approved',
            'cover_path' => 'f/c.pdf', 'cover_status' => 'approved',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_status' => 'submitted',
            'full_file_path' => 'f/full.pdf', 'full_file_status' => 'submitted',
        ]);
        foreach (['abstrak', 'keyword', 'cover'] as $item) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $p1->id, 'status' => 'approved']);
        }
        foreach (['pengesahan', 'full_file'] as $item) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        }

        $this->actingAs($p1)
            ->post(route('finalization.approve-all', $f))
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertTrue($fresh->allItemsApproved());
        $this->assertSame('approved', $fresh->pengesahan_status);
        $this->assertSame('approved', $fresh->full_file_status);
        $this->assertDatabaseMissing('finalization_approvals', [
            'finalization_id' => $f->id,
            'pembimbing_id' => $p1->id,
            'status' => 'pending',
        ]);

        $taFresh = $ta->fresh();
        $this->assertSame('achievement', $taFresh->fase);
        $this->assertSame(MahasiswaTa::SELESAI_FINALISASI, $taFresh->selesai_cara);
        $this->assertSame($p1->id, $taFresh->selesai_oleh_id);
        $this->assertNotNull($taFresh->selesai_at);

        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, function ($n) {
            return str_contains($n->message, 'Semua berkas finalisasi disetujui');
        });
    }

    // ---------------------------------------------------------------- Halaman review & sidebar

    public function test_halaman_review_hanya_program_milik_dosen_dan_menampilkan_form_tetapkan_selesai(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $p2 = $this->user('dosen', 'Dr. Budi');
        $ta1 = $this->program(['pembimbing_1_id' => $p1->id]);
        $ta2 = $this->program(['pembimbing_1_id' => $p2->id]);
        $f1 = $ta1->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);
        FinalizationApproval::create(['finalization_id' => $f1->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        $ta2->finalization()->create(['abstrak' => 'Abstrak lain', 'abstrak_status' => 'submitted']);

        $response = $this->actingAs($p1)->get(route('finalization.review'));

        $response->assertOk()
            ->assertSee($ta1->mahasiswa->name)
            ->assertSee('id="finalisasi-'.$f1->id.'"', false)
            ->assertSee(route('mahasiswa-ta.selesai', $ta1))
            ->assertSee('Tetapkan selesai')
            ->assertSee('Status penyelesaian')
            ->assertDontSee($ta2->mahasiswa->name);
    }

    public function test_halaman_review_menampilkan_pembatalan_saat_sudah_selesai(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'achievement');
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik sudah diterima.',
        ]);
        $ta->finalization()->create([]);

        $this->actingAs($p1)->get(route('finalization.review'))
            ->assertOk()
            ->assertSee('Selesai sejak')
            ->assertSee('Berkas fisik sudah diterima.')
            ->assertSee(route('mahasiswa-ta.selesai.batal', $ta))
            ->assertSee('Batalkan status selesai');
    }

    public function test_menu_sidebar_mahasiswa_muncul_hanya_saat_tahap_penyelesaian(): void
    {
        $ta = $this->program([], 'sidang');

        $html = $this->actingAs($ta->mahasiswa)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringNotContainsString('Finalisasi Tugas Akhir', $sidebar);

        $this->submission($ta);
        $ta->finalization()->updateOrCreate([], ['abstrak' => 'Isi', 'abstrak_status' => 'rejected']);

        $html = $this->actingAs($ta->mahasiswa)->get(route('finalization.index', $ta))->assertOk()->getContent();
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringContainsString('href="'.route('finalization.index', $ta).'"', $sidebar);
        $this->assertStringContainsString('Finalisasi Tugas Akhir', $sidebar);
        $this->assertMatchesRegularExpression('/'.preg_quote(route('finalization.index', $ta), '/').'".*?Finalisasi Tugas Akhir.*?>\s*1\s*</s', $sidebar);
    }

    public function test_badge_dosen_sesuai_jumlah_item_menunggu(): void
    {
        $p1 = $this->user('dosen', 'Dr. Sarah');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'submitted',
            'cover_path' => 'f/c.pdf', 'cover_status' => 'submitted',
            'keyword' => 'K', 'keyword_status' => 'draft',
        ]);
        foreach (['abstrak', 'cover', 'keyword'] as $item) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        }

        $html = $this->actingAs($p1)->get(route('finalization.review'))->assertOk()->getContent();
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringContainsString('href="'.route('finalization.review').'"', $sidebar);
        $this->assertStringContainsString('Finalisasi', $sidebar);
        // Badge = jumlah mahasiswa yang berkasnya menunggu (sama dengan pil "Finalisasi" di kotak masuk).
        $this->assertMatchesRegularExpression('/'.preg_quote(route('finalization.review'), '/').'".*?Finalisasi.*?>\s*1\s*</s', $sidebar);
    }
}
