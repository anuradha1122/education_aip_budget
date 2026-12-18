<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

class BudgetReportProgrammeDataService
{
    /**
     * Load approved programme details for authorized activity-office links.
     *
     * The caller must authorize and filter every assignment ID before
     * calling this method. This service does not determine user access.
     *
     * Results are grouped by activity-office assignment ID.
     *
     * @param array<int, int> $assignmentIds
     * @return array<int, array<int, array<string, mixed>>>
     *
     * @throws JsonException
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

        foreach ($ids as $id) {
            $result[$id] = [];
        }

        foreach (array_chunk(array_values($ids), 500) as $chunk) {
            $estimates = DB::table('estimates as e')
                ->leftJoin(
                    'programme_actuals as actual',
                    'actual.estimate_id',
                    '=',
                    'e.id'
                )
                ->whereIn('e.aip_activity_office_id', $chunk)
                ->where('e.draft_status', 'approved')
                ->orderBy('e.aip_activity_office_id')
                ->orderBy('e.id')
                ->get([
                    'e.id',
                    'e.aip_activity_office_id',
                    'e.reference',
                    'e.title',
                    'e.form_data',
                    'actual.status as actual_status',
                    'actual.teachers',
                    'actual.students',
                    'actual.isas',
                    'actual.principals',
                    'actual.officers',
                    'actual.non_academic',
                    'actual.community',
                    'actual.expenditure_amount',
                    'actual.stationery_amount',
                ]);

            foreach ($estimates as $estimate) {
                $form = json_decode(
                    $estimate->form_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (! is_array($form)) {
                    throw new InvalidArgumentException(
                        'Approved estimate '.$estimate->id.
                        ' has an invalid saved form.'
                    );
                }

                $actualRecorded = $estimate->actual_status === 'approved';

                $result[(int) $estimate->aip_activity_office_id][] = [
                    'estimate_id' => (int) $estimate->id,
                    'reference' => $estimate->reference,
                    'title' => $estimate->title,
                    'document_date' => $form['document_date'] ?? null,
                    'event_dates' => $form['event_dates'] ?? null,
                    'programme_start_date' =>
                        $form['programme_start_date'] ?? null,
                    'programme_end_date' =>
                        $form['programme_end_date'] ?? null,
                    'programme_days' => $this->programmeDays(
                        $form['programme_start_date'] ?? null,
                        $form['programme_end_date'] ?? null
                    ),
                    'planned_participants' =>
                        $form['planned_participants'] ?? null,
                    'location' => $form['location'] ?? null,
                    'programme_type_name' =>
                        $form['programme_type_name'] ?? null,
                    'saved_fund' => $form['fund'] ?? null,
                    'saved_vote' => $form['vote'] ?? null,
                    'estimate_total_cents' =>
                        isset($form['total_in_cents'])
                            ? (string) $form['total_in_cents']
                            : null,
                    'balance_status' => $actualRecorded
                        ? 'actual_recorded'
                        : 'held',
                    'actual' => $actualRecorded
                        ? [
                            'teachers' => $this->nullableInt(
                                $estimate->teachers
                            ),
                            'students' => $this->nullableInt(
                                $estimate->students
                            ),
                            'isas' => $this->nullableInt(
                                $estimate->isas
                            ),
                            'principals' => $this->nullableInt(
                                $estimate->principals
                            ),
                            'officers' => $this->nullableInt(
                                $estimate->officers
                            ),
                            'non_academic' => $this->nullableInt(
                                $estimate->non_academic
                            ),
                            'community' => $this->nullableInt(
                                $estimate->community
                            ),
                            'expenditure_amount' =>
                                $estimate->expenditure_amount === null
                                    ? null
                                    : (string) $estimate->expenditure_amount,
                            'stationery_amount' =>
                                $estimate->stationery_amount === null
                                    ? null
                                    : (string) $estimate->stationery_amount,
                        ]
                        : null,
                ];
            }
        }

        return $result;
    }

    private function programmeDays(mixed $start, mixed $end): ?int
    {
        if (! is_string($start) || ! is_string($end)) {
            return null;
        }

        $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $end);

        if (
            $startDate === false
            || $endDate === false
            || $startDate->format('Y-m-d') !== $start
            || $endDate->format('Y-m-d') !== $end
            || $endDate < $startDate
        ) {
            return null;
        }

        return (int) $startDate->diff($endDate)->days + 1;
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}