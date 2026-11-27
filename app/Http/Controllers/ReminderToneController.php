<?php

namespace App\Http\Controllers;

use App\Services\AiClient;
use App\Services\ReminderTone;
use Illuminate\Http\Request;

/** Billing → Reminder SMS tone: the extra line in due-bill reminders, per number of bills due. */
class ReminderToneController extends Controller
{
    public function edit(ReminderTone $tone, AiClient $ai)
    {
        return view('due_bills.reminder_tone', [
            'segments'  => ReminderTone::SEGMENTS,
            'lines'     => $tone->lines(),
            'maxLength' => ReminderTone::MAX_LENGTH,
            'aiEnabled' => $ai->enabled(),
            'ispName'   => isp_name(null, 'Carnival'),
        ]);
    }

    public function update(Request $request, ReminderTone $tone)
    {
        $data = $request->validate([
            'lines'          => 'array',
            'lines.first'    => 'nullable|string|max:' . ReminderTone::MAX_LENGTH,
            'lines.second'   => 'nullable|string|max:' . ReminderTone::MAX_LENGTH,
            'lines.long'     => 'nullable|string|max:' . ReminderTone::MAX_LENGTH,
        ]);

        $tone->save($data['lines'] ?? []);

        return redirect()->route('reminder-tone.edit')->with('tone_ok', 'Saved. The next reminder SMS will use these lines.');
    }

    /** AJAX: three lines written by AI, not saved until staff press Save. */
    public function generate(Request $request, ReminderTone $tone)
    {
        $data = $request->validate(['hint' => 'nullable|string|max:300']);

        $lines = $tone->generate($data['hint'] ?? null);
        if (!$lines) {
            return response()->json(['ok' => false, 'message' => 'AI could not write them right now. Please try again or write them yourself.'], 422);
        }

        return response()->json(['ok' => true, 'lines' => $lines]);
    }
}
