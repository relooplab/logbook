<?php

namespace App\Http\Controllers;

use App\Models\ThesisFinalization;
use App\Services\FinalizationReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FinalizationReminderController extends Controller
{
    public function store(
        Request $request,
        ThesisFinalization $finalization,
        FinalizationReminderService $reminders
    ): RedirectResponse {
        $result = $reminders->remindManualResult($finalization, $request->user());
        $sent = $result['sent'];
        $attempted = $result['attempted'];
        $failed = $result['failed'];

        if ($failed > 0) {
            return back()->with(
                'success',
                "Pengingat finalisasi dikirim ke {$sent} dari {$attempted} dosen; {$failed} pengiriman gagal."
            );
        }

        return back()->with('success', "Pengingat finalisasi dikirim ke {$sent} dosen.");
    }
}
