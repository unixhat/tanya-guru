<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Daily copy of the learning data as JSON (NF-09), run by the scheduler. Password hashes and remember tokens stay out of
 * the file, and only the newest KEEP files are kept.
 */
class DatabaseSnapshotService
{
    public const KEEP = 7;

    private const TABLES = [
        'schools', 'classrooms', 'subjects', 'assessment_types', 'users', 'teaching_assignments',
        'materials', 'assignments', 'submissions', 'grades', 'exercises', 'risk_predictions', 'model_predictions', 'ai_messages',
    ];

    private const SECRET_COLUMNS = ['password', 'remember_token'];

    /** Writes backups/tanya-<date>.json and returns its path on the local disk. */
    public function capture(): string
    {
        $snapshot = ['created_at' => now()->toIso8601String(), 'tables' => []];
        foreach (self::TABLES as $table) {
            $snapshot['tables'][$table] = DB::table($table)->orderBy('id')->get()
                ->map(fn ($row) => array_diff_key((array) $row, array_flip(self::SECRET_COLUMNS)))->all();
        }
        $path = 'backups/tanya-'.now()->format('Y-m-d').'.json';
        Storage::disk('local')->put($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->prune();

        return $path;
    }

    private function prune(): void
    {
        $disk = Storage::disk('local');
        collect($disk->files('backups'))
            ->filter(fn ($file) => preg_match('#^backups/tanya-\d{4}-\d{2}-\d{2}\.json$#', $file))
            ->sort()->reverse()->slice(self::KEEP)
            ->each(fn ($file) => $disk->delete($file));
        $disk->delete('backups/latest.json');   // the old per-request snapshot, which carried password hashes
    }
}
