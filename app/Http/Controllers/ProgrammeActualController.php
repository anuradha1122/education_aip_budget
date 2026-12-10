<?php

namespace App\Http\Controllers;

use App\Services\AipRegisterScope;
use App\Services\EstimateOfficeAccess;
use App\Services\ProgrammeActualService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProgrammeActualController extends Controller
{
    private function scope(Request $request): object
    {
        if ((bool) $request->user()->is_admin) {
            return (object) [
                'role' => 'system_admin',
                'office_id' => null,
            ];
        }

        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        abort_unless(
            $scope
            && in_array(
                $scope->role,
                [
                    'provincial_admin',
                    'zonal_admin',
                    'subject_director',
                ],
                true
            ),
            403
        );

        return $scope;
    }

    /**
     * Approved estimates visible to the current user.
     */
    private function visibleEstimates(Request $request)
    {
        $scope = $this->scope($request);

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
                'financial_years as y',
                'y.id',
                '=',
                'a.financial_year_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->leftJoin(
                'programme_actuals as actual',
                'actual.estimate_id',
                '=',
                'e.id'
            )
            ->where('e.draft_status', 'approved')
            ->whereNotNull('e.form_data');

        if ($scope->role === 'subject_director') {
            $query
                ->where('ao.office_id', $scope->office_id)
                ->where('ao.officer_id', $scope->officer_id);
        } else {
            app(EstimateOfficeAccess::class)->apply(
                $query,
                $request->user(),
                'ao.office_id'
            );
        }

        return $query;
    }

    private function canEdit(object $scope): bool
    {
        return in_array(
            $scope->role,
            [
                'system_admin',
                'provincial_admin',
                'zonal_admin',
            ],
            true
        );
    }

    public function index(Request $request)
    {
        $scope = $this->scope($request);

        $estimates = $this->visibleEstimates($request)
            ->orderByDesc('y.year')
            ->orderByDesc('e.id')
            ->paginate(20, [
                'e.id',
                'e.reference',
                'e.title',
                'a.activity_number',
                'y.year',
                'o.name as office_name',
                'actual.id as actual_id',
            ]);

        return Inertia::render('programme-actuals/index', [
            'estimates' => $estimates,
            'canEdit' => $this->canEdit($scope),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $scope = $this->scope($request);

        $estimate = $this->visibleEstimates($request)
            ->where('e.id', $id)
            ->first([
                'e.id',
                'e.reference',
                'e.title',
                'e.form_data',
                'a.activity_number',
                'y.year',
                'y.is_closed',
                'o.name as office_name',
                'actual.id as actual_id',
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

        abort_if(! $estimate, 404);

        $form = json_decode(
            $estimate->form_data,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $estimateTotal = $form['total_in_cents'] ?? null;

        unset($estimate->form_data);

        return Inertia::render('programme-actuals/show', [
            'estimate' => $estimate,
            'estimateTotalCents' => $estimateTotal,
            'canEdit' => $this->canEdit($scope)
                && ! (bool) $estimate->is_closed,
        ]);
    }

    public function update(
        Request $request,
        int $id,
        ProgrammeActualService $service
    ) {
        $scope = $this->scope($request);

        abort_unless(
            $this->canEdit($scope),
            403
        );

        $visible = $this->visibleEstimates($request)
            ->where('e.id', $id)
            ->exists();

        abort_unless($visible, 404);

        $service->save(
            $id,
            $request->only([
                'teachers',
                'students',
                'isas',
                'principals',
                'officers',
                'non_academic',
                'community',
                'expenditure_amount',
                'stationery_amount',
            ]),
            $request->user()
        );

        return redirect()
            ->route('programme-actuals.show', $id)
            ->with('success', 'Actual programme data saved.');
    }
}