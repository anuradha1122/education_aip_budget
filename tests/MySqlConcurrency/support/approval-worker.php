<?php

use App\Http\Controllers\EstimateApprovalController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if ($argc !== 3) {
    fwrite(STDERR, "Expected an estimate ID and an administrator ID.\n");
    exit(2);
}

$estimateId = (int) $argv[1];
$actorId = (int) $argv[2];

if ($estimateId < 1 || $actorId < 1) {
    fwrite(STDERR, "Invalid test identifiers.\n");
    exit(2);
}

$projectRoot = dirname(__DIR__, 3);

if (is_file($projectRoot.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Configuration cache must be absent for this test.\n");
    exit(2);
}

/*
 * Force the child process to use only the dedicated test database.
 * The parent test will verify the same values independently.
 */
$testEnvironment = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'mysql',
    'DB_DATABASE' => 'education_aip_budget_concurrency_test',
];

foreach ($testEnvironment as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

try {
    require $projectRoot.'/vendor/autoload.php';

    $app = require $projectRoot.'/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    $connection = DB::connection();

    if (
        $connection->getDriverName() !== 'mysql'
        || $connection->getDatabaseName()
            !== 'education_aip_budget_concurrency_test'
    ) {
        throw new RuntimeException(
            'The worker is not configured for the dedicated MySQL database.'
        );
    }

    $selected = $connection->selectOne(
        'SELECT DATABASE() AS database_name'
    );

    if (
        $selected->database_name
        !== 'education_aip_budget_concurrency_test'
    ) {
        throw new RuntimeException(
            'The worker connected to an unexpected database.'
        );
    }

    $actor = User::query()->findOrFail($actorId);

    if (! (bool) $actor->is_admin) {
        throw new RuntimeException(
            'The test actor is not a system administrator.'
        );
    }

    $request = Request::create(
        '/estimate-approvals/'.$estimateId.'/decision',
        'POST',
        ['decision' => 'approve']
    );

    $request->setUserResolver(
        static fn () => $actor
    );

    // The parent uses this marker to coordinate the two workers.
    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);

    try {
        app(EstimateApprovalController::class)
            ->decision($request, $estimateId);

        $result = ['outcome' => 'approved'];
    } catch (ValidationException $exception) {
                $result = [
            'outcome' => 'rejected',
            'fields' => array_keys($exception->errors()),
            'messages' => $exception->errors(),
        ];
    }

    fwrite(
        STDOUT,
        'RESULT:'.json_encode(
            $result,
            JSON_THROW_ON_ERROR
        )."\n"
    );

    exit(0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        'Worker error: '.get_class($exception)."\n"
    );

    exit(1);
}