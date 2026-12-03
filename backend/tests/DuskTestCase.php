<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use Tests\Support\CommittedTestSchemaState;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Throwable;

abstract class DuskTestCase extends BaseTestCase
{
    use DatabaseTruncation;
    use SupportDatabaseSafety;

    // This migration-created singleton is a lock row, not fixture data; its
    // contents never change and must exist before opening a business period.
    protected array $exceptTables = ['calendar_locks'];

    protected function beforeTruncatingDatabase(): void
    {
        $identity = TestSandboxLease::acquire()['key'];
        if (CommittedTestSchemaState::needsRebuild($identity, (string) config('crm.schema_profile'), RefreshDatabaseState::$migrated)) {
            RefreshDatabaseState::$migrated = false;
            static::$allTables = [];
        }
    }

    protected function truncateDatabaseTables(): void
    {
        $this->beforeTruncatingDatabase();
        $identity = TestSandboxLease::acquire()['key'];
        try {
            if (! RefreshDatabaseState::$migrated) {
                TestSchemaLifecycle::invalidate($identity);
                $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
                $this->app[Kernel::class]->setArtisan(null);
                $connection = DB::connection();
                TestSandboxLease::verifyOwned($connection);
                CommittedTestSchemaState::markReady($identity, (string) config('crm.schema_profile'),
                    $connection->getSchemaBuilder()->getTableListing(schemaQualified: false), CommittedTestSchemaState::generation($identity));
                RefreshDatabaseState::$migrated = true;

                return;
            }
            $this->truncateTablesForAllConnections();
            if ($seeder = $this->seeder()) {
                $this->artisan('db:seed', ['--class' => $seeder])->assertSuccessful();
            } elseif ($this->shouldSeed()) {
                $this->artisan('db:seed')->assertSuccessful();
            }
            $this->afterTruncatingDatabase();
        } catch (Throwable $error) {
            TestSchemaLifecycle::invalidate($identity);
            static::$allTables = [];
            throw $error;
        }
    }

    protected function truncateTablesForAllConnections(): void
    {
        foreach ($this->connectionsToTruncate() as $name) {
            $connection = DB::connection($name);
            TestSandboxLease::acquire($connection);
            TestSchemaLifecycle::cleanFixtures($connection, fn () => $this->truncateTablesForConnection($connection, $name));
            if ($connection->table('calendar_locks')->count() !== 1 || (int) $connection->table('calendar_locks')->value('id') !== 1) {
                throw new \LogicException('Browser cleanup must preserve the calendar singleton.');
            }
        }
    }

    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $app->loadEnvironmentFrom('.env.browser');
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            $driverPath = getenv('DUSK_CHROMEDRIVER_PATH');
            if ($driverPath !== false && $driverPath !== '') {
                if (! is_file($driverPath) || ! is_executable($driverPath)) {
                    throw new \RuntimeException('DUSK_CHROMEDRIVER_PATH must name an executable driver.');
                }
                static::useChromedriver($driverPath);
            }
            static::startChromeDriver(['--port=9515']);
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $socket = @fsockopen('127.0.0.1', 9515, $error, $message, 0.1);
                if ($socket) {
                    fclose($socket);

                    return;
                }
                usleep(100000);
            }
            throw new \RuntimeException('ChromeDriver did not become ready on port 9515.');
        }
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->setExperimentalOption('prefs', [
            'credentials_enable_service' => false,
            'profile.password_manager_enabled' => false,
        ])->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
            '--no-sandbox',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        $binary = getenv('CHROME_BINARY');
        if ($binary !== false && $binary !== '') {
            if (! is_file($binary) || ! is_executable($binary)) {
                throw new \RuntimeException('CHROME_BINARY must name an executable browser.');
            }
            $options->setBinary($binary);
        }

        $driver = RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );

        if (env('DUSK_INPUT_DIAGNOSTICS')) {
            (new ChromeDevToolsDriver($driver))->execute('Page.addScriptToEvaluateOnNewDocument', [
                'source' => file_get_contents(__DIR__.'/Browser/Support/input-diagnostics.js'),
            ]);
        }

        return $driver;
    }

    protected function captureFailuresFor($browsers)
    {
        $this->storeInputDiagnostics($browsers, 'failure');
        parent::captureFailuresFor($browsers);
    }

    protected function activateBrowser(Browser $browser): void
    {
        // Activate the current page after navigation and before native input,
        // including when returning to one of two browser sessions. DOM focus
        // alone does not activate the browser's input target.
        $browser->driver->switchTo()->window($browser->driver->getWindowHandle());
        (new ChromeDevToolsDriver($browser->driver))->execute('Page.bringToFront');
        $browser->waitUntil('document.hasFocus() && document.visibilityState === "visible"');
    }

    protected function storeConsoleLogsFor($browsers)
    {
        $this->storeInputDiagnostics($browsers, 'final');
        parent::storeConsoleLogsFor($browsers);
    }

    private function storeInputDiagnostics($browsers, string $stage): void
    {
        if (! env('DUSK_INPUT_DIAGNOSTICS')) {
            return;
        }

        $run = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) env('DUSK_DIAGNOSTICS_RUN', 'default'));
        $directory = storage_path('logs/browser-input-diagnostics/'.$run);
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        foreach ($browsers as $index => $browser) {
            try {
                $snapshot = $browser->driver->executeScript('return window.__crmInputDiagnostics?.() ?? {error: "Observer not installed"};');
                $snapshot['headless'] = ! $this->hasHeadlessDisabled();
                $snapshot['browser_version'] = $browser->driver->getCapabilities()->getCapability('browserVersion');
                file_put_contents($directory.'/'.$this->getCallerName().'-'.$index.'-'.$stage.'.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            } catch (Throwable $error) {
                file_put_contents($directory.'/'.$this->getCallerName().'-'.$index.'-'.$stage.'.json', json_encode(['diagnostic_error' => $error->getMessage()], JSON_THROW_ON_ERROR));
            }
        }
    }
}
