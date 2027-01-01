<?php

namespace Tests\Feature;

use App\Events\EntryStatusChanged;
use App\Events\MessageSent;
use App\Events\PdfCommentCreated;
use App\Models\Conversation;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\Message;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Notifikasi langsung: isi siaran harus kecil (batas Reverb 10.000 byte) dan
 * layout harus berlangganan channel privat tempat event itu dikirim.
 */
class NotifikasiRealtimeTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private LogbookEntry $entry;

    /** @var array<int, array{event: string, channels: array<int, string>, data: array<string, mixed>}> */
    private array $siaran = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->mhs = $this->user('mahasiswa');
        $this->dosen = $this->user('dosen');
        $ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id, 'jenis' => 'ta', 'fase' => 'penelitian', 'status_ta' => 'aktif',
            'pembimbing_1_id' => $this->dosen->id,
        ]);
        $this->entry = LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id, 'dosen_id' => $this->dosen->id, 'jenis' => 'logbook', 'sesi_ke' => 1,
            'status' => 'submitted', 'submitted_at' => now(), 'tanggal_bimbingan' => now(), 'topik' => 'Uji',
            'progres_kendala' => str_repeat('Uraian progres penelitian mingguan. ', 400),
        ]);

        $catat = function (array $s) {
            $this->siaran[] = $s;
        };
        Broadcast::extend('tangkap', fn () => new class($catat) extends NullBroadcaster
        {
            public function __construct(private \Closure $catat) {}

            public function broadcast(array $channels, $event, array $payload = [])
            {
                ($this->catat)(['event' => $event, 'channels' => array_map('strval', $channels), 'data' => $payload]);
            }
        });
        config([
            'broadcasting.default' => 'tangkap',
            'broadcasting.connections.tangkap' => ['driver' => 'tangkap'],
            'queue.default' => 'sync',
        ]);
    }

    private function user(string $role): User
    {
        $user = User::create(['name' => $role, 'email' => uniqid($role).'@example.test', 'password' => bcrypt('password'), 'registration_status' => 'verified']);
        $user->assignRole($role);

        return $user;
    }

    public function test_isi_siaran_kecil_dan_tidak_membawa_data_logbook(): void
    {
        $comment = PdfComment::create([
            'logbook_entry_id' => $this->entry->id, 'user_id' => $this->mhs->id, 'file_type' => 'draft',
            'page_number' => 1, 'comment' => str_repeat('Komentar panjang. ', 700),
        ]);
        $conversation = Conversation::create(['user_one_id' => $this->mhs->id, 'user_two_id' => $this->dosen->id]);
        $message = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $this->mhs->id, 'body' => str_repeat('Pesan panjang. ', 900)]);

        $this->actingAs($this->dosen);
        PdfCommentCreated::dispatch($comment->fresh());
        EntryStatusChanged::dispatch($this->entry->fresh(), 'Entri Anda diminta revisi: '.str_repeat('catatan ', 2000));
        broadcast(new MessageSent($message, $conversation));

        $this->assertSame(['pdf.comment.created', 'entry.status.changed', 'message.sent'], array_column($this->siaran, 'event'));
        foreach ($this->siaran as $s) {
            $this->assertLessThan(1000, strlen(json_encode($s['data'])), $s['event']);
        }
        [$komentar, $status, $pesan] = array_column($this->siaran, 'data');
        $this->assertSame(['comment_id', 'logbook_entry_id', 'pelaku_id', 'socket'], array_keys($komentar));
        $this->assertSame($this->mhs->id, $komentar['pelaku_id']);
        $this->assertSame(['logbook_entry_id', 'message', 'pelaku_id', 'socket'], array_keys($status));
        $this->assertSame($this->dosen->id, $status['pelaku_id']);
        $this->assertStringStartsWith('Entri Anda diminta revisi: catatan', $status['message']);
        $this->assertSame(['message_id', 'conversation_id', 'socket'], array_keys($pesan));
        $this->assertContains('private-user.'.$this->mhs->id, $this->siaran[1]['channels']);
    }

    public function test_layout_berlangganan_channel_privat_dan_melewati_aksi_sendiri(): void
    {
        $html = $this->actingAs($this->dosen)->get(route('chat.index'))->assertOk()->getContent();

        $this->assertStringContainsString("pusher.subscribe('private-user.' + userId)", $html);
        $this->assertStringNotContainsString("pusher.subscribe('user.' + userId)", $html);
        $this->assertStringContainsString("authEndpoint: '/broadcasting/auth'", $html);
        $this->assertSame(2, substr_count($html, 'data.pelaku_id === userId'));
    }
}
