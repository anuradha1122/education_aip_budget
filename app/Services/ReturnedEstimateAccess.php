<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReturnedEstimateAccess
{
    /** A returned estimate belongs to its original creator, within their current office. */
    public function canCorrect(User $user, object $estimate): bool
    {
        if ($estimate->draft_status !== 'draft' || (int) $estimate->created_by !== (int) $user->id || ! $estimate->aip_activity_office_id) return false;
        $scope = app(AipRegisterScope::class)->forUser($user);
        if (! $scope || $scope->role !== 'subject_director') return false;
        if (! DB::table('aip_activity_offices')->where('id', $estimate->aip_activity_office_id)->where('office_id', $scope->office_id)->exists()) return false;
        return DB::table('estimate_workflow_events')->where('estimate_id', $estimate->id)->orderByDesc('id')->value('action') === 'returned';
    }
}
