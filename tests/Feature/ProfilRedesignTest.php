<?php

namespace Tests\Feature;

use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Redesign halaman Profil & Profil Akademik:
 * - tautan profil ditarik dari sidebar, akses lewat menu avatar
 * - Profil Akademik hanya untuk mahasiswa
 * - kartu program: aktif / selesai (terkunci) / belum ada / menunggu / ditolak
 */
class ProfilRedesignTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;
    private User $dosen;
    private User $dosen2;
    private User $dosen3;
    private User $dosen4;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $make = function (array $attr, string $role) {
            $u = User::create(array_merge([
                'password' => bcrypt('x'),
                'registration_status' => 'active',
                'whatsapp' => '628123456789',
            ], $attr));
            $u->assignRole($role);

            return $u;
        };

        $this->mhs = $make(['name' => 'Mhs Profil', 'email' => 'mhs-profil-'.uniqid().'@t.test', 'nim' => 'NIM-'.uniqid()], 'mahasiswa');
        $this->dosen = $make(['name' => 'Dr. Pembimbing Satu', 'email' => 'd1-'.uniqid().'@t.test'], 'dosen');
        $this->dosen2 = $make(['name' => 'Dr. Pembimbing Dua', 'email' => 'd2-'.uniqid().'@t.test'], 'dosen');
        $this->dosen3 = $make(['name' => 'Dr. Penguji Satu', 'email' => 'd3-'.uniqid().'@t.test'], 'dosen');
        $this->dosen4 = $make(['name' => 'Dr. Penguji Dua', 'email' => 'd4-'.uniqid().'@t.test'], 'dosen');
    }

    private function program(array $attr = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
        ], $attr));
    }

    public function test_sidebar_has_no_profile_links_and_avatar_menu_has_profil_akademik(): void
    {
        $res = $this->actingAs($this->mhs)->get(route('dashboard'));
        $res->assertOk()
            ->assertDontSee('sidebar-label">Profil Akademik</span>', false)
            ->assertDontSee('sidebar-label">Lengkapi Profil</span>', false)
            ->assertDontSee('sidebar-label">Profil</div>', false)
            // Menu avatar tetap memuat Profil & Profil Akademik.
            ->assertSee('Profil Akademik')
            ->assertSee(route('profile.profil-akademik'));
    }

    public function test_dosen_avatar_menu_has_no_profil_akademik_and_page_is_forbidden(): void
    {
        $this->actingAs($this->dosen)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Profil Akademik');

        $this->actingAs($this->dosen)->get(route('profile.profil-akademik'))->assertForbidden();
    }

    public function test_profil_akademik_without_programs_shows_prompt_cards(): void
    {
        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Program TA/KP, pembimbing, penguji, dan kelompok Anda.')
            ->assertSee('Belum ada program TA. Mulai dengan memilih dosen pembimbing untuk program TA Anda.')
            ->assertSee('Belum ada program KP. Mulai dengan memilih dosen pembimbing untuk program KP Anda.')
            ->assertSee('Belum ada')
            ->assertSee('Pilih Dosen')
            ->assertSee(route('profile.select-dosen'));
    }

    public function test_active_ta_card_shows_details_edit_form_and_penguji_flow(): void
    {
        $ta = $this->program([
            'judul_ta' => 'Judul Penelitian Uji',
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->dosen3->id,
        ]);

        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Judul Penelitian')
            ->assertSee('Judul Penelitian Uji')
            ->assertSee('Seminar Proposal')
            ->assertSee('Dr. Pembimbing Satu')
            ->assertSee('Dr. Pembimbing Dua')
            ->assertSee('Dr. Penguji Satu')
            ->assertSee('Ubah')
            ->assertSee(route('profile.program', $ta))
            ->assertSee('Usulkan Dosen Penguji')
            ->assertSee('Usulkan Penguji');

        // Form judul memakai route lama dan tetap memvalidasi isian wajib.
        $this->actingAs($this->mhs)->from(route('profile.profil-akademik'))
            ->put(route('profile.program', $ta), ['judul_ta' => ''])
            ->assertSessionHasErrors('judul_ta');

        $this->actingAs($this->mhs)->put(route('profile.program', $ta), ['judul_ta' => 'Judul Baru Uji'])
            ->assertSessionHas('success');
        $this->assertSame('Judul Baru Uji', $ta->fresh()->judul_ta);
    }

    public function test_active_kp_card_shows_lokasi_members_and_edit_form(): void
    {
        $kp = $this->program([
            'jenis' => MahasiswaTa::JENIS_KP,
            'judul_ta' => 'Judul Laporan KP Uji',
            'tempat_kp' => 'PT Uji Nusantara',
            'fase' => 'seminar_kp',
            'pembimbing_1_id' => $this->dosen->id,
        ]);

        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Judul Laporan KP')
            ->assertSee('Judul Laporan KP Uji')
            ->assertSee('Lokasi KP')
            ->assertSee('PT Uji Nusantara')
            ->assertSee('Anggota Kelompok')
            ->assertSee('Tambah teman ke kelompok')
            ->assertSee(route('profile.program', $kp))
            ->assertSee('Lanjut ke Tugas Akhir');

        $this->actingAs($this->mhs)->put(route('profile.program', $kp), [
            'judul_ta' => 'Judul Laporan Baru',
            'tempat_kp' => 'PT Baru',
        ])->assertSessionHas('success');

        $this->assertSame('PT Baru', $kp->fresh()->tempat_kp);
        $this->assertSame('Judul Laporan Baru', $kp->fresh()->judul_ta);
    }

    public function test_finished_program_card_is_locked_and_has_no_edit_actions(): void
    {
        $ta = $this->program([
            'status_ta' => MahasiswaTa::STATUS_TAMAT,
            'fase' => 'achievement',
            'judul_ta' => 'Judul Selesai Uji',
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->dosen3->id,
            'penguji_2_id' => $this->dosen4->id,
            'selesai_at' => Carbon::parse('2026-12-18 10:00:00'),
        ]);

        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Judul Selesai Uji')
            ->assertSee('Selesai')
            ->assertSee('Program selesai 18 Des 2026')
            ->assertSee('Data program terkunci karena sudah selesai.')
            ->assertDontSee(route('profile.program', $ta))
            ->assertDontSee('Usulkan Dosen Penguji')
            // Program KP belum ada -> kartu ajakan tetap tampil.
            ->assertSee('Belum ada program KP');

        // Ringkasan di halaman Profil memakai program yang ada (chip Selesai).
        $this->actingAs($this->mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Program akademik')
            ->assertSee('Selesai')
            ->assertSee('Lihat akademik');
    }

    public function test_pending_and_rejected_programs_keep_their_messages(): void
    {
        $this->program([
            'status_ta' => MahasiswaTa::STATUS_DITOLAK,
            'alasan_ditolak' => 'Judul belum sesuai',
        ]);
        $this->program([
            'jenis' => MahasiswaTa::JENIS_KP,
            'status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL,
            'fase' => 'pelaksanaan',
        ]);

        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Permintaan Anda ditolak dosen: "Judul belum sesuai". Silakan pilih dosen lain.')
            ->assertSee('Permintaan Anda sedang menunggu persetujuan dosen pembimbing.')
            ->assertDontSee('Belum ada program TA')
            ->assertDontSee('Belum ada program KP');
    }

    public function test_penguji_lengkap_menyembunyikan_form_usul_penguji(): void
    {
        $ta = $this->program([
            'judul_ta' => 'Judul Lengkap Uji',
            'pembimbing_1_id' => $this->dosen->id,
            'penguji_1_id' => $this->dosen3->id,
            'penguji_2_id' => $this->dosen4->id,
        ]);

        $this->actingAs($this->mhs)->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Penguji 1 & 2 sudah terisi. Untuk mengganti, silakan hubungi pembimbing Anda.')
            ->assertDontSee('Usulkan Dosen Penguji');

        $ta->update(['penguji_2_id' => null]);

        // User yang sama dipakai ulang antar request; lepas relasi agar data baru terbaca.
        $this->actingAs($this->mhs->fresh())->get(route('profile.profil-akademik'))
            ->assertOk()
            ->assertSee('Usulkan Dosen Penguji');
    }
}
