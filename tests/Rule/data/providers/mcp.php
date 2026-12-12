<?php declare(strict_types = 1);

namespace McpProvider;

use Attribute;
use Mcp\Server\Capability\Attribute\McpPrompt;
use Mcp\Server\Capability\Attribute\McpResource;
use Mcp\Server\Capability\Attribute\McpResourceTemplate;
use Mcp\Server\Capability\Attribute\McpTool;

class Tools
{

    public function __construct() {}

    #[McpTool(name: 'add')]
    public function add(int $a, int $b): int
    {
        return $a + $b;
    }

    #[McpResource(uri: 'app://config')]
    public function config(): string
    {
        return '';
    }

    #[McpResourceTemplate(uriTemplate: 'user://{id}')]
    public function user(string $id): string
    {
        return $id;
    }

    #[McpPrompt(name: 'greet')]
    public function greet(): string
    {
        return '';
    }

    public function notAnElement(): void {} // error: Unused McpProvider\Tools::notAnElement

    #[McpTool]
    public static function staticTool(): void {} // error: Unused McpProvider\Tools::staticTool

    #[McpTool]
    protected function protectedTool(): void {} // error: Unused McpProvider\Tools::protectedTool

}

class WithoutElements
{

    public function __construct() {} // error: Unused McpProvider\WithoutElements::__construct

    public function method(): void {} // error: Unused McpProvider\WithoutElements::method

}

#[McpTool(name: 'weather')]
class InvokableTool
{

    public function __invoke(string $location): string
    {
        return $location;
    }

    // the class attribute registers only __invoke()
    #[McpTool]
    public function ignoredTool(): void {} // error: Unused McpProvider\InvokableTool::ignoredTool

}

#[McpTool]
class InvokableToolWithoutInvoke
{

    public function __construct() {}

    // without __invoke(), the method attributes are used
    #[McpTool]
    public function tool(): void {}

}

abstract class ParentTool
{

    public function __construct() {}

    public function __invoke(): void {}

    #[McpTool]
    public function abstractClassTool(): void {} // error: Unused McpProvider\ParentTool::abstractClassTool

    #[McpTool]
    public function inheritedTool(): void {} // error: Unused McpProvider\ParentTool::inheritedTool

}

#[McpPrompt]
class ChildTool extends ParentTool
{

}

class ConcreteParentTool
{

    // the SDK instantiates the class declaring __invoke()
    public function __construct() {}

    public function __invoke(): void {}

}

#[McpTool]
class ChildOfConcreteParentTool extends ConcreteParentTool
{

    public function __construct() // error: Unused McpProvider\ChildOfConcreteParentTool::__construct
    {
        parent::__construct();
    }

}

class WithUnknownAttribute
{

    #[McpTool]
    #[\McpProvider\UnknownAttribute]
    public function tool(): void {}

}

#[Attribute(Attribute::TARGET_METHOD)]
class CustomTool extends McpTool
{

}

class WithCustomAttribute
{

    #[CustomTool]
    public function tool(): void {}

}

enum EnumWithTool
{

    #[McpTool]
    public function tool(): void {} // error: Unused McpProvider\EnumWithTool::tool

}
