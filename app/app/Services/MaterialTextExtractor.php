<?php

namespace App\Services;

use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser;

class MaterialTextExtractor
{
    public function extract(string $path, string $extension): string
    {
        $text = match (strtolower($extension)) {
            'txt' => (string) file_get_contents($path),
            'pdf' => (new Parser)->parseFile($path)->getText(),
            'docx' => $this->fromWord($path),
            default => throw new RuntimeException('Format materi belum didukung.'),
        };

        return self::clean($text);
    }

    /**
     * Valid UTF-8 without control characters. Text from real school PDFs (the ministry's textbooks) carries malformed
     * bytes: MySQL rejects them ("Incorrect string value") and the chunker's /u regex returns nothing.
     */
    public static function clean(string $text): string
    {
        $substitute = mb_substitute_character();
        mb_substitute_character('none');                 // drop malformed bytes instead of writing "?" into the text
        $text = mb_scrub($text, 'UTF-8');
        mb_substitute_character($substitute);
        $text = preg_replace('/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}\x{FFFD}]/u', ' ', $text) ?? $text;

        return trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
    }

    private function fromWord(string $path): string
    {
        $document = IOFactory::load($path);
        $parts = [];
        foreach ($document->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $parts[] = $this->textOf($element);
            }
        }

        return trim(implode("\n", array_filter($parts, fn (string $part) => trim($part) !== '')));
    }

    /** Text of one Word element; tables are read row by row, because school modules keep most of their content in tables. */
    private function textOf(object $element): string
    {
        if ($element instanceof Table) {
            $rows = [];
            foreach ($element->getRows() as $row) {
                $cells = [];
                foreach ($row->getCells() as $cell) {
                    $cells[] = trim(implode(' ', array_map(fn ($child) => $this->textOf($child), $cell->getElements())));
                }
                $rows[] = implode(' | ', array_filter($cells, fn (string $cell) => $cell !== ''));
            }

            return implode("\n", array_filter($rows, fn (string $row) => $row !== ''));
        }
        if (method_exists($element, 'getText')) {
            $text = $element->getText();

            return is_string($text) ? $text : (is_object($text) ? $this->textOf($text) : '');
        }
        if (method_exists($element, 'getElements')) {
            return implode("\n", array_map(fn ($child) => $this->textOf($child), $element->getElements()));
        }

        return '';
    }
}
