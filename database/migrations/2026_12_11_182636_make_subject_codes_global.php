<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Check existing records before changing the schema.
         * No subjects are merged, deleted, or renumbered.
         */
        $seen = [];

        $subjects = DB::table('subjects')
            ->orderBy('id')
            ->get(['id', 'code']);

        foreach ($subjects as $subject) {
            $normalized = mb_strtoupper(
                trim((string) $subject->code)
            );

            if ($normalized === '') {
                throw new RuntimeException(
                    'Cannot make subjects global: subject ID '.
                    $subject->id.
                    ' has a blank code.'
                );
            }

            if (array_key_exists($normalized, $seen)) {
                throw new RuntimeException(
                    'Cannot make subjects global: subject IDs '.
                    $seen[$normalized].
                    ' and '.
                    $subject->id.
                    ' have the same normalized code. Review them first.'
                );
            }

            $seen[$normalized] = $subject->id;
        }

        Schema::table('subjects', function (Blueprint $table) {
            // Existing office values are retained for historical reference.
            // New subjects will not need an office.
            $table->foreignId('office_id')
                ->nullable()
                ->change();

            $table->unique(
                'code',
                'subjects_code_global_unique'
            );
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Restoring a verified backup is required to reverse the global subject migration.'
        );
    }
};