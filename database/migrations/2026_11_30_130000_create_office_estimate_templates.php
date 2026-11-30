<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('office_estimate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->unique()->constrained('offices')->restrictOnDelete();
            $table->json('template_data');
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('office_estimate_template_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('offices')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('revision');
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->timestamps();
            $table->unique(['office_id', 'revision']);
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Restore a backup to reverse office templates and their history.');
    }
};
