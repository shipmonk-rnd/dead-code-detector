<?php declare(strict_types = 1);

namespace McpLegacyProvider;

use Mcp\Capability\Attribute\McpTool;

// mcp/sdk before 0.10 has the attributes in the Mcp\Capability\Attribute namespace
class Tools
{

    public function __construct() {}

    #[McpTool(name: 'add')]
    public function add(int $a, int $b): int
    {
        return $a + $b;
    }

    public function notAnElement(): void {} // error: Unused McpLegacyProvider\Tools::notAnElement

}
