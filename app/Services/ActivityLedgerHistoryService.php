<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ActivityLedgerHistoryService
{
    /**
     * Return allocation and saved-actual history for one assignment.
     *
     * The controller must authorize the assignment before calling this
     * service. This service does not create a public route.
     */
    public function forAssignment(int $assignmentId): array
    {
        $exists = DB::table('aip_activity_offices')
            ->where('id', $assignmentId)
            ->exists();

        abort_unless($exists, 404);

        $allocationHistory = DB::table('aip_allocation_events as event')
            ->leftJoin(
                'users as actor',
                'actor.id',
                '=',
                'event.actor_id'
            )
            ->where(
                'event.aip_activity_office_id',
                $assignmentId
            )
            ->orderBy('event.id')
            ->get([
                'event.id',
                'event.old_amount',
                'event.new_amount',
                'event.reason',
                'event.revision',
                'event.created_at',
                'actor.name as actor_name',
            ])
            ->map(fn ($event) => [
                'id' => $event->id,
                'old_amount' => $event->old_amount === null
                    ? null
                    : (string) $event->old_amount,
                'new_amount' => $event->new_amount === null
                    ? null
                    : (string) $event->new_amount,
                'reason' => $event->reason,
                'revision' => (int) $event->revision,
                'created_at' => $event->created_at,
                'actor_name' => $event->actor_name,
            ])
            ->values()
            ->all();

        $actualHistory = DB::table('programme_actual_events as event')
            ->join(
                'programme_actuals as actual',
                'actual.id',
                '=',
                'event.programme_actual_id'
            )
            ->join(
                'estimates as estimate',
                'estimate.id',
                '=',
                'actual.estimate_id'
            )
            ->leftJoin(
                'users as actor',
                'actor.id',
                '=',
                'event.actor_id'
            )
            ->where(
                'estimate.aip_activity_office_id',
                $assignmentId
            )
            ->where('estimate.draft_status', 'approved')
            ->where('actual.status', 'approved')
            ->orderBy('event.id')
            ->get([
                'event.id',
                'event.action',
                'event.old_values',
                'event.new_values',
                'event.created_at',
                'estimate.id as estimate_id',
                'estimate.reference as estimate_reference',
                'estimate.title as estimate_title',
                'actor.name as actor_name',
            ])
            ->map(fn ($event) => [
                'id' => $event->id,
                'action' => $event->action,
                'estimate_id' => $event->estimate_id,
                'estimate_reference' => $event->estimate_reference,
                'estimate_title' => $event->estimate_title,
                'old_values' => $event->old_values === null
                    ? null
                    : json_decode(
                        $event->old_values,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    ),
                'new_values' => json_decode(
                    $event->new_values,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                ),
                'created_at' => $event->created_at,
                'actor_name' => $event->actor_name,
            ])
            ->values()
            ->all();

        return [
            'allocation_history' => $allocationHistory,
            'actual_history' => $actualHistory,
        ];
    }
}