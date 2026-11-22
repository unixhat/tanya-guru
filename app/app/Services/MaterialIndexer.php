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
        $chunks = $this->split(strip_tags($material->content));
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

    /** @return array<int, string> */
    public function split(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+|\R{2,}/u', trim($text)) ?: [];
        $chunks = [];
        $current = '';
        foreach ($sentences as $sentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $sentence));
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
