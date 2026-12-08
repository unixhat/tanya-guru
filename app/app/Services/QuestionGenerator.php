<?php

namespace App\Services;

use App\Models\Material;
use App\Support\Terms;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drafts short-answer questions with an answer key from one material. Gemini writes them when it is reachable; otherwise
 * fill-in-the-blank questions are cut from the material's own sentences, so a draft always comes from the material.
 */
class QuestionGenerator
{
    public const INSTRUCTION = 'Kamu membantu guru sekolah menyusun soal latihan berbahasa Indonesia. Soal hanya boleh diambil dari materi yang diberikan. Setiap soal dijawab singkat: satu sampai empat kata, satu angka, atau satu persamaan. Balas hanya dengan JSON array tanpa teks lain, dengan bentuk [{"soal": "...", "kunci": "..."}].';

    public function __construct(private readonly GeminiClient $gemini) {}

    /** @return array{questions: array<int, array{question: string, answer: string}>, provider: string} */
    public function draft(Material $material, int $count): array
    {
        $count = max(1, min(5, $count));
        $context = $this->context($material);

        if ($this->gemini->isConfigured()) {
            try {
                $raw = $this->gemini->generate(
                    self::INSTRUCTION,
                    "Judul materi: {$material->title}\nBab: {$material->chapter}\n\nMateri:\n{$context}\n\nSusun {$count} soal.",
                    800,
                    0.4,
                );
                $questions = $this->parse($raw, $count);
                if ($questions !== []) {
                    return ['questions' => $questions, 'provider' => 'gemini'];
                }
                Log::channel('ai')->warning('Gemini question draft was not valid JSON.', ['raw' => mb_substr($raw, 0, 300)]);
            } catch (Throwable $exception) {
                Log::channel('ai')->warning('Gemini question draft failed; using cloze questions.', ['exception_class' => $exception::class, 'message' => mb_substr($exception->getMessage(), 0, 300)]);
            }
        }

        return ['questions' => $this->cloze($context, $count), 'provider' => 'material'];
    }

    /** @return array<int, array{question: string, answer: string}> */
    public function parse(string $raw, int $count): array
    {
        $start = strpos($raw, '[');
        $end = strrpos($raw, ']');
        if ($start === false || $end === false || $end <= $start) {
            return [];
        }
        $items = json_decode(substr($raw, $start, $end - $start + 1), true);
        if (! is_array($items)) {
            return [];
        }

        return collect($items)
            ->filter(fn ($item) => is_array($item) && filled($item['soal'] ?? null) && filled($item['kunci'] ?? null))
            ->map(fn ($item) => [
                'question' => Str::limit(trim((string) $item['soal']), 500, ''),
                'answer' => Str::limit(trim((string) $item['kunci']), 120, ''),
            ])
            ->take($count)
            ->values()
            ->all();
    }

    /** Fill-in-the-blank questions: the longest keyword of a sentence becomes the blank and the key. */
    public function cloze(string $text, int $count): array
    {
        $sentences = collect(preg_split('/(?<=[.!?])\s+|\R+/u', $text))
            ->map(fn ($sentence) => trim($sentence))
            ->filter(fn ($sentence) => str_word_count($sentence) >= 6 || mb_strlen($sentence) >= 40);

        return $sentences->map(function ($sentence) {
            $keyword = collect(Terms::of($sentence))->sortByDesc(fn ($term) => mb_strlen($term))->first();
            if (! $keyword) {
                return null;
            }
            $blank = preg_replace('/\b'.preg_quote($keyword, '/').'\b/iu', '....', $sentence, 1);

            return ['question' => 'Lengkapi kalimat berikut sesuai materi: '.$blank, 'answer' => $keyword];
        })->filter()->take($count)->values()->all();
    }

    /**
     * At most 8,000 characters of the material, taken from chunks spread over the whole chapter. The first 8,000
     * characters of a textbook chapter are only its opening, so every draft asked about the first subsection.
     */
    private function context(Material $material): string
    {
        $chunks = $material->chunks()->pluck('content')->all();
        $total = array_sum(array_map('mb_strlen', $chunks));
        if ($chunks === [] || $total <= 8000) {
            return Str::limit(trim(MaterialIndexer::plainText($material->content)), 8000, '');
        }
        $take = max(1, intdiv(8000, MaterialIndexer::CHUNK_CHARS + 1));
        $step = count($chunks) / $take;
        $picked = [];
        for ($i = 0; $i < $take; $i++) {
            $picked[] = $chunks[(int) floor($i * $step)];
        }

        return Str::limit(implode("\n", $picked), 8000, '');
    }
}
