<?php

namespace Tests\MySqlConcurrency;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConcurrentEstimateApprovalTest extends TestCase
{
    public function test_two_approvals_cannot_hold_more_than_the_allocation(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'This test must use MySQL.'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $connection->getDatabaseName(),
            'Refusing to create test records outside the dedicated database.'
        );

        $selected = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $selected->database_name
        );

        $this->assertFileDoesNotExist(
            base_path('bootstrap/cache/config.php'),
            'Configuration cache must be absent for this test.'
        );

        $this->assertTrue(
            function_exists('proc_open'),
            'PHP must allow proc_open for this test.'
        );

        /*
         * Use an unused financial year so repeated runs do not overwrite
         * or delete earlier test records.
         */
        $testYear = null;

        for ($year = 2100; $year <= 2500; $year++) {
            $exists = $connection->table('financial_years')
                ->where('year', $year)
                ->exists();

            if (! $exists) {
                $testYear = $year;
                break;
            }
        }

        $this->assertNotNull(
            $testYear,
            'No unused test financial year was found.'
        );

        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $now = now();

        $yearId = $connection->table('financial_years')->insertGetId([
            'year' => $testYear,
            'start_date' => $testYear.'-01-01',
            'end_date' => $testYear.'-12-31',
            'is_closed' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $officeId = $connection->table('offices')->insertGetId([
            'code' => 'CONC-'.$suffix,
            'name' => 'Concurrency test '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $activityId = $connection->table('aip_activities')->insertGetId([
            'financial_year_id' => $yearId,
            'activity_number' => '101',
            'description' => 'Concurrency test '.$suffix,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assignmentId = $connection->table('aip_activity_offices')
            ->insertGetId([
                'aip_activity_id' => $activityId,
                'office_id' => $officeId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        $connection->table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignmentId,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Unique master-data codes keep repeated runs independent.
        $fundCode = 'F'.$suffix;
        $voteCode = 'V'.$suffix;

        $fundId = $connection->table('funds')->insertGetId([
            'code' => $fundCode,
            'name' => 'Concurrency test fund',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $voteId = $connection->table('votes')->insertGetId([
            'code' => $voteCode,
            'description' => 'Concurrency test vote',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $connection->table('aip_activity_funding_entries')->insert([
            'aip_activity_id' => $activityId,
            'fund_id' => $fundId,
            'vote_id' => $voteId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $estimateIds = [];

        foreach (['First', 'Second'] as $title) {
            $estimateIds[] = $connection->table('estimates')->insertGetId([
                'title' => $title.' concurrency estimate '.$suffix,
                'aip_activity_office_id' => $assignmentId,
                'draft_status' => 'submitted',
                'form_data' => json_encode([
                    'fund' => $fundCode,
                    'vote' => $voteCode,

                    // Each estimate is Rs. 60,000.
                    'total_in_cents' => '6000000',
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $workerPath = base_path(
            'tests/MySqlConcurrency/support/approval-worker.php'
        );

        $this->assertFileExists($workerPath);

        $workers = [];
        $temporaryFiles = [];

        try {
            /*
             * Both approval workers lock this year in the application.
             * Holding it here lets both workers start before either can
             * finish its approval.
             */
            $connection->beginTransaction();

            $connection->table('financial_years')
                ->where('id', $yearId)
                ->lockForUpdate()
                ->first();

            foreach ($estimateIds as $estimateId) {
                $stdout = tempnam(sys_get_temp_dir(), 'aip-out-');
                $stderr = tempnam(sys_get_temp_dir(), 'aip-err-');

                if ($stdout === false || $stderr === false) {
                    throw new \RuntimeException(
                        'Could not create worker output files.'
                    );
                }

                $temporaryFiles[] = $stdout;
                $temporaryFiles[] = $stderr;

                $pipes = [];

                $process = proc_open(
                    [
                        PHP_BINARY,
                        $workerPath,
                        (string) $estimateId,
                        (string) $admin->id,
                    ],
                    [
                        0 => ['pipe', 'r'],
                        1 => ['file', $stdout, 'w'],
                        2 => ['file', $stderr, 'w'],
                    ],
                    $pipes,
                    base_path()
                );

                if (! is_resource($process)) {
                    throw new \RuntimeException(
                        'Could not start an approval worker.'
                    );
                }

                fclose($pipes[0]);

                $workers[] = [
                    'process' => $process,
                    'stdout' => $stdout,
                    'stderr' => $stderr,
                ];
            }

            $this->waitForReadyWorkers($workers);

            /*
             * Give both ready workers a short opportunity to reach the
             * locked approval transaction before releasing the year.
             */
            usleep(300000);

            foreach ($workers as $worker) {
                $status = proc_get_status($worker['process']);

                $this->assertTrue(
                    $status['running'],
                    'A worker stopped before the test lock was released. '
                    .$this->workerErrors($workers)
                );
            }

            $connection->commit();

            $this->waitForFinishedWorkers($workers);

            $outcomes = [];

            foreach ($workers as $worker) {
                $output = file_get_contents($worker['stdout']);

                $this->assertIsString($output);

                $matched = preg_match(
                    '/^RESULT:(.+)$/m',
                    $output,
                    $matches
                );

                $this->assertSame(
                    1,
                    $matched,
                    'A worker did not return a result. '
                    .$this->workerErrors($workers)
                );

                $result = json_decode(
                    $matches[1],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $outcomes[] = $result['outcome'] ?? 'unknown';

                if (($result['outcome'] ?? null) === 'rejected') {
                    $this->assertContains(
                        'decision',
                        $result['fields'] ?? []
                    );

                    $messages = $result['messages'] ?? [];

                    $this->assertIsArray($messages);

                    $decisionMessages = $messages['decision'] ?? [];

                    $this->assertIsArray($decisionMessages);

                    $this->assertStringContainsString(
                        'balance',
                        strtolower(implode(' ', $decisionMessages)),
                        'The rejected approval should fail because of the available balance.'
                    );
                }
            }

            sort($outcomes);

            $this->assertSame(
                ['approved', 'rejected'],
                $outcomes
            );

            $this->assertSame(
                1,
                $connection->table('estimates')
                    ->whereIn('id', $estimateIds)
                    ->where('draft_status', 'approved')
                    ->count()
            );

            $this->assertSame(
                1,
                $connection->table('estimates')
                    ->whereIn('id', $estimateIds)
                    ->where('draft_status', 'submitted')
                    ->count()
            );

            $this->assertSame(
                1,
                $connection->table('estimate_workflow_events')
                    ->whereIn('estimate_id', $estimateIds)
                    ->where('action', 'approved')
                    ->count()
            );
        } finally {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            foreach ($workers as $worker) {
                if (is_resource($worker['process'])) {
                    $status = proc_get_status($worker['process']);

                    if ($status['running']) {
                        proc_terminate($worker['process']);
                    }

                    proc_close($worker['process']);
                }
            }

            foreach ($temporaryFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function waitForReadyWorkers(array $workers): void
    {
        $deadline = microtime(true) + 20;

        do {
            $allReady = true;

            foreach ($workers as $worker) {
                clearstatcache(true, $worker['stdout']);

                $output = file_get_contents($worker['stdout']);

                if (
                    ! is_string($output)
                    || ! str_contains($output, "READY\n")
                ) {
                    $allReady = false;
                }

                $status = proc_get_status($worker['process']);

                if (! $status['running'] && ! $allReady) {
                    $this->fail(
                        'An approval worker stopped before becoming ready. '
                        .$this->workerErrors($workers)
                    );
                }
            }

            if ($allReady) {
                return;
            }

            usleep(100000);
        } while (microtime(true) < $deadline);

        $this->fail(
            'Timed out waiting for approval workers. '
            .$this->workerErrors($workers)
        );
    }

    private function waitForFinishedWorkers(array $workers): void
    {
        $deadline = microtime(true) + 20;

        do {
            $allFinished = true;

            foreach ($workers as $worker) {
                $status = proc_get_status($worker['process']);

                if ($status['running']) {
                    $allFinished = false;
                }
            }

            if ($allFinished) {
                return;
            }

            usleep(100000);
        } while (microtime(true) < $deadline);

        $this->fail(
            'Timed out waiting for approval results. '
            .$this->workerErrors($workers)
        );
    }

    private function workerErrors(array $workers): string
    {
        $messages = [];

        foreach ($workers as $index => $worker) {
            clearstatcache(true, $worker['stderr']);

            $error = file_get_contents($worker['stderr']);

            if (is_string($error) && trim($error) !== '') {
                $messages[] = 'Worker '.($index + 1).': '.trim($error);
            }
        }

        return implode(' ', $messages);
    }
}