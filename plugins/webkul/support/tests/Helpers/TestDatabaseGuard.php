<?php

use Dotenv\Dotenv;

/**
 * Refuses to run the tests against anything but a dedicated test database, because the bootstrap wipes it.
 */
class TestDatabaseGuard
{
    public static function ensureSafe(string $database, ?string $token = null): void
    {
        $reason = static::rejectionReason($database, static::operationalDatabase(base_path('.env')), $token);

        if ($reason === null) {
            return;
        }

        throw new RuntimeException(
            "Tests refused to run on database [{$database}]: {$reason} Nothing was changed. "
            .'Set DB_DATABASE in .env.testing to a separate database, for example [your_database_test], '
            .'and run php artisan config:clear if the configuration is cached.'
        );
    }

    /**
     * Why the database must not be used by the tests, or null when it is safe.
     */
    public static function rejectionReason(string $database, ?string $operationalDatabase, ?string $token = null): ?string
    {
        if ($database === ':memory:') {
            return null;
        }

        if (blank($database)) {
            return 'no database name is configured.';
        }

        if (filled($operationalDatabase) && strcasecmp($database, $operationalDatabase) === 0) {
            return 'it is the working database from .env.';
        }

        if (filled($token) && str_ends_with($database, '_p'.$token)) {
            return null;
        }

        if (! preg_match('/(?<![a-z0-9])test(ing)?(?![a-z0-9])/i', $database)) {
            return 'its name does not contain "test" as a separate word.';
        }

        return null;
    }

    public static function operationalDatabase(string $envFile): ?string
    {
        if (! is_file($envFile)) {
            return null;
        }

        return Dotenv::parse((string) file_get_contents($envFile))['DB_DATABASE'] ?? null;
    }
}
