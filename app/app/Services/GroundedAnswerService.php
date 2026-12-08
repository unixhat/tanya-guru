<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialChunk;
use App\Models\User;
use App\Support\Terms;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Retrieval-Augmented Generation over the school's own material: rank material chunks with BM25 inside the user's
 * access scope, send the best chunks of the best material to Gemini, and keep the material as the cited source.
 */
class GroundedAnswerService
{
    private const K1 = 1.2;
    private const B = 0.75;
    // Six chunks (about 4,000 characters): a textbook chapter has 50-130 chunks and the passage that answers a question
    // often ranks fourth or fifth behind chunks that only repeat the chapter's words; three missed it.
    private const TOP_CHUNKS = 6;

    public function __construct(private readonly GeminiClient $gemini, private readonly MaterialIndexer $indexer) {}

    public function answer(User $user, int $subjectId, string $question): array
    {
        $terms = collect(Terms::of($question))->unique()->values();
        $ranked = $this->rank($this->chunksFor($user), $terms);

        if ($ranked->isEmpty()) {
            return [
                'answer' => 'Jawabannya belum ditemukan di materi sekolah yang tersedia. Coba gunakan kata kunci sesuai judul bab atau tanyakan kepada guru.',
                'material' => null,
                'provider' => 'none',
            ];
        }

        $inSubject = $ranked->filter(fn ($item) => $item[0]->material->subject_id === $subjectId)->values();
        $pool = $inSubject->isNotEmpty() ? $inSubject : $ranked;
        $material = $pool->first()[0]->material;
        $chunks = $pool->filter(fn ($item) => $item[0]->material_id === $material->id)
            ->take(self::TOP_CHUNKS)
            ->sortBy(fn ($item) => $item[0]->position)
            ->map(fn ($item) => $item[0]->content);
        $context = Str::limit($chunks->implode("\n\n"), 12000, '');

        if ($this->gemini->isConfigured()) {
            try {
                $answer = $this->gemini->answer($question, $context, $material->source_label ?: $material->title);

                return ['answer' => $answer, 'material' => $material, 'provider' => 'gemini'];
            } catch (Throwable $exception) {
                Log::channel('ai')->warning('Gemini request failed; using the grounded fallback.', [
                    'exception_class' => $exception::class,
                    'message' => mb_substr($exception->getMessage(), 0, 300),
                ]);
            }
        }

        return [
            'answer' => Str::limit($pool->first()[0]->content, 900),
            'material' => $material,
            'provider' => 'grounded-fallback',
        ];
    }

    /** Chunks of the published materials this user may read; materials without chunks are indexed first. */
    public function chunksFor(User $user): Collection
    {
        $query = Material::query()
            ->where('school_id', $user->school_id)
            ->whereNotNull('published_at')
            ->withCount('chunks');
        if ($user->hasRole('student')) {
            $query->where('classroom_id', $user->classroom_id);
        } elseif ($user->hasRole('teacher')) {
            $query->where('teacher_id', $user->id);
        }
        $materials = $query->get();
        $materials->where('chunks_count', 0)->each(fn (Material $material) => $this->indexer->index($material));

        return MaterialChunk::with('material.subject')->whereIn('material_id', $materials->pluck('id'))->get();
    }

    /**
     * BM25 score of every chunk for the question terms; returns [chunk, score] pairs with score > 0, best first.
     *
     * @param  Collection<int, MaterialChunk>  $chunks
     * @param  Collection<int, string>  $terms
     */
    public function rank(Collection $chunks, Collection $terms): Collection
    {
        if ($chunks->isEmpty() || $terms->isEmpty()) {
            return collect();
        }
        $n = $chunks->count();
        $avgLength = max($chunks->avg('length'), 1);
        $idf = $terms->mapWithKeys(function ($term) use ($chunks, $n) {
            $df = $chunks->filter(fn ($chunk) => isset($chunk->terms[$term]))->count();

            return [$term => log(1 + ($n - $df + 0.5) / ($df + 0.5))];
        });

        return $chunks->map(function (MaterialChunk $chunk) use ($terms, $idf, $avgLength) {
            $score = 0.0;
            foreach ($terms as $term) {
                $tf = $chunk->terms[$term] ?? 0;
                if ($tf > 0) {
                    $score += $idf[$term] * ($tf * (self::K1 + 1))
                        / ($tf + self::K1 * (1 - self::B + self::B * $chunk->length / $avgLength));
                }
            }

            return [$chunk, round($score, 4)];
        })->filter(fn ($item) => $item[1] > 0)->sortByDesc(fn ($item) => $item[1])->values();
    }
}
