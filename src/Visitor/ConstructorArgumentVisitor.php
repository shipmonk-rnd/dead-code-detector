<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Visitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\NodeVisitorAbstract;

/**
 * Marks each value that is a direct argument of new Foo(...) with the name of the instantiated class
 */
final class ConstructorArgumentVisitor extends NodeVisitorAbstract
{

    public const INSTANTIATED_CLASS = '_sm_instantiated_class';

    public function enterNode(Node $node): ?Node
    {
        if (!$node instanceof New_ || !$node->class instanceof Name) {
            return null;
        }

        if ($node->class->toLowerString() === 'static') { // can call a constructor of a child class
            return null;
        }

        foreach ($node->args as $arg) {
            if ($arg instanceof Arg && !$arg->unpack) {
                $arg->value->setAttribute(self::INSTANTIATED_CLASS, $node->class);
            }
        }

        return null;
    }

}
