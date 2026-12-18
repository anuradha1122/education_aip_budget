<?php

namespace App\Http\Controllers;

use App\Services\AipRegisterScope;
use App\Services\SubjectSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        SubjectSummaryService $summaryService
    ): Response {
        $scope = $this->reportScope($request);

        /*
         * Users without budget-report access can still use the dashboard.
         * They do not receive financial-year lists or budget totals here.
         */
        if ($scope === null) {
            return Inertia::render('dashboard', [
                'reporting' => null,
                'financialYears' => [],
                'selectedYearId' => null,
                'summary' => null,
            ]);
        }

        $filters = $request->validate([
            'financial_year_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $years = DB::table('financial_years')
            ->orderByDesc('year')
            ->get(['id', 'year', 'is_closed']);

        $selectedYearId = isset($filters['financial_year_id'])
            ? (int) $filters['financial_year_id']
            : null;

        if ($selectedYearId !== null) {
            abort_unless(
                $years->contains(
                    fn ($year) => (int) $year->id === $selectedYearId
                ),
                404
            );
        } else {
            // The collection is already ordered from newest to oldest.
            $defaultYear = $years->first(
                fn ($year) => ! (bool) $year->is_closed
            ) ?? $years->first();

            $selectedYearId = $defaultYear === null
                ? null
                : (int) $defaultYear->id;
        }

        $summary = null;

        if ($selectedYearId !== null) {
            $report = $summaryService->forYear(
                $selectedYearId,
                null,
                $scope['office_id'],
                $scope['officer_id']
            );

            $summary = [
                'financial_year' => $report['financial_year'],
                'totals' => $report['totals'],
            ];
        }

        return Inertia::render('dashboard', [
            'reporting' => [
                'role' => $scope['role'],
            ],
            'financialYears' => $years,
            'selectedYearId' => $selectedYearId,
            'summary' => $summary,
        ]);
    }

    /**
     * Reporting scope only. This does not grant approval or entry rights.
     */
    private function reportScope(Request $request): ?array
    {
        if ((bool) $request->user()->is_admin) {
            return [
                'role' => 'system_admin',
                'office_id' => null,
                'officer_id' => null,
            ];
        }

        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        if (! $scope) {
            return null;
        }

        if ($scope->role === 'provincial_admin') {
            return [
                'role' => 'provincial_admin',
                'office_id' => null,
                'officer_id' => null,
            ];
        }

        if (
            $scope->role === 'zonal_admin'
            && ! empty($scope->office_id)
        ) {
            return [
                'role' => 'zonal_admin',
                'office_id' => (int) $scope->office_id,
                'officer_id' => null,
            ];
        }

        if (
            $scope->role === 'subject_director'
            && ! empty($scope->office_id)
            && ! empty($scope->officer_id)
        ) {
            return [
                'role' => 'subject_director',
                'office_id' => (int) $scope->office_id,
                'officer_id' => (int) $scope->officer_id,
            ];
        }

        return null;
    }
}