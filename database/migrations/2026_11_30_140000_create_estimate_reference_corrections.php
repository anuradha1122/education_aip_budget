<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('estimate_reference_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained('estimates')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('old_reference', 100);
            $table->string('new_reference', 100);
            $table->text('reason');
            $table->timestamps();
        });
    }
    public function down(): void { throw new RuntimeException('Reference correction history cannot be rolled back automatically.'); }
};
