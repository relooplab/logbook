<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Petunjuk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Halaman Petunjuk: isi dibatasi per peran.
 * - Mahasiswa: Umum (A) + Mahasiswa (B); topik Dosen (C) 404.
 * - Dosen: Umum (A) + Dosen (C); topik Mahasiswa (B) 404.
 * - Admin: semua grup.
 * - Tamu diarahkan ke login.
 */
class PetunjukPageTest extends TestCase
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
            'name' => ucfirst($role).' Petunjuk', 'email' => $role.'-pt-'.uniqid().'@t.test',
            'password' => bcrypt('x'), 'registration_status' => 'active', 'whatsapp' => '628',
        ]);
        $u->assignRole($role);

        return $u;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/petunjuk')->assertRedirect(route('login'));
    }

    public function test_source_document_has_expected_structure(): void
    {
        $data = Petunjuk::parse();
        $this->assertSame(['a', 'b', 'c'], array_keys($data['groups']));
        $this->assertArrayHasKey('a1', $data['topics']);
        $this->assertArrayHasKey('b10', $data['topics']);
        $this->assertArrayHasKey('c1', $data['topics']);
        $this->assertTrue($data['topics']['b1']['star']);
        $this->assertStringNotContainsString('★', $data['topics']['b1']['title']);
    }

    public function test_mahasiswa_sees_only_general_and_student_topics(): void
    {
        $m = $this->userWithRole('mahasiswa');

        $this->actingAs($m)->get('/petunjuk')
            ->assertOk()
            ->assertSee('Mahasiswa')
            ->assertSee(route('petunjuk.show', 'b1'), false)
            ->assertDontSee(route('petunjuk.show', 'c1'), false);

        $this->actingAs($m)->get('/petunjuk/b10')->assertOk()->assertSee('Mengirim bahan seminar/sidang');
        $this->actingAs($m)->get('/petunjuk/a1')->assertOk();
        $this->actingAs($m)->get('/petunjuk/c1')->assertNotFound();
        $this->actingAs($m)->get('/petunjuk/c13')->assertNotFound();
    }

    public function test_dosen_sees_only_general_and_lecturer_topics(): void
    {
        $d = $this->userWithRole('dosen');

        $this->actingAs($d)->get('/petunjuk')
            ->assertOk()
            ->assertSee(route('petunjuk.show', 'c1'), false)
            ->assertDontSee(route('petunjuk.show', 'b1'), false);

        $this->actingAs($d)->get('/petunjuk/c3')->assertOk();
        $this->actingAs($d)->get('/petunjuk/b3')->assertNotFound();
    }

    public function test_admin_sees_all_groups(): void
    {
        $a = $this->userWithRole('admin');

        $this->actingAs($a)->get('/petunjuk')
            ->assertOk()
            ->assertSee(route('petunjuk.show', 'b1'), false)
            ->assertSee(route('petunjuk.show', 'c1'), false);
        $this->actingAs($a)->get('/petunjuk/b5')->assertOk();
        $this->actingAs($a)->get('/petunjuk/c5')->assertOk();
    }

    public function test_unknown_topic_is_404(): void
    {
        $this->actingAs($this->userWithRole('mahasiswa'))->get('/petunjuk/b99')->assertNotFound();
    }

    public function test_cross_links_outside_role_are_rendered_as_plain_text(): void
    {
        $m = $this->userWithRole('mahasiswa');

        // A8 menautkan ke B1 (milik mahasiswa).
        $res = $this->actingAs($m)->get('/petunjuk/a8')->assertOk();
        $res->assertSee('href="'.route('petunjuk.show', 'b1').'"', false);
        $res->assertDontSee('href="#', false);

        // Tautan ke topik dosen tidak menjadi link bagi mahasiswa.
        $html = Petunjuk::render('Lihat [C1](#c1--lengkapi-afiliasi) dan [B2](#b2--pilih-dosen).', $m);
        $this->assertStringContainsString('<span class="petunjuk-xref-off">C1</span>', $html);
        $this->assertStringContainsString('href="'.route('petunjuk.show', 'b2').'"', $html);
    }

    public function test_images_point_to_public_assets(): void
    {
        $res = $this->actingAs($this->userWithRole('mahasiswa'))->get('/petunjuk/b10')->assertOk();
        $res->assertSee(asset('images/petunjuk/m10a-dashboard-tombol-seminar.webp'), false);
        $res->assertDontSee('../public/images', false);
    }

    public function test_role_blocks_inside_general_topics_are_filtered(): void
    {
        $m = $this->userWithRole('mahasiswa');
        $d = $this->userWithRole('dosen');

        // A8 (umum) memuat FAQ khusus mahasiswa & khusus dosen.
        $this->actingAs($m)->get('/petunjuk/a8')->assertOk()
            ->assertSee('Mahasiswa: tidak bisa memilih dosen.')
            ->assertDontSee('Dosen: semua menu mengarah ke halaman Afiliasi.');
        $this->actingAs($d)->get('/petunjuk/a8')->assertOk()
            ->assertSee('Dosen: semua menu mengarah ke halaman Afiliasi.')
            ->assertDontSee('Mahasiswa: tidak bisa memilih dosen.');

        // A3: daftar menu sidebar hanya untuk peran sendiri.
        $this->actingAs($m)->get('/petunjuk/a3')->assertSee('Menu sidebar mahasiswa')->assertDontSee('Menu sidebar dosen');
        $this->actingAs($d)->get('/petunjuk/a3')->assertSee('Menu sidebar dosen')->assertDontSee('Menu sidebar mahasiswa');
    }

    public function test_dosen_without_affiliation_can_still_read_guide(): void
    {
        config(['app.enforce_dosen_affiliation' => true]);
        $d = $this->userWithRole('dosen');

        $this->actingAs($d)->get('/dashboard')->assertRedirect(route('profile.affiliation'));
        $this->actingAs($d)->get('/petunjuk')->assertOk();
        $this->actingAs($d)->get('/petunjuk/c1')->assertOk()->assertSee('afiliasi', false);
    }

    public function test_sidebar_menu_has_petunjuk_link(): void
    {
        $this->actingAs($this->userWithRole('mahasiswa'))->get('/petunjuk')
            ->assertSee('href="'.route('petunjuk.index').'"', false);
    }
}
