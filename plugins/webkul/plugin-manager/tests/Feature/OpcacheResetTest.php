<?php

namespace Webkul\PluginManager;

use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use ReflectionProperty;

require_once __DIR__.'/../../../support/tests/Helpers/TestBootstrapHelper.php';

class OpcacheResetLog
{
    /** @var array<int, string> */
    public static array $events = [];
}

/**
 * Shadows the native function for unqualified calls made from this namespace.
 */
function opcache_reset(): bool
{
    OpcacheResetLog::$events[] = 'reset';

    return true;
}

function simulateProductionRequest(bool $runningInConsole): void
{
    app()->detectEnvironment(fn (): string => 'production');

    (new ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), $runningInConsole);
}

function fakeOptimizeProcess(int $exitCode = 0): void
{
    Process::fake(function () use ($exitCode) {
        OpcacheResetLog::$events[] = 'optimize';

        return Process::result(exitCode: $exitCode);
    });
}

beforeEach(function () {
    OpcacheResetLog::$events = [];

    Artisan::shouldReceive('call')
        ->with('optimize:clear')
        ->andReturnUsing(function (): int {
            OpcacheResetLog::$events[] = 'clear';

            return 0;
        });
});

afterEach(function () {
    simulateProductionRequest(runningInConsole: true);

    app()->detectEnvironment(fn (): string => 'testing');
});

it('resets opcache after the caches are cleared and again after they are rebuilt in a web request', function () {
    simulateProductionRequest(runningInConsole: false);
    fakeOptimizeProcess();

    Package::refreshPluginCaches();

    expect(OpcacheResetLog::$events)->toBe(['clear', 'reset']);

    app()->terminate();

    expect(OpcacheResetLog::$events)->toBe(['clear', 'reset', 'optimize', 'reset']);
});

it('still resets opcache when rebuilding the caches fails', function () {
    Exceptions::fake();
    simulateProductionRequest(runningInConsole: false);
    fakeOptimizeProcess(exitCode: 1);

    Package::refreshPluginCaches();

    app()->terminate();

    expect(OpcacheResetLog::$events)->toBe(['clear', 'reset', 'optimize', 'reset']);

    Exceptions::assertReported(ProcessFailedException::class);
});

it('does not reset opcache from the console', function () {
    simulateProductionRequest(runningInConsole: true);
    fakeOptimizeProcess();

    Package::refreshPluginCaches();

    app()->terminate();

    expect(OpcacheResetLog::$events)->toBe(['clear', 'optimize']);
});
