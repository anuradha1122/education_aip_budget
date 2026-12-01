<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('financial_years', function (Blueprint $table) {
            $table->boolean('auto_close_enabled')->default(true);
        });
        // Preserve the intent of years that were reopened before this feature.
        DB::table('financial_years')->whereExists(function ($query) {
            $query->selectRaw('1')->from('financial_year_audit_events as e')
                ->whereColumn('e.financial_year_id', 'financial_years.id')->where('e.action', 'reopened');
        })->update(['auto_close_enabled' => false]);
    }

    public function down(): void
    {
        throw new RuntimeException('Automatic close configuration and its history cannot be rolled back automatically.');
    }
};
