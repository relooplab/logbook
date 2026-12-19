<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\GoogleDriveItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Kartu "Backup ke Google Drive" di halaman Profil.
 */
class ProfileGoogleDriveCardTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
    }

    public function test_card_is_hidden_when_feature_disabled(): void
    {
        config([
            'services.google_drive.client_id' => null,
            'services.google_drive.client_secret' => null,
        ]);

        $mhs = $this->makeUser('mahasiswa');

        $this->actingAs($mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertDontSee('Backup ke Google Drive')
            ->assertDontSee('Hubungkan Google Drive');
    }

    public function test_card_is_not_rendered_for_admin(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('profile.index'))
            ->assertOk()
            ->assertDontSee('Backup ke Google Drive')
            ->assertDontSee('Hubungkan Google Drive');
    }

    public function test_student_sees_connect_button_with_student_description(): void
    {
        $mhs = $this->makeUser('mahasiswa');

        $this->actingAs($mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Backup ke Google Drive')
            ->assertSee('Salinan berkas Workspace program Anda disimpan otomatis ke folder Logbook – Backup di Google Drive Anda.')
            ->assertSee('Aplikasi hanya dapat mengakses berkas yang dibuatnya sendiri. Berkas yang dihapus di Logbook tetap ada di Drive.')
            ->assertSee('Hubungkan Google Drive')
            ->assertSee(route('google-drive.connect'), false)
            ->assertSee(route('privacy'), false);
    }

    public function test_lecturer_sees_connect_button_with_lecturer_description(): void
    {
        $dosen = $this->makeUser('dosen');

        $this->actingAs($dosen)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Backup ke Google Drive')
            ->assertSee('Salinan berkas Workspace Saya, Workspace mahasiswa bimbingan/uji, dan berkas Finalisasi yang sudah disetujui disimpan otomatis ke folder Logbook – Backup di Google Drive Anda — tersusun per mahasiswa.')
            ->assertSee('Hubungkan Google Drive');
    }

    public function test_connected_active_card_shows_email_count_and_action_buttons(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs, [
            'google_email' => 'backup-saya@gmail.com',
            'last_synced_at' => now()->subMinutes(5),
            'last_error' => null,
        ]);

        GoogleDriveItem::create([
            'connection_id' => $connection->id,
            'source_key' => 'folder:ta:1:root',
            'kind' => GoogleDriveItem::KIND_FOLDER,
            'drive_id' => 'drive-folder-1',
            'synced_at' => now(),
        ]);
        foreach ([1, 2] as $i) {
            GoogleDriveItem::create([
                'connection_id' => $connection->id,
                'source_key' => 'wf:'.$i,
                'kind' => GoogleDriveItem::KIND_FILE,
                'drive_id' => 'drive-file-'.$i,
                'synced_at' => now(),
            ]);
        }

        $res = $this->actingAs($mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('backup-saya@gmail.com')
            ->assertSee('2 berkas tersinkron')
            ->assertSee('Backup terakhir:')
            ->assertSee('Backup sekarang')
            ->assertSee('Putuskan')
            ->assertSee(route('google-drive.sync'), false)
            ->assertSee(route('google-drive.disconnect'), false)
            ->assertSee("Putuskan Google Drive? Backup berhenti; berkas yang sudah ada di Drive tetap tersimpan.", false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertDontSee('Menunggu backup pertama…');

        // Tombol Backup sekarang memakai form POST ber-CSRF.
        $this->assertMatchesRegularExpression('#<form method="POST" action="'.preg_quote(route('google-drive.sync'), '#').'">\s*<input type="hidden" name="_token"#', $res->getContent());
    }

    public function test_connected_card_without_sync_shows_waiting_message_and_last_error(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs, [
            'google_email' => 'mhs@gmail.com',
            'last_synced_at' => null,
            'last_error' => 'Kuota Google Drive penuh <script>alert(1)</script>',
        ]);

        $this->actingAs($mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Menunggu backup pertama…')
            ->assertSee('Kuota Google Drive penuh &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_revoked_connection_shows_warning_badge_and_reconnect_button(): void
    {
        $dosen = $this->makeUser('dosen');
        $this->makeConnection($dosen, [
            'google_email' => 'dosen@gmail.com',
            'status' => GoogleDriveConnection::STATUS_REVOKED,
            'last_error' => 'invalid_grant',
        ]);

        $this->actingAs($dosen)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Koneksi terputus')
            ->assertSee('Hubungkan ulang')
            ->assertSee('Putuskan')
            ->assertSee('invalid_grant')
            ->assertSee(route('google-drive.connect'), false)
            ->assertDontSee('Backup sekarang');
    }

    public function test_error_status_also_shows_disconnected_state(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs, [
            'google_email' => 'error@gmail.com',
            'status' => GoogleDriveConnection::STATUS_ERROR,
        ]);

        $this->actingAs($mhs)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Koneksi terputus')
            ->assertSee('Hubungkan ulang');
    }

    public function test_flash_success_from_controller_is_rendered_on_profile(): void
    {
        $mhs = $this->makeUser('mahasiswa');

        $this->actingAs($mhs)->withSession(['success' => 'Google Drive berhasil dihubungkan dengan akun mhs@gmail.com.'])
            ->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Google Drive berhasil dihubungkan dengan akun mhs@gmail.com.');
    }
}
