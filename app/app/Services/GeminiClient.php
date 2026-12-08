<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

class GeminiClient
{
    public const TUTOR_INSTRUCTION = 'Kamu adalah tutor sekolah berbahasa Indonesia. Jawab hanya berdasarkan materi yang diberikan. Jangan menambah fakta dari luar materi. Jika materi tidak cukup, katakan dengan jujur. Gunakan bahasa sederhana, ringkas, tanpa Markdown, dan jangan mengarang kutipan.';

    public function __construct(private readonly HttpFactory $http) {}

    public function isConfigured(): bool
    {
        return $this->usesRelay() || filled(config('services.gemini.key'));
    }

    public function answer(string $question, string $context, string $source): string
    {
        return $this->generate(
            self::TUTOR_INSTRUCTION,
            "Sumber: {$source}\n\nMateri:\n{$context}\n\nPertanyaan siswa:\n{$question}",
        );
    }

    /** One generateContent call (directly or through the relay); returns the text of the first candidate. */
    public function generate(string $instruction, string $prompt, int $maxTokens = 600, float $temperature = 0.2): string
    {
        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $payload = [
            'systemInstruction' => [
                'parts' => [[
                    'text' => $instruction,
                ]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [[
                    'text' => $prompt,
                ]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];
        $request = $this->http
            ->acceptJson()
            ->timeout(30)
            ->connectTimeout(5);
        if ($this->usesRelay()) {
            $request->withToken((string) config('services.gemini.relay_token'));
            $url = (string) config('services.gemini.relay_url');
        } else {
            $request->withHeaders(['x-goog-api-key' => config('services.gemini.key')]);
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
        }
        $response = $request->post($url, $payload);

        $response->throw();
        // Gemini may split one answer over several parts ("... paling rendah adalah" + " S03 ..."); join every text part
        // and leave out thought parts, or the answer stops mid-sentence.
        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $answer = trim(collect(is_array($parts) ? $parts : [])
            ->reject(fn ($part) => (bool) data_get($part, 'thought', false))
            ->map(fn ($part) => data_get($part, 'text'))
            ->filter(fn ($text) => is_string($text))
            ->implode(''));
        if ($answer === '') {
            throw new RuntimeException('Gemini returned an empty answer.');
        }

        return $answer;
    }

    private function usesRelay(): bool
    {
        return filled(config('services.gemini.relay_url'))
            && filled(config('services.gemini.relay_token'));
    }
}
