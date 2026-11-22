<?php

namespace App\Http\Controllers;

use App\Models\AiMessage;
use App\Models\Subject;
use App\Services\ClassGradeAssistant;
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

    public function ask(Request $request, GroundedAnswerService $service, ClassGradeAssistant $grades): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $user->school_id)],
            'question' => ['required', 'string', 'min:4', 'max:1000'],
            'mode' => ['nullable', Rule::in(['materi', 'nilai'])],
        ]);

        // Teachers may ask about the grades of the classes they teach (F-11); students only about material.
        if (($data['mode'] ?? 'materi') === 'nilai' && $user->hasRole('teacher')) {
            $result = $grades->answer($user, (int) $data['subject_id'], $data['question']);
            AiMessage::create([
                'school_id' => $user->school_id, 'user_id' => $user->id, 'subject_id' => $result['subject_id'],
                'material_id' => null, 'mode' => 'nilai', 'source_note' => $result['note'],
                'question' => $data['question'], 'answer' => $result['answer'],
            ]);

            return back()->with('success', $result['provider'] === 'gemini'
                ? 'Jawaban dibuat oleh Gemini dari data nilai kelas; nama siswa tidak dikirim ke layanan AI.'
                : 'Jawaban disusun dari data nilai kelas.');
        }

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
