<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser;

class MaterialTextExtractor
{
    public function extract(string $path, string $extension): string
    {
        return match (strtolower($extension)) {
            'txt' => trim((string) file_get_contents($path)),
            'pdf' => trim((new Parser)->parseFile($path)->getText()),
            'docx' => $this->fromWord($path),
            default => throw new RuntimeException('Format materi belum didukung.'),
        };
    }

    private function fromWord(string $path): string
    {
        $document = IOFactory::load($path);
        $parts = [];
        foreach ($document->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if (method_exists($element, 'getText')) {
                    $parts[] = $element->getText();
                }
            }
        }

        return trim(implode("\n", $parts));
    }
}
