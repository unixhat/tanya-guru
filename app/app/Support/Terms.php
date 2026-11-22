<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Indonesian keyword extraction shared by the material index and the question side of retrieval. */
class Terms
{
    private const STOPWORDS = [
        'yang', 'dan', 'dengan', 'untuk', 'dari', 'apa', 'bagaimana', 'kenapa', 'mengapa', 'itu', 'ini', 'saya', 'bisa',
        'tolong', 'adalah', 'atau', 'pada', 'dalam', 'akan', 'oleh', 'juga', 'agar', 'karena', 'tidak', 'ada', 'kami',
        'kita', 'kamu', 'dia', 'mereka', 'jika', 'maka', 'lalu', 'sehingga', 'tersebut', 'setiap', 'sama', 'para',
        'sebagai', 'telah', 'sudah', 'belum', 'hanya', 'lebih', 'secara', 'antara', 'tentang', 'apakah', 'jelaskan',
        'sebutkan', 'tuliskan', 'berapa', 'mana', 'siapa', 'kapan', 'dimaksud', 'maksud', 'contoh', 'cara',
    ];

    /** @return array<int, string> */
    public static function of(string $text): array
    {
        return collect(preg_split('/[^\pL\pN]+/u', Str::lower($text)))
            ->filter(fn ($term) => mb_strlen($term) >= 3 && ! in_array($term, self::STOPWORDS, true))
            ->values()
            ->all();
    }

    /** @return array<string, int> term => count */
    public static function counts(string $text): array
    {
        return array_count_values(self::of($text));
    }
}
