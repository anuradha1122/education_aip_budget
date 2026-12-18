<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BudgetSummaryFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_and_provincial_admins_can_filter_the_budget_summary(): void
    {
        $data = $this->fixtures();

        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $provincialAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $provincialAdmin->id,
            'role' => 'provincial_admin',
            'office_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$systemAdmin, $provincialAdmin] as $user) {
            $this->actingAs($user);

            // Year only: all offices, subjects and unassigned subjects.
            $this->get($this->url([
                'financial_year_id' => $data['year'],
            ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('subject-summary/index')
                    ->where('canChooseOffice', true)
                    ->where('report.subject', null)
                    ->has('report.offices', 2)
                    ->where('report.totals.activity_count', 3)
                    ->where('report.totals.allocation_cents', '60000')
                );

            // Year and office.
            $this->get($this->url([
                'financial_year_id' => $data['year'],
                'office_id' => $data['office_a'],
            ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('report.offices', 1)
                    ->where('report.offices.0.office_id', $data['office_a'])
                    ->where('report.totals.activity_count', 2)
                    ->where('report.totals.allocation_cents', '30000')
                );

            // Year and subject.
            $this->get($this->url([
                'financial_year_id' => $data['year'],
                'subject_id' => $data['science'],
            ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('report.subject.id', $data['science'])
                    ->where('report.totals.activity_count', 1)
                    ->where('report.totals.allocation_cents', '10000')
                );

            // Year, subject and office.
            $this->get($this->url([
                'financial_year_id' => $data['year'],
                'subject_id' => $data['maths'],
                'office_id' => $data['office_b'],
            ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('report.subject.id', $data['maths'])
                    ->where('report.offices.0.office_id', $data['office_b'])
                    ->where('report.totals.activity_count', 1)
                    ->where('report.totals.allocation_cents', '30000')
                );
        }
    }

    public function test_zonal_admin_cannot_expand_scope_with_an_office_filter(): void
    {
        $data = $this->fixtures();
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => 'zonal_admin',
            'office_id' => $data['office_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get($this->url([
                'financial_year_id' => $data['year'],
                'office_id' => $data['office_b'],
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canChooseOffice', false)
                ->has('report.offices', 1)
                ->where('report.offices.0.office_id', $data['office_a'])
                ->where('report.totals.activity_count', 2)
                ->where('report.totals.allocation_cents', '30000')
            );
    }

    public function test_subject_or_office_filter_requires_a_financial_year(): void
    {
        $data = $this->fixtures();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->from('/subject-summary')
            ->get($this->url([
                'subject_id' => $data['science'],
            ]))
            ->assertSessionHasErrors('financial_year_id');

        $this->from('/subject-summary')
            ->get($this->url([
                'office_id' => $data['office_a'],
            ]))
            ->assertSessionHasErrors('financial_year_id');
    }

    private function url(array $filters): string
    {
        return '/subject-summary?'.http_build_query($filters);
    }

    private function fixtures(): array
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officeA = $this->office('A');
        $officeB = $this->office('B');
        $science = $this->subject('SCI');
        $maths = $this->subject('MATH');

        $this->assignment($year, $officeA, $science, '101', '100.00');
        $this->assignment($year, $officeA, null, '102', '200.00');
        $this->assignment($year, $officeB, $maths, '103', '300.00');

        return [
            'year' => $year,
            'office_a' => $officeA,
            'office_b' => $officeB,
            'science' => $science,
            'maths' => $maths,
        ];
    }

    private function office(string $suffix): int
    {
        return DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$suffix,
            'name' => 'Office '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function subject(string $code): int
    {
        return DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => $code,
            'name' => 'Subject '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignment(
        int $year,
        int $office,
        ?int $subject,
        string $number,
        string $allocation
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $link,
            'amount' => $allocation,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}