<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BudgetReportActivityDataService
{
    /**
     * Load activity details for already-authorized assignment IDs.
     *
     * The caller must apply report access restrictions before calling.
     *
     * @param array<int, int> $assignmentIds
     * @return array<int, array<string, mixed>>
     */
    public function forAssignments(array $assignmentIds): array
    {
        $ids = [];

        foreach ($assignmentIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new InvalidArgumentException(
                    'Assignment IDs must be positive integers.'
                );
            }

            $ids[$id] = $id;
        }

        $result = [];

        foreach (array_chunk(array_values($ids), 500) as $chunk) {
            $assignments = DB::table('aip_activity_offices as ao')
                ->join('aip_activities as activity', 'activity.id', '=', 'ao.aip_activity_id')
                ->join('offices as office', 'office.id', '=', 'ao.office_id')
                ->leftJoin('subjects as subject', 'subject.id', '=', 'ao.subject_id')
                ->leftJoin('officers as officer', 'officer.id', '=', 'ao.officer_id')
                ->leftJoin(
                    'designations as designation',
                    'designation.id',
                    '=',
                    'officer.designation_id'
                )
                ->whereIn('ao.id', $chunk)
                ->get([
                    'ao.id as assignment_id',
                    'ao.office_id',
                    'ao.subject_id',
                    'activity.id as activity_id',
                    'activity.activity_number',
                    'activity.description as activity_description',
                    'activity.level',
                    'activity.location as activity_location',
                    'office.code as office_code',
                    'office.name as office_name',
                    'subject.code as subject_code',
                    'subject.name as subject_name',
                    'officer.name as officer_name',
                    'designation.name as designation_name',
                ]);

            foreach ($assignments as $assignment) {
                $result[(int) $assignment->assignment_id] = [
                    'assignment_id' => (int) $assignment->assignment_id,
                    'office_id' => (int) $assignment->office_id,
                    'subject_id' => $assignment->subject_id === null
                        ? null
                        : (int) $assignment->subject_id,
                    'activity_id' => (int) $assignment->activity_id,
                    'activity_number' => (string) $assignment->activity_number,
                    'activity_description' => $assignment->activity_description,
                    'level' => $assignment->level,
                    'activity_location' => $assignment->activity_location,
                    'office_code' => $assignment->office_code,
                    'office_name' => $assignment->office_name,
                    'subject_code' => $assignment->subject_code,
                    'subject_name' => $assignment->subject_name,
                    'officer_name' => $assignment->officer_name,
                    'designation_name' => $assignment->designation_name,
                    'funding_entries' => [],
                ];
            }

            $funding = DB::table('aip_activity_offices as ao')
                ->join(
                    'aip_activity_funding_entries as entry',
                    'entry.aip_activity_id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->leftJoin('funds as fund', 'fund.id', '=', 'entry.fund_id')
                ->leftJoin('votes as vote', 'vote.id', '=', 'entry.vote_id')
                ->whereIn('ao.id', $chunk)
                ->orderBy('entry.id')
                ->get([
                    'ao.id as assignment_id',
                    'fund.code as fund_code',
                    'fund.name as fund_name',
                    'vote.code as vote_code',
                    'vote.description as vote_description',
                ]);

            foreach ($funding as $entry) {
                $assignmentId = (int) $entry->assignment_id;

                if (! isset($result[$assignmentId])) {
                    continue;
                }

                $result[$assignmentId]['funding_entries'][] = [
                    'fund_code' => $entry->fund_code,
                    'fund_name' => $entry->fund_name,
                    'vote_code' => $entry->vote_code,
                    'vote_description' => $entry->vote_description,
                ];
            }
        }

        return $result;
    }
}