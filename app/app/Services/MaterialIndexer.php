<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialChunk;
use App\Support\Terms;
use Illuminate\Support\Facades\DB;

/**
 * Splits a material into chunks of about 700 characters on paragraph and sentence boundaries and stores each chunk with
 * its term counts, so retrieval can rank chunks (BM25) instead of whole documents.
 */
class MaterialIndexer
{
    public const CHUNK_CHARS = 700;

    public function index(Material $material): int
    {
        $chunks = $this->split(self::plainText($material->content));
        $titleTerms = Terms::counts($material->title.' '.$material->chapter);

        DB::transaction(function () use ($material, $chunks, $titleTerms) {
            MaterialChunk::where('material_id', $material->id)->delete();
            foreach ($chunks as $position => $text) {
                $terms = Terms::counts($text);
                foreach ($titleTerms as $term => $count) {      // title and chapter words describe every chunk
                    $terms[$term] = ($terms[$term] ?? 0) + $count;
                }
                MaterialChunk::create([
                    'material_id' => $material->id,
                    'position' => $position,
                    'content' => $text,
                    'terms' => $terms,
                    'length' => max(array_sum($terms), 1),
                ]);
            }
        });

        return count($chunks);
    }

    /**
     * Text without HTML tags. strip_tags() also drops everything after a bare "<", so one "x < 5" in a maths chapter
     * removed most of the chapter from the index; only real tags are taken out here.
     */
    public static function plainText(string $text): string
    {
        return preg_replace('/<\/?[a-zA-Z][a-zA-Z0-9-]*(?:\s[^<>]*)?\/?>/', ' ', $text) ?? $text;
    }

    /** @return array<int, string> */
    public function split(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+|\R{2,}/u', trim(MaterialTextExtractor::clean($text))) ?: [];
        $pieces = [];
        foreach ($sentences as $sentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $sentence));
            // Text from a PDF often has no sentence punctuation for pages at a time; cut such a run at word boundaries
            // so no chunk grows far past CHUNK_CHARS (one 5,000-character chunk drowns BM25 and the prompt).
            while (mb_strlen($sentence) > self::CHUNK_CHARS) {
                $cut = mb_strrpos(mb_substr($sentence, 0, self::CHUNK_CHARS), ' ') ?: self::CHUNK_CHARS;
                $pieces[] = trim(mb_substr($sentence, 0, $cut));
                $sentence = trim(mb_substr($sentence, $cut));
            }
            $pieces[] = $sentence;
        }
        $chunks = [];
        $current = '';
        foreach ($pieces as $sentence) {
            if ($sentence === '') {
                continue;
            }
            if ($current !== '' && mb_strlen($current) + mb_strlen($sentence) + 1 > self::CHUNK_CHARS) {
                $chunks[] = $current;
                $current = '';
            }
            $current = trim($current.' '.$sentence);
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
