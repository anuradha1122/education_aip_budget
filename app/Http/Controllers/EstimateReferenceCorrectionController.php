<?php

namespace App\Http\Controllers;

use App\Services\AipRegisterScope;
use App\Services\EstimateOfficeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EstimateReferenceCorrectionController extends Controller
{
    private function scope(Request $request): ?object
    {
        if ($request->user()->is_admin) {
            return null;
        }

        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        abort_unless(
            $scope
            && in_array(
                $scope->role,
                ['provincial_admin', 'zonal_admin'],
                true
            ),
            403
        );

        return $scope;
    }

    public function index(Request $request)
    {
        $this->scope($request);

        $query = DB::table('estimates as e')
            ->join(
                'aip_activity_offices as ao',
                'ao.id',
                '=',
                'e.aip_activity_office_id'
            )
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->whereNotNull('e.reference')
            ->orderByDesc('e.id');

        app(EstimateOfficeAccess::class)->apply(
            $query,
            $request->user(),
            'ao.office_id'
        );

        return Inertia::render('estimate-references/index', [
            'estimates' => $query->paginate(20, [
                'e.id',
                'e.reference',
                'e.title',
                'o.name as office_name',
            ]),
        ]);
    }

    public function history(Request $request)
    {
        $this->scope($request);

        $query = DB::table('estimate_reference_corrections as c')
            ->join(
                'estimates as e',
                'e.id',
                '=',
                'c.estimate_id'
            )
            ->join(
                'aip_activity_offices as ao',
                'ao.id',
                '=',
                'e.aip_activity_office_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->join(
                'users as actor',
                'actor.id',
                '=',
                'c.actor_id'
            );

        app(EstimateOfficeAccess::class)->apply(
            $query,
            $request->user(),
            'ao.office_id'
        );

        $events = $query
            ->orderByDesc('c.id')
            ->paginate(20, [
                'c.id',
                'c.estimate_id',
                'e.title as estimate_title',
                'o.name as office_name',
                'actor.name as actor_name',
                'c.old_reference',
                'c.new_reference',
                'c.reason',
                'c.created_at',
            ]);

        return Inertia::render('estimate-references/history', [
            'events' => $events,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->scope($request);

        $data = $request->validate([
            'sequence' => [
                'required',
                'integer',
                'min:1',
                'max:999999999',
            ],
            'current_reference' => [
                'required',
                'string',
                'max:100',
            ],
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ]);

        DB::transaction(function () use (
            $request,
            $data,
            $id
        ) {
            $details = DB::table('estimates as e')
                ->join(
                    'aip_activity_offices as ao',
                    'ao.id',
                    '=',
                    'e.aip_activity_office_id'
                )
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->where('e.id', $id)
                ->first([
                    'ao.office_id',
                    'a.financial_year_id',
                ]);

            abort_if(! $details, 404);

            // Recheck office permission for this direct update.
            $this->scope($request);

            abort_unless(
                app(EstimateOfficeAccess::class)->allows(
                    $request->user(),
                    (int) $details->office_id
                ),
                403
            );

            DB::table('financial_years')
                ->where('id', $details->financial_year_id)
                ->lockForUpdate()
                ->first();

            $office = DB::table('offices')
                ->where('id', $details->office_id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $office && $office->is_active,
                403
            );

            $estimate = DB::table('estimates')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(
                ! $estimate || ! $estimate->reference,
                404
            );

            if ($estimate->reference !== $data['current_reference']) {
                throw ValidationException::withMessages([
                    'current_reference' =>
                        'Reference changed. Reload before editing.',
                ]);
            }

            if (
                ! preg_match(
                    '~^(.*?/EST/)([0-9]+)$~',
                    $estimate->reference,
                    $matches
                )
            ) {
                throw ValidationException::withMessages([
                    'sequence' =>
                        'This reference format cannot be corrected here.',
                ]);
            }

            $new = $matches[1].str_pad(
                (string) (int) $data['sequence'],
                4,
                '0',
                STR_PAD_LEFT
            );

            if ($new === $estimate->reference) {
                throw ValidationException::withMessages([
                    'sequence' =>
                        'Enter a different sequence number.',
                ]);
            }

            $alreadyUsed = DB::table('estimates')
                ->where('reference', $new)
                ->exists();

            $usedPreviously = DB::table('estimate_reference_corrections')
                ->where('old_reference', $new)
                ->orWhere('new_reference', $new)
                ->exists();

            if (
                strlen($new) > 100
                || $alreadyUsed
                || $usedPreviously
            ) {
                throw ValidationException::withMessages([
                    'sequence' =>
                        'This reference is already used or was used previously.',
                ]);
            }

            $counter = DB::table('estimate_reference_sequences')
                ->where(
                    'financial_year_id',
                    $details->financial_year_id
                )
                ->where('office_id', $details->office_id)
                ->lockForUpdate()
                ->first();

            if (! $counter) {
                DB::table('estimate_reference_sequences')->insert([
                    'financial_year_id' =>
                        $details->financial_year_id,
                    'office_id' => $details->office_id,
                    'last_number' => (int) $data['sequence'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif (
                (int) $counter->last_number
                < (int) $data['sequence']
            ) {
                DB::table('estimate_reference_sequences')
                    ->where('id', $counter->id)
                    ->update([
                        'last_number' => (int) $data['sequence'],
                        'updated_at' => now(),
                    ]);
            }

            DB::table('estimates')
                ->where('id', $id)
                ->update([
                    'reference' => $new,
                    'updated_at' => now(),
                ]);

            DB::table('estimate_reference_corrections')->insert([
                'estimate_id' => $id,
                'actor_id' => $request->user()->id,
                'old_reference' => $estimate->reference,
                'new_reference' => $new,
                'reason' => trim($data['reason']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('estimate-references.index');
    }
}