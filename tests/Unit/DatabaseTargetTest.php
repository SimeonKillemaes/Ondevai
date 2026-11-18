<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Core\DatabaseTarget;
use PHPUnit\Framework\TestCase;

/** Which database bin/db.php may write to (src/Core/DatabaseTarget.php). */
final class DatabaseTargetTest extends TestCase
{
    private const DEV = 'postgresql://u:p@dev-host.neon.tech/neondb';
    private const TEST = 'postgresql://u:p@test-host.neon.tech/neondb';
    private const MAIN = 'postgresql://u:p@main-host.neon.tech/neondb';

    /** @return array<string, ?string> */
    private function env(string $appEnv = 'local', array $overrides = []): array
    {
        return $overrides + [
            'APP_ENV' => $appEnv,
            'DATABASE_URL' => self::DEV,
            'TEST_DATABASE_URL' => self::TEST,
            'PRODUCTION_DATABASE_URL' => self::MAIN,
        ];
    }

    // --- without a flag and with --test: the old protection stays ---

    public function testWithoutAFlagTheDevDatabaseIsUsed(): void
    {
        $target = DatabaseTarget::choose([], $this->env());

        $this->assertInstanceOf(DatabaseTarget::class, $target);
        $this->assertSame(['DATABASE_URL', self::DEV, false], [$target->urlVariable, $target->url, $target->isProduction]);
    }

    public function testTestFlagUsesTheTestDatabase(): void
    {
        $this->assertSame('TEST_DATABASE_URL', DatabaseTarget::choose(['--test'], $this->env('test'))->urlVariable);
    }

    public function testWithoutAFlagNothingRunsWithAppEnvProduction(): void
    {
        $this->assertStringContainsString('refusing to run with APP_ENV=production', DatabaseTarget::choose([], $this->env('production')));
        $this->assertIsString(DatabaseTarget::choose(['--test'], $this->env('production')));
    }

    public function testWithoutAFlagNothingRunsWhenAppEnvIsMissing(): void
    {
        $this->assertIsString(DatabaseTarget::choose([], $this->env('local', ['APP_ENV' => null])));
    }

    public function testMissingDevUrlIsRefused(): void
    {
        $this->assertSame('DATABASE_URL is not set.', DatabaseTarget::choose([], $this->env('local', ['DATABASE_URL' => ''])));
    }

    // --- --production ---

    public function testProductionFlagUsesTheMainDatabaseFromTheLaptop(): void
    {
        $target = DatabaseTarget::choose(['--production'], $this->env('local'));

        $this->assertInstanceOf(DatabaseTarget::class, $target);
        $this->assertSame(['PRODUCTION_DATABASE_URL', self::MAIN, true], [$target->urlVariable, $target->url, $target->isProduction]);
        $this->assertSame('neondb at main-host.neon.tech', $target->describe(), 'shows the host, never the password');
    }

    public function testProductionFlagIsRefusedOnTheServer(): void
    {
        $this->assertStringContainsString('never on the server', DatabaseTarget::choose(['--production'], $this->env('production')));
    }

    public function testProductionFlagNeedsTheProductionUrl(): void
    {
        $this->assertSame('PRODUCTION_DATABASE_URL is not set in .env.',
            DatabaseTarget::choose(['--production'], $this->env('local', ['PRODUCTION_DATABASE_URL' => null])));
    }

    public function testProductionUrlThatIsTheDevOrTestDatabaseIsRefused(): void
    {
        $this->assertStringContainsString('same database as DATABASE_URL',
            DatabaseTarget::choose(['--production'], $this->env('local', ['PRODUCTION_DATABASE_URL' => self::DEV])));
        $this->assertStringContainsString('same database as TEST_DATABASE_URL',
            DatabaseTarget::choose(['--production'], $this->env('local', ['PRODUCTION_DATABASE_URL' => self::TEST])));
    }

    public function testTestAndProductionTogetherAreRefused(): void
    {
        $this->assertSame('use either --test or --production, not both.', DatabaseTarget::choose(['--test', '--production'], $this->env()));
    }

    // --- the typed confirmation ---

    public function testOnlyTypingMainConfirms(): void
    {
        $this->assertTrue(DatabaseTarget::isConfirmed("main\n"));
        $this->assertTrue(DatabaseTarget::isConfirmed('  main  '));

        foreach ([null, '', "\n", 'yes', 'Main', 'MAIN', 'mainx', 'y'] as $typed) {
            $this->assertFalse(DatabaseTarget::isConfirmed($typed), var_export($typed, true));
        }
    }
}
