<?php

// Uses only an existing, empty database with this exact dedicated name.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = 'education_aip_correction_test';
config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database, 'database.connections.mysql.timezone' => '+00:00']);
DB::purge('mysql');
if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== $database || DB::selectOne('SELECT DATABASE() AS name')->name !== $database) {
    throw new RuntimeException('Refusing to run outside the dedicated MySQL test database.');
}

if (($argv[1] ?? '') === 'worker') {
    [, , $mode, $link, $year, $estimate, $actor, $dir] = $argv;
    try {
        if ($mode === 'correction') {
            DB::transaction(function () use ($year, $estimate, $actor, $dir) {
                DB::table('financial_years')->where('id', $year)->lockForUpdate()->first();
                file_put_contents($dir.'/locked', '1');
                $deadline = microtime(true) + 30;
                while (! is_file($dir.'/release')) {
                    if (microtime(true) > $deadline) throw new RuntimeException('Timed out waiting for release.');
                    usleep(50000);
                }
                $user = \App\Models\User::findOrFail((int) $actor);
                $request = Request::create('/estimate-references/'.$estimate, 'PUT', ['current_reference' => '2027/TEST-ZONE/EST/0001', 'sequence' => 5, 'reason' => 'Concurrency probe']);
                $request->setUserResolver(fn () => $user);
                app(\App\Http\Controllers\EstimateReferenceCorrectionController::class)->update($request, (int) $estimate);
            });
            echo json_encode(['reference' => DB::table('estimates')->where('id', $estimate)->value('reference')], JSON_THROW_ON_ERROR);
        } elseif ($mode === 'create') {
            file_put_contents($dir.'/create-started', '1');
            $created = app(\App\Services\EstimateService::class)->create([
                'aip_activity_office_id' => (int) $link, 'title' => 'Concurrent creation',
                'items' => [['description' => 'Probe', 'rate_in_cents' => 100, 'units' => 1, 'people' => 1]],
            ]);
            file_put_contents($dir.'/create-finished', '1');
            echo json_encode($created, JSON_THROW_ON_ERROR);
        } else throw new RuntimeException('Unknown worker mode.');
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, get_class($e).': '.$e->getMessage().PHP_EOL);
        exit(1);
    }
}

$existing = DB::selectOne('SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE()');
if ((int) $existing->total !== 0) throw new RuntimeException('The dedicated database must be empty. Nothing was removed.');
echo "Using dedicated empty test database: $database\n";
if (Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]) !== 0) throw new RuntimeException('Migrations failed: '.Artisan::output());
echo "Migrations completed.\n";
$now = now();
$year = DB::table('financial_years')->insertGetId(['year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_closed' => false, 'created_at' => $now, 'updated_at' => $now]);
$office = DB::table('offices')->insertGetId(['code' => 'TEST-ZONE', 'name' => 'Test zone', 'type' => 'zonal', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
$activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '1', 'description' => 'Concurrency test', 'created_at' => $now, 'updated_at' => $now]);
$link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => $now, 'updated_at' => $now]);
$actor = \App\Models\User::factory()->create(['is_admin' => true]);
$initial = app(\App\Services\EstimateService::class)->create(['aip_activity_office_id' => $link, 'title' => 'Initial', 'items' => [['description' => 'Probe', 'rate_in_cents' => 100, 'units' => 1, 'people' => 1]]]);
if ($initial['reference'] !== '2027/TEST-ZONE/EST/0001') throw new RuntimeException('Unexpected starting reference.');
$dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aip-correction-'.bin2hex(random_bytes(8));
if (! mkdir($dir, 0700)) throw new RuntimeException('Cannot create coordination directory.');
$args = [(string) $link, (string) $year, (string) $initial['id'], (string) $actor->id, $dir];
$a = new Process([PHP_BINARY, __FILE__, 'worker', 'correction', ...$args]);
$b = new Process([PHP_BINARY, __FILE__, 'worker', 'create', ...$args]);
$a->setTimeout(45); $b->setTimeout(45);
try {
    $a->start();
    $deadline = microtime(true) + 15;
    while (! is_file($dir.'/locked')) {
        if (! $a->isRunning() || microtime(true) > $deadline) throw new RuntimeException('Correction worker did not acquire the lock: '.$a->getErrorOutput());
        usleep(50000);
    }
    $b->start();
    $deadline = microtime(true) + 15;
    while (! is_file($dir.'/create-started')) {
        if (! $b->isRunning() || microtime(true) > $deadline) throw new RuntimeException('Creation worker did not start: '.$b->getErrorOutput());
        usleep(50000);
    }
    usleep(500000);
    if (! $b->isRunning() || is_file($dir.'/create-finished')) throw new RuntimeException('Creation finished while the year lock was held; overlap was not confirmed. '.$b->getErrorOutput());
    file_put_contents($dir.'/release', '1');
    $a->wait(); $b->wait();
    if (! $a->isSuccessful() || ! $b->isSuccessful()) throw new RuntimeException('Worker failure: '.$a->getErrorOutput().' '.$b->getErrorOutput());
    $corrected = json_decode($a->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    $created = json_decode($b->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    if ($corrected['reference'] !== '2027/TEST-ZONE/EST/0005' || $created['reference'] !== '2027/TEST-ZONE/EST/0006') throw new RuntimeException('Unexpected worker results.');
    $event = DB::table('estimate_reference_corrections')->where('estimate_id', $initial['id'])->first();
    if (! $event || (int) $event->actor_id !== (int) $actor->id || $event->old_reference !== $initial['reference'] || $event->new_reference !== $corrected['reference'] || $event->reason !== 'Concurrency probe') throw new RuntimeException('Correction audit did not match.');
    if (DB::table('estimates')->count() !== 2 || DB::table('estimate_reference_corrections')->count() !== 1 || (int) DB::table('estimate_reference_sequences')->value('last_number') !== 6) throw new RuntimeException('Unexpected database state.');
    echo "PASS: Creation remained active while the correction held the year lock.\n";
    echo "Corrected: {$corrected['reference']}\nCreated: {$created['reference']}\n";
    echo "The counter and audit record were verified. Test records remain only in $database.\n";
} finally {
    if ($a->isRunning()) $a->stop(1);
    if ($b->isRunning()) $b->stop(1);
    foreach (['locked', 'release', 'create-started', 'create-finished'] as $name) if (is_file($dir.'/'.$name)) unlink($dir.'/'.$name);
    rmdir($dir);
}
