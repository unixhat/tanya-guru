<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Downloads of materials and assignment attachments, limited to the teacher who owns them and the students of the class. */
class FileController extends Controller
{
    public function material(Request $request, Material $material): Response
    {
        $user = $request->user();
        abort_unless($material->school_id === $user->school_id && $material->published_at
            && ($material->teacher_id === $user->id || ($user->hasRole('student') && $material->classroom_id === $user->classroom_id)), 403);

        if ($material->file_path && Storage::disk('local')->exists($material->file_path)) {
            return Storage::disk('local')->download($material->file_path, $material->file_name ?: basename($material->file_path));
        }

        return response()->streamDownload(function () use ($material) {
            echo $material->title."\n".trim($material->chapter.' · '.$material->source_label, ' ·')."\n\n".$material->content."\n";
        }, Str::slug($material->title).'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function attachment(Request $request, Assignment $assignment): Response
    {
        $user = $request->user();
        abort_unless($assignment->attachment_path && $assignment->school_id === $user->school_id
            && ($assignment->teacher_id === $user->id || ($user->hasRole('student') && $assignment->classroom_id === $user->classroom_id)), 403);

        return Storage::disk('local')->download($assignment->attachment_path, $assignment->attachment_name ?: basename($assignment->attachment_path));
    }
}
