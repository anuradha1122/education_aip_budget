<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_actual_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('programme_actual_id')
                ->constrained('programme_actuals')
                ->restrictOnDelete();

            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('action', 20);

            $table->json('old_values')->nullable();

            $table->json('new_values');

            $table->timestamps();

            $table->index([
                'programme_actual_id',
                'created_at',
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Restoring a backup is required to reverse programme actual audit history.'
        );
    }
};