<?php

declare(strict_types=1);

namespace Tests\Feature;

use Alxarafe\Infrastructure\Http\Router;
use Alxarafe\Infrastructure\Http\Routes;
use Modules\Chascarrillo\Infrastructure\Http\WebDispatcher;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class HttpMigrationControllerBlockTest extends TestCase
{
    private string $workspace;
    private string $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = sys_get_temp_dir() . '/chascarrillo-http-migration-' . bin2hex(random_bytes(8));
        $this->events = $this->workspace . '/events.log';
        self::assertTrue(mkdir($this->workspace . '/public_html/themes', 0755, true));
        self::assertTrue(mkdir($this->workspace . '/public_html/css', 0755, true));
        $this->writeFile($this->workspace . '/routes.php', "<?php\n");
        $this->writeFile(
            $this->workspace . '/Modules/Admin/Controller/MigrationController.php',
            $this->migrationControllerDouble()
        );
        $this->writeFile(
            $this->workspace . '/Modules/Admin/Controller/SafeController.php',
            $this->safeControllerDouble()
        );
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->workspace);
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResolvedMigrationRoutesAreBlockedBeforeControllerCode(): void
    {
        $this->defineApplicationPaths();
        Routes::addRoutes(['Modules_Test' => $this->workspace . '/Modules']);

        $requests = [
            'GET execute process' => [
                'GET',
                ['action' => 'ExecuteProcess'],
                [],
                'Admin',
                'Migration',
                'ExecuteProcess',
            ],
            'POST action without query action' => [
                'POST',
                [],
                ['action' => 'ExecuteProcess', 'module' => 'Test', 'class' => 'Migration'],
                'Admin',
                'Migration',
                'show',
            ],
            'GET batch and seeders' => [
                'GET',
                ['action' => 'run_batch_ajax'],
                [],
                'ADMIN',
                'MIGRATION',
                'run_batch_ajax',
            ],
            'POST action overrides query action' => [
                'POST',
                ['action' => 'index'],
                ['action' => 'runMigrationsAndSeeders'],
                'admin',
                'migration',
                'index',
            ],
        ];

        foreach ($requests as $label => [$requestMethod, $query, $post, $module, $controller, $method]) {
            $_SERVER['REQUEST_METHOD'] = $requestMethod;
            $_GET = $query;
            $_POST = $post;
            $this->assertBlocked($module, $controller, $method, $label);
        }

        Router::add(
            'rewritten-migration',
            '/internal/run-migrations',
            'aDmIn.mIgRaTiOn.RunBatchAjax'
        );
        $match = Router::match('/internal/run-migrations');
        self::assertIsArray($match);
        $this->assertBlocked($match['module'], $match['controller'], $match['action'], 'rewritten route');

        self::assertFileDoesNotExist($this->events);
        self::assertFalse(class_exists(\Modules\Admin\Controller\MigrationController::class, false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInheritedDispatchUsesTheChascarrilloRunOverride(): void
    {
        $this->defineApplicationPaths();
        $_SERVER['argv'] = ['request.php', 'AdMiN', 'MiGrAtIoN', 'index'];

        http_response_code(200);
        ob_start();
        $result = WebDispatcher::dispatch('Chascarrillo', 'Page', 'show');
        $output = ob_get_clean();

        self::assertFalse($result);
        self::assertSame(403, http_response_code());
        self::assertSame("Las migraciones por HTTP están deshabilitadas.\n", $output);
        self::assertFileDoesNotExist($this->events);
        self::assertFalse(class_exists(\Modules\Admin\Controller\MigrationController::class, false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOtherAdministrativeControllerContinuesThroughAlxarafeDispatcher(): void
    {
        $this->defineApplicationPaths();
        Routes::addRoutes(['Modules_Test' => $this->workspace . '/Modules']);

        $result = WebDispatcher::run('Admin', 'Safe', 'ping');

        self::assertTrue($result);
        self::assertSame(['safe_dispatch'], $this->readEvents());
    }

    private function assertBlocked(
        string $module,
        string $controller,
        string $method,
        string $label
    ): void {
        http_response_code(200);
        ob_start();
        $result = WebDispatcher::run($module, $controller, $method);
        $output = ob_get_clean();

        self::assertFalse($result, $label);
        self::assertSame(403, http_response_code(), $label);
        self::assertSame("Las migraciones por HTTP están deshabilitadas.\n", $output, $label);
    }

    private function defineApplicationPaths(): void
    {
        define('BASE_PATH', $this->workspace . '/public_html');
        define('APP_PATH', $this->workspace);
        define('ALX_PATH', dirname(__DIR__, 2) . '/vendor/alxarafe/alxarafe');
        define('TEST_HTTP_MIGRATION_EVENTS', $this->events);
    }

    private function migrationControllerDouble(): string
    {
        return <<<'PHP'
<?php

namespace Modules\Admin\Controller;

file_put_contents(TEST_HTTP_MIGRATION_EVENTS, "controller_loaded\n", FILE_APPEND);

final class MigrationController extends \Alxarafe\Infrastructure\Http\Controller\ViewController
{
    public function __construct()
    {
    }

    public static function getModuleName(): string
    {
        return 'Admin';
    }

    public static function getControllerName(): string
    {
        return 'Migration';
    }

    public function index(): bool
    {
        file_put_contents(TEST_HTTP_MIGRATION_EVENTS, "run_migrations\nrun_seeders\n", FILE_APPEND);
        return true;
    }
}
PHP;
    }

    private function safeControllerDouble(): string
    {
        return <<<'PHP'
<?php

namespace Modules\Admin\Controller;

final class SafeController extends \Alxarafe\Infrastructure\Http\Controller\ViewController
{
    public function __construct()
    {
    }

    public static function getModuleName(): string
    {
        return 'Admin';
    }

    public static function getControllerName(): string
    {
        return 'Safe';
    }

    public function ping(): void
    {
        file_put_contents(TEST_HTTP_MIGRATION_EVENTS, "safe_dispatch\n", FILE_APPEND);
    }
}
PHP;
    }

    /** @return list<string> */
    private function readEvents(): array
    {
        $events = file($this->events, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($events);
        return $events;
    }

    private function writeFile(string $path, string $contents): void
    {
        if (!is_dir(dirname($path))) {
            self::assertTrue(mkdir(dirname($path), 0755, true));
        }
        self::assertNotFalse(file_put_contents($path, $contents));
    }

    private function removeTree(string $path): void
    {
        if (is_file($path) || is_link($path)) {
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
