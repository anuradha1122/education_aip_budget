<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('aip_allocation_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_link_id')->constrained('aip_activity_offices')->restrictOnDelete();
            $table->foreignId('destination_link_id')->constrained('aip_activity_offices')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->text('reason');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aip_allocation_transfers');
    }
};
