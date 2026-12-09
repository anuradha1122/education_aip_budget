<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_actuals', function (Blueprint $table) {
            $table->id();

            $table->foreignId('estimate_id')
                ->unique()
                ->constrained('estimates')
                ->restrictOnDelete();

            $table->unsignedInteger('teachers')->nullable();
            $table->unsignedInteger('students')->nullable();
            $table->unsignedInteger('isas')->nullable();
            $table->unsignedInteger('principals')->nullable();
            $table->unsignedInteger('officers')->nullable();
            $table->unsignedInteger('non_academic')->nullable();
            $table->unsignedInteger('community')->nullable();

            $table->decimal('expenditure_amount', 15, 2)->nullable();
            $table->decimal('stationery_amount', 15, 2)->nullable();

            $table->string('status', 20)->default('draft');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('approved_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_actuals');
    }
};