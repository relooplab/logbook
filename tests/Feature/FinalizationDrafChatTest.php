<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MahasiswaTa;
use App\Models\Message;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * R1: nama berkas draf finalisasi tidak bocor ke dosen lewat chat.
 */
class FinalizationDrafChatTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $role, string $label): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $user = User::create([
            'name' => $label.' '.$suffix,
            'email' => $suffix.'@draf-chat.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
            'institution_id' => null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(User $student, User $p1, User $u1): MahasiswaTa
    {
        return MahasiswaTa::create([
            'user_id' => $student->id,
            'jenis' => 'ta',
            'fase' => 'proposal',
            'status_ta' => 'aktif',
            'target_sesi' => 7,
            'judul_ta' => 'Judul uji draf chat',
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $u1->id,
        ]);
    }

    private function thread(User $a, User $b, MahasiswaTa $ta): Conversation
    {
        return Conversation::create([
            'user_one_id' => min($a->id, $b->id),
            'user_two_id' => max($a->id, $b->id),
            'mahasiswa_ta_id' => $ta->id,
        ]);
    }

    private function finalization(MahasiswaTa $ta, string $status, string $name): ThesisFinalization
    {
        return $ta->finalization()->create([
            'abstrak' => 'Isi abstrak',
            'abstrak_status' => 'draft',
            'full_file_path' => 'finalization/uji/'.md5($name).'.pdf',
            'full_file_original_name' => $name,
            'full_file_status' => $status,
            'full_file_submitted_at' => $status === 'submitted' ? now() : null,
        ]);
    }

    private function pickerItems(User $viewer, Conversation $thread): array
    {
        $response = $this->actingAs($viewer)->postJson(route('chat.attach-options', $thread))->assertOk();
        $data = json_decode($response->getContent(), true);

        foreach ($data['categories'] ?? [] as $category) {
            if (($category['key'] ?? null) === 'finalization') {
                return $category['items'] ?? [];
            }
        }

        return [];
    }

    private function attachmentAnchor(string $html): array
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xp = new \DOMXPath($doc);

        $links = $xp->query('//a[contains(@href,"/finalisasi/") and .//span[contains(@class,"break-all")]]');
        $this->assertSame(1, $links->length, 'Harus ada tepat satu kartu lampiran finalisasi.');
        $anchor = $links->item(0);
        $label = $xp->query('./span[contains(@class,"break-all")]', $anchor)->item(0)->textContent;

        return [
            'href' => $anchor->getAttribute('href'),
            'label' => trim($label),
        ];
    }

    public function test_pemilih_chat_menyembunyikan_nama_draf_finalisasi_untuk_dosen_pembimbing_dan_penguji(): void
    {
        $admin = $this->account('admin', 'Admin Draf Chat');
        $cases = [
            ['key' => 'draft', 'status' => 'draft', 'hidden' => true, 'name' => 'RAHASIA-DRAFT.pdf'],
            ['key' => 'kosong', 'status' => '', 'hidden' => true, 'name' => 'RAHASIA-KOSONG.pdf'],
            ['key' => 'submitted', 'status' => 'submitted', 'hidden' => false, 'name' => 'Laporan <Akhir> & "Final".pdf'],
        ];

        foreach ($cases as $case) {
            $student = $this->account('mahasiswa', 'Mhs '.$case['key']);
            $p1 = $this->account('dosen', 'P1 '.$case['key']);
            $u1 = $this->account('dosen', 'U1 '.$case['key']);
            $ta = $this->program($student, $p1, $u1);
            $f = $this->finalization($ta, $case['status'], $case['name']);
            $p1Thread = $this->thread($student, $p1, $ta);
            $u1Thread = $this->thread($student, $u1, $ta);
            $adminThread = $this->thread($student, $admin, $ta);

            $expectedDosenLabel = $case['hidden'] ? 'Finalisasi' : 'Finalisasi — '.$case['name'];
            $expectedMemberLabel = 'Finalisasi — '.$case['name'];
            $reviewUrl = route('finalization.review').'#finalisasi-'.$f->id;
            $indexUrl = route('finalization.index', $ta);

            foreach ([[$p1, $p1Thread], [$u1, $u1Thread]] as [$dosen, $thread]) {
                $response = $this->actingAs($dosen)->postJson(route('chat.attach-options', $thread))->assertOk();
                $items = [];
                foreach ($response->json('categories') as $category) {
                    if ($category['key'] === 'finalization') {
                        $items = $category['items'];
                    }
                }
                $item = collect($items)->firstWhere('id', $f->id);
                $this->assertNotNull($item);
                $this->assertSame($expectedDosenLabel, $item['label']);
                $this->assertSame($reviewUrl, $item['url']);
                $this->assertSame($student->name, $item['student']);
                if ($case['hidden']) {
                    $this->assertStringNotContainsString($case['name'], $response->getContent());
                }
                $this->actingAs($dosen)->get(route('finalization.review'))->assertOk();
            }

            $studentItem = collect($this->pickerItems($student, $p1Thread))->firstWhere('id', $f->id);
            $this->assertNotNull($studentItem);
            $this->assertSame($expectedMemberLabel, $studentItem['label']);
            $this->assertSame($indexUrl, $studentItem['url']);

            $adminItem = collect($this->pickerItems($admin, $adminThread))->firstWhere('id', $f->id);
            $this->assertNotNull($adminItem);
            $this->assertSame($expectedMemberLabel, $adminItem['label']);
            $this->assertSame($indexUrl, $adminItem['url']);
        }
    }

    public function test_kartu_lampiran_chat_menyembunyikan_nama_draf_finalisasi_dan_tautan_dosen_200(): void
    {
        $admin = $this->account('admin', 'Admin Kartu Chat');
        $cases = [
            ['key' => 'draft', 'status' => 'draft', 'hidden' => true, 'name' => 'RAHASIA-DRAFT.pdf'],
            ['key' => 'kosong', 'status' => '', 'hidden' => true, 'name' => 'RAHASIA-KOSONG.pdf'],
            ['key' => 'submitted', 'status' => 'submitted', 'hidden' => false, 'name' => 'Laporan <Akhir> & "Final".pdf'],
        ];

        foreach ($cases as $case) {
            $student = $this->account('mahasiswa', 'Mhs '.$case['key']);
            $p1 = $this->account('dosen', 'P1 '.$case['key']);
            $u1 = $this->account('dosen', 'U1 '.$case['key']);
            $ta = $this->program($student, $p1, $u1);
            $f = $this->finalization($ta, $case['status'], $case['name']);
            $p1Thread = $this->thread($student, $p1, $ta);
            $u1Thread = $this->thread($student, $u1, $ta);
            $adminThread = $this->thread($student, $admin, $ta);

            // Mahasiswa tetap dapat mengirim lampiran finalisasi seperti sekarang.
            $this->actingAs($student)->post(route('chat.store', $p1Thread), [
                'body' => 'Lampiran finalisasi',
                'attachable_type' => 'finalization',
                'attachable_id' => $f->id,
            ])->assertRedirect(route('chat.show', $p1Thread));
            $this->assertDatabaseHas('messages', [
                'conversation_id' => $p1Thread->id,
                'sender_id' => $student->id,
                'attachable_type' => ThesisFinalization::class,
                'attachable_id' => $f->id,
            ]);
            foreach ([$u1Thread, $adminThread] as $thread) {
                Message::create([
                    'conversation_id' => $thread->id,
                    'sender_id' => $student->id,
                    'body' => 'Lampiran finalisasi',
                    'attachable_type' => ThesisFinalization::class,
                    'attachable_id' => $f->id,
                ]);
            }

            $reviewUrl = route('finalization.review').'#finalisasi-'.$f->id;
            $indexUrl = route('finalization.index', $ta);
            $fullLabel = 'Finalisasi · '.$case['name'];

            $htmlP1 = $this->actingAs($p1)->get(route('chat.show', $p1Thread))->assertOk()->getContent();
            $anchorP1 = $this->attachmentAnchor($htmlP1);
            $this->assertSame($case['hidden'] ? 'Finalisasi' : $fullLabel, $anchorP1['label']);
            $this->assertSame($reviewUrl, $anchorP1['href']);
            if ($case['hidden']) {
                $this->assertStringNotContainsString($case['name'], $htmlP1);
                $this->assertStringNotContainsString('Finalisasi · ', $htmlP1);
            } else {
                $this->assertStringNotContainsString('<Akhir>', $htmlP1);
                $this->assertStringContainsString(e($case['name']), $htmlP1);
            }
            $this->actingAs($p1)->get(route('finalization.review'))->assertOk();

            $htmlU1 = $this->actingAs($u1)->get(route('chat.show', $u1Thread))->assertOk()->getContent();
            $anchorU1 = $this->attachmentAnchor($htmlU1);
            $this->assertSame($case['hidden'] ? 'Finalisasi' : $fullLabel, $anchorU1['label']);
            $this->assertSame($reviewUrl, $anchorU1['href']);
            if ($case['hidden']) {
                $this->assertStringNotContainsString($case['name'], $htmlU1);
                $this->assertStringNotContainsString('Finalisasi · ', $htmlU1);
            } else {
                $this->assertStringNotContainsString('<Akhir>', $htmlU1);
                $this->assertStringContainsString(e($case['name']), $htmlU1);
            }
            $this->actingAs($u1)->get(route('finalization.review'))->assertOk();

            $htmlStudent = $this->actingAs($student)->get(route('chat.show', $p1Thread))->assertOk()->getContent();
            $anchorStudent = $this->attachmentAnchor($htmlStudent);
            $this->assertSame($fullLabel, $anchorStudent['label']);
            $this->assertSame($indexUrl, $anchorStudent['href']);
            $this->assertStringContainsString(e($case['name']), $htmlStudent);
            if (! $case['hidden']) {
                $this->assertStringNotContainsString('<Akhir>', $htmlStudent);
            }

            $htmlAdmin = $this->actingAs($admin)->get(route('chat.show', $adminThread))->assertOk()->getContent();
            $anchorAdmin = $this->attachmentAnchor($htmlAdmin);
            $this->assertSame($fullLabel, $anchorAdmin['label']);
            $this->assertSame($indexUrl, $anchorAdmin['href']);

            if (! $case['hidden']) {
                // Pesan lama ikut tertutup ketika berkas dikembalikan ke draf.
                $f->update(['full_file_status' => 'draft']);
                $htmlOld = $this->actingAs($p1)->get(route('chat.show', $p1Thread))->assertOk()->getContent();
                $anchorOld = $this->attachmentAnchor($htmlOld);
                $this->assertSame('Finalisasi', $anchorOld['label']);
                $this->assertSame($reviewUrl, $anchorOld['href']);
                $this->assertStringNotContainsString($case['name'], $htmlOld);
            }
        }
    }

    public function test_status_null_dianggap_draf_di_method_bersama_dan_kartu(): void
    {
        $student = $this->account('mahasiswa', 'Mhs Null');
        $p1 = $this->account('dosen', 'P1 Null');
        $u1 = $this->account('dosen', 'U1 Null');
        $admin = $this->account('admin', 'Admin Null');
        $ta = $this->program($student, $p1, $u1);
        $thread = $this->thread($student, $p1, $ta);

        $f = new ThesisFinalization(['full_file_original_name' => 'RAHASIA-NULL.pdf']);
        $f->full_file_status = null;
        $f->setAttribute('id', 987654);
        $f->setRelation('mahasiswaTa', $ta);

        $this->assertTrue($f->isDraftHiddenFor($p1, 'full_file'));
        $this->assertTrue($f->isDraftHiddenFor($u1, 'full_file'));
        $this->assertFalse($f->isDraftHiddenFor($student, 'full_file'));
        $this->assertFalse($f->isDraftHiddenFor($admin, 'full_file'));
        $f->full_file_status = 'draft';
        $this->assertTrue($f->isDraftHiddenFor($p1, 'full_file'));
        $f->full_file_status = '';
        $this->assertTrue($f->isDraftHiddenFor($p1, 'full_file'));
        $f->full_file_status = 'submitted';
        $this->assertFalse($f->isDraftHiddenFor($p1, 'full_file'));
        $f->full_file_status = null;

        $message = new Message([
            'conversation_id' => $thread->id,
            'sender_id' => $student->id,
            'body' => 'Lampiran finalisasi',
            'attachable_type' => ThesisFinalization::class,
            'attachable_id' => $f->id,
        ]);
        $message->setRelation('attachable', $f);

        $this->actingAs($p1);
        $htmlP1 = view('chat.partials.attachment', ['m' => $message])->render();
        $this->assertStringContainsString('Finalisasi', $htmlP1);
        $this->assertStringNotContainsString('RAHASIA-NULL.pdf', $htmlP1);
        $this->assertStringNotContainsString('Finalisasi · ', $htmlP1);
        $this->assertStringContainsString(route('finalization.review').'#finalisasi-'.$f->id, $htmlP1);

        $this->actingAs($student);
        $htmlStudent = view('chat.partials.attachment', ['m' => $message])->render();
        $this->assertStringContainsString('Finalisasi · RAHASIA-NULL.pdf', $htmlStudent);
        $this->assertStringContainsString(route('finalization.index', $ta), $htmlStudent);
    }
}
