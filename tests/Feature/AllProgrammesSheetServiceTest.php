<?php

namespace Tests\Feature;

use App\Services\AllProgrammesSheetService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class AllProgrammesSheetServiceTest extends TestCase
{
    public function test_it_writes_programme_details_and_amounts(): void
    {
        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();

            app(AllProgrammesSheetService::class)
                ->write($sheet, $this->report());

            $this->assertSame('ALL PROGRAMMES', $sheet->getTitle());

            $this->assertSame('OFF-A', $this->value($sheet, 'Office code'));
            $this->assertSame('001', $this->value($sheet, 'Vote'));
            $this->assertSame('PF', $this->value($sheet, 'Planned fund'));

            $this->assertSame(
                'PF — Provincial Fund',
                $this->value($sheet, 'Actual fund')
            );

            $this->assertSame(
                '2027-03-01',
                $this->value($sheet, 'Programme start date')
            );

            $this->assertSame(
                '2027-03-03',
                $this->value($sheet, 'Programme end date')
            );

            $this->assertSame('3', $this->value($sheet, 'Number of days'));
            $this->assertSame('Test venue', $this->value($sheet, 'Location'));
            $this->assertSame('Seminar', $this->value($sheet, 'Programme type'));

            // The type must be immediately after Location.
            $this->assertSame('Location', $sheet->getCell('V1')->getValue());
            $this->assertSame('Programme type', $sheet->getCell('W1')->getValue());

            $this->assertSame('25', $this->value($sheet, 'Planned teachers'));
            $this->assertSame('0', $this->value($sheet, 'Planned students'));
            $this->assertNull($this->value($sheet, 'Planned ISAs'));

            $this->assertNull(
                $this->value($sheet, 'Planned participant total')
            );

            $this->assertEquals(
                500.0,
                $this->value($sheet, 'Estimated cost (Rs.)')
            );

            $this->assertSame('10', $this->value($sheet, 'Actual teachers'));

            $this->assertNull(
                $this->value($sheet, 'Actual participant total')
            );

            $this->assertEquals(
                100.25,
                $this->value($sheet, 'Expenditure (Rs.)')
            );

            $this->assertNull(
                $this->value($sheet, 'Stationery (Rs.)')
            );

            $this->assertEquals(
                100.25,
                $this->value($sheet, 'Total expenditure (Rs.)')
            );

            $this->assertSame(
                'Actual recorded',
                $this->value($sheet, 'Balance status')
            );

            $this->assertEquals(
                550.0,
                $this->value($sheet, 'Activity available balance (Rs.)')
            );

            $this->assertSame(
                DataType::TYPE_STRING,
                $this->cell($sheet, 'Vote')->getDataType()
            );

            $this->assertSame(
                DataType::TYPE_NUMERIC,
                $this->cell($sheet, 'Estimated cost (Rs.)')->getDataType()
            );

            $this->assertEquals(
                550.0,
                $this->value($sheet, 'PSDG / PF balance (Rs.)')
            );

            $this->assertEquals(
                250.0,
                $this->value($sheet, 'WB balance (Rs.)')
            );

            $this->assertNull(
                $this->value($sheet, 'ADB balance (Rs.)')
            );
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_it_calculates_complete_participant_totals(): void
    {
        $report = $this->report();

        $report['offices'][0]['activities'][0]['programmes'][0]
            ['planned_participants'] = [
                'teachers' => '25',
                'students' => '0',
                'isas' => '2',
                'principals' => '3',
                'officers' => '4',
                'non_academic' => '1',
                'community' => '5',
            ];

        $actual = &$report['offices'][0]['activities'][0]
            ['programmes'][0]['actual'];

        $actual['teachers'] = 10;
        $actual['students'] = 0;
        $actual['isas'] = 1;
        $actual['principals'] = 2;
        $actual['officers'] = 3;
        $actual['non_academic'] = 4;
        $actual['community'] = 5;

        unset($actual);

        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();

            app(AllProgrammesSheetService::class)
                ->write($sheet, $report);

            $this->assertSame(
                '40',
                $this->value($sheet, 'Planned participant total')
            );

            $this->assertSame(
                '25',
                $this->value($sheet, 'Actual participant total')
            );
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_numeric_amounts_can_be_summed(): void
    {
        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();

            app(AllProgrammesSheetService::class)
                ->write($sheet, $this->report());

            $estimate = $this->cell($sheet, 'Estimated cost (Rs.)');

            $this->assertSame(
                DataType::TYPE_NUMERIC,
                $estimate->getDataType()
            );

            // Save the coordinate before looking up another cell.
            $estimateCoordinate = $estimate->getCoordinate();

            $expenditure = $this->cell($sheet, 'Expenditure (Rs.)');

            $this->assertSame(
                DataType::TYPE_NUMERIC,
                $expenditure->getDataType()
            );

            $expenditureCoordinate = $expenditure->getCoordinate();

            $sheet->setCellValue(
                'ZZ1',
                '=SUM('.$estimateCoordinate.','.$expenditureCoordinate.')'
            );

            $this->assertEqualsWithDelta(
                600.25,
                $sheet->getCell('ZZ1')->getCalculatedValue(),
                0.000001
            );
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_user_text_is_not_written_as_an_excel_formula(): void
    {
        $report = $this->report();

        $report['offices'][0]['activities'][0]['programmes'][0]['title']
            = '=1+1';

        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();

            app(AllProgrammesSheetService::class)
                ->write($sheet, $report);

            $cell = $this->cell($sheet, 'Programme');

            $this->assertSame('=1+1', $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_missing_funding_is_flagged_and_held_actuals_are_blank(): void
    {
        $report = $this->report();

        $activity = &$report['offices'][0]['activities'][0];

        $activity['details']['funding_entries'] = [];
        $activity['programmes'][0]['balance_status'] = 'held';
        $activity['programmes'][0]['actual'] = null;

        unset($activity);

        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();

            app(AllProgrammesSheetService::class)
                ->write($sheet, $report);

            $this->assertNull($this->value($sheet, 'Planned fund'));

            $this->assertNull(
                $this->value($sheet, 'Expenditure (Rs.)')
            );

            $this->assertNull(
                $this->value($sheet, 'Total expenditure (Rs.)')
            );

            $this->assertSame(
                'Approved estimate on hold',
                $this->value($sheet, 'Balance status')
            );

            $this->assertSame(
                'AIP funding not entered',
                $this->value($sheet, 'Funding note')
            );
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function value(Worksheet $sheet, string $header): mixed
    {
        return $this->cell($sheet, $header)->getValue();
    }

    private function cell(Worksheet $sheet, string $header)
    {
        $lastColumn = Coordinate::columnIndexFromString(
            $sheet->getHighestColumn()
        );

        for ($index = 1; $index <= $lastColumn; $index++) {
            $column = Coordinate::stringFromColumnIndex($index);

            if ($sheet->getCell($column.'1')->getValue() === $header) {
                return $sheet->getCell($column.'2');
            }
        }

        $this->fail('Report column not found: '.$header);
    }

    private function report(): array
    {
        return [
            'offices' => [
                [
                    'activities' => [
                        [
                            'balance' => [
                                'available_cents' => '55000',
                            ],

                            'subject_fund_balances' => [
                                'PF' => '55000',
                                'WB' => '25000',
                                'ADB' => null,
                            ],

                            'details' => [
                                'office_code' => 'OFF-A',
                                'office_name' => 'Office A',
                                'activity_number' => '101',
                                'activity_description' => 'Test activity',
                                'level' => 'Zonal',
                                'subject_code' => 'SCI',
                                'subject_name' => 'Science',
                                'officer_name' => 'Test officer',
                                'designation_name' => 'Director',

                                'funding_entries' => [
                                    [
                                        'fund_code' => 'PF',
                                        'fund_name' => 'Provincial Fund',
                                        'vote_code' => '001',
                                        'vote_description' => 'Education',
                                    ],
                                ],
                            ],

                            'programmes' => [
                                [
                                    'title' => 'Science programme',
                                    'reference' => 'EST-001',
                                    'document_date' => '2027-02-01',
                                    'saved_fund' => 'PF — Provincial Fund',
                                    'programme_start_date' => '2027-03-01',
                                    'programme_end_date' => '2027-03-03',
                                    'programme_days' => 3,
                                    'location' => 'Test venue',
                                    'programme_type_name' => 'Seminar',

                                    'planned_participants' => [
                                        'teachers' => '25',
                                        'students' => '0',
                                        'isas' => null,
                                    ],

                                    'estimate_total_cents' => '50000',
                                    'balance_status' => 'actual_recorded',

                                    'actual' => [
                                        'teachers' => 10,
                                        'students' => null,
                                        'isas' => null,
                                        'principals' => null,
                                        'officers' => null,
                                        'non_academic' => null,
                                        'community' => null,
                                        'expenditure_amount' => '100.25',
                                        'stationery_amount' => null,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}