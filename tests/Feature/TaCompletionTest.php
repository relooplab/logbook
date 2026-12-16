<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Penetapan status Selesai: otomatis lewat finalisasi, atau oleh pembimbing/penguji.
 */
class TaCompletionTest extends TestCase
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

    public function test_pembimbing_dan_penguji_bisa_menetapkan_selesai_dengan_alasan(): void
    {
        foreach (['pembimbing_1_id', 'pembimbing_2_id', 'penguji_1_id', 'penguji_2_id'] as $role) {
            $dosen = $this->user('dosen', 'Dosen');
            $ta = $this->program([$role => $dosen->id]);

            $this->actingAs($dosen)->post(route('mahasiswa-ta.selesai', $ta))->assertSessionHasErrors('catatan');
            $this->assertSame('sidang', $ta->fresh()->fase);

            $this->actingAs($dosen)->post(route('mahasiswa-ta.selesai', $ta), ['catatan' => 'Revisi sudah diperiksa saat sidang.'])
                ->assertRedirect()->assertSessionHas('success');

            $fresh = $ta->fresh();
            $this->assertSame('achievement', $fresh->fase, $role);
            $this->assertSame(MahasiswaTa::SELESAI_DITETAPKAN, $fresh->selesai_cara);
            $this->assertSame($dosen->id, $fresh->selesai_oleh_id);
            $this->assertNotNull($fresh->selesai_at);
            Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, fn ($n) => str_contains($n->message, 'ditetapkan selesai oleh '.$dosen->name));
        }
    }

    public function test_alasan_opsional_bila_finalisasi_sudah_lengkap(): void
    {
        $dosen = $this->user('dosen');
        $ta = $this->program(['penguji_1_id' => $dosen->id]);
        $ta->finalization()->create(array_fill_keys(array_map(fn ($i) => $i.'_status', ThesisFinalization::ITEMS_TA), 'approved'));

        $this->actingAs($dosen)->post(route('mahasiswa-ta.selesai', $ta))->assertSessionHas('success');
        $this->assertSame('achievement', $ta->fresh()->fase);
    }

    public function test_dosen_lain_mahasiswa_dan_program_nonaktif_ditolak(): void
    {
        $dosen = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $dosen->id]);
        $payload = ['catatan' => 'Alasan yang cukup panjang.'];

        $this->actingAs($this->user('dosen'))->post(route('mahasiswa-ta.selesai', $ta), $payload)->assertForbidden();
        $this->actingAs($ta->mahasiswa)->post(route('mahasiswa-ta.selesai', $ta), $payload)->assertForbidden();

        $nonaktif = $this->program(['pembimbing_1_id' => $dosen->id], 'sidang', 'ta', MahasiswaTa::STATUS_NONAKTIF);
        $this->actingAs($dosen)->post(route('mahasiswa-ta.selesai', $nonaktif), $payload)->assertForbidden();

        $this->assertSame('sidang', $ta->fresh()->fase);
        $this->assertSame('sidang', $nonaktif->fresh()->fase);
    }

    public function test_pembimbing_atau_penguji_bisa_membatalkan_status_selesai(): void
    {
        $p1 = $this->user('dosen');
        $penguji = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $penguji->id]);

        $this->actingAs($p1)->post(route('mahasiswa-ta.selesai', $ta), ['catatan' => 'Sidang lulus tanpa revisi.']);
        $this->assertSame('achievement', $ta->fresh()->fase);

        // Penguji (dosen lain) boleh membatalkan penetapan pembimbing.
        $this->actingAs($penguji)->delete(route('mahasiswa-ta.selesai.batal', $ta), ['catatan' => 'Revisi bab 4 belum diserahkan.'])
            ->assertSessionHas('success');
        $fresh = $ta->fresh();
        $this->assertSame('sidang', $fresh->fase);
        $this->assertNull($fresh->selesai_at);
        $this->assertNull($fresh->selesai_oleh_id);
        $this->assertNull($fresh->selesai_cara);
        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, fn ($n) => str_contains($n->message, 'dibatalkan oleh '.$penguji->name));

        $this->actingAs($this->user('dosen'))->delete(route('mahasiswa-ta.selesai.batal', $ta))->assertForbidden();
    }

    public function test_kp_kembali_ke_seminar_kp_saat_dibatalkan(): void
    {
        $dosen = $this->user('dosen');
        $kp = $this->program(['pembimbing_1_id' => $dosen->id], 'seminar_kp', 'kp');

        $this->actingAs($dosen)->post(route('mahasiswa-ta.selesai', $kp), ['catatan' => 'Laporan KP sudah diterima.'])->assertSessionHas('success');
        $this->assertSame('selesai', $kp->fresh()->fase);

        $this->actingAs($dosen)->delete(route('mahasiswa-ta.selesai.batal', $kp))->assertSessionHas('success');
        $this->assertSame('seminar_kp', $kp->fresh()->fase);
    }

    public function test_persetujuan_item_terakhir_menandai_selesai_otomatis(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $statuses = array_fill_keys(array_map(fn ($i) => $i.'_status', ThesisFinalization::ITEMS_TA), 'approved');
        $statuses['full_file_status'] = 'submitted';
        $finalization = $ta->finalization()->create($statuses + ['full_file_path' => 'x.pdf']);
        FinalizationApproval::create(['finalization_id' => $finalization->id, 'item' => 'full_file', 'pembimbing_id' => $p1->id, 'status' => 'pending']);

        $this->actingAs($p1)->post(route('finalization.approve', [$finalization, 'full_file']))->assertSessionHas('success');

        $fresh = $ta->fresh();
        $this->assertSame('achievement', $fresh->fase);
        $this->assertSame(MahasiswaTa::SELESAI_FINALISASI, $fresh->selesai_cara);
        $this->assertSame($p1->id, $fresh->selesai_oleh_id);
        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, fn ($n) => str_contains($n->message, 'Semua berkas finalisasi disetujui'));
    }

    public function test_item_belum_dikirim_tidak_bisa_disetujui_atau_ditolak(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Draf', 'abstrak_status' => 'draft', 'keyword_status' => 'approved']);

        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHasErrors('item');
        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'cover']))->assertSessionHasErrors('item');
        $this->actingAs($p1)->post(route('finalization.reject', [$f, 'keyword']), ['alasan' => 'Kata kunci kurang.'])->assertSessionHasErrors('item');

        $f->refresh();
        $this->assertSame('draft', $f->abstrak_status);
        $this->assertSame('draft', $f->cover_status);
        $this->assertSame('approved', $f->keyword_status);
    }

    public function test_selesai_otomatis_juga_saat_bahan_sidang_dikirim_lebih_awal(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'draft_sidang');
        $this->submission($ta, \App\Models\SeminarSubmission::JENIS_SIDANG, \App\Models\SeminarSubmission::STATUS_SUBMITTED);
        $statuses = array_fill_keys(array_map(fn ($i) => $i.'_status', ThesisFinalization::ITEMS_TA), 'approved');
        $statuses['abstrak_status'] = 'submitted';
        $f = $ta->finalization()->create($statuses + ['abstrak' => 'Isi']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);

        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('achievement', $ta->fresh()->fase);

        // Tanpa bahan sidang (bukan tahap penyelesaian) fase tidak dilompati.
        $early = $this->program(['pembimbing_1_id' => $p1->id], 'proposal');
        $g = $early->finalization()->create($statuses + ['abstrak' => 'Isi']);
        FinalizationApproval::create(['finalization_id' => $g->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        $this->actingAs($p1)->post(route('finalization.approve', [$g, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('proposal', $early->fresh()->fase);
    }

    private function submission(MahasiswaTa $ta, string $jenis, string $status): void
    {
        \App\Models\SeminarSubmission::create([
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

    public function test_tahap_penyelesaian_dimulai_setelah_bahan_sidang_dikirim(): void
    {
        $ta = $this->program([], 'sidang');
        $this->assertFalse($ta->inCompletionStage(), 'fase sidang tanpa bahan belum tahap penyelesaian');

        $this->submission($ta, \App\Models\SeminarSubmission::JENIS_SIDANG, \App\Models\SeminarSubmission::STATUS_DRAFT);
        $this->assertFalse($ta->inCompletionStage(), 'draf bahan belum dihitung');

        $this->submission($ta, \App\Models\SeminarSubmission::JENIS_SIDANG, \App\Models\SeminarSubmission::STATUS_SUBMITTED);
        $this->assertTrue($ta->inCompletionStage());

        // Bahan seminar hasil tidak memicu tahap penyelesaian.
        $lain = $this->program([], 'seminar_hasil');
        $this->submission($lain, \App\Models\SeminarSubmission::JENIS_SEMINAR_HASIL, \App\Models\SeminarSubmission::STATUS_SUBMITTED);
        $this->assertFalse($lain->inCompletionStage());

        // Baris Sidang (mis. dibuat dosen untuk jadwal lain) tidak memicu tahap penyelesaian
        // selama bahan sidang belum dikirim.
        $penguji = $this->user('dosen');
        $punyaSidang = $this->program([], 'proposal');
        \App\Models\Sidang::create(['mahasiswa_ta_id' => $punyaSidang->id, 'mahasiswa_name' => 'Mhs', 'penguji_id' => $penguji->id, 'tanggal' => now()->addDays(7)->toDateString(), 'jenis' => \App\Models\Sidang::JENIS_SIDANG]);
        $this->assertFalse($punyaSidang->inCompletionStage());

        $this->assertTrue($this->program([], 'achievement')->inCompletionStage());
        $this->assertFalse($this->program([], 'achievement', 'ta', MahasiswaTa::STATUS_NONAKTIF)->inCompletionStage());

        $kp = $this->program([], 'seminar_kp', 'kp');
        $this->submission($kp, \App\Models\SeminarSubmission::JENIS_SEMINAR_KP, \App\Models\SeminarSubmission::STATUS_SUBMITTED);
        $this->assertTrue($kp->inCompletionStage());
    }

    public function test_item_menunggu_dosen_mengikuti_kontrak_status_dan_approval(): void
    {
        // Pembimbing yang diganti setelah berkas dikirim: belum punya baris approval → tetap menunggu.
        $lama = $this->user('dosen');
        $baru = $this->user('dosen');
        $ganti = $this->program(['pembimbing_1_id' => $lama->id]);
        $g = $ganti->finalization()->create(['abstrak' => 'Isi', 'abstrak_status' => 'submitted']);
        FinalizationApproval::create(['finalization_id' => $g->id, 'item' => 'abstrak', 'pembimbing_id' => $lama->id, 'status' => 'pending']);
        $ganti->update(['pembimbing_1_id' => $baru->id]);
        $g = $g->fresh(['approvals', 'mahasiswaTa']);
        $this->assertSame(['abstrak'], $g->itemsAwaiting($baru));
        $this->assertSame([], $g->itemsAwaiting($lama), 'mantan pembimbing tidak lagi menunggu');
        $this->assertSame([$baru->id], $g->pendingDosenFor('abstrak')->pluck('id')->all());
        $this->assertCount(1, ThesisFinalization::awaitingFor($baru));
        $this->actingAs($baru)->post(route('finalization.approve', [$g, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('approved', $g->fresh()->abstrak_status);

        $p1 = $this->user('dosen');
        $p2 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Isi', 'abstrak_status' => 'submitted', 'keyword_status' => 'submitted', 'cover_status' => 'rejected']);
        foreach (['abstrak', 'keyword', 'cover'] as $item) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        }
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p2->id, 'status' => 'approved']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'keyword', 'pembimbing_id' => $p2->id, 'status' => 'pending']);

        $f->load('approvals');
        // cover ditolak (bukan submitted) → tidak menunggu siapa pun.
        $this->assertSame(['abstrak', 'keyword'], $f->itemsAwaiting($p1));
        $this->assertSame(['keyword'], $f->itemsAwaiting($p2));
        $this->assertSame('submitted', $f->itemState('abstrak'));
        $this->assertSame('empty', $f->itemState('pengesahan'));
        $this->assertSame(['submitted' => 2, 'rejected' => 1, 'empty' => 2], $f->stateCounts());

        $rows = ThesisFinalization::awaitingFor($p1);
        $this->assertCount(1, $rows);
        $this->assertSame(['abstrak', 'keyword'], $rows[0]['items']);
        $this->assertCount(0, ThesisFinalization::awaitingFor($this->user('dosen')));
    }
}
