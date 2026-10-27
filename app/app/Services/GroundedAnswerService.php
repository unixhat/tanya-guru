<?php

namespace App\Services;

use App\Models\Material;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GroundedAnswerService
{
    public function __construct(private readonly GeminiClient $gemini) {}

    public function answer(User $user, int $subjectId, string $question): array
    {
        $terms = collect(preg_split('/[^\pL\pN]+/u', Str::lower($question)))
            ->filter(fn ($term) => mb_strlen($term) >= 3)
            ->reject(fn ($term) => in_array($term, ['yang', 'dan', 'dengan', 'untuk', 'dari', 'apa', 'bagaimana', 'kenapa', 'itu', 'ini', 'saya', 'bisa', 'tolong'], true))
            ->unique()->values();

        $query = Material::query()
            ->where('school_id', $user->school_id)
            ->whereNotNull('published_at');

        if ($user->hasRole('student')) {
            $query->where('classroom_id', $user->classroom_id);
        } elseif ($user->hasRole('teacher')) {
            $query->where('teacher_id', $user->id);
        }

        $ranked = $query->get()->map(function (Material $material) use ($terms) {
            $title = Str::lower($material->title);
            $chapter = Str::lower((string) $material->chapter);
            $content = Str::lower($material->content);
            $score = $terms->sum(fn ($term) => (substr_count($title, $term) * 4)
                + (substr_count($chapter, $term) * 2)
                + substr_count($content, $term));

            return [$material, $score];
        })->sortByDesc(fn ($item) => $item[1])->values();
        $bestInSelectedSubject = $ranked->first(fn ($item) => $item[0]->subject_id === $subjectId && $item[1] > 0);
        $best = $bestInSelectedSubject ?? $ranked->first();

        if (! $best || $best[1] === 0) {
            return [
                'answer' => 'Jawabannya belum ditemukan di materi sekolah yang tersedia. Coba gunakan kata kunci sesuai judul bab atau tanyakan kepada guru.',
                'material' => null,
                'provider' => 'none',
            ];
        }

        [$material] = $best;
        $paragraphs = collect(preg_split('/\R{2,}|(?<=[.!?])\s+(?=[A-Z0-9])/u', strip_tags($material->content)))
            ->map(fn ($paragraph) => trim($paragraph))
            ->filter();
        $selected = $paragraphs->sortByDesc(function ($paragraph) use ($terms) {
            $lower = Str::lower($paragraph);

            return $terms->sum(fn ($term) => substr_count($lower, $term));
        })->take(3)->values()->implode(' ');

        $context = Str::limit(trim($material->content), 12000, '');
        if ($this->gemini->isConfigured()) {
            try {
                $answer = $this->gemini->answer(
                    $question,
                    $context,
                    $material->source_label ?: $material->title,
                );

                return ['answer' => $answer, 'material' => $material, 'provider' => 'gemini'];
            } catch (Throwable $exception) {
                Log::warning('Gemini request failed; using the grounded fallback.', [
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return [
            'answer' => $selected ?: Str::limit($material->content, 900),
            'material' => $material,
            'provider' => 'grounded-fallback',
        ];
    }
}
