<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Services\SeminarRevisionHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SeminarRevisionRecapController extends Controller
{
    public function __invoke(Request $request, SeminarSubmission $submission, User $dosen, SeminarRevisionHistory $history): Response
    {
        $viewer = $request->user();
        $ta = $submission->mahasiswaTa;
        abort_unless($ta !== null, 404);

        $assigned = $viewer->isDosen() && ($ta->isPembimbing($viewer) || $ta->isPenguji($viewer)) && $ta->dosenHasGrantedAccess();
        abort_unless($viewer->isAdmin() || $ta->isMember($viewer) || $assigned, 403);
        abort_unless($history->canSeeRecap($viewer, $submission, $dosen), 403);

        $groups = $history->recap($submission, $dosen);
        abort_if($groups === [], 404, 'Belum ada catatan revisi yang dikirim.');

        $students = collect([$ta->mahasiswa])
            ->merge($ta->isKp() ? $ta->members : [])
            ->filter()->unique('id')->values();

        $pdf = Pdf::loadView('exports.rekap-revisi-seminar', [
            'submission' => $submission,
            'ta' => $ta,
            'dosen' => $dosen,
            'role' => $ta->dosenRoleLabel($dosen),
            'students' => $students,
            'groups' => $groups,
            'institution' => Institution::forUser($ta->pembimbing1),
        ])->setPaper('a4');

        return $pdf->download('rekap-revisi-'.Str::slug($students->first()?->nim ?: 'mahasiswa').'-'.Str::slug($dosen->name).'.pdf');
    }
}
