<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InitialMigrationGuardianTest extends TestCase
{
    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = sys_get_temp_dir() . '/chascarrillo-migration-guardian-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->workspace, 0755, true));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->workspace);
        parent::tearDown();
    }

    public function testExistingDatabaseWithPendingMigrationsIsBlockedWithoutDdl(): void
    {
        $result = $this->runGuardian('present', false, 'pending');

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('inspect_pending', $result['events']);
        self::assertContains('status:503', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
        self::assertFalse($result['marker_exists']);
    }

    public function testExistingDatabaseWithoutPendingMigrationsIsRecognizedWithoutDdl(): void
    {
        $result = $this->runGuardian('present', false, 'none');

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('inspect_pending', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertContains('dispatch', $result['events']);
        self::assertTrue($result['marker_exists']);
    }

    public function testPendingInspectionFailureBlocksWithoutDdl(): void
    {
        $result = $this->runGuardian('present', false, 'error');

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('inspect_pending', $result['events']);
        self::assertContains('status:503', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
        self::assertFalse($result['marker_exists']);
    }

    #[DataProvider('requestMethodProvider')]
    public function testMarkerWithoutMigrationTableIsBlocked(bool $post): void
    {
        $result = $this->runGuardian('missing', true, 'none', $post);

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('status:503', $result['events']);
        self::assertNotContains('initialize_screen', $result['events']);
        self::assertNotContains('create_database', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('run_seeders', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
    }

    public function testInitializationPostIsIgnoredAfterInstallation(): void
    {
        $result = $this->runGuardian('present', true, 'none', true);

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertNotContains('create_database', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('run_seeders', $result['events']);
        self::assertContains('dispatch', $result['events']);
    }

    public function testFreshInstallationGetShowsInitializationWithoutDdl(): void
    {
        $result = $this->runGuardian('missing', false, 'none');

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('initialize_screen', $result['events']);
        self::assertNotContains('create_database', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('run_seeders', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
        self::assertFalse($result['marker_exists']);
    }

    public function testFreshInstallationPostRunsMigrationsAndSeedersOnce(): void
    {
        $result = $this->runGuardian('missing', false, 'none', true);

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertSame(1, $this->eventCount($result['events'], 'create_database'));
        self::assertSame(1, $this->eventCount($result['events'], 'run_migrations'));
        self::assertSame(1, $this->eventCount($result['events'], 'run_seeders'));
        self::assertNotContains('initialize_screen', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
        self::assertTrue($result['marker_exists']);
    }

    public function testDatabaseInspectionErrorIsNotTreatedAsFreshInstallation(): void
    {
        $result = $this->runGuardian('error', false, 'none');

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('status:503', $result['events']);
        self::assertNotContains('initialize_screen', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
    }

    public function testMissingInitializationScreenDoesNotFallbackToDdl(): void
    {
        $result = $this->runGuardian('missing', false, 'none', false, false);

        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertContains('status:503', $result['events']);
        self::assertNotContains('run_migrations', $result['events']);
        self::assertNotContains('run_seeders', $result['events']);
        self::assertNotContains('dispatch', $result['events']);
    }

    /** @return iterable<string,array{bool}> */
    public static function requestMethodProvider(): iterable
    {
        yield 'GET' => [false];
        yield 'POST' => [true];
    }

    /**
     * @return array{exit_code:int,stdout:string,stderr:string,events:list<string>,marker_exists:bool}
     */
    private function runGuardian(
        string $tableState,
        bool $markerExists,
        string $pendingState,
        bool $post = false,
        bool $initializationScreen = true
    ): array {
        $root = $this->workspace . '/' . bin2hex(random_bytes(5));
        $public = $root . '/public_html';
        self::assertTrue(mkdir($public . '/alxarafe', 0755, true));
        self::assertTrue(mkdir($root . '/vendor', 0755, true));
        self::assertTrue(mkdir($root . '/sessions', 0700, true));
        self::assertNotFalse(copy(dirname(__DIR__, 2) . '/public_html/index.php', $public . '/index.php'));
        $log = $root . '/events.log';
        $this->writeFile($root . '/vendor/autoload.php', $this->autoloadDouble());
        if ($initializationScreen) {
            $this->writeFile(
                $public . '/alxarafe/initialize_db.php',
                "<?php \\TestGuardian\\record('initialize_screen');"
            );
        }
        if ($markerExists) {
            self::assertTrue(mkdir($root . '/var', 0755, true));
            self::assertTrue(touch($root . '/var/.migrated_9.9.9'));
        }
        $runner = $root . '/run.php';
        $this->writeFile($runner, <<<'PHP'
<?php
define('GUARDIAN_TABLE_STATE', $argv[1]);
define('GUARDIAN_PENDING_STATE', $argv[2]);
define('GUARDIAN_EVENT_LOG', $argv[3]);
if ($argv[4] === 'post') {
    $_POST['alx_initialize_database'] = '1';
}
$_SERVER['HTTP_HOST'] = 'guardian.test';
$_SERVER['REQUEST_URI'] = '/index.php';
ini_set('session.save_path', __DIR__ . '/sessions');
register_shutdown_function(static function (): void {
    $status = http_response_code();
    \TestGuardian\record('status:' . ($status === false ? 'none' : (string) $status));
});
require __DIR__ . '/public_html/index.php';
PHP);

        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, $runner, $tableState, $pendingState, $log, $post ? 'post' : 'get'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root
        );
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $events = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        self::assertIsString($stdout);
        self::assertIsString($stderr);
        self::assertIsArray($events);
        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'events' => $events,
            'marker_exists' => is_file($root . '/var/.migrated_9.9.9'),
        ];
    }

    private function autoloadDouble(): string
    {
        return <<<'PHP'
<?php
namespace TestGuardian {
    function record(string $event): void
    {
        file_put_contents(GUARDIAN_EVENT_LOG, $event . "\n", FILE_APPEND);
    }

    final class Schema
    {
        public function hasTable(string $table): bool
        {
            if ($table === 'users') {
                return false;
            }
            if (GUARDIAN_TABLE_STATE === 'error') {
                throw new \RuntimeException('simulated database inspection failure');
            }
            return GUARDIAN_TABLE_STATE === 'present';
        }
    }

    final class Capsule
    {
        public function schema(): Schema
        {
            return new Schema();
        }
    }
}

namespace Alxarafe\Infrastructure\Persistence {
    abstract class Config
    {
        public static function getConfig(): object
        {
            return (object) [
                'db' => (object) [],
                'main' => (object) [
                    'url' => 'http://guardian.test',
                    'language' => 'es',
                    'theme' => 'default',
                ],
            ];
        }

        public static function doRunMigrations(): bool
        {
            \TestGuardian\record('run_migrations');
            return true;
        }

        public static function runSeeders(): bool
        {
            \TestGuardian\record('run_seeders');
            return true;
        }
    }

    final class Database
    {
        public static function createConnection(object $db): \TestGuardian\Capsule
        {
            return new \TestGuardian\Capsule();
        }

        public static function createDatabaseIfNotExists(object $db): bool
        {
            \TestGuardian\record('create_database');
            return true;
        }
    }
}

namespace Alxarafe\Infrastructure\Lib {
    final class Trans
    {
        public static function setLang(string $language): void
        {
        }
    }
}

namespace Alxarafe\Infrastructure\Tools {
    final class Debug
    {
        public static function initialize(): void
        {
        }
    }
}

namespace Alxarafe\Infrastructure\Tools\Dispatcher {
    class WebDispatcher
    {
        public static function dispatch(string ...$arguments): void
        {
            \TestGuardian\record('dispatch');
        }
    }
}

namespace Modules\Chascarrillo\Infrastructure\Http {
    final class WebDispatcher extends \Alxarafe\Infrastructure\Tools\Dispatcher\WebDispatcher
    {
    }
}

namespace Illuminate\Support {
    final class Str
    {
    }
}

namespace Modules\Chascarrillo\Service {
    final class UpdateService
    {
        public const VERSION = '9.9.9';
    }

    final class AlxarafeReleaseMigrationExecutor
    {
        public function pending(string $root): array
        {
            \TestGuardian\record('inspect_pending');
            if (GUARDIAN_PENDING_STATE === 'error') {
                throw new \RuntimeException('simulated pending inspection failure');
            }
            return GUARDIAN_PENDING_STATE === 'pending' ? ['TestMigration@Module'] : [];
        }
    }
}
PHP;
    }

    /** @param list<string> $events */
    private function eventCount(array $events, string $event): int
    {
        return count(array_filter($events, static fn (string $candidate): bool => $candidate === $event));
    }

    private function writeFile(string $path, string $contents): void
    {
        self::assertNotFalse(file_put_contents($path, $contents));
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $this->removeTree($path . '/' . $entry);
        }
        rmdir($path);
    }
}
