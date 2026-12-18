<?php

namespace Tests\Feature;

use App\Services\EstimateDraftService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EstimateReportingFieldsTest extends TestCase
{
    public function test_reporting_fields_are_preserved_with_the_estimate(): void
    {
        $input = $this->validForm();

        $input['programme_start_date'] = '2027-03-01';
        $input['programme_end_date'] = '2027-03-03';
        $input['planned_participants'] = [
            'teachers' => '25',
            'students' => '0',
            'isas' => null,
            'principals' => '2',
            'officers' => null,
            'non_academic' => null,
            'community' => null,
        ];

        $result = app(EstimateDraftService::class)->prepare($input);

        $this->assertSame('2027-03-01', $result['programme_start_date']);
        $this->assertSame('2027-03-03', $result['programme_end_date']);
        $this->assertSame('25', (string) $result['planned_participants']['teachers']);
        $this->assertSame('0', (string) $result['planned_participants']['students']);
        $this->assertNull($result['planned_participants']['isas']);
        $this->assertSame('2', (string) $result['planned_participants']['principals']);
    }

    public function test_an_existing_form_can_be_saved_without_reporting_fields(): void
    {
        $result = app(EstimateDraftService::class)
            ->prepare($this->validForm());

        $this->assertSame('Existing estimate', $result['title']);
        $this->assertArrayNotHasKey('programme_start_date', $result);
        $this->assertArrayNotHasKey('programme_end_date', $result);
        $this->assertArrayNotHasKey('planned_participants', $result);
    }

    public function test_end_date_cannot_be_before_start_date(): void
    {
        $input = $this->validForm();
        $input['programme_start_date'] = '2027-03-03';
        $input['programme_end_date'] = '2027-03-01';

        try {
            app(EstimateDraftService::class)->prepare($input);
            $this->fail('The reversed dates should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'programme_end_date',
                $exception->errors()
            );
        }
    }

    public function test_both_dates_are_required_when_one_is_entered(): void
    {
        $input = $this->validForm();
        $input['programme_start_date'] = '2027-03-01';
        $input['programme_end_date'] = null;

        try {
            app(EstimateDraftService::class)->prepare($input);
            $this->fail('A missing end date should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'programme_end_date',
                $exception->errors()
            );
        }
    }

    public function test_negative_participant_counts_are_rejected(): void
    {
        $input = $this->validForm();
        $input['planned_participants'] = [
            'teachers' => '-1',
        ];

        try {
            app(EstimateDraftService::class)->prepare($input);
            $this->fail('A negative count should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'planned_participants.teachers',
                $exception->errors()
            );
        }
    }

    private function validForm(): array
    {
        return [
            'title' => 'Existing estimate',
            'sections' => [
                [
                    'title' => 'Expenses',
                    'rows' => [
                        [
                            'description' => 'Test expense',
                            'mode' => 'manual',
                            'rate' => '',
                            'quantity' => '',
                            'people' => '',
                            'manual' => '100.00',
                        ],
                    ],
                ],
            ],
        ];
    }
}