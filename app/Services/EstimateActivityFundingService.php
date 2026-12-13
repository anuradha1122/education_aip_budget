<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstimateActivityFundingService
{
    /**
     * Get the AIP fund and vote for one activity-office assignment.
     *
     * The caller must check that the user can access the assignment.
     */
    public function forAssignment(int $assignmentId): array
    {
        $assignment = DB::table('aip_activity_offices')
            ->where('id', $assignmentId)
            ->first(['id', 'aip_activity_id']);

        if ($assignment === null) {
            throw ValidationException::withMessages([
                'aip_activity_office_id' =>
                    'The selected activity assignment does not exist.',
            ]);
        }

        $funding = DB::table('aip_activity_funding_entries as entry')
            ->leftJoin(
                'funds as fund',
                'fund.id',
                '=',
                'entry.fund_id'
            )
            ->leftJoin(
                'votes as vote',
                'vote.id',
                '=',
                'entry.vote_id'
            )
            ->where(
                'entry.aip_activity_id',
                $assignment->aip_activity_id
            )
            ->get([
                'fund.id as fund_id',
                'fund.code as fund_code',
                'fund.name as fund_name',
                'vote.id as vote_id',
                'vote.code as vote_code',
                'vote.description as vote_description',
            ]);

        if ($funding->count() !== 1) {
            throw ValidationException::withMessages([
                'aip_activity_office_id' =>
                    'The activity must have exactly one AIP fund and vote before an estimate can be created.',
            ]);
        }

        $entry = $funding->first();

        if (
            $entry->fund_id === null
            || $entry->vote_id === null
            || trim((string) $entry->fund_code) === ''
            || trim((string) $entry->vote_code) === ''
        ) {
            throw ValidationException::withMessages([
                'aip_activity_office_id' =>
                    'The activity must have a valid AIP fund and vote before an estimate can be created.',
            ]);
        }

        return [
            'fund_id' => (int) $entry->fund_id,
            'fund_code' => (string) $entry->fund_code,
            'fund_name' => (string) $entry->fund_name,
            'fund_label' => $this->label(
                $entry->fund_code,
                $entry->fund_name
            ),

            'vote_id' => (int) $entry->vote_id,
            'vote_code' => (string) $entry->vote_code,
            'vote_description' => (string) $entry->vote_description,
            'vote_label' => $this->label(
                $entry->vote_code,
                $entry->vote_description
            ),
        ];
    }

    /**
     * Check any submitted values and return the form with AIP labels.
     *
     * Blank values are filled automatically. A non-blank value must
     * match either the AIP code or its complete displayed label.
     */
    public function applyToForm(int $assignmentId, array $form): array
    {
        $funding = $this->forAssignment($assignmentId);

        $errors = [];

        if (! $this->matches(
            $form['fund'] ?? null,
            $funding['fund_code'],
            $funding['fund_label']
        )) {
            $errors['form.fund'] =
                'The estimate fund must match the selected AIP activity.';
        }

        if (! $this->matches(
            $form['vote'] ?? null,
            $funding['vote_code'],
            $funding['vote_label']
        )) {
            $errors['form.vote'] =
                'The estimate vote must match the selected AIP activity.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $form['fund'] = $funding['fund_label'];
        $form['vote'] = $funding['vote_label'];

        return $form;
    }

    private function matches(
        mixed $value,
        string $code,
        string $label
    ): bool {
        if ($value === null || $value === '') {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        $value = trim($value);

        if ($value === '') {
            return true;
        }

        return strcasecmp($value, trim($code)) === 0
            || $value === $label;
    }

    private function label(string $code, ?string $description): string
    {
        $code = trim($code);
        $description = trim((string) $description);

        return $description === ''
            ? $code
            : $code.' — '.$description;
    }
}