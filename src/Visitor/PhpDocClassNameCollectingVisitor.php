<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Visitor;

use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use function array_keys;

final class PhpDocClassNameCollectingVisitor extends AbstractNodeVisitor
{

    /**
     * @var array<string, true>
     */
    private array $names = [];

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof IdentifierTypeNode) {
            $this->names[$node->name] = true;

        } elseif ($node instanceof ConstFetchNode && $node->className !== '') {
            $this->names[$node->className] = true;
        }

        return null;
    }

    /**
     * @return list<string> Names as written, not resolved
     */
    public function getNames(): array
    {
        return array_keys($this->names);
    }

}
