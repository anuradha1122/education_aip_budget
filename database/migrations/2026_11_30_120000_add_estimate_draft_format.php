<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('estimates', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('draft_status', 20)->nullable();
            $table->json('form_data')->nullable();
        });
        Schema::create('estimate_draft_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained('estimates')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Restoring a backup is required to reverse stored estimate drafts and their audit history.');
    }
};
