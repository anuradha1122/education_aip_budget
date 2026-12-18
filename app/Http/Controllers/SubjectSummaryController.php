<?php

namespace App\Http\Controllers;

use App\Services\AipRegisterScope;
use App\Services\SubjectSummaryService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SubjectSummaryController extends Controller
{
public function index(
    Request $request,
    SubjectSummaryService $summaryService
): Response {
        $scope = $this->reportScope($request);

        $filters = $request->validate([
            'financial_year_id' => [
                'nullable',
                'integer',
                'min:1',
                'required_with:subject_id,office_id',
            ],
            'subject_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'office_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $yearId = isset($filters['financial_year_id'])
            ? (int) $filters['financial_year_id']
            : null;

        $subjectId = isset($filters['subject_id'])
            ? (int) $filters['subject_id']
            : null;

        $requestedOfficeId = isset($filters['office_id'])
            ? (int) $filters['office_id']
            : null;

        $canChooseOffice = in_array(
            $scope['role'],
            ['system_admin', 'provincial_admin'],
            true
        );

        // Restricted roles always use the server-side scope.
        $effectiveOfficeId = $canChooseOffice
            ? $requestedOfficeId
            : $scope['office_id'];

        if ($canChooseOffice && $requestedOfficeId !== null) {
            $officeExists = DB::table('offices')
                ->where('id', $requestedOfficeId)
                ->exists();

            abort_unless($officeExists, 404);
        }

        $subjectsQuery = $this->visibleSubjects($scope);
        $report = null;

        if ($subjectId !== null) {
            $subjectIsVisible = (clone $subjectsQuery)
                ->where('subjects.id', $subjectId)
                ->exists();

            abort_unless($subjectIsVisible, 404);
        }

        if ($yearId !== null) {
            $report = $summaryService->forYear(
                $yearId,
                $subjectId,
                $effectiveOfficeId,
                $scope['officer_id']
            );
        }

        return Inertia::render('subject-summary/index', [
            'subjects' => $subjectsQuery
                ->orderBy('subjects.code')
                ->get([
                    'subjects.id',
                    'subjects.code',
                    'subjects.name',
                    'subjects.is_active',
                ]),

            'financialYears' => DB::table('financial_years')
                ->orderByDesc('year')
                ->get(['id', 'year', 'is_closed']),

            'offices' => $canChooseOffice
                ? DB::table('offices')
                    ->orderBy('name')
                    ->get(['id', 'code', 'name', 'is_active'])
                : [],

            'filters' => [
                'financial_year_id' => $yearId,
                'subject_id' => $subjectId,
                'office_id' => $canChooseOffice
                    ? $requestedOfficeId
                    : null,
            ],

            'scopeRole' => $scope['role'],
            'canChooseOffice' => $canChooseOffice,
            'report' => $report,
        ]);
    }

    public function exportAllProgrammes(Request $request)
    {
        return $this->downloadBudgetReport(
            $request,
            'all-programmes'
        );
    }

    /**
     * Apply the same report scope and filters to every Excel download.
     */
    private function downloadBudgetReport(
        Request $request,
        string $reportType
    ) {
        $scope = $this->reportScope($request);

        $filters = $request->validate([
            'financial_year_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'subject_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'office_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $yearId = (int) $filters['financial_year_id'];

        $subjectId = isset($filters['subject_id'])
            ? (int) $filters['subject_id']
            : null;

        $requestedOfficeId = isset($filters['office_id'])
            ? (int) $filters['office_id']
            : null;

        $canChooseOffice = in_array(
            $scope['role'],
            ['system_admin', 'provincial_admin'],
            true
        );

        if ($canChooseOffice && $requestedOfficeId !== null) {
            $officeExists = DB::table('offices')
                ->where('id', $requestedOfficeId)
                ->exists();

            abort_unless($officeExists, 404);
        }

        if ($subjectId !== null) {
            $subjectIsVisible = $this->visibleSubjects($scope)
                ->where('subjects.id', $subjectId)
                ->exists();

            abort_unless($subjectIsVisible, 404);
        }

        $effectiveOfficeId = $canChooseOffice
            ? $requestedOfficeId
            : $scope['office_id'];

        $report = app(\App\Services\BudgetReportDataService::class)
            ->forYear(
                $yearId,
                $subjectId,
                $effectiveOfficeId,
                $scope['officer_id']
            );

        $filename = match ($reportType) {
            'all-programmes' => 'all-programmes.xlsx',
            default => abort(404),
        };

        return response()->streamDownload(
            function () use ($report, $reportType) {
                $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

                try {
                    $sheet = $book->getActiveSheet();

                    app(\App\Services\AllProgrammesSheetService::class)
                        ->write($sheet, $report);

                    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))
                        ->save('php://output');
                } finally {
                    $book->disconnectWorksheets();
                }
            },
            $filename,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    private function visibleSubjects(array $scope): Builder
    {
        $query = DB::table('subjects');

        if ($scope['role'] === 'subject_director') {
            $query->whereExists(function (Builder $assignments) use ($scope) {
                $assignments
                    ->selectRaw('1')
                    ->from('aip_activity_offices as ao')
                    ->whereColumn('ao.subject_id', 'subjects.id')
                    ->where('ao.office_id', $scope['office_id'])
                    ->where('ao.officer_id', $scope['officer_id']);
            });
        }

        return $query;
    }

    /**
     * Reporting scope only. This does not grant estimate approval
     * or programme actual-entry permission.
     */
    private function reportScope(Request $request): array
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

        abort_if(! $scope, 403);

        if ($scope->role === 'provincial_admin') {
            return [
                'role' => 'provincial_admin',
                'office_id' => null,
                'officer_id' => null,
            ];
        }

        if ($scope->role === 'zonal_admin') {
            abort_if(empty($scope->office_id), 403);

            return [
                'role' => 'zonal_admin',
                'office_id' => (int) $scope->office_id,
                'officer_id' => null,
            ];
        }

        if ($scope->role === 'subject_director') {
            abort_if(
                empty($scope->office_id) || empty($scope->officer_id),
                403
            );

            return [
                'role' => 'subject_director',
                'office_id' => (int) $scope->office_id,
                'officer_id' => (int) $scope->officer_id,
            ];
        }

        abort(403);
    }
}