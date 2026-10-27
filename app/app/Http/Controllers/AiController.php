<?php

namespace App\Http\Controllers;

use App\Models\AiMessage;
use App\Models\Subject;
use App\Services\GroundedAnswerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('ai.index', [
            'subjects' => Subject::where('school_id', $user->school_id)->orderBy('name')->get(),
            'messages' => AiMessage::with(['subject', 'material'])->where('user_id', $user->id)->latest()->take(12)->get()->reverse(),
        ]);
    }

    public function ask(Request $request, GroundedAnswerService $service): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $user->school_id)],
            'question' => ['required', 'string', 'min:4', 'max:1000'],
        ]);
        $result = $service->answer($user, (int) $data['subject_id'], $data['question']);
        AiMessage::create([
            'school_id' => $user->school_id, 'user_id' => $user->id,
            'subject_id' => $result['material']?->subject_id ?? $data['subject_id'],
            'material_id' => $result['material']?->id, 'question' => $data['question'], 'answer' => $result['answer'],
        ]);
        $message = match ($result['provider']) {
            'gemini' => 'Jawaban dibuat oleh Gemini dari materi sekolah.',
            'none' => 'Jawaban belum ditemukan di materi sekolah.',
            default => 'Jawaban ditemukan dari materi sekolah.',
        };

        return back()->with('success', $message);
    }
}
