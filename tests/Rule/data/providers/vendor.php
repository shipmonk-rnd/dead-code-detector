<?php declare(strict_types = 1);

namespace Default;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpParser\Node;
use PhpParser\NodeVisitor;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule as RuleFromVendor;
use PHPUnit\Framework\TestCase;

interface IMyRule extends RuleFromVendor
{
    public function getNodeType(): string;
}

interface MyNodeVisitor extends NodeVisitor {

    public const DONT_TRAVERSE_CHILDREN = 100;

}

class MyRule implements IMyRule {

    public function getNodeType(): string
    {
        return '';
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return [];
    }

    public function unused(): array // error: Unused Default\MyRule::unused
    {
        return [];
    }

}

class MyRuleDirect implements RuleFromVendor
{

    public function getNodeType(): string
    {
        return '';
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return [];
    }

}

class MyTest extends TestCase {
    protected $backupGlobals;
    protected $dead; // error: Property Default\MyTest::$dead is never read // error: Property Default\MyTest::$dead is never written
}

trait RefreshOtherConnection // own trait overriding a method of the vendor trait it uses
{
    use RefreshDatabase {
        migrateFreshUsing as migrateFreshUsingDefaults;
    }

    protected function migrateFreshUsing(): array
    {
        return [...$this->migrateFreshUsingDefaults(), '--database' => 'other'];
    }

    public function unusedInOwnTrait(): void {} // error: Unused Default\RefreshOtherConnection::unusedInOwnTrait
}

class OwnTraitDatabaseTest
{
    use RefreshOtherConnection;
}

trait SkipMigrations
{
    use RefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        return [];
    }
}

trait WrapsSkipMigrations // vendor trait two levels down
{
    use SkipMigrations;
}

class NestedOwnTraitDatabaseTest
{
    use WrapsSkipMigrations;
}
