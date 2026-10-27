<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DatabaseSnapshotService
{
    private const TABLES = [
        'schools', 'classrooms', 'subjects', 'assessment_types', 'users', 'teaching_assignments',
        'materials', 'assignments', 'submissions', 'grades', 'exercises', 'risk_predictions', 'ai_messages',
    ];

    public function capture(): void
    {
        $snapshot = ['created_at' => now()->toIso8601String(), 'tables' => []];
        foreach (self::TABLES as $table) {
            $snapshot['tables'][$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        Storage::disk('local')->put('backups/latest.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
