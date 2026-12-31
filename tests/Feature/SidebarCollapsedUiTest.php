<?php

namespace Tests\Feature;

use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sidebar diciutkan: ikon tetap sama (tidak berputar/bergeser), baris lebih
 * padat, garis pemisah grup program muncul, dan lipatan grup tidak dipaksa buka.
 */
class SidebarCollapsedUiTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'mahasiswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'dosen', 'guard_name' => 'web']);
        $id = uniqid();
        $this->student = User::create([
            'name' => 'Arif Maulana',
            'email' => 'sidebar-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM'.$id,
            'whatsapp' => '6281234567890',
        ]);
        $this->student->assignRole('mahasiswa');
        $this->dosen = User::create([
            'name' => 'Budi Pembimbing',
            'email' => 'sidebar-dosen-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');
    }

    private function program(string $jenis): MahasiswaTa
    {
        return MahasiswaTa::create([
            'user_id' => $this->student->id,
            'jenis' => $jenis,
            'fase' => 'proposal',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => $jenis === MahasiswaTa::JENIS_TA ? 'Analisis timbulan sampah kampus' : null,
            'tempat_kp' => $jenis === MahasiswaTa::JENIS_KP ? 'PDAM Tirtanadi' : null,
            'target_sesi' => 7,
        ]);
    }

    public function test_dua_program_memakai_tombol_grup_dengan_wrapper_bersama(): void
    {
        $this->program(MahasiswaTa::JENIS_TA);
        $this->program(MahasiswaTa::JENIS_KP);

        $html = $this->actingAs($this->student)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-program-wrap>'));
        $this->assertStringNotContainsString('class="sidebar-program-head flex', $html);
        $this->assertStringContainsString('data-program-group-toggle="ta"', $html);
        $this->assertStringContainsString('data-program-group-toggle="kp"', $html);
    }

    public function test_satu_program_memakai_judul_program_bertanda_sidebar_program_head(): void
    {
        $this->program(MahasiswaTa::JENIS_TA);

        $html = $this->actingAs($this->student)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('class="sidebar-program-head flex h-11', $html);
        $this->assertStringContainsString('data-program-wrap>', $html);
    }

    public function test_css_dan_skrip_sidebar_ciut_tidak_mengubah_ikon_dan_memadatkan_baris(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $css = file_get_contents(public_path('css/global.css'));

        // Ikon tombol ciutkan tidak berputar; label tombol mengikuti keadaan.
        $this->assertStringNotContainsString('rotate(180deg)', $layout);
        $this->assertStringContainsString("'Buka sidebar'", $layout);
        $this->assertStringContainsString("'Ciutkan sidebar'", $layout);
        $this->assertStringContainsString("setAttribute('aria-expanded', collapsed ? 'false' : 'true')", $layout);

        // Baris ciut dipadatkan (tinggi 36 px, tanpa jarak antar item) dan ikon program ikut tengah.
        $this->assertStringContainsString('html.sidebar-collapsed #sidebar nav a,', $layout);
        $this->assertStringContainsString('height: 36px; justify-content: center;', $layout);
        $this->assertStringContainsString('margin-top: 0;', $layout);
        $this->assertStringContainsString('padding-inline: 0;', $layout);

        // Garis pemisah grup program memakai wrapper; lipatan grup tidak dipaksa buka.
        $this->assertStringContainsString('html.sidebar-collapsed #sidebar nav > div[data-program-wrap]::before', $css);
        $this->assertStringNotContainsString('[data-program-group].hidden { display: block; }', $css);

        // Salinan sumber dan aset publik tetap sama.
        $this->assertSame($css, file_get_contents(resource_path('css/global.css')));
    }
}
