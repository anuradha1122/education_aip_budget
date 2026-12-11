<?php

namespace App\Http\Controllers;

use App\Services\ActivityLedgerHistoryService;
use App\Services\ActivityLedgerService;
use App\Services\AipRegisterScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ActivityLedgerController extends Controller
{
    private function scope(Request $request): object
    {
        if ((bool) $request->user()->is_admin) {
            return (object) [
                'role' => 'system_admin',
                'office_id' => null,
                'officer_id' => null,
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
     * Report visibility only.
     *
     * This does not grant estimate approval or actual-entry permission.
     */
    private function visibleAssignments(Request $request): Builder
    {
        $scope = $this->scope($request);

        $query = DB::table('aip_activity_offices as ao')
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
            );

        if ($scope->role === 'zonal_admin') {
            $query->where(
                'ao.office_id',
                $scope->office_id
            );
        }

        if ($scope->role === 'subject_director') {
            $query
                ->where('ao.office_id', $scope->office_id)
                ->where('ao.officer_id', $scope->officer_id);
        }

        // System and provincial administrators can report across offices.
        return $query;
    }

    private function authorizeAssignment(
        Request $request,
        int $id
    ): void {
        $visible = $this->visibleAssignments($request)
            ->where('ao.id', $id)
            ->exists();

        abort_unless($visible, 404);
    }

    public function index(Request $request)
    {
        $assignments = $this->visibleAssignments($request)
            ->orderByDesc('y.year')
            ->orderBy('o.name')
            ->orderBy('a.activity_number')
            ->paginate(20, [
                'ao.id',
                'a.activity_number',
                'a.description',
                'y.year',
                'o.code as office_code',
                'o.name as office_name',
            ]);

        return Inertia::render('activity-ledger/index', [
            'assignments' => $assignments,
        ]);
    }

    public function show(
        Request $request,
        int $id,
        ActivityLedgerService $ledger
    ) {
        $this->authorizeAssignment($request, $id);

        return Inertia::render('activity-ledger/show', [
            'ledger' => $ledger->forAssignment($id),
        ]);
    }

    public function history(
        Request $request,
        int $id,
        ActivityLedgerHistoryService $history
    ) {
        $assignment = $this->visibleAssignments($request)
            ->where('ao.id', $id)
            ->first([
                'ao.id',
                'a.activity_number',
                'a.description',
                'y.year',
                'o.code as office_code',
                'o.name as office_name',
            ]);

        abort_if(! $assignment, 404);

        return Inertia::render('activity-ledger/history', [
            'assignment' => $assignment,
            'history' => $history->forAssignment($id),
        ]);
    }

    /**
     * Export the current ledger snapshot for one authorized assignment.
     */
    public function excel(
        Request $request,
        int $id,
        ActivityLedgerService $ledger
    ) {
        $this->authorizeAssignment($request, $id);

        $data = $ledger->forAssignment($id);

        return response()->streamDownload(
            function () use ($data) {
                $book = new Spreadsheet();

                try {
                    $summary = $book->getActiveSheet();
                    $summary->setTitle('Balance');

                    $assignment = $data['assignment'];
                    $balance = $data['balance'];

                    $summaryRows = [
                        ['Activity ledger', 'Current snapshot'],
                        ['Year', (string) $assignment->year],
                        [
                            'Office',
                            $assignment->office_code.' - '.
                                $assignment->office_name,
                        ],
                        [
                            'Activity number',
                            (string) $assignment->activity_number,
                        ],
                        [
                            'Activity description',
                            (string) $assignment->activity_description,
                        ],
                        [
                            'Allocation (Rs.)',
                            $this->formatCentsForExport(
                                $balance['allocation_cents']
                            ),
                        ],
                        [
                            'Recorded actual expenditure (Rs.)',
                            $this->formatCentsForExport(
                                $balance['expenditure_cents']
                            ),
                        ],
                        [
                            'Approved estimates on hold (Rs.)',
                            $this->formatCentsForExport(
                                $balance['held_cents']
                            ),
                        ],
                        [
                            'Available balance (Rs.)',
                            $this->formatCentsForExport(
                                $balance['available_cents']
                            ),
                        ],
                        [
                            'Note',
                            'Actual expenditure includes separately entered stationery.',
                        ],
                    ];

                    foreach ($summaryRows as $index => $row) {
                        $line = $index + 1;

                        $summary->setCellValueExplicit(
                            'A'.$line,
                            (string) $row[0],
                            DataType::TYPE_STRING
                        );

                        $summary->setCellValueExplicit(
                            'B'.$line,
                            (string) $row[1],
                            DataType::TYPE_STRING
                        );
                    }

                    $summary->getStyle('A1:B1')
                        ->getFont()
                        ->setBold(true);

                    $summary->getColumnDimension('A')->setWidth(36);
                    $summary->getColumnDimension('B')->setWidth(55);

                    $estimates = $book->createSheet();
                    $estimates->setTitle('Approved estimates');

                    $headers = [
                        'Reference',
                        'Title',
                        'Estimate total (Rs.)',
                        'Balance status',
                        'Expenditure (Rs.)',
                        'Stationery (Rs.)',
                    ];

                    foreach ($headers as $index => $header) {
                        $column = chr(65 + $index);

                        $estimates->setCellValueExplicit(
                            $column.'1',
                            $header,
                            DataType::TYPE_STRING
                        );
                    }

                    $estimates->getStyle('A1:F1')
                        ->getFont()
                        ->setBold(true);

                    $line = 2;

                    foreach ($data['estimates'] as $estimate) {
                        $values = [
                            $estimate['reference'] ?? '',
                            $estimate['title'],
                            $this->formatCentsForExport(
                                $estimate['estimate_total_cents']
                            ),
                            $estimate['balance_status'] === 'held'
                                ? 'On hold'
                                : 'Actual recorded',
                            $estimate['expenditure_amount'] ?? '',
                            $estimate['stationery_amount'] ?? '',
                        ];

                        foreach ($values as $index => $value) {
                            $column = chr(65 + $index);

                            $estimates->setCellValueExplicit(
                                $column.$line,
                                (string) $value,
                                DataType::TYPE_STRING
                            );
                        }

                        $line++;
                    }

                    foreach (range('A', 'F') as $column) {
                        $estimates
                            ->getColumnDimension($column)
                            ->setWidth(25);
                    }

                    $estimates->getColumnDimension('B')->setWidth(45);

                    (new Xlsx($book))->save('php://output');
                } finally {
                    $book->disconnectWorksheets();
                }
            },
            'activity-ledger-'.$id.'.xlsx',
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * Format integer cents as an exact decimal string without floats.
     */
    private function formatCentsForExport(?string $value): string
    {
        if ($value === null) {
            return 'Not entered';
        }

        $negative = str_starts_with($value, '-');

        $digits = $negative
            ? substr($value, 1)
            : $value;

        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);

        $whole = substr($digits, 0, -2);
        $fraction = substr($digits, -2);

        return ($negative ? '-' : '')
            .$whole
            .'.'
            .$fraction;
    }
}