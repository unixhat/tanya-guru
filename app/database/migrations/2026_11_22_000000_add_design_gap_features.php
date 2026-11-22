<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Features from the design (Web Programming Tugas 3-4) that the first release did not have:
 * material chunks for retrieval, attachments, AI exercises, model predictions, notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('ml_feature', 20)->nullable()->after('code');
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->string('file_name')->nullable()->after('file_path');
        });

        Schema::create('material_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('content');
            $table->json('terms');
            $table->unsignedInteger('length');
            $table->timestamps();
            $table->unique(['material_id', 'position']);
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('description');
            $table->string('attachment_name')->nullable()->after('attachment_path');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->foreignId('material_id')->nullable()->after('subject_id')->constrained()->nullOnDelete();
            $table->string('source', 20)->default('guru')->after('material_id');
        });

        Schema::table('ai_messages', function (Blueprint $table) {
            $table->string('mode', 10)->default('materi')->after('material_id');
            $table->string('source_note')->nullable()->after('mode');
        });

        Schema::create('model_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->decimal('probability', 6, 4);
            $table->boolean('flagged');
            $table->string('status', 60);
            $table->boolean('needs_review')->default(false);
            $table->json('lowest_subjects');
            $table->text('recommendation');
            $table->json('features');
            $table->string('model_name');
            $table->timestamp('calculated_at');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('model_predictions');
        Schema::table('ai_messages', fn (Blueprint $table) => $table->dropColumn(['mode', 'source_note']));
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_id');
            $table->dropColumn('source');
        });
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn(['attachment_path', 'attachment_name']));
        Schema::dropIfExists('material_chunks');
        Schema::table('materials', fn (Blueprint $table) => $table->dropColumn('file_name'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('ml_feature'));
    }
};
