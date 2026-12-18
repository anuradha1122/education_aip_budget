<?php

namespace App\Services;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AllProgrammesSheetService
{
    /**
     * Write approved programmes from an already-authorized report.
     *
     * Each programme has one row. Activity allocations are not repeated
     * as programme amounts; they belong to the activity-office assignment.
     */
    public function write(Worksheet $sheet, array $report): void
    {
        $sheet->setTitle('ALL PROGRAMMES');

        $headers = [
            'Office code',
            'Office name',
            'Date of estimate',
            'Estimate reference',
            'Activity number',
            'Vote',
            'Level',
            'Subject code',
            'Subject',
            'PSDG / PF balance (Rs.)',
            'WB balance (Rs.)',
            'ADB balance (Rs.)',
            'Activity',
            'Programme',
            'Responsible officer',
            'Designation',
            'Planned fund',
            'Actual fund',
            'Programme start date',
            'Programme end date',
            'Number of days',
            'Location',
            'Programme type',
            'Planned teachers',
            'Planned students',
            'Planned ISAs',
            'Planned principals',
            'Planned officers',
            'Planned non-academic staff',
            'Planned community',
            'Planned participant total',
            'Estimated cost (Rs.)',
            'Actual teachers',
            'Actual students',
            'Actual ISAs',
            'Actual principals',
            'Actual officers',
            'Actual non-academic staff',
            'Actual community',
            'Actual participant total',
            'Expenditure (Rs.)',
            'Stationery (Rs.)',
            'Total expenditure (Rs.)',
            'Balance status',
            'Funding note',
            'Activity available balance (Rs.)',
        ];

        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);

            $sheet->setCellValueExplicit(
                $column.'1',
                $header,
                DataType::TYPE_STRING
            );
        }

        $lastColumn = Coordinate::stringFromColumnIndex(
            count($headers)
        );

        $sheet->getStyle('A1:'.$lastColumn.'1')
            ->getFont()
            ->setBold(true);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$lastColumn.'1');

        $rowNumber = 2;

        foreach ($report['offices'] as $office) {
            foreach ($office['activities'] as $activity) {
                $details = $activity['details'];
                $entries = $details['funding_entries'];

                $funding = count($entries) === 1
                    ? $entries[0]
                    : null;

                $fundingNote = match (count($entries)) {
                    0 => 'AIP funding not entered',

                    1 => (
                        empty($funding['fund_code'])
                        || empty($funding['vote_code'])
                    )
                        ? 'AIP fund or vote is missing'
                        : '',

                    default => 'Multiple AIP funding entries',
                };

                foreach ($activity['programmes'] as $programme) {
                    $planned = $programme['planned_participants'] ?? [];
                    $planned = is_array($planned) ? $planned : [];

                    $actual = $programme['actual'] ?? null;

                    $expenditureCents = $actual === null
                        ? null
                        : $this->decimalToCents(
                            $actual['expenditure_amount'] ?? null
                        );

                    $stationeryCents = $actual === null
                        ? null
                        : $this->decimalToCents(
                            $actual['stationery_amount'] ?? null
                        );

                    $totalActualCents = null;

                    if ($actual !== null && $expenditureCents !== null) {
                        $stationeryForTotal = $stationeryCents ?? 0;

                        if (
                            $expenditureCents >
                            PHP_INT_MAX - $stationeryForTotal
                        ) {
                            throw new InvalidArgumentException(
                                'Programme expenditure is too large.'
                            );
                        }

                        $totalActualCents =
                            $expenditureCents + $stationeryForTotal;
                    }

                    $values = [
                        $details['office_code'],
                        $details['office_name'],
                        $programme['document_date'] ?? null,
                        $programme['reference'] ?? null,
                        $details['activity_number'],
                        $funding['vote_code'] ?? null,
                        $details['level'],
                        $details['subject_code'],
                        $details['subject_name'],

                        $this->centsToDecimal(
                            $activity['subject_fund_balances']['PF'] ?? null
                        ),
                        $this->centsToDecimal(
                            $activity['subject_fund_balances']['WB'] ?? null
                        ),
                        $this->centsToDecimal(
                            $activity['subject_fund_balances']['ADB'] ?? null
                        ),

                        $details['activity_description'],
                        $programme['title'],
                        $details['officer_name'],
                        $details['designation_name'],
                        $funding['fund_code'] ?? null,

                        // The estimate fund is the actual fund for reporting.
                        $programme['saved_fund'] ?? null,

                        $programme['programme_start_date'] ?? null,
                        $programme['programme_end_date'] ?? null,
                        $programme['programme_days'] ?? null,
                        $programme['location'] ?? null,
                        $programme['programme_type_name'] ?? null,

                        $planned['teachers'] ?? null,
                        $planned['students'] ?? null,
                        $planned['isas'] ?? null,
                        $planned['principals'] ?? null,
                        $planned['officers'] ?? null,
                        $planned['non_academic'] ?? null,
                        $planned['community'] ?? null,
                        $this->participantTotal($planned),

                        $this->centsToDecimal(
                            $programme['estimate_total_cents'] ?? null
                        ),

                        $actual['teachers'] ?? null,
                        $actual['students'] ?? null,
                        $actual['isas'] ?? null,
                        $actual['principals'] ?? null,
                        $actual['officers'] ?? null,
                        $actual['non_academic'] ?? null,
                        $actual['community'] ?? null,

                        $actual === null
                            ? null
                            : $this->participantTotal($actual),

                        $this->centsToDecimal($expenditureCents),
                        $this->centsToDecimal($stationeryCents),
                        $this->centsToDecimal($totalActualCents),

                        $programme['balance_status'] === 'held'
                            ? 'Approved estimate on hold'
                            : 'Actual recorded',

                        $fundingNote,

                        $this->centsToDecimal(
                            $activity['balance']['available_cents'] ?? null
                        ),
                    ];

                    foreach ($values as $index => $value) {
                        if ($value === null || $value === '') {
                            continue;
                        }

                        $column = Coordinate::stringFromColumnIndex(
                            $index + 1
                        );

                        $moneyHeaders = [
                            'PSDG / PF balance (Rs.)',
                            'WB balance (Rs.)',
                            'ADB balance (Rs.)',
                            'Estimated cost (Rs.)',
                            'Expenditure (Rs.)',
                            'Stationery (Rs.)',
                            'Total expenditure (Rs.)',
                            'Activity available balance (Rs.)',
                        ];

                        if (in_array($headers[$index], $moneyHeaders, true)) {
                            $decimal = (string) $value;

                            /*
                             * Excel supports 15 significant decimal digits.
                             * This limit allows up to 13 whole digits and
                             * two decimal places.
                             */
                            if (
                                ! preg_match(
                                    '/\A-?\d{1,13}\.\d{2}\z/',
                                    $decimal
                                )
                            ) {
                                throw new InvalidArgumentException(
                                    'A report amount exceeds the supported Excel precision.'
                                );
                            }

                            $sheet->setCellValueExplicit(
                                $column.$rowNumber,
                                (float) $decimal,
                                DataType::TYPE_NUMERIC
                            );

                            $sheet->getStyle($column.$rowNumber)
                                ->getNumberFormat()
                                ->setFormatCode('#,##0.00');
                        } else {
                            // Keep codes and user-entered text as strings.
                            $sheet->setCellValueExplicit(
                                $column.$rowNumber,
                                (string) $value,
                                DataType::TYPE_STRING
                            );
                        }
                    }

                    $rowNumber++;
                }
            }
        }

        foreach (range(1, count($headers)) as $index) {
            $column = Coordinate::stringFromColumnIndex($index);

            $sheet->getColumnDimension($column)->setWidth(20);
        }

        $sheet->getColumnDimension('J')->setWidth(45);
        $sheet->getColumnDimension('K')->setWidth(40);
        $sheet->getColumnDimension('M')->setWidth(30);
        $sheet->getColumnDimension('T')->setWidth(25);
        $sheet->getColumnDimension('AP')->setWidth(30);
    }

    private function participantTotal(array $participants): ?int
    {
        $keys = [
            'teachers',
            'students',
            'isas',
            'principals',
            'officers',
            'non_academic',
            'community',
        ];

        $total = 0;

        foreach ($keys as $key) {
            $value = $participants[$key] ?? null;

            if ($value === null || $value === '') {
                return null;
            }

            $value = (string) $value;

            if (! preg_match('/\A\d+\z/', $value)) {
                throw new InvalidArgumentException(
                    'A participant count is invalid.'
                );
            }

            if (
                strlen(ltrim($value, '0')) > 7
                || (int) $value > 1000000
            ) {
                throw new InvalidArgumentException(
                    'A participant count is too large.'
                );
            }

            $total += (int) $value;
        }

        return $total;
    }

    private function decimalToCents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);

        if (
            ! preg_match(
                '/\A(\d{1,10})(?:\.(\d{1,2}))?\z/',
                $value,
                $matches
            )
        ) {
            throw new InvalidArgumentException(
                'A recorded expenditure amount is invalid.'
            );
        }

        return ((int) $matches[1] * 100)
            + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    private function centsToDecimal(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        if (! preg_match('/\A-?\d+\z/', $value)) {
            throw new InvalidArgumentException(
                'A report amount in cents is invalid.'
            );
        }

        $negative = str_starts_with($value, '-');

        $digits = $negative
            ? substr($value, 1)
            : $value;

        $digits = ltrim($digits, '0');
        $digits = $digits === '' ? '0' : $digits;
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);

        $formatted = substr($digits, 0, -2)
            .'.'
            .substr($digits, -2);

        return $negative && $formatted !== '0.00'
            ? '-'.$formatted
            : $formatted;
    }
}