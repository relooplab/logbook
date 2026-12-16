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
        $count = $reminders->remindManual($finalization, $request->user());

        return back()->with('success', "Pengingat finalisasi dikirim ke {$count} dosen.");
    }
}
