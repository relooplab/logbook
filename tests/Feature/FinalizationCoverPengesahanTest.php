<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cover dan lembar pengesahan diunggah sebagai satu PDF (4 berkas TA), dengan
 * penjelasan singkat per berkas. Data lama dengan pengesahan terpisah digabung lewat migrasi.
 */
class FinalizationCoverPengesahanTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Notification::fake();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->student = $this->user('mahasiswa');
        $this->dosen = $this->user('dosen');
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Uji', 'email' => uniqid($role).'@example.test',
            'password' => bcrypt('password'), 'registration_status' => 'verified',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(array $attrs = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->student->id, 'jenis' => MahasiswaTa::JENIS_TA, 'fase' => 'sidang',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'pembimbing_1_id' => $this->dosen->id,
        ], $attrs));
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 50, 'application/pdf');
    }

    private function page(MahasiswaTa $ta): string
    {
        return $this->actingAs($this->student)->get(route('finalization.index', $ta))->assertOk()->getContent();
    }

    public function test_form_ta_baru_punya_empat_berkas_dengan_penjelasan(): void
    {
        $html = $this->page($this->program());

        $this->assertStringContainsString('0 dari 4 disetujui', $html);
        $this->assertStringContainsString('Cover &amp; lembar pengesahan', $html);
        $this->assertStringNotContainsString('name="pengesahan"', $html);
        $this->assertSame(4, substr_count($html, 'data-final-help'));
        foreach (['abstrak', 'keyword', 'cover', 'full_file'] as $item) {
            $this->assertStringContainsString('id="finalisasi-help-'.$item.'"', $html);
            $this->assertStringContainsString('aria-describedby="finalisasi-help-'.$item.'"', $html);
        }
        $this->assertStringContainsString('lembar pengesahan yang sudah ditandatangani', $html);
        $this->assertStringContainsString('siap dijilid (camera-ready)', $html);
        $this->assertStringNotContainsString('Cukup satu keputusan', $html);
        $this->assertStringNotContainsString('termasuk perbaikan pasca-sidang', $html);
    }

    public function test_empat_persetujuan_membuat_ta_selesai(): void
    {
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'abstrak' => 'Isi abstrak', 'keyword' => 'TPA, metana',
            'cover' => $this->pdf('cover-pengesahan.pdf'), 'full_file' => $this->pdf('naskah.pdf'),
        ])->assertSessionHasNoErrors();
        $f = $ta->finalization()->firstOrFail();

        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertOk()
            ->assertSee('Cover & lembar pengesahan (PDF)')->assertSee('0 dari 4 berkas disetujui');
        $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, 'pengesahan']))->assertNotFound();
        foreach (['abstrak', 'keyword', 'cover'] as $item) {
            $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, $item]))->assertSessionHasNoErrors();
        }
        $this->assertSame('sidang', $ta->fresh()->fase);
        $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, 'full_file']))->assertSessionHasNoErrors();
        $this->assertSame('achievement', $ta->fresh()->fase);
        // Setelah Selesai, ajakan mengunggah tidak lagi relevan.
        $this->assertStringNotContainsString('data-final-intro', $this->page($ta->fresh()));
    }

    public function test_formulir_lama_dengan_pengesahan_terpisah_ditolak_dengan_petunjuk(): void
    {
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'cover' => $this->pdf('cover.pdf'), 'pengesahan' => $this->pdf('pengesahan.pdf'),
        ])->assertSessionHasErrors('cover');

        $this->assertNull($ta->finalization()->first()?->cover_path);
    }

    /** Data dua berkas terpisah sebelum migrasi penggabungan. */
    private function dataLama(MahasiswaTa $ta, string $cover, string $pengesahan): ThesisFinalization
    {
        $f = $ta->finalization()->create([
            'cover_path' => 'f/c.pdf', 'cover_status' => $cover, 'cover_submitted_at' => '2026-12-20 08:00:00',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_original_name' => 'Pengesahan.pdf',
            'pengesahan_status' => $pengesahan, 'pengesahan_submitted_at' => '2026-12-21 08:00:00',
            'cover_first_approved_at' => $cover === 'approved' ? '2026-12-22 08:00:00' : null,
            'cover_approved_by_id' => $cover === 'approved' ? $this->dosen->id : null,
            'pengesahan_first_approved_at' => $pengesahan === 'approved' ? '2026-12-23 08:00:00' : null,
            'pengesahan_approved_by_id' => $pengesahan === 'approved' ? $this->dosen->id : null,
        ]);
        foreach (['cover' => $cover, 'pengesahan' => $pengesahan] as $item => $status) {
            if ($status !== 'draft') {
                FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $this->dosen->id, 'status' => $status === 'submitted' ? 'pending' : $status]);
            }
        }
        Storage::disk('local')->put('f/c.pdf', 'COVER');
        Storage::disk('local')->put('f/p.pdf', 'PENGESAHAN');

        return $f;
    }

    private function gabungkan(): void
    {
        (require database_path('migrations/2027_01_01_000100_merge_pengesahan_into_cover_finalization.php'))->up();
    }

    public function test_migrasi_menggabungkan_status_data_lama(): void
    {
        $kasus = [
            ['approved', 'approved', 'approved'], ['approved', 'rejected', 'rejected'], ['rejected', 'approved', 'rejected'],
            ['approved', 'submitted', 'submitted'], ['submitted', 'rejected', 'rejected'], ['approved', 'draft', 'draft'],
        ];
        $rows = [];
        foreach ($kasus as [$c, $p, $hasil]) {
            $rows[] = [$this->dataLama($this->program(['user_id' => $this->user('mahasiswa')->id]), $c, $p), $hasil];
        }
        $baru = $this->program()->finalization()->create(['cover_path' => 'x.pdf', 'cover_status' => 'submitted']);

        $this->gabungkan();

        foreach ($rows as [$f, $hasil]) {
            $f = $f->fresh();
            $this->assertSame($hasil, $f->cover_status);
            $this->assertSame('draft', $f->pengesahan_status);
            $this->assertSame('f/p.pdf', $f->pengesahan_path);
            $this->assertSame(0, $f->approvals()->where('item', 'pengesahan')->count());
            $this->assertSame($hasil === 'draft' ? 0 : 1, $f->approvals()->count());
            $this->assertSame($hasil === 'approved' ? $this->dosen->id : null, $f->cover_approved_by_id);
            if ($hasil === 'submitted') {
                $this->assertSame(['cover'], $f->itemsAwaiting($this->dosen));
            }
            if ($hasil === 'approved') {
                $this->assertSame('2026-12-23 08:00:00', $f->cover_first_approved_at->toDateTimeString());
            }
        }
        $this->assertSame('submitted', $baru->fresh()->cover_status);
    }

    public function test_data_lama_yang_ditolak_diganti_satu_pdf_gabungan(): void
    {
        $ta = $this->program();
        $f = $this->dataLama($ta, 'approved', 'rejected');
        \App\Models\FinalizationDecision::create(['finalization_id' => $f->id, 'item' => 'pengesahan', 'user_id' => $this->dosen->id, 'action' => 'rejected', 'alasan' => 'Tanda tangan penguji belum ada.']);
        $this->gabungkan();

        $html = $this->page($ta);
        $this->assertStringContainsString('0 dari 4 disetujui', $html);
        $this->assertStringNotContainsString('name="pengesahan"', $html);
        $this->assertStringContainsString('Tanda tangan penguji belum ada.', $html);
        $this->assertStringContainsString('data-legacy-pengesahan-help', $html);
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertOk()->assertSee('Lembar pengesahan: Pengesahan.pdf');
        $this->actingAs($this->dosen)->get(route('finalization.file', [$f, 'pengesahan']))->assertOk();
        $this->actingAs($this->user('dosen'))->get(route('finalization.file', [$f, 'pengesahan']))->assertForbidden();

        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(ThesisFinalization::PERNYATAAN), 'cover' => $this->pdf('gabungan.pdf'),
        ])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame('submitted', $f->cover_status);
        $this->assertSame('gabungan.pdf', $f->cover_original_name);
        $this->assertNull($f->pengesahan_path);
        Storage::disk('local')->assertMissing(['f/c.pdf', 'f/p.pdf']);
        $this->actingAs($this->dosen)->get(route('finalization.file', [$f, 'pengesahan']))->assertNotFound();
    }

    public function test_tiap_kotak_berkas_berjudul_saat_kosong_maupun_terisi(): void
    {
        $ta = $this->program();
        $judul = fn (string $html) => preg_match_all('#data-final-item-title>\s*([^<]+?)\s*</h3>#', $html, $m) ? $m[1] : [];
        $harapan = ['Cover &amp; lembar pengesahan', 'Naskah lengkap'];

        $this->assertSame($harapan, $judul($this->page($ta)));

        $f = $ta->finalization()->firstOrFail();
        foreach (['submitted', 'rejected', 'approved'] as $status) {
            $f->update([
                'cover_path' => 'f/c.pdf', 'cover_status' => $status,
                'full_file_path' => 'f/f.pdf', 'full_file_status' => $status,
            ]);
            $this->assertSame($harapan, $judul($this->page($ta)), $status);
        }

        $kp = $this->program(['user_id' => $this->user('mahasiswa')->id, 'jenis' => 'kp', 'fase' => 'seminar_kp']);
        $html = $this->actingAs($kp->mahasiswa)->get(route('finalization.index', $kp))->assertOk()->getContent();
        $this->assertSame(['Laporan KP lengkap'], $judul($html));
    }

    public function test_kp_tetap_satu_berkas_dengan_penjelasan_kp(): void
    {
        $html = $this->page($this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']));

        $this->assertStringContainsString('0 dari 1 disetujui', $html);
        $this->assertStringContainsString('Laporan KP final', $html);
        $this->assertStringNotContainsString('name="cover"', $html);
    }

    public function test_kirim_ditolak_server_bila_checklist_belum_lengkap(): void
    {
        $ta = $this->program();
        $kurang = array_diff(array_keys(ThesisFinalization::PERNYATAAN), ['bersih']);
        foreach ([[], ['pernyataan' => $kurang], ['pernyataan' => [['revisi']]]] as $extra) {
            $this->actingAs($this->student)->post(route('finalization.store', $ta), ['abstrak' => 'Isi'] + ['aksi' => 'kirim'] + $extra)
                ->assertSessionHasErrors('pernyataan');
        }
        $this->assertNull($ta->finalization()->first());
        Notification::assertNothingSent();
    }

    public function test_draf_tanpa_checklist_dan_waktu_pernyataan_terlihat_dosen(): void
    {
        $this->travelTo('2026-12-25 05:30:00');
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), ['aksi' => 'draft', 'abstrak' => 'Isi'])->assertSessionHasNoErrors();
        $f = $ta->finalization()->firstOrFail();
        $this->assertNull($f->siap_jilid_at);
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertDontSee('Mahasiswa menyatakan siap dijilid');

        $kirim = ['aksi' => 'kirim', 'pernyataan' => array_keys(ThesisFinalization::PERNYATAAN)];
        $this->actingAs($this->student)->post(route('finalization.store', $ta), $kirim)->assertSessionHasNoErrors();
        $this->assertTrue($f->fresh()->siap_jilid_at->equalTo(now()));
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertSee('Mahasiswa menyatakan siap dijilid · 25 Des 2026');

        // Kirim ulang setelah ditolak: checklist diminta lagi dan waktunya diperbarui.
        $this->actingAs($this->dosen)->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Masih draf mentah.'])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), ['aksi' => 'kirim'] + ['abstrak' => 'Isi final'])->assertSessionHasErrors('pernyataan');
        $this->actingAs($this->student)->post(route('finalization.store', $ta), $kirim + ['abstrak' => 'Isi final'])->assertSessionHasNoErrors();
        $this->assertTrue($f->fresh()->siap_jilid_at->equalTo(now()));
    }

    public function test_checklist_wajib_sama_untuk_ta_dan_kp(): void
    {
        $html = $this->page($this->program());
        $this->assertSame(4, substr_count($html, 'name="pernyataan[]"'));
        $this->assertMatchesRegularExpression('/value="draft" formnovalidate/', $html);

        $kp = $this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']);
        $html = $this->page($kp);
        $this->assertSame(4, substr_count($html, 'name="pernyataan[]"'));
        $this->assertStringContainsString('Lembar pengesahan sudah ditandatangani lengkap', $html);

        $kirim = fn (array $pernyataan) => $this->actingAs($this->student)->post(route('finalization.store', $kp), [
            'aksi' => 'kirim', 'pernyataan' => $pernyataan, 'full_file' => $this->pdf('kp.pdf'),
        ]);
        $kirim(['revisi', 'bersih', 'siap_jilid'])->assertSessionHasErrors('pernyataan');
        $this->assertSame('draft', $kp->finalization()->first()->full_file_status);
        $kirim(array_keys(ThesisFinalization::PERNYATAAN))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $kp->finalization()->first()->full_file_status);
    }

    public function test_batas_ukuran_cover_15_mb_dan_file_lengkap_75_mb(): void
    {
        $ta = $this->program();
        $html = $this->page($ta);
        $this->assertStringContainsString('Cover &amp; lembar pengesahan', $html);
        $this->assertStringContainsString('Naskah lengkap', $html);
        $this->assertStringContainsString('PDF · Maks. 15 MB', $html);
        $this->assertStringContainsString('PDF · Maks. 75 MB', $html);

        $kirim = fn (string $item, int $kb) => $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'draft', $item => UploadedFile::fake()->create($item.'.pdf', $kb, 'application/pdf'),
        ]);
        $kirim('cover', 15 * 1024 + 1)->assertSessionHasErrors('cover');
        $kirim('full_file', 75 * 1024 + 1)->assertSessionHasErrors('full_file');
        $kirim('cover', 15 * 1024)->assertSessionHasNoErrors();
        $kirim('full_file', 75 * 1024)->assertSessionHasNoErrors();
    }

    public function test_berkas_ditolak_kotak_unggah_kosong_dan_tombol_perbaharui_file(): void
    {
        $ta = $this->program();
        $f = $ta->finalization()->create([
            'cover_path' => 'f/c.pdf', 'cover_original_name' => 'Cover-Lama.pdf', 'cover_status' => 'rejected',
            'full_file_path' => 'f/f.pdf', 'full_file_original_name' => 'Naskah-Lama.pdf', 'full_file_status' => 'rejected',
        ]);
        foreach (['cover', 'full_file'] as $item) {
            \App\Models\FinalizationDecision::create([
                'finalization_id' => $f->id, 'item' => $item, 'user_id' => $this->dosen->id,
                'action' => \App\Models\FinalizationDecision::ACTION_REJECTED, 'alasan' => 'Belum lengkap.',
            ]);
        }

        $html = $this->page($ta);

        // Ditolak = kotak unggah dikosongkan dan tombol jadi Perbarui file; berkas lama
        // tetap dapat dibuka lewat baris "Berkas yang ditolak".
        $this->assertSame(2, substr_count($html, 'Belum ada berkas pengganti'));
        $this->assertSame(2, substr_count($html, '>Perbarui file</label>'));
        $this->assertSame(2, substr_count($html, 'data-final-pick-rest="Perbarui file"'));
        $this->assertStringContainsString('Berkas yang ditolak:', $html);
        $this->assertStringContainsString('Cover-Lama.pdf', $html);
        $this->assertStringContainsString('Naskah-Lama.pdf', $html);
        $this->assertStringNotContainsString('data-final-file-info', $html);
        $this->assertStringNotContainsString('>Pilih file</label>', $html);
    }

    public function test_berkas_kosong_tetap_menawarkan_pilih_file_bukan_perbaharui(): void
    {
        $html = $this->page($this->program());

        $this->assertStringNotContainsString('Perbarui file', $html);
        $this->assertStringNotContainsString('Berkas yang ditolak', $html);
        $this->assertSame(2, substr_count($html, '>Pilih file</label>'));
    }

    public function test_bantuan_cover_tanpa_kata_berurutan(): void
    {
        $html = $this->page($this->program());

        $this->assertStringContainsString('Satu PDF berisi halaman sampul dan lembar pengesahan yang sudah ditandatangani.', $html);
        $this->assertStringNotContainsString('berurutan', $html);
    }
}
