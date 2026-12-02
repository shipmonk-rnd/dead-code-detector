<?php declare(strict_types = 1);

namespace LaravelTestLifecycle;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Foundation\Testing\WithFaker;

// --- setUpXxx / tearDownXxx hooks, one per used trait ---

trait InteractsWithBilling
{
}

class BillingTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    public function setUpInteractsWithBilling(): void
    {
    }

    public function tearDownInteractsWithBilling(): void
    {
    }

    public function setupRefreshDatabase(): void // matched case-insensitively, as Laravel uses method_exists()
    {
    }

    public function setUpNoSuchTrait(): void // error: Unused LaravelTestLifecycle\BillingTest::setUpNoSuchTrait
    {
    }

    private function helperMethod(): void // error: Unused LaravelTestLifecycle\BillingTest::helperMethod
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

// --- Traits of parent classes count too, as Laravel uses class_uses_recursive() ---

abstract class BaseTest extends TestCase
{
    use WithFaker;

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class InheritedTraitTest extends BaseTest
{
    public function setUpWithFaker(): void
    {
    }
}

// --- Hooks of an abstract base class, whose subclass is the one using the trait ---

abstract class AbstractBillingTest extends TestCase
{
    public function setUpInteractsWithBilling(): void
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class ConcreteBillingTest extends AbstractBillingTest
{
    use InteractsWithBilling;
}

// --- Hooks may be declared in a trait, and traits of traits count too ---

trait InteractsWithInvoicing
{
}

trait UsesInvoicing
{
    use InteractsWithInvoicing;
}

trait BillingHooks
{
    public function setUpInteractsWithBilling(): void
    {
    }
}

class TraitHookTest extends TestCase
{
    use BillingHooks;
    use InteractsWithBilling;
    use UsesInvoicing;

    public function tearDownInteractsWithInvoicing(): void // nested trait, as class_uses_recursive() walks those too
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

// --- Not a Laravel test case, so setUpTraits() never runs ---

class NotATestCase
{
    use InteractsWithBilling;

    public function setUpInteractsWithBilling(): void // error: Unused LaravelTestLifecycle\NotATestCase::setUpInteractsWithBilling
    {
    }
}

// --- Properties read through property_exists(), each only by the traits that read it ---

class DatabaseSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = ['mysql'];

    protected bool $seed = true;

    protected string $seeder = 'DatabaseSeeder';

    protected bool $dropViews = true;

    protected bool $dropTypes = true;

    protected array $tablesToTruncate = ['users']; // error: Property LaravelTestLifecycle\DatabaseSettingsTest::$tablesToTruncate is never read

    // property names are case-sensitive, unlike the hook methods above
    protected bool $Seed = true; // error: Property LaravelTestLifecycle\DatabaseSettingsTest::$Seed is never read

    protected string $notReadByLaravel = ''; // error: Property LaravelTestLifecycle\DatabaseSettingsTest::$notReadByLaravel is never read

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class TruncationSettingsTest extends TestCase
{
    use DatabaseTruncation;

    protected array $connectionsToTruncate = ['mysql'];

    protected array $tablesToTruncate = ['users'];

    protected array $exceptTables = ['migrations'];

    protected bool $seed = true; // read by CanConfigureMigrationCommands, which DatabaseTruncation uses

    protected array $connectionsToTransact = ['mysql']; // error: Property LaravelTestLifecycle\TruncationSettingsTest::$connectionsToTransact is never read

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class TransactionSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected array $connectionsToTransact = ['mysql'];

    protected bool $seed = true; // error: Property LaravelTestLifecycle\TransactionSettingsTest::$seed is never read

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class NoDatabaseTraitTest extends TestCase
{
    protected bool $seed = true; // error: Property LaravelTestLifecycle\NoDatabaseTraitTest::$seed is never read

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

// --- Settings of a base class count when a subclass uses the trait ---

abstract class SeededBaseTest extends TestCase
{
    protected bool $seed = true;

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class SeededTest extends SeededBaseTest
{
    use RefreshDatabase;
}

// --- Laravel reads a setting with $this->{$name}, which gives null for a static property ---

class StaticSettingTest extends TestCase
{
    use RefreshDatabase;

    protected static bool $seed = true; // error: Property LaravelTestLifecycle\StaticSettingTest::$seed is never read

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

// --- Hooks of a concrete base class, whose subclass is the one using the trait ---

trait InteractsWithShipping
{
}

class ShippingBaseTest extends TestCase
{
    public function setUpInteractsWithShipping(): void
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class ShippingTest extends ShippingBaseTest
{
    use InteractsWithShipping;
}

// --- A setUp helper of an abstract test case is a hook only when a subclass uses the matching trait ---

abstract class HelperBaseTest extends TestCase
{
    protected function setUpLoggedInUser(): void // error: Unused LaravelTestLifecycle\HelperBaseTest::setUpLoggedInUser
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

class HelperTest extends HelperBaseTest
{
}

// --- An abstract test case without subclasses never runs ---

abstract class UnusedAbstractTest extends TestCase
{
    use InteractsWithShipping;

    public function setUpInteractsWithShipping(): void // error: Unused LaravelTestLifecycle\UnusedAbstractTest::setUpInteractsWithShipping
    {
    }
}

// --- Laravel calls the hooks from the scope of its TestCase, so a private hook throws an Error ---

class PrivateHookTest extends TestCase
{
    use InteractsWithShipping;

    private function setUpInteractsWithShipping(): void // error: Unused LaravelTestLifecycle\PrivateHookTest::setUpInteractsWithShipping
    {
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}

// --- Settings may be declared in a trait ---

trait SeedsByDefault
{
    protected bool $seed = true;
}

class TraitSettingTest extends TestCase
{
    use RefreshDatabase;
    use SeedsByDefault;

    public function createApplication(): \Illuminate\Foundation\Application
    {
        return new \Illuminate\Foundation\Application();
    }
}
