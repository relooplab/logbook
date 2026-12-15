<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\Sidang;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\TaCompletionService;
use App\Support\TaCompletion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regresi dari code review tahap penyelesaian: persetujuan pembimbing saat ini,
 * sidang mengulang, unlock saat Selesai, berkas ditolak tanpa perubahan, program nonaktif.
 */
class PenyelesaianReviewFixesTest extends TestCase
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

    private function program(array $roles, string $fase = 'sidang', string $status = MahasiswaTa::STATUS_AKTIF): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->user('mahasiswa', 'Mhs')->id,
            'jenis' => 'ta',
            'fase' => $fase,
            'status_ta' => $status,
            'target_sesi' => 7,
        ], $roles));
    }

    private function approve(MahasiswaTa $ta, array $pembimbing, string $item, string $status = 'pending'): void
    {
        foreach ($pembimbing as $dosen) {
            FinalizationApproval::create([
                'finalization_id' => $ta->finalization->id, 'item' => $item, 'pembimbing_id' => $dosen->id, 'status' => $status,
            ]);
        }
    }

    public function test_persetujuan_pembimbing_lama_tidak_menghitung_item(): void
    {
        $a = $this->user('dosen', 'A');
        $b = $this->user('dosen', 'B');
        $c = $this->user('dosen', 'C');
        $ta = $this->program(['pembimbing_1_id' => $a->id, 'pembimbing_2_id' => $b->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Isi', 'abstrak_status' => 'submitted']);
        foreach ([$a, $b] as $d) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $d->id, 'status' => 'pending']);
        }

        // B (pembimbing 2) menyetujui, lalu diganti C. Persetujuan B tidak boleh dihitung lagi.
        $this->actingAs($b)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('submitted', $f->fresh()->abstrak_status);
        $ta->update(['pembimbing_2_id' => $c->id]);

        $this->actingAs($a)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('submitted', $f->fresh()->abstrak_status, 'C belum menyetujui, item belum boleh approved');

        $this->actingAs($c)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('approved', $f->fresh()->abstrak_status);
    }

    public function test_hasil_sidang_mengulang_tidak_otomatis_selesai(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        \App\Models\SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id, 'jenis' => 'sidang_akhir', 'status' => 'submitted',
            'tanggal' => now()->subDays(10)->toDateString(), 'waktu' => '10:00', 'lokasi' => 'Ruang A',
            'undangan_path' => 'x.pdf', 'undangan_original_name' => 'x.pdf', 'undangan_kepada' => ['pembimbing_1'],
        ]);
        Sidang::create(['mahasiswa_ta_id' => $ta->id, 'mahasiswa_name' => 'Mhs', 'penguji_id' => $p1->id,
            'tanggal' => now()->subDays(3)->toDateString(), 'jenis' => Sidang::JENIS_SIDANG, 'hasil' => Sidang::HASIL_MENGULANG]);

        $f = $ta->finalization()->create(array_merge(array_fill_keys(array_map(fn ($i) => $i.'_status', ThesisFinalization::ITEMS_TA), 'approved'), ['abstrak' => 'Isi', 'abstrak_status' => 'submitted']));
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);

        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $ta->refresh();
        $this->assertSame('sidang', $ta->fase, 'sidang mengulang belum boleh otomatis Selesai');
        $this->assertTrue($ta->sidangTerakhirMengulang());

        // Override manual pun ditolak selama hasil sidang terakhir mengulang.
        $changed = app(TaCompletionService::class)->markSelesai($ta, $p1, MahasiswaTa::SELESAI_DITETAPKAN, 'Coba tetapkan.');
        $this->assertFalse($changed);
        $this->assertSame('sidang', $ta->fresh()->fase);

        $c = TaCompletion::for($ta->fresh());
        $this->assertTrue($c->sidangMengulang);
        $this->assertSame('Sidang perlu diulang', $c->focus['title']);
        $this->assertSame('action', collect($c->steps)->firstWhere('key', 'sidang')['state']);
    }

    public function test_unlock_saat_program_selesai_atau_item_belum_disetujui_ditolak(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'achievement');
        $f = $ta->finalization()->create(['abstrak' => 'Isi', 'abstrak_status' => 'approved', 'keyword' => 'k', 'keyword_status' => 'submitted']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'approved']);

        $this->actingAs($p1)->post(route('finalization.unlock', [$f, 'abstrak']))->assertSessionHasErrors('item');
        $this->assertSame('approved', $f->fresh()->abstrak_status);
        $this->actingAs($p1)->post(route('finalization.unlock', [$f, 'keyword']))->assertSessionHasErrors('item');

        // Program belum Selesai: item approved boleh dibuka, approval kembali pending & alasan dikosongkan.
        $ta2 = $this->program(['pembimbing_1_id' => $p1->id]);
        $g = $ta2->finalization()->create(['abstrak' => 'Isi', 'abstrak_status' => 'approved']);
        FinalizationApproval::create(['finalization_id' => $g->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'approved', 'alasan' => 'lama']);
        $this->actingAs($p1)->post(route('finalization.unlock', [$g, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('draft', $g->fresh()->abstrak_status);
        $this->assertSame('pending', $g->approvals()->first()->status);
        $this->assertNull($g->approvals()->first()->alasan);
    }

    public function test_berkas_ditolak_tanpa_perubahan_tidak_terkirim_ulang(): void
    {
        $p1 = $this->user('dosen');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Isi lama', 'abstrak_status' => 'rejected',
            'keyword' => 'kunci lama', 'keyword_status' => 'draft',
        ]);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'rejected', 'alasan' => 'Kurang lengkap.']);

        // Kirim hanya kata kunci: abstrak yang ditolak dan tidak diubah tetap rejected.
        $this->actingAs($ta->mahasiswa)->post(route('finalization.store', $ta), ['aksi' => 'kirim', 'keyword' => 'kunci baru'])
            ->assertSessionHas('success');
        $f->refresh();
        $this->assertSame('submitted', $f->keyword_status);
        $this->assertSame('rejected', $f->abstrak_status);
        $this->assertSame('rejected', $f->approvals()->where('item', 'abstrak')->first()->status);
        Notification::assertSentTo($p1, ActivityNotification::class, fn ($n) => str_contains($n->message, 'Kata kunci') && ! str_contains($n->message, 'Abstrak'));

        // Setelah abstrak diperbaiki (teks berbeda) dan dikirim, barulah abstrak masuk untuk disetujui ulang.
        $this->actingAs($ta->mahasiswa)->post(route('finalization.store', $ta), ['aksi' => 'kirim', 'abstrak' => 'Isi baru yang diperbaiki'])
            ->assertSessionHas('success');
        $f->refresh();
        $this->assertSame('submitted', $f->abstrak_status);
        $this->assertSame('pending', $f->approvals()->where('item', 'abstrak')->first()->status);
        $this->assertSame('submitted', $f->keyword_status, 'kata kunci yang sudah dikirim tidak ikut berubah');
    }

    public function test_program_nonaktif_tidak_bisa_diubah_lewat_pemilih_fase(): void
    {
        $p1 = $this->user('dosen');
        $nonaktif = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', MahasiswaTa::STATUS_NONAKTIF);

        $this->actingAs($p1)->post(route('mahasiswa-ta.fase', $nonaktif), ['fase' => 'pengumpulan_data'])->assertForbidden();
        $this->actingAs($p1)->post(route('mahasiswa-ta.fase', $nonaktif), ['fase' => 'achievement', 'catatan' => 'Alasan panjang.'])->assertForbidden();
        $this->assertSame('sidang', $nonaktif->fresh()->fase);
    }
}
