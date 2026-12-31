<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\Sidang;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Services\TaCompletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Kontrak "Meja Periksa" halaman review finalisasi (Kontrak 1-6):
 * draf tertutup, daftar berkas, panel keputusan, konfirmasi, old('_form'),
 * dan navigasi/tautan.
 */
class FinalizationMejaPeriksaTest extends TestCase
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

    private function program(User $student, array $roles = [], string $fase = 'sidang', string $jenis = MahasiswaTa::JENIS_TA): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $student->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'judul_ta' => 'Judul Uji Meja Periksa',
            'target_sesi' => 7,
        ], $roles));
    }

    private function pdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 40, 'application/pdf');
    }

    private function reviewHtml(User $dosen): string
    {
        return $this->actingAs($dosen)->get(route('finalization.review'))->assertOk()->getContent();
    }

    private function xpath(string $html): \DOMXPath
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($doc);
    }

    private function attrs(array $states, array $names = []): array
    {
        $attrs = [];
        foreach ($states as $item => $state) {
            $attrs[$item.'_status'] = $state;
            if (in_array($item, ThesisFinalization::FILE_ITEMS, true)) {
                $attrs[$item.'_path'] = 'finalization/uji/'.$item.'.pdf';
                $attrs[$item.'_original_name'] = $names[$item] ?? ($item.'.pdf');
            } else {
                $attrs[$item] = $names[$item] ?? ('Isi '.$item);
            }
        }

        return $attrs;
    }

    private function pendingApprovals(ThesisFinalization $f, array $items, User $dosen): void
    {
        foreach ($items as $item) {
            FinalizationApproval::create([
                'finalization_id' => $f->id,
                'item' => $item,
                'pembimbing_id' => $dosen->id,
                'status' => 'pending',
            ]);
        }
    }

    // ---------------------------------------------------------------- Kontrak 1: draf tertutup

    public function test_draf_tertutup_di_halaman_review_dan_riwayat_tetap_tampil(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Mhs Draf Rahasia');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'RAHASIA-ABSTRAK-DRAF',
            'abstrak_status' => 'draft',
            'keyword' => 'RAHASIA-KATA-KUNCI',
            'keyword_status' => 'draft',
            'cover_path' => 'finalization/rahasia/cover.pdf',
            'cover_original_name' => 'RAHASIA-COVER.pdf',
            'cover_status' => 'draft',
            'full_file_path' => 'finalization/rahasia/full.pdf',
            'full_file_original_name' => 'RAHASIA-FULL.pdf',
            'full_file_status' => 'draft',
        ]);
        FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $p1->id,
            'action' => FinalizationDecision::ACTION_REJECTED,
            'alasan' => 'Riwayat draf lama tetap tampil.',
        ]);
        $f->setAttribute('abstrak_status', null);
        $this->assertTrue($f->isDraft('abstrak'), 'status null harus dianggap draf oleh method bersama.');
        $f->setAttribute('abstrak_status', 'draft');

        $html = $this->reviewHtml($p1);

        foreach (['RAHASIA-ABSTRAK-DRAF', 'RAHASIA-KATA-KUNCI', 'RAHASIA-COVER.pdf', 'RAHASIA-FULL.pdf', 'finalization/rahasia'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringNotContainsString(route('finalization.file', [$f, 'cover']), $html);
        $this->assertStringNotContainsString(route('finalization.file', [$f, 'full_file']), $html);
        $this->assertStringNotContainsString('Lihat isi', $html);
        $this->assertStringContainsString('Belum dikirim', $html);
        $this->assertStringContainsString('data-review-chip="draft"', $html);
        $this->assertStringContainsString('Belum ada yang perlu diputuskan.', $html);
        $this->assertStringContainsString('Riwayat keputusan', $html);
        $this->assertStringContainsString('Riwayat draf lama tetap tampil.', $html);
    }

    public function test_file_draf_403_untuk_dosen_tetapi_tetap_terbuka_untuk_mahasiswa_dan_admin(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Mhs Anggota');
        $admin = $this->user('admin', 'Admin Berwenang');
        $admin->institution_id = null;
        $admin->save();
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([
            'cover_path' => 'finalization/uji/draf-cover.pdf',
            'cover_original_name' => 'draf-cover.pdf',
            'cover_status' => 'draft',
            'full_file_path' => 'finalization/uji/draf-full.pdf',
            'full_file_original_name' => 'draf-full.pdf',
            'full_file_status' => 'draft',
        ]);
        Storage::disk('local')->put('finalization/uji/draf-cover.pdf', 'pdf');
        Storage::disk('local')->put('finalization/uji/draf-full.pdf', 'pdf');

        foreach (['cover', 'full_file'] as $item) {
            $response = $this->actingAs($p1)->get(route('finalization.file', [$f, $item]));
            $response->assertForbidden();
            $detail = $response->exception?->getMessage() ?? $response->getContent();
            $this->assertStringContainsString('Berkas ini belum dikirim mahasiswa.', $detail);
        }

        // Mahasiswa anggota dan admin berwenang tetap dapat membuka.
        $this->actingAs($student)->get(route('finalization.file', [$f, 'cover']))->assertOk();
        $this->actingAs($admin)->get(route('finalization.file', [$f, 'full_file']))->assertOk();

        // Urutan cek lain: pihak luar 403; berkas submitted yang hilang 404.
        $outsider = $this->user('dosen', 'Dr. Luar');
        $this->actingAs($outsider)->get(route('finalization.file', [$f, 'cover']))->assertForbidden();

        $f->update(['full_file_status' => 'submitted']);
        Storage::disk('local')->delete('finalization/uji/draf-full.pdf');
        $this->actingAs($p1)->get(route('finalization.file', [$f, 'full_file']))->assertNotFound();
        $this->actingAs($student)->get(route('finalization.file', [$f, 'full_file']))->assertNotFound();
    }

    public function test_draf_tetap_tertutup_saat_program_selesai_dan_status_lain_tetap_terlihat(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Mhs Selesai Draf');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id], 'achievement');
        $ta->update([
            'selesai_at' => now()->subDay(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $f = $ta->finalization()->create([
            'abstrak' => 'RAHASIA-DRAF-SELESAI',
            'abstrak_status' => 'draft',
            'keyword' => 'Kata kunci terlihat',
            'keyword_status' => 'submitted',
            'keyword_submitted_at' => now()->subDays(2),
            'cover_path' => 'finalization/uji/cover-selesai.pdf',
            'cover_original_name' => 'cover-selesai.pdf',
            'cover_status' => 'approved',
            'full_file_path' => 'finalization/uji/full-selesai.pdf',
            'full_file_original_name' => 'full-selesai.pdf',
            'full_file_status' => 'rejected',
        ]);
        Storage::disk('local')->put('finalization/uji/full-selesai.pdf', 'pdf');
        FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $p1->id,
            'action' => FinalizationDecision::ACTION_REJECTED,
            'alasan' => 'Riwayat draf saat selesai.',
        ]);

        $html = $this->reviewHtml($p1);

        $this->assertStringNotContainsString('RAHASIA-DRAF-SELESAI', $html);
        $this->assertStringContainsString('data-review-chip="draft"', $html);
        $this->assertStringContainsString('Belum dikirim', $html);
        $this->assertStringContainsString('Kata kunci terlihat', $html);
        $this->assertStringContainsString('Riwayat draf saat selesai.', $html);
        $this->assertSame(2, substr_count($html, 'data-review-chip="archived"'), 'submitted/rejected diarsipkan, draf tidak.');
        $this->assertStringContainsString('data-review-archived', $html);

        $this->actingAs($p1)->get(route('finalization.file', [$f, 'full_file']))->assertOk();
        $this->actingAs($p1)->get(route('finalization.file', [$f, 'keyword']))->assertNotFound();
    }

    // ---------------------------------------------------------------- Kontrak 2: daftar kiri

    public function test_daftar_tiga_kelompok_ringkasan_urutan_peran_dan_garis_warna(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');

        // Perlu keputusan (paling lama menunggu di atas), 9 hari.
        $rina = $this->user('mahasiswa', 'Rina Marlina');
        $taRina = $this->program($rina, ['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id]);
        $taRina->update(['updated_at' => now()->subDays(9)]);
        $fRina = $taRina->finalization()->create(array_merge(
            $this->attrs([
                'abstrak' => 'submitted', 'keyword' => 'submitted', 'cover' => 'submitted', 'full_file' => 'submitted',
            ], ['abstrak' => 'Abstrak Rina']),
            ['abstrak_submitted_at' => now()->subDays(9), 'keyword_submitted_at' => now()->subDays(2)]
        ));
        $fRina->update(['updated_at' => now()->subDays(9)]);
        $this->pendingApprovals($fRina, ['abstrak', 'keyword', 'cover', 'full_file'], $p1);

        // Perlu keputusan yang lebih baru (2 hari) — urutan controller dipertahankan.
        $siti = $this->user('mahasiswa', 'Siti Rahmawati');
        $taSiti = $this->program($siti, ['pembimbing_1_id' => $p1->id]);
        $taSiti->update(['updated_at' => now()->subDays(2)]);
        $fSiti = $taSiti->finalization()->create(array_merge(
            $this->attrs(['abstrak' => 'submitted', 'keyword' => 'draft', 'cover' => 'draft', 'full_file' => 'draft']),
            ['abstrak_submitted_at' => now()->subDays(2)]
        ));
        $fSiti->update(['updated_at' => now()->subDays(2)]);
        $this->pendingApprovals($fSiti, ['abstrak'], $p1);

        // Di mahasiswa: ada yang ditolak + data lama tanpa tanggal kirim (bukan "0 hari").
        $dewi = $this->user('mahasiswa', 'Dewi Anggraini');
        $taDewi = $this->program($dewi, ['penguji_1_id' => $p1->id]);
        $fDewi = $taDewi->finalization()->create($this->attrs([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'rejected', 'pengesahan' => 'rejected', 'full_file' => 'draft',
        ]));
        $fDewi->update([
            'cover_first_approved_at' => null,
            'keyword_first_approved_at' => null,
        ]);

        // Di mahasiswa: semua disetujui tetapi belum Selesai.
        $andi = $this->user('mahasiswa', 'Andi Pratama');
        $taAndi = $this->program($andi, ['pembimbing_1_id' => $p1->id]);
        $taAndi->finalization()->create($this->attrs([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'full_file' => 'approved',
        ]));

        // Di mahasiswa: belum ada yang dikirim.
        $yusuf = $this->user('mahasiswa', 'Yusuf Hidayat');
        $taYusuf = $this->program($yusuf, ['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p1->id]);
        $taYusuf->finalization()->create([
            'abstrak' => 'RAHASIA-DRAF-LIST',
            'abstrak_status' => 'draft',
        ]);

        // Selesai: nilai dan belum nilai.
        $maya = $this->user('mahasiswa', 'Maya Sari');
        $taMaya = $this->program($maya, ['pembimbing_1_id' => $p1->id], 'achievement');
        $taMaya->update([
            'selesai_at' => Carbon::parse('2026-12-22 10:00:00'),
            'selesai_cara' => MahasiswaTa::SELESAI_FINALISASI,
        ]);
        $taMaya->finalization()->create(array_merge(
            $this->attrs(['abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'full_file' => 'approved']),
            ['nilai' => 86.5]
        ));

        $bayu = $this->user('mahasiswa', 'Bayu Saputra');
        $taBayu = $this->program($bayu, ['pembimbing_1_id' => $p1->id], 'achievement');
        $taBayu->update([
            'selesai_at' => Carbon::parse('2026-12-23 10:00:00'),
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
        ]);
        $taBayu->finalization()->create($this->attrs([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'full_file' => 'approved',
        ]));

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);

        // Tiga tab kelompok + jumlah mahasiswa.
        $this->assertSame(1, $xp->query('//*[@role="tab" and @data-review-group-tab="perlu"]')->length);
        $this->assertStringContainsString('Perlu dicek 2', preg_replace('/\s+/', ' ', $xp->query('//*[@data-review-group-tab="perlu"]')->item(0)->textContent));
        $this->assertStringContainsString('Di mahasiswa 3', preg_replace('/\s+/', ' ', $xp->query('//*[@data-review-group-tab="mhs"]')->item(0)->textContent));
        $this->assertStringContainsString('Selesai 2', preg_replace('/\s+/', ' ', $xp->query('//*[@data-review-group-tab="selesai"]')->item(0)->textContent));
        $this->assertSame('true', $xp->query('//*[@data-review-group-tab="perlu"]')->item(0)->getAttribute('aria-selected'));

        // Urutan: Rina (9 hari) sebelum Siti (2 hari).
        $this->assertLessThan(strpos($html, $siti->name), strpos($html, $rina->name));

        // Ringkasan tiap kelompok.
        $this->assertStringContainsString('9 hari', $html);
        $this->assertStringContainsString('4 berkas menunggu', $html);
        $this->assertStringContainsString('2 berkas diperbaiki', $html);
        $this->assertStringContainsString('Semua berkas disetujui, belum Selesai', $html);
        $this->assertStringContainsString('Belum ada berkas dikirim', $html);
        $this->assertStringContainsString('nilai 86.50', $html);
        $this->assertStringContainsString('nilai belum diisi', $html);
        $this->assertStringContainsString('Selesai 22 Des 2026', $html);
        $this->assertStringNotContainsString('0 hari', $html);
        $this->assertStringNotContainsString('RAHASIA-DRAF-LIST', $html);

        // Peran: pembimbing diutamakan saat merangkap penguji (tampil di panel info).
        $rowYusuf = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($yusuf->name).'"]');
        $this->assertSame(1, $rowYusuf->length);
        $secYusuf = $xp->query('//section[@data-student-name="'.e($yusuf->name).'"]')->item(0);
        $this->assertStringContainsString('Anda Pembimbing 1', $secYusuf->textContent);
        $this->assertStringNotContainsString('Penguji 1', $secYusuf->textContent);

        // Garis warna: 4 ruas untuk TA, 5 ruas untuk data lama, dan padanan teks pembaca layar.
        $barRina = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($rina->name).'"]//*[@data-review-status-bar]');
        $this->assertSame(1, $barRina->length);
        $this->assertSame(4, $xp->query('.//*[@data-review-status-segment]', $barRina->item(0))->length);
        $states = [];
        foreach ($xp->query('.//*[@data-review-status-segment]', $barRina->item(0)) as $seg) {
            $states[] = $seg->getAttribute('data-segment-state');
        }
        $this->assertSame(['submitted', 'submitted', 'submitted', 'submitted'], $states);
        $this->assertStringContainsString('menunggu', strtolower($barRina->item(0)->getAttribute('aria-label')));

        $barDewi = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($dewi->name).'"]//*[@data-review-status-segment]');
        $this->assertSame(5, $barDewi->length, 'Data lama harus lima ruas.');
        $dewiStates = [];
        foreach ($barDewi as $seg) {
            $dewiStates[] = $seg->getAttribute('data-segment-state');
        }
        $this->assertSame(['approved', 'approved', 'rejected', 'rejected', 'draft'], $dewiStates);
    }

    public function test_tab_berkas_kp_dan_data_lama_mengikuti_items_dinamis(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $studentKp = $this->user('mahasiswa', 'Mhs KP');
        $taKp = $this->program($studentKp, ['pembimbing_1_id' => $p1->id], 'seminar_kp', MahasiswaTa::JENIS_KP);
        $fKp = $taKp->finalization()->create(array_merge(
            $this->attrs(['full_file' => 'submitted'], ['full_file' => 'Laporan_KP_Final.pdf']),
            ['full_file_submitted_at' => now()->subDay()]
        ));
        $this->pendingApprovals($fKp, ['full_file'], $p1);

        $studentLama = $this->user('mahasiswa', 'Mhs Data Lama');
        $taLama = $this->program($studentLama, ['pembimbing_1_id' => $p1->id]);
        $fLama = $taLama->finalization()->create($this->attrs([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved',
            'pengesahan' => 'approved', 'full_file' => 'approved',
        ], ['pengesahan' => 'Pengesahan_Lama.pdf']));

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);

        $secKp = $xp->query('//*[@data-finalization-id="'.$fKp->id.'"]');
        $this->assertSame(1, $secKp->length);
        $tabsKp = $xp->query('.//*[@data-review-tab]', $secKp->item(0));
        $tabKeys = [];
        foreach ($tabsKp as $tab) {
            $tabKeys[] = $tab->getAttribute('data-review-tab');
        }
        $this->assertSame(['full_file', 'nilai'], $tabKeys);
        $this->assertStringContainsString('Laporan_KP_Final.pdf', $secKp->item(0)->textContent);
        $this->assertStringContainsString('Buka PDF', $secKp->item(0)->textContent);
        $this->assertStringNotContainsString('Setujui semua', $secKp->item(0)->textContent);

        $secLama = $xp->query('//*[@data-finalization-id="'.$fLama->id.'"]');
        $this->assertSame(1, $secLama->length);
        $tabsLama = [];
        foreach ($xp->query('.//*[@data-review-tab]', $secLama->item(0)) as $tab) {
            $tabsLama[] = $tab->getAttribute('data-review-tab');
        }
        $this->assertSame(['abstrak', 'keyword', 'cover', 'pengesahan', 'full_file', 'nilai'], $tabsLama);
        $this->assertSame(5, $xp->query('//*[@data-review-student-link and contains(., "'.e($studentLama->name).'")]//*[@data-review-status-segment]')->length);
    }

    // ---------------------------------------------------------------- Kontrak 3: panel pemeriksaan

    public function test_pemeriksaan_kepala_tab_isi_dan_bilah_keputusan_sesuai_keadaan(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Satu');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $u1 = $this->user('dosen', 'Dr. Penguji Satu');
        $student = $this->user('mahasiswa', 'Mhs <Uji> & "Kutip"');
        $ta = $this->program($student, [
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $u1->id,
        ]);
        $ta->update(['judul_ta' => 'Judul <Aman> & "Kutip"']);
        $f = $ta->finalization()->create(array_merge(
            $this->attrs([
                'abstrak' => 'submitted',
                'keyword' => 'approved',
                'cover' => 'approved',
                'full_file' => 'approved',
                'pengesahan' => 'rejected',
            ], [
                'abstrak' => "Baris pertama abstrak.\nBaris kedua abstrak.",
                'keyword' => 'konstruksi, wetland, "kutip"',
                'cover' => 'Cover_Pengesahan.pdf',
                'pengesahan' => 'Pengesahan_Lama.pdf',
                'full_file' => 'TA_Final.pdf',
            ]),
            [
                'siap_jilid_at' => Carbon::parse('2026-12-25 05:30:00'),
                'abstrak_submitted_at' => now()->subDays(3),
                'keyword_approved_by_id' => $p2->id,
                'keyword_first_approved_at' => Carbon::parse('2026-12-10 08:00:00'),
                'cover_approved_by_id' => $p1->id,
                'cover_first_approved_at' => Carbon::parse('2026-12-12 09:00:00'),
                'full_file_approved_by_id' => $p1->id,
                'full_file_first_approved_at' => Carbon::parse('2026-12-12 09:00:00'),
            ]
        ));
        $this->pendingApprovals($f, ['abstrak'], $p1);
        FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'pengesahan',
            'user_id' => $p2->id,
            'action' => FinalizationDecision::ACTION_REJECTED,
            'alasan' => 'Tanda tangan penguji 2 belum ada.',
        ]);
        FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'keyword',
            'user_id' => $p2->id,
            'action' => FinalizationDecision::ACTION_APPROVED,
        ]);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $sec = $xp->query('//*[@data-finalization-id="'.$f->id.'" and self::section]');
        $this->assertSame(1, $sec->length);
        $this->assertSame("finalisasi-{$f->id}", $sec->item(0)->getAttribute('id'));
        $this->assertSame('aktif', $sec->item(0)->getAttribute('data-final-state'));

        // Kepala: nama, judul ter-escape, jenis, peran, tanggal kirim, siap dijilid, Lihat program.
        $text = $sec->item(0)->textContent;
        $this->assertStringContainsString($student->name, $text);
        $this->assertStringContainsString('Judul <Aman> & "Kutip"', $text);
        $this->assertStringContainsString('TA', $text);
        $this->assertStringContainsString('Anda Pembimbing 1', $text);
        $this->assertStringContainsString('dikirim 25 Des 2026', $text);
        $this->assertStringContainsString('Mahasiswa menyatakan siap dijilid · 25 Des 2026', $text);
        $this->assertStringContainsString('3 dari 5 berkas disetujui', $text);
        $this->assertSame(1, $xp->query('.//a[contains(@href, "/mahasiswa-ta/'.$ta->id.'") and normalize-space(.)="Lihat program"]', $sec->item(0))->length);
        $this->assertStringContainsString('Cover (PDF)', $html);
        $this->assertStringContainsString('Lembar pengesahan (PDF)', $html);

        // Tab berkas + tab Nilai dengan role tab.
        $this->assertSame(1, $xp->query('.//*[@role="tablist"]//*[@role="tab" and @data-review-tab="abstrak"]', $sec->item(0))->length);
        $this->assertSame(1, $xp->query('.//*[@role="tab" and @data-review-tab="nilai" and normalize-space(.)="Nilai"]', $sec->item(0))->length);
        $this->assertSame(1, $xp->query('.//*[@role="tabpanel" and @data-review-panel="abstrak"]', $sec->item(0))->length);
        $this->assertSame(1, $xp->query('.//*[@role="tabpanel" and @data-review-panel="nilai"]', $sec->item(0))->length);

        // Isi abstrak dan kata kunci langsung terbaca; baris abstrak dipertahankan.
        $panelAbstrak = $xp->query('.//*[@role="tabpanel" and @data-review-panel="abstrak"]', $sec->item(0))->item(0);
        $this->assertStringContainsString("Baris pertama abstrak.\nBaris kedua abstrak.", $panelAbstrak->textContent);
        $this->assertSame(1, $xp->query('.//*[contains(@class, "whitespace-pre-line")]', $panelAbstrak)->length);
        $this->assertStringNotContainsString('Lihat isi', $panelAbstrak->textContent);

        $panelKeyword = $xp->query('.//*[@role="tabpanel" and @data-review-panel="keyword"]', $sec->item(0))->item(0);
        $this->assertStringContainsString('konstruksi, wetland, "kutip"', $panelKeyword->textContent);

        // Berkas PDF: nama + Buka PDF tab baru.
        $panelCover = $xp->query('.//*[@role="tabpanel" and @data-review-panel="cover"]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Cover_Pengesahan.pdf', $panelCover->textContent);
        $link = $xp->query('.//a[@target="_blank" and contains(normalize-space(.), "Buka PDF")]', $panelCover);
        $this->assertSame(1, $link->length);
        $this->assertSame(route('finalization.file', [$f, 'cover']), $link->item(0)->getAttribute('href'));

        // Alasan perbaikan terakhir, nama pemutus, waktu, riwayat.
        $panelPengesahan = $xp->query('.//*[@data-review-item="pengesahan"]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Tanda tangan penguji 2 belum ada.', $panelPengesahan->textContent);
        $this->assertStringContainsString($p2->name, $panelPengesahan->textContent);
        $this->assertStringContainsString('Riwayat keputusan', $panelPengesahan->textContent);
        $this->assertSame(1, $xp->query('.//*[@data-review-rejection]', $panelPengesahan)->length);
        $this->assertSame(1, $xp->query('.//*[@data-review-decider]', $sec->item(0))->length >= 1 ? 1 : 0);

        // Bilah keputusan: menunggu dosen ini.
        $barAbstrak = $xp->query('.//*[@role="tabpanel" and @data-review-panel="abstrak"]//*[@data-review-bar]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Minta perbaikan', $barAbstrak->textContent);
        $this->assertStringContainsString('Setujui', $barAbstrak->textContent);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="approve"]', $barAbstrak)->length);
        $panelSplitAbstrak = $xp->query('.//*[@role="tabpanel" and @data-review-panel="abstrak"]', $sec->item(0))->item(0);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="reject"]', $panelSplitAbstrak)->length);
        $this->assertStringContainsString('Menunggu keputusan Anda.', $panelAbstrak->textContent);
        $this->assertSame(1, $xp->query('.//*[@data-review-pending]', $panelAbstrak)->length);

        // Perlu diperbaiki.
        $barPengesahan = $xp->query('.//*[@role="tabpanel" and @data-review-panel="pengesahan"]//*[@data-review-bar]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Menunggu perbaikan dari mahasiswa.', $barPengesahan->textContent);
        $this->assertStringNotContainsString('Minta perbaikan', $barPengesahan->textContent);
        $this->assertStringNotContainsString('Setujui', $barPengesahan->textContent);

        // Disetujui oleh sendiri: tidak bisa dibuka.
        $barCover = $xp->query('.//*[@role="tabpanel" and @data-review-panel="cover"]//*[@data-review-bar]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Anda pemberi persetujuan', $barCover->textContent);
        $this->assertStringContainsString('12 Jan 2027 09:00 WIB', $barCover->textContent);
        $this->assertStringNotContainsString('Minta perbaikan', $barCover->textContent);
        $this->assertSame(0, $xp->query('.//form', $barCover)->length);

        // Disetujui oleh dosen lain: bisa diminta perbaikan.
        $barKeyword = $xp->query('.//*[@role="tabpanel" and @data-review-panel="keyword"]//*[@data-review-bar]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Minta perbaikan', $barKeyword->textContent);
        $this->assertStringContainsString($p2->name, $barKeyword->textContent);
        $this->assertStringContainsString('10 Jan 2027 08:00 WIB', $barKeyword->textContent);
        $panelKeyword = $xp->query('.//*[@role="tabpanel" and @data-review-panel="keyword"]', $sec->item(0))->item(0);
        $this->assertStringContainsString('status Selesai dibatalkan', $panelKeyword->textContent);
        $this->assertStringContainsString('kembali ke tahap Sidang', $panelKeyword->textContent);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="unlock"]', $panelKeyword)->length);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="unlock"]//textarea[@name="alasan" and @minlength="5" and @maxlength="1000" and @required]', $panelKeyword)->length);

        // Tab Nilai & penyelesaian untuk pembimbing: nilai opsional, status penyelesaian ada.
        $panelNilai = $xp->query('.//*[@role="tabpanel" and @data-review-panel="nilai"]', $sec->item(0))->item(0);
        $this->assertStringContainsString('Status penyelesaian', $panelNilai->textContent);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="nilai"]//input[@id="nilai-'.$f->id.'" and @name="nilai" and not(@required)]', $panelNilai)->length);
        $this->assertStringContainsString('Simpan Nilai', $panelNilai->textContent);
        $this->assertSame(1, $xp->query('.//form[@data-review-form="selesai" and @action="'.route('mahasiswa-ta.selesai', $ta).'"]', $panelNilai)->length);
        $this->assertStringContainsString('Tetapkan selesai', $panelNilai->textContent);

        // Penguji: tanpa form nilai, teks keterangan tetap ada.
        $htmlPenguji = $this->reviewHtml($u1);
        $this->assertStringNotContainsString('name="nilai"', $htmlPenguji);
        $this->assertStringNotContainsString('Simpan Nilai', $htmlPenguji);
        $this->assertStringNotContainsString(route('finalization.nilai', $f), $htmlPenguji);
        $this->assertStringContainsString('Nilai akhir hanya dapat diisi oleh pembimbing', $htmlPenguji);
    }

    public function test_bilah_keputusan_kedaluwarsa_dan_tanggal_tidak_tersedia_tanpa_minta_perbaikan(): void
    {
        Carbon::setTestNow('2026-03-01 09:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $p2 = $this->user('dosen', 'Dr. Pembimbing Dua');
        $student = $this->user('mahasiswa', 'Mhs Kedaluwarsa');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id]);
        $f = $ta->finalization()->create($this->attrs([
            'abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'draft', 'full_file' => 'draft',
        ]));
        $f->update([
            'abstrak_approved_by_id' => $p2->id,
            'abstrak_first_approved_at' => Carbon::parse('2026-01-15 10:00:00'),
            'keyword_approved_by_id' => $p2->id,
            'keyword_first_approved_at' => null,
        ]);
        foreach (['abstrak', 'keyword'] as $item) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $p2->id, 'status' => 'approved']);
            FinalizationDecision::create(['finalization_id' => $f->id, 'item' => $item, 'user_id' => $p2->id, 'action' => FinalizationDecision::ACTION_APPROVED]);
        }

        $html = $this->reviewHtml($p1);
        $this->assertStringContainsString('Permintaan revisi kedaluwarsa', $html);
        $this->assertStringContainsString('15 Feb 2026 10:00 WIB', $html);
        $this->assertStringContainsString('Tanggal persetujuan pertama tidak tersedia', $html);
        $this->assertStringNotContainsString('Minta perbaikan', $html);
        $this->assertStringNotContainsString('Setujui semua', $html);
        $this->assertStringNotContainsString(route('finalization.unlock', [$f, 'abstrak']), $html);
        $this->assertStringNotContainsString(route('finalization.unlock', [$f, 'keyword']), $html);
        $this->assertStringNotContainsString(route('finalization.approve-all', $f), $html);
    }

    // ---------------------------------------------------------------- Kontrak 4: konfirmasi & Selesai

    public function test_dialog_konfirmasi_hanya_menyebut_selesai_bila_program_akan_selesai(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $evaluator = $this->user('dosen', 'Dr. Penguji');
        $student = $this->user('mahasiswa', 'Andi Pratama');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $evaluator->id]);
        $f = $ta->finalization()->create(array_merge(
            $this->attrs(['abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'full_file' => 'submitted']),
            ['full_file_submitted_at' => now()->subDay()]
        ));
        $this->pendingApprovals($f, ['full_file'], $p1);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $this->assertSame(1, $xp->query('//form[@data-review-form="approve" and @data-confirm-last="1"]')->length);
        $this->assertSame(1, $xp->query('//*[@data-review-form="approve" and @data-confirm-last="1"]//button[@type="submit" and normalize-space(.)="Setujui"]')->length);
        $dialog = $xp->query('//dialog[@data-review-confirm-dialog]');
        $this->assertSame(1, $dialog->length);
        $this->assertStringContainsString($student->name, $dialog->item(0)->textContent);
        $this->assertStringContainsString('Anda tidak dapat membatalkan persetujuan sendiri. Dosen lain dapat meminta perbaikan dalam satu bulan.', $dialog->item(0)->textContent);
        $this->assertStringContainsString('Program langsung berstatus Selesai', $dialog->item(0)->textContent);
        $this->assertStringContainsString('Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.', $dialog->item(0)->textContent);
        $this->assertSame(1, $xp->query('.//*[@data-confirm-complete]', $dialog->item(0))->length);
        $this->assertSame(1, $xp->query('.//*[@data-confirm-nilai]', $dialog->item(0))->length);

        // Penguji: kalimat Selesai ada, pengingat nilai tidak ada.
        $htmlPenguji = $this->reviewHtml($evaluator);
        $this->assertStringContainsString('Program langsung berstatus Selesai', $htmlPenguji);
        $this->assertStringNotContainsString('Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.', $htmlPenguji);

        // Nilai sudah diisi -> pengingat hilang.
        $f->update(['nilai' => 88]);
        $htmlNilai = $this->reviewHtml($p1);
        $this->assertStringNotContainsString('Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.', $htmlNilai);

        // Sidang terakhir mengulang: dialog tetap untuk berkas terakhir, tetapi tanpa kalimat Selesai.
        $ta->update(['fase' => 'sidang']);
        Sidang::create([
            'mahasiswa_ta_id' => $ta->id,
            'mahasiswa_name' => $student->name,
            'penguji_id' => $evaluator->id,
            'jenis' => Sidang::JENIS_SIDANG,
            'tanggal' => now()->subDay()->toDateString(),
            'hasil' => Sidang::HASIL_MENGULANG,
        ]);
        $service = app(TaCompletionService::class);
        $this->assertFalse($service->canAutoComplete($ta->fresh()));

        $htmlMengulang = $this->reviewHtml($p1);
        $this->assertStringContainsString('data-confirm-last="1"', $htmlMengulang);
        $this->assertStringNotContainsString('Program langsung berstatus Selesai', $htmlMengulang);
        $this->assertStringNotContainsString('Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.', $htmlMengulang);
    }

    public function test_setujui_semua_membuka_dialog_tanpa_menyebut_selesai_bila_masih_ada_draf(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Mhs Sebagian');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create($this->attrs([
            'abstrak' => 'submitted', 'keyword' => 'submitted', 'cover' => 'draft', 'full_file' => 'draft',
        ]));
        $this->pendingApprovals($f, ['abstrak', 'keyword'], $p1);

        $html = $this->reviewHtml($p1);
        $this->assertStringContainsString('Setujui semua yang menunggu (2)', $html);
        $xp = $this->xpath($html);
        $this->assertSame(1, $xp->query('//form[@data-review-form="approve-all" and @data-confirm-always="1"]')->length);
        $this->assertStringNotContainsString('Program langsung berstatus Selesai', $html);
        $this->assertStringNotContainsString('Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.', $html);
    }

    public function test_kp_satu_berkas_setujui_adalah_berkas_terakhir_tanpa_setujui_semua(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Kiki KP');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id], 'seminar_kp', MahasiswaTa::JENIS_KP);
        $f = $ta->finalization()->create(array_merge(
            $this->attrs(['full_file' => 'submitted']),
            ['full_file_submitted_at' => now()->subDay()]
        ));
        $this->pendingApprovals($f, ['full_file'], $p1);

        $html = $this->reviewHtml($p1);
        $this->assertStringContainsString('data-confirm-last="1"', $html);
        $this->assertStringContainsString('Program langsung berstatus Selesai', $html);
        $this->assertStringNotContainsString('Setujui semua', $html);
        $this->assertStringNotContainsString('Setujui semua yang menunggu', $html);
    }

    // ---------------------------------------------------------------- Kontrak 5: after action, old form, tombol

    public function test_semua_form_punya_form_unik_dan_validasi_membuka_form_yang_sama(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $studentA = $this->user('mahasiswa', 'Mhs A');
        $taA = $this->program($studentA, ['pembimbing_1_id' => $p1->id]);
        $fA = $taA->finalization()->create($this->attrs([
            'abstrak' => 'submitted', 'keyword' => 'submitted', 'cover' => 'draft', 'full_file' => 'draft',
        ]));
        $this->pendingApprovals($fA, ['abstrak', 'keyword'], $p1);

        $studentB = $this->user('mahasiswa', 'Mhs B');
        $taB = $this->program($studentB, ['pembimbing_1_id' => $p1->id]);
        $fB = $taB->finalization()->create([
            'abstrak' => 'RAHASIA-B',
            'abstrak_status' => 'rejected',
            'keyword' => 'Kata B',
            'keyword_status' => 'approved',
            'keyword_approved_by_id' => $p1->id,
            'keyword_first_approved_at' => now()->subDay(),
        ]);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $forms = $xp->query('//*[@data-finalization-review]//form[input[@type="hidden" and @name="_form"]]');
        $this->assertGreaterThan(0, $forms->length);
        $keys = [];
        foreach ($forms as $form) {
            $input = $xp->query('.//input[@type="hidden" and @name="_form"]', $form)->item(0);
            $key = $input->getAttribute('value');
            $this->assertNotSame('', $key);
            $keys[] = $key;
        }
        $this->assertSame(count($keys), count(array_unique($keys)), 'Nilai _form harus unik tiap form.');

        $rejectKey = "reject:{$fA->id}:abstrak";
        $response = $this->actingAs($p1)
            ->from(route('finalization.review'))
            ->followingRedirects()
            ->post(route('finalization.reject', [$fA, 'abstrak']), [
                '_form' => $rejectKey,
                'alasan' => 'ZqX',
            ]);
        $response->assertOk();
        $errHtml = $response->getContent();
        $errXp = $this->xpath($errHtml);
        $this->assertStringContainsString('role="alert"', $errHtml);
        $this->assertSame(1, $errXp->query('//*[@data-review-old-form="'.$rejectKey.'"]')->length);
        $this->assertStringContainsString('data-initial-finalization="'.$fA->id.'"', $errHtml);
        $this->assertSame(1, $errXp->query('//form[@data-review-form="reject" and @data-review-form-key="'.$rejectKey.'"]')->length);
        $this->assertSame(1, $errXp->query('//form[@data-review-form-key="'.$rejectKey.'"]//*[@data-review-field-error]')->length);
        $this->assertSame(1, substr_count($errHtml, '>ZqX</textarea>'), 'Ketikan hanya dikembalikan ke form yang gagal.');
        $this->assertGreaterThanOrEqual(1, $errXp->query('//*[@data-review-reason-box and not(@hidden) and @data-review-reason-key="'.$rejectKey.'"]')->length);

        // Validasi nilai: galat di form nilai dan nilai lama hanya di form itu.
        $nilaiKey = "nilai:{$fA->id}:nilai";
        $responseNilai = $this->actingAs($p1)
            ->from(route('finalization.review'))
            ->followingRedirects()
            ->post(route('finalization.nilai', $fA), ['_form' => $nilaiKey, 'nilai' => 150]);
        $responseNilai->assertOk();
        $nilaiHtml = $responseNilai->getContent();
        $nilaiXp = $this->xpath($nilaiHtml);
        $this->assertSame(1, $nilaiXp->query('//form[@data-review-form-key="'.$nilaiKey.'"]//*[@data-review-field-error]')->length);
        $this->assertSame(1, substr_count($nilaiHtml, 'value="150"'));
        $this->assertStringContainsString('data-initial-panel="nilai"', $nilaiHtml);

        // Konflik keputusan (berkas sudah diputuskan dosen lain): galat tampil, mahasiswa sama dibuka.
        $fA->update(['abstrak_status' => 'approved', 'keyword_status' => 'approved']);
        $approveKey = "approve:{$fA->id}:abstrak";
        $conflict = $this->actingAs($p1)
            ->from(route('finalization.review'))
            ->followingRedirects()
            ->post(route('finalization.approve', [$fA, 'abstrak']), ['_form' => $approveKey]);
        $conflict->assertOk();
        $conflictHtml = $conflict->getContent();
        $conflictXp = $this->xpath($conflictHtml);
        $this->assertSame(1, $conflictXp->query('//*[@data-review-old-form="'.$approveKey.'"]')->length);
        $this->assertSame(1, $conflictXp->query('//*[@data-review-panel="abstrak"]//*[@data-review-form-error]')->length);
        $this->assertStringContainsString('data-initial-finalization="'.$fA->id.'"', $conflictHtml);
        $this->assertStringContainsString($studentB->name, $conflictHtml);
    }

    public function test_status_selesai_dan_nilai_tetap_di_tab_nilai_dan_galat_catatan_hanya_form_itu(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $student = $this->user('mahasiswa', 'Mhs Penyelesaian');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create($this->attrs([
            'abstrak' => 'submitted', 'keyword' => 'draft', 'cover' => 'draft', 'full_file' => 'draft',
        ]));
        $this->pendingApprovals($f, ['abstrak'], $p1);

        $selesaiKey = "selesai:{$f->id}:selesai";
        $response = $this->actingAs($p1)
            ->from(route('finalization.review'))
            ->followingRedirects()
            ->post(route('mahasiswa-ta.selesai', $ta), ['_form' => $selesaiKey, 'catatan' => 'abc']);
        $response->assertOk();
        $html = $response->getContent();
        $xp = $this->xpath($html);
        $this->assertSame(1, $xp->query('//form[@data-review-form="selesai" and @data-review-form-key="'.$selesaiKey.'"]//*[@data-review-field-error]')->length);
        $this->assertSame(1, substr_count($html, '>abc</textarea>'));
        $this->assertStringContainsString('data-initial-panel="nilai"', $html);
        $this->assertStringContainsString('Tetapkan selesai', $html);
    }

    // ---------------------------------------------------------------- Kontrak 6: tautan, no-JS, markup

    public function test_server_merender_semua_mahasiswa_dan_berkas_tanpa_hidden_dan_tanpa_finalisasi_pesan_lama(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $studentA = $this->user('mahasiswa', 'Mhs Satu');
        $taA = $this->program($studentA, ['pembimbing_1_id' => $p1->id]);
        $fA = $taA->finalization()->create($this->attrs([
            'abstrak' => 'submitted', 'keyword' => 'submitted', 'cover' => 'submitted', 'full_file' => 'submitted',
        ]));
        $this->pendingApprovals($fA, ['abstrak', 'keyword', 'cover', 'full_file'], $p1);

        $studentB = $this->user('mahasiswa', 'Mhs Dua');
        $taB = $this->program($studentB, ['pembimbing_1_id' => $p1->id]);
        $fB = $taB->finalization()->create([
            'abstrak' => 'Isi abstrak kedua yang panjang',
            'abstrak_status' => 'approved',
            'keyword' => 'kata kunci kedua',
            'keyword_status' => 'approved',
            'cover_path' => 'finalization/uji/cover-b.pdf',
            'cover_original_name' => 'Cover_B.pdf',
            'cover_status' => 'approved',
            'full_file_path' => 'finalization/uji/full-b.pdf',
            'full_file_original_name' => 'Full_B.pdf',
            'full_file_status' => 'submitted',
        ]);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $this->assertSame(1, $xp->query('//*[@data-finalization-review]')->length);

        foreach ([$fA, $fB] as $f) {
            $sec = $xp->query('//section[@id="finalisasi-'.$f->id.'" and @data-finalization-id="'.$f->id.'" and @data-final-state="aktif"]');
            $this->assertSame(1, $sec->length);
            $this->assertSame(0, $xp->query('.//*[@hidden]', $sec->item(0))->length, 'Server tidak boleh menyembunyikan section/panel lewat hidden.');
        }
        $this->assertStringContainsString('Isi abstrak kedua yang panjang', $html);
        $this->assertStringContainsString('Cover_B.pdf', $html);
        $this->assertStringContainsString('Full_B.pdf', $html);
        $this->assertStringContainsString('data-review-old-form=""', $html);

        // Semua form tetap ada tanpa JS.
        foreach ([
            route('finalization.approve', [$fA, 'abstrak']),
            route('finalization.reject', [$fA, 'abstrak']),
            route('finalization.approve-all', $fA),
            route('finalization.nilai', $fA),
            route('mahasiswa-ta.selesai', $taA),
        ] as $action) {
            $this->assertStringContainsString('action="'.$action.'"', $html);
        }

        // Mahasiswa tanpa finalisasi -> pesan kosong lama; dosen tanpa program -> pesan kosong.
        $tanpa = $this->user('dosen', 'Dr. Tanpa Proyek');
        $empty = $this->reviewHtml($tanpa);
        $this->assertStringContainsString('Belum ada finalisasi untuk direview', $empty);
    }

    public function test_label_waktu_tunggu_hari_ini_satu_sepuluh_hari_dan_tanpa_tanggal(): void
    {
        Carbon::setTestNow('2026-12-26 12:00:00');
        $p1 = $this->user('dosen', 'Dr. Pembimbing Waktu');

        $cases = [
            ['Mhs Dua Jam', now()->subHours(2), 'hari ini'],
            ['Mhs Satu Hari', now()->subDay(), '1 hari'],
            ['Mhs Sepuluh Hari', now()->subDays(10), '10 hari'],
            ['Mhs Tanpa Tanggal', null, null],
        ];

        $rows = [];
        foreach ($cases as [$name, $submittedAt, $expectedLabel]) {
            $student = $this->user('mahasiswa', $name);
            $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
            $f = $ta->finalization()->create($this->attrs([
                'abstrak' => 'draft',
                'keyword' => 'draft',
                'cover' => 'draft',
                'full_file' => 'submitted',
            ]));
            $f->update(['full_file_submitted_at' => $submittedAt]);
            $this->pendingApprovals($f, ['full_file'], $p1);
            $rows[] = [$student->name, $name, $expectedLabel];
        }

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);

        foreach ($rows as [$studentName, $name, $expectedLabel]) {
            $row = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($studentName).'"]');
            $this->assertSame(1, $row->length, 'Baris '.$name.' harus ada.');
            $labels = $xp->query('.//span[contains(@class,"shrink-0") and contains(@class,"text-text-secondary")]', $row->item(0));

            if ($expectedLabel === null) {
                $this->assertSame(0, $labels->length, $name.' tanpa tanggal tidak boleh punya label waktu.');
                $this->assertStringNotContainsString('0 hari', $row->item(0)->textContent);
            } else {
                $this->assertSame(1, $labels->length, $name.' harus punya satu label waktu.');
                $this->assertSame($expectedLabel, trim($labels->item(0)->textContent));
            }
        }
    }

    public function test_ringkasan_berkas_sebagian_disetujui_dan_semua_draf(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing Ringkasan');

        $sebagian = $this->user('mahasiswa', 'Mhs Sebagian Disetujui');
        $taSebagian = $this->program($sebagian, ['pembimbing_1_id' => $p1->id]);
        $taSebagian->finalization()->create($this->attrs([
            'abstrak' => 'approved',
            'keyword' => 'draft',
            'cover' => 'draft',
            'full_file' => 'draft',
        ]));

        $dua = $this->user('mahasiswa', 'Mhs Dua Disetujui');
        $taDua = $this->program($dua, ['pembimbing_1_id' => $p1->id]);
        $taDua->finalization()->create($this->attrs([
            'abstrak' => 'approved',
            'keyword' => 'approved',
            'cover' => 'draft',
            'full_file' => 'draft',
        ]));

        $semuaDraf = $this->user('mahasiswa', 'Mhs Semua Draf');
        $taDraf = $this->program($semuaDraf, ['pembimbing_1_id' => $p1->id]);
        $taDraf->finalization()->create($this->attrs([
            'abstrak' => 'draft',
            'keyword' => 'draft',
            'cover' => 'draft',
            'full_file' => 'draft',
        ]));

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);

        $rowSebagian = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($sebagian->name).'"]')->item(0);
        $this->assertStringContainsString('1 berkas disetujui', $rowSebagian->textContent);
        $this->assertStringNotContainsString('Belum ada berkas dikirim', $rowSebagian->textContent);

        $rowDua = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($dua->name).'"]')->item(0);
        $this->assertStringContainsString('2 berkas disetujui', $rowDua->textContent);

        $rowDraf = $xp->query('//*[@data-review-student-link and @data-student-name="'.e($semuaDraf->name).'"]')->item(0);
        $this->assertStringContainsString('Belum ada berkas dikirim', $rowDraf->textContent);
    }

    // ---------------------------------------------------------------- PDF di halaman (K1)

    public function test_pdf_berkas_tampil_punya_baris_atas_wadah_dan_tautan_tab_baru(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing PDF');
        $student = $this->user('mahasiswa', 'Mhs PDF Tampil');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create($this->attrs([
            'abstrak' => 'approved',
            'keyword' => 'approved',
            'cover' => 'submitted',
            'full_file' => 'submitted',
        ], [
            'cover' => 'Cover_Tampil.pdf',
            'full_file' => 'Full_Tampil.pdf',
        ]));
        $this->pendingApprovals($f, ['cover', 'full_file'], $p1);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $sec = $xp->query('//*[@data-finalization-id="'.$f->id.'" and self::section]')->item(0);
        $this->assertNotNull($sec);

        foreach ([
            ['cover', 'Cover_Tampil.pdf', 'Isi PDF Cover & lembar pengesahan'],
            ['full_file', 'Full_Tampil.pdf', 'Isi PDF File lengkap'],
        ] as [$item, $fileName, $regionLabel]) {
            $panel = $xp->query('.//*[@role="tabpanel" and @data-review-panel="'.$item.'"]', $sec)->item(0);
            $this->assertNotNull($panel, 'Panel '.$item.' harus ada.');
            $this->assertStringContainsString($fileName, $panel->textContent);

            $link = $xp->query('.//a[@target="_blank" and normalize-space(.)="Buka PDF di tab baru"]', $panel);
            $this->assertSame(1, $link->length, 'Tautan tab baru untuk '.$item.' harus berlabel lengkap.');
            $this->assertSame(route('finalization.file', [$f, $item]), $link->item(0)->getAttribute('href'));
            $this->assertStringContainsString('noopener', (string) $link->item(0)->getAttribute('rel'));
            $this->assertStringContainsString('noreferrer', (string) $link->item(0)->getAttribute('rel'));

            $count = $xp->query('.//*[@data-review-pdf-count]', $panel);
            $this->assertSame(1, $count->length, 'Tempat jumlah halaman harus ada di baris atas.');
            $this->assertSame('', trim($count->item(0)->textContent), 'Jumlah halaman kosong dari server.');

            $wadah = $xp->query('.//*[@data-review-pdf]', $panel);
            $this->assertSame(1, $wadah->length, 'Wadah PDF untuk '.$item.' harus ada.');
            $this->assertSame(route('finalization.file', [$f, $item]), $wadah->item(0)->getAttribute('data-pdf-url'));
            $this->assertSame('region', $wadah->item(0)->getAttribute('role'));
            $this->assertSame($regionLabel, $wadah->item(0)->getAttribute('aria-label'));
            $this->assertSame('', trim($wadah->item(0)->textContent), 'Wadah kosong dari server tanpa tulisan Memuat.');
        }

        $this->assertStringNotContainsString('Memuat PDF', $html);
        $this->assertStringNotContainsString('Coba lagi', $html);
    }

    public function test_draf_dan_item_tanpa_berkas_tidak_punya_wadah_atau_url_pdf(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing PDF Kosong');

        // Semua draf: nama berkas, URL, dan wadah tidak boleh muncul.
        $draf = $this->user('mahasiswa', 'Mhs Serba Draf');
        $taDraf = $this->program($draf, ['pembimbing_1_id' => $p1->id]);
        $fDraf = $taDraf->finalization()->create([
            'abstrak' => 'RAHASIA-ABSTRAK-PDF',
            'abstrak_status' => 'draft',
            'keyword' => 'RAHASIA-KUNCI-PDF',
            'keyword_status' => 'draft',
            'cover_path' => 'finalization/uji/draf-cover.pdf',
            'cover_original_name' => 'RAHASIA-COVER-PDF.pdf',
            'cover_status' => 'draft',
            'full_file_path' => 'finalization/uji/draf-full.pdf',
            'full_file_original_name' => 'RAHASIA-FULL-PDF.pdf',
            'full_file_status' => 'draft',
        ]);

        // Berkas belum terisi (status dikirim tetapi path kosong).
        $kosong = $this->user('mahasiswa', 'Mhs Berkas Kosong');
        $taKosong = $this->program($kosong, ['pembimbing_1_id' => $p1->id]);
        $fKosong = $taKosong->finalization()->create([
            'abstrak' => 'Isi abstrak',
            'abstrak_status' => 'approved',
            'keyword' => 'kata kunci',
            'keyword_status' => 'approved',
            'cover_status' => 'submitted',
            'full_file_status' => 'submitted',
        ]);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);

        $secDraf = $xp->query('//*[@data-finalization-id="'.$fDraf->id.'" and self::section]')->item(0);
        $this->assertNotNull($secDraf);
        $this->assertSame(0, $xp->query('.//*[@data-review-pdf or @data-pdf-url or @data-review-pdf-count]', $secDraf)->length);
        foreach (['RAHASIA-ABSTRAK-PDF', 'RAHASIA-KUNCI-PDF', 'RAHASIA-COVER-PDF.pdf', 'RAHASIA-FULL-PDF.pdf'] as $secret) {
            $this->assertStringNotContainsString($secret, $secDraf->textContent);
        }
        foreach (['cover', 'full_file'] as $item) {
            $this->assertStringNotContainsString(route('finalization.file', [$fDraf, $item]), $html);
        }

        $secKosong = $xp->query('//*[@data-finalization-id="'.$fKosong->id.'" and self::section]')->item(0);
        $this->assertNotNull($secKosong);
        $this->assertSame(0, $xp->query('.//*[@data-review-pdf or @data-pdf-url or @data-review-pdf-count]', $secKosong)->length);
        foreach (['cover', 'full_file'] as $item) {
            $panel = $xp->query('.//*[@role="tabpanel" and @data-review-panel="'.$item.'"]', $secKosong)->item(0);
            $this->assertNotNull($panel);
            $this->assertStringContainsString('Belum ada berkas.', $panel->textContent);
            $this->assertSame(0, $xp->query('.//a[@target="_blank"]', $panel)->length);
            $this->assertStringNotContainsString(route('finalization.file', [$fKosong, $item]), $html);
        }
    }

    public function test_panel_konten_memiliki_tabindex_untuk_gulir_keyboard_di_desktop(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing PDF Fokus');
        $student = $this->user('mahasiswa', 'Mhs PDF Fokus');
        $ta = $this->program($student, ['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create($this->attrs([
            'abstrak' => 'submitted', 'keyword' => 'draft', 'cover' => 'submitted', 'full_file' => 'draft',
        ], ['cover' => 'Cover_Fokus.pdf']));
        $this->pendingApprovals($f, ['abstrak', 'cover'], $p1);

        $html = $this->reviewHtml($p1);
        $xp = $this->xpath($html);
        $sec = $xp->query('//*[@data-finalization-id="'.$f->id.'" and self::section]')->item(0);
        $this->assertNotNull($sec);
        $this->assertGreaterThanOrEqual(1, $xp->query('.//*[contains(@class, "fr-panel-body") and @tabindex="0"]', $sec)->length);
    }
}
