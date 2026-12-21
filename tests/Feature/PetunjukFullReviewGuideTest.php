<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Petunjuk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Penjaga Petunjuk Full Review System: label ruang kerja baru, gambar
 * skenario, tautan silang per peran, dan kelengkapan berkas gambar.
 */
class PetunjukFullReviewGuideTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'dosen', 'mahasiswa'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Petunjuk::flush();
    }

    private function userWithRole(string $role): User
    {
        $u = User::create([
            'name' => ucfirst($role).' Panduan', 'email' => $role.'-frg-'.uniqid().'@t.test',
            'password' => bcrypt('x'), 'registration_status' => 'active', 'whatsapp' => '628',
        ]);
        $u->assignRole($role);

        return $u;
    }

    public function test_mahasiswa_melihat_label_alur_logbook_dan_revisi_baru(): void
    {
        $m = $this->userWithRole('mahasiswa');

        $b3 = $this->actingAs($m)->get('/petunjuk/b3')->assertOk();
        foreach (['Kategori catatan baru (opsional)', 'Pakai teks kartu', 'Perlu anotasi', 'Tandai untuk baris ini', 'Review Ringkasan', 'Ini topik baru, bukan jawaban revisi', 'Tersimpan'] as $label) {
            $b3->assertSee($label);
        }
        $b3->assertSee(asset('images/petunjuk/m03-logbook-langkah3.webp'), false)
            ->assertSee(asset('images/petunjuk/m03b-peringatan-revisi.webp'), false);

        $b5 = $this->actingAs($m)->get('/petunjuk/b5')->assertOk();
        foreach (['Pilih Sesi yang Dijawab', 'Tandai di PDF baru', 'Lihat konteks lama', 'Alasan (wajib untuk Sebagian/Belum)', 'Belum bisa dikirim'] as $label) {
            $b5->assertSee($label);
        }
        $b5->assertSee(asset('images/petunjuk/m05-perbaikan-langkah3.webp'), false)
            ->assertSee(asset('images/petunjuk/m05b-konteks-lama.webp'), false)
            ->assertSee(asset('images/petunjuk/m05c-revisi-seluler.webp'), false);
        // Tautan silang B5 hanya ke topik mahasiswa.
        $b5->assertSee('href="'.route('petunjuk.show', 'b5').'"', false)
            ->assertDontSee('href="'.route('petunjuk.show', 'c4').'"', false);

        $b6 = $this->actingAs($m)->get('/petunjuk/b6')->assertOk();
        $b6->assertSee('Menandai teks atau area di PDF')
            ->assertSee('Pakai teks anotasi');
    }

    public function test_dosen_melihat_label_ruang_kerja_keputusan_quick_dan_batch(): void
    {
        $d = $this->userWithRole('dosen');

        $c4 = $this->actingAs($d)->get('/petunjuk/c4')->assertOk();
        foreach (['Keputusan Peninjauan', 'Konfirmasi Persetujuan', 'Persetujuan diblokir', 'Susun dari poin aktif',
                  'Draf Penilaian Belum Disimpan', 'Pilih semua', 'perlu konfirmasi', 'terblokir', 'dilewati'] as $label) {
            $c4->assertSee($label);
        }
        $c4->assertSee(asset('images/petunjuk/d05b-review-detail.webp'), false)
            ->assertSee(asset('images/petunjuk/d04-antrean-review.webp'), false)
            ->assertSee(asset('images/petunjuk/d04c-antrean-konfirmasi.webp'), false)
            ->assertSee(asset('images/petunjuk/d04d-antrean-revisi-massal.webp'), false)
            ->assertSee(asset('images/petunjuk/d05c-konfirmasi-persetujuan.webp'), false)
            ->assertSee(asset('images/petunjuk/d05d-blokir-persetujuan.webp'), false);

        $c6 = $this->actingAs($d)->get('/petunjuk/c6')->assertOk();
        foreach (['Simpan & Berikutnya', 'Berikutnya dalam antrean', 'Template', 'Sebelumnya', 'Draf Belum Tersimpan', 'Lanjut tanpa menyimpan'] as $label) {
            $c6->assertSee($label);
        }
        $c6->assertSee(asset('images/petunjuk/d07b-quick-revisi-dialog.webp'), false);

        $c7 = $this->actingAs($d)->get('/petunjuk/c7')->assertOk();
        foreach (['Versi lama (hanya baca)', 'Arah tiap versi untuk poin aktif', 'Tinjau nanti'] as $label) {
            $c7->assertSee($label);
        }
        $c7->assertSee(asset('images/petunjuk/d08-review-revisi.webp'), false)
            ->assertSee(asset('images/petunjuk/d05e-review-seluler.webp'), false);
        $c7->assertSee('href="'.route('petunjuk.show', 'c4').'"', false);

        // C5 menaut ke C4 (topik dosen) dan tautan itu aktif bagi dosen.
        $c5 = $this->actingAs($d)->get('/petunjuk/c5')->assertOk();
        $c5->assertSee('Poin baru dari anotasi Anda')
            ->assertSee('href="'.route('petunjuk.show', 'c4').'"', false);
    }

    public function test_tautan_dosen_tetap_teks_biasa_bagi_mahasiswa(): void
    {
        $m = $this->userWithRole('mahasiswa');

        // C5 tidak bisa dibuka mahasiswa; render topik umum yang menaut ke C4 tetap aman.
        $this->actingAs($m)->get('/petunjuk/c5')->assertNotFound();
        $html = Petunjuk::render('Lihat [C4](#c4-antrean-review-dan-memutuskan-entri).', $m);
        $this->assertStringContainsString('<span class="petunjuk-xref-off">C4</span>', $html);
        $this->assertStringNotContainsString('href="'.route('petunjuk.show', 'c4').'"', $html);
    }

    public function test_semua_gambar_petunjuk_dirujuk_dan_tersedia(): void
    {
        $doc = file_get_contents(base_path('docs/PETUNJUK.md'));
        preg_match_all('#public/images/petunjuk/([a-z0-9_-]+\.webp)#', $doc, $m);
        $refs = array_values(array_unique($m[1]));
        $files = array_map(fn ($p) => basename($p), glob(public_path('images/petunjuk').'/*.webp'));

        $missing = array_values(array_diff($refs, $files));
        $unref = array_values(array_diff($files, $refs));

        $this->assertSame([], $missing, 'Gambar dirujuk tapi tidak ada: '.implode(', ', $missing));
        $this->assertSame([], $unref, 'Gambar ada tapi tidak dirujuk: '.implode(', ', $unref));
    }

    public function test_topik_baru_tidak_bocor_ke_peran_lain_dan_parser_tetap_utuh(): void
    {
        $data = Petunjuk::parse();
        foreach (['b3', 'b4', 'b5', 'b6', 'c4', 'c5', 'c6', 'c7'] as $code) {
            $this->assertArrayHasKey($code, $data['topics']);
        }
        $this->assertFalse($data['topics']['b6']['star'] ?? false);

        $d = $this->userWithRole('dosen');
        $this->actingAs($d)->get('/petunjuk')->assertOk()
            ->assertSee(route('petunjuk.show', 'c4'), false)
            ->assertDontSee(route('petunjuk.show', 'b3'), false);
        $this->actingAs($d)->get('/petunjuk/b6')->assertNotFound();
    }
}
