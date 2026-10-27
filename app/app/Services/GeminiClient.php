<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

class GeminiClient
{
    public function __construct(private readonly HttpFactory $http) {}

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.key'));
    }

    public function answer(string $question, string $context, string $source): string
    {
        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $response = $this->http
            ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 300)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'systemInstruction' => [
                    'parts' => [[
                        'text' => 'Kamu adalah tutor sekolah berbahasa Indonesia. Jawab hanya berdasarkan materi yang diberikan. Jangan menambah fakta dari luar materi. Jika materi tidak cukup, katakan dengan jujur. Gunakan bahasa sederhana, ringkas, tanpa Markdown, dan jangan mengarang kutipan.',
                    ]],
                ],
                'contents' => [[
                    'role' => 'user',
                    'parts' => [[
                        'text' => "Sumber: {$source}\n\nMateri:\n{$context}\n\nPertanyaan siswa:\n{$question}",
                    ]],
                ]],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'maxOutputTokens' => 600,
                ],
            ]);

        $response->throw();
        $answer = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text'));
        if ($answer === '') {
            throw new RuntimeException('Gemini returned an empty answer.');
        }

        return $answer;
    }
}
