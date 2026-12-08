<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('aip_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aip_activity_office_id')->unique()->constrained('aip_activity_offices')->restrictOnDelete();
            $table->decimal('amount', 15, 2)->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('aip_allocation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aip_activity_office_id')->constrained('aip_activity_offices')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('old_amount', 15, 2)->nullable();
            $table->decimal('new_amount', 15, 2)->nullable();
            $table->unsignedInteger('revision');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('aip_allocation_events');
        Schema::dropIfExists('aip_allocations');
    }
};
