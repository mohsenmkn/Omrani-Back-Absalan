<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('contractor_id')->nullable()->after('assigned_to')->constrained('contractors')->nullOnDelete();
            $table->decimal('target_quantity', 15, 3)->nullable()->after('progress_percent');
        });

        Schema::create('task_progress_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('cumulative_quantity', 15, 3);
            $table->decimal('progress_percent', 5, 2);
            $table->text('notes')->nullable();
            $table->timestamp('reported_at');
            $table->timestamps();
            $table->index(['task_id', 'reported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_progress_entries');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contractor_id');
            $table->dropColumn('target_quantity');
        });
    }
};
