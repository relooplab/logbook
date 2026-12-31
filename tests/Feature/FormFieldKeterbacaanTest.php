<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regresi review better-interface /logbook/create: batas kontrol terbaca,
 * input file tak bocor ke urutan Tab, copy status & placeholder konsisten.
 */
class FormFieldKeterbacaanTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $suffix = uniqid();
        $user = User::create([
            'name' => 'Field '.$suffix,
            'email' => $suffix.'@field.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'whatsapp' => $role === 'mahasiswa' ? '6281234567890' : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(User $student): MahasiswaTa
    {
        $lecturer = $this->account('dosen');

        return MahasiswaTa::create([
            'user_id' => $student->id,
            'pembimbing_1_id' => $lecturer->id,
            'jenis' => 'ta',
            'fase' => 'proposal',
            'status_ta' => 'aktif',
            'target_sesi' => 7,
        ]);
    }

    public function test_token_kontrol_terdefinisi_dan_semua_var_css_punya_nilai(): void
    {
        $css = file_get_contents(resource_path('css/global.css'));
        $app = file_get_contents(resource_path('css/app.css'));

        // Alias --control memulihkan batas kontrol (sebelumnya hanya --am-control).
        $this->assertStringContainsString('--control: var(--am-control);', $css);
        $this->assertSame($css, file_get_contents(public_path('css/global.css')));

        // Fallback batas kontrol ber-spesifisitas nol agar hover/fokus komponen menang.
        $this->assertStringContainsString(':where(body:not(.landing):not(.auth-page) input', $css);

        preg_match_all('/--[a-z0-9-]+(?=\s*:)/i', $css.$app, $m);
        $defined = array_flip($m[0]);
        preg_match_all('/var\((--[a-z0-9-]+)\)/i', $css.$app, $u);
        $missing = array_values(array_filter(
            array_unique($u[1]),
            fn ($name) => ! str_starts_with($name, '--tw') && ! isset($defined[$name])
        ));
        $this->assertSame([], $missing, 'Token CSS tak terdefinisi: '.implode(', ', $missing));
    }

    public function test_halaman_create_tampil_dengan_batas_field_dan_input_file_rapi(): void
    {
        $student = $this->account('mahasiswa');
        $this->program($student);

        $html = $this->actingAs($student)->get(route('logbook.create'))->assertOk()->getContent();

        // Kontrol formulir memakai kelas .form-control (border via token --control).
        $this->assertStringContainsString('class="form-control"', $html);

        // Input file tersembunyi punya label sr-only dan dikeluarkan dari urutan Tab.
        $this->assertStringContainsString('<label for="lampiran" class="sr-only">Unggah Lampiran</label>', $html);
        $this->assertMatchesRegularExpression('/<input type="file" name="lampiran" id="lampiran"[^>]*tabindex="-1"/', $html);

        // Placeholder berupa contoh, bukan instruksi.
        $this->assertStringContainsString('placeholder="mis. Pembahasan Bab 2 — tinjauan pustaka"', $html);
        $this->assertStringNotContainsString('Masukkan topik bimbingan...', $html);
        $this->assertStringNotContainsString('Tambahkan konteks untuk dosen', $html);

        // Judul seksi "Pesan untuk Dosen" tidak lagi diulang di atas label field
        // (satu-satunya judul tersisa adalah kartu ringkasan di langkah 4).
        $this->assertSame(1, substr_count($html, 'tracking-widest text-text-secondary">Pesan untuk Dosen</p>'));
    }

    public function test_status_gabungan_menawarkan_draf_tersimpan_saat_ada_draf_lanjutan(): void
    {
        $student = $this->account('mahasiswa');
        $program = $this->program($student);

        $this->actingAs($student)->get(route('logbook.create'))
            ->assertOk()->assertSee('Belum ada simpanan — mulai mengisi', false);

        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $program->id,
            'dosen_id' => $program->pembimbing_1_id,
            'jenis' => 'logbook',
            'sesi_ke' => 1,
            'topik' => 'Draf tersimpan',
            'status' => 'draft',
            'tanggal_bimbingan' => '2026-12-20',
            'submitted_at' => null,
        ]);

        $html = $this->actingAs($student)->get(route('logbook.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Draf #'.$draft->id.' tersimpan', $html);
        $this->assertStringNotContainsString('Belum ada simpanan — mulai mengisi', $html);
    }
}
