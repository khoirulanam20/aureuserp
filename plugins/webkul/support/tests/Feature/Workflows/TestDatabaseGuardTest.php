<?php

use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Helpers/TestBootstrapHelper.php';

it('rejects databases that are not dedicated to the tests', function (string $database, ?string $operational, ?string $token) {
    expect(TestDatabaseGuard::rejectionReason($database, $operational, $token))->not->toBeNull();
})->with([
    'working database'                     => ['erp_server', 'erp_server', null],
    'working database in another case'     => ['ERP_Test', 'erp_test', null],
    'working database named like a test'   => ['erp_test', 'erp_test', null],
    'working database named like a worker' => ['erp_p1', 'erp_p1', '1'],
    'name without a test marker'           => ['erp_staging', 'erp_server', null],
    'test inside another word'             => ['latest_erp', 'erp_server', null],
    'worker of another token'              => ['erp_server_p2', 'erp_server', '1'],
    'worker name without a token'          => ['erp_server_p1', 'erp_server', null],
    'missing name'                         => ['', null, null],
]);

it('accepts databases dedicated to the tests', function (string $database, ?string $operational, ?string $token) {
    expect(TestDatabaseGuard::rejectionReason($database, $operational, $token))->toBeNull();
})->with([
    'test suffix'          => ['erp_server_test', 'erp_server', null],
    'testing suffix'       => ['erp_testing', 'erp_server', null],
    'test prefix'          => ['test-erp', 'erp_server', null],
    'no working database'  => ['erp_test', null, null],
    'parallel worker'      => ['erp_server_p1', 'erp_server', '1'],
    'in memory'            => [':memory:', 'erp_server', null],
]);

it('reads the working database from the env file', function () {
    $envFile = tempnam(sys_get_temp_dir(), 'env');

    file_put_contents($envFile, "APP_ENV=local\nDB_DATABASE=\"erp_server\"\n");

    expect(TestDatabaseGuard::operationalDatabase($envFile))->toBe('erp_server');

    file_put_contents($envFile, "# DB_DATABASE=laravel\n");

    expect(TestDatabaseGuard::operationalDatabase($envFile))->toBeNull();

    unlink($envFile);

    expect(TestDatabaseGuard::operationalDatabase($envFile))->toBeNull();
});

it('runs this suite on a dedicated database', function () {
    TestDatabaseGuard::ensureSafe(DB::connection()->getDatabaseName(), env('TEST_TOKEN'));
})->throwsNoExceptions();
