<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AipOfficerCorrectionController extends Controller
{
    private function link(int $id)
    {
        $link = DB::table('aip_activity_offices as l')
            ->join('aip_activities as a', 'a.id', '=', 'l.aip_activity_id')
            ->join('financial_years as y', 'y.id', '=', 'a.financial_year_id')
            ->join('offices as o', 'o.id', '=', 'l.office_id')
            ->where('l.id', $id)
            ->first([
                'l.id',
                'l.office_id',
                'l.subject_id',
                'l.officer_id',
                'a.financial_year_id',
                'a.activity_number',
                'a.description',
                'y.year',
                'y.is_closed',
                'o.name as office_name',
            ]);

        abort_if(! $link, 404);

        return $link;
    }

    public function edit(int $id)
    {
        $link = $this->link($id);

        $pairs = DB::table('officer_subject_assignments as s')
            ->join('officers as o', 'o.id', '=', 's.officer_id')
            ->join('subjects as sub', 'sub.id', '=', 's.subject_id')
            ->where('o.office_id', $link->office_id)
            ->where('o.is_active', true)
            ->where('sub.is_active', true)
            ->whereNull('s.ended_at')
            ->orderBy('o.name')
            ->orderBy('sub.name')
            ->get([
                'o.id as officer_id',
                'o.name as officer_name',
                'sub.id as subject_id',
                'sub.code as subject_code',
                'sub.name as subject_name',
            ]);

        return Inertia::render(
            'aip-activity-offices/correct-officer',
            compact('link', 'pairs')
        );
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'officer_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'original_officer_id' => ['nullable', 'integer', 'min:1'],
            'original_subject_id' => ['nullable', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($id, $data, $request) {
            $detail = $this->link($id);

            $year = DB::table('financial_years')
                ->where('id', $detail->financial_year_id)
                ->lockForUpdate()
                ->first();

            $office = DB::table('offices')
                ->where('id', $detail->office_id)
                ->lockForUpdate()
                ->first();

            $officer = DB::table('officers')
                ->where('id', $data['officer_id'])
                ->lockForUpdate()
                ->first();

            $subject = DB::table('subjects')
                ->where('id', $data['subject_id'])
                ->lockForUpdate()
                ->first();

            $link = DB::table('aip_activity_offices')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $year || ! $office || ! $link, 404);

            if ($year->is_closed) {
                throw ValidationException::withMessages([
                    'officer_id' => 'The financial year is closed.',
                ]);
            }

            if (
                ! $office->is_active
                || ! $officer
                || ! $officer->is_active
                || (int) $officer->office_id !== (int) $office->id
                || ! $subject
                || ! $subject->is_active
            ) {
                throw ValidationException::withMessages([
                    'officer_id' => 'Select an active officer from this active office and an active subject.',
                ]);
            }

            $assignment = DB::table('officer_subject_assignments')
                ->where('officer_id', $officer->id)
                ->where('subject_id', $subject->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if (! $assignment) {
                throw ValidationException::withMessages([
                    'subject_id' => 'The officer must have an active assignment to the selected subject.',
                ]);
            }

            if (
                ($link->officer_id === null ? null : (int) $link->officer_id)
                    !== (isset($data['original_officer_id']) ? (int) $data['original_officer_id'] : null)
                || ($link->subject_id === null ? null : (int) $link->subject_id)
                    !== (isset($data['original_subject_id']) ? (int) $data['original_subject_id'] : null)
            ) {
                throw ValidationException::withMessages([
                    'officer_id' => 'This assignment changed. Reload and review the current values.',
                ]);
            }

            $old = [
                'officer_id' => $link->officer_id,
                'subject_id' => $link->subject_id,
            ];

            $new = [
                'officer_id' => (int) $officer->id,
                'subject_id' => (int) $subject->id,
            ];

            if (
                (int) $link->officer_id === $new['officer_id']
                && (int) $link->subject_id === $new['subject_id']
            ) {
                return;
            }

            // Hold the same year lock used by estimate creation and transitions.
            if (
                $link->officer_id !== null
                && (int) $link->officer_id !== $new['officer_id']
            ) {
                $drafts = DB::table('estimates')
                    ->where('aip_activity_office_id', $id)
                    ->where('draft_status', 'draft')
                    ->lockForUpdate()
                    ->get(['id']);

                foreach ($drafts as $draft) {
                    DB::table('estimates')
                        ->where('id', $draft->id)
                        ->update([
                            'draft_status' => 'invalid',
                            'updated_at' => now(),
                        ]);

                    DB::table('estimate_workflow_events')->insert([
                        'estimate_id' => $draft->id,
                        'actor_id' => $request->user()->id,
                        'action' => 'invalidated',
                        'from_status' => 'draft',
                        'to_status' => 'invalid',
                        'reason' => 'Responsible officer changed.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('aip_activity_offices')
                ->where('id', $id)
                ->update([
                    ...$new,
                    'updated_at' => now(),
                ]);

            DB::table('aip_activity_office_audit_events')->insert([
                'aip_activity_office_id' => $id,
                'actor_id' => $request->user()->id,
                'action' => 'corrected',
                'new_values' => json_encode([
                    'previous' => $old,
                    'current' => $new,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('aip-activity-offices.index');
    }
}