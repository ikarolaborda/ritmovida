<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Guards the test runtime against environment leakage. The Docker container injects APP_ENV=local
 * and DB_CONNECTION=pgsql into $_SERVER, which Laravel's Env repository reads before $_ENV; if
 * phpunit.xml only pins <env> (not <server>), the suite silently runs as `local` on Postgres and
 * the test-mode CSRF bypass disengages (419s). These assertions fail fast if that regresses.
 */
final class TestEnvironmentTest extends TestCase
{
    #[Test]
    public function it_runs_in_the_isolated_testing_environment(): void
    {
        $this->assertTrue(app()->environment('testing'), 'App env must be "testing" under PHPUnit.');
        $this->assertTrue(app()->runningUnitTests(), 'runningUnitTests() must be true so the CSRF test bypass engages.');
        $this->assertSame('sqlite', config('database.default'), 'Tests must use the isolated sqlite connection.');
        $this->assertSame('array', config('cache.default'), 'Tests must use the array cache store.');
        $this->assertSame('sync', config('queue.default'), 'Tests must use the sync queue.');
    }
}
