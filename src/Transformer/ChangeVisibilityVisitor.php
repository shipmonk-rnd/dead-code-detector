<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Transformer;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeVisitorAbstract;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;
use function array_key_last;
use function array_pop;
use function count;
use function is_string;
use function min;

final class ChangeVisibilityVisitor extends NodeVisitorAbstract
{

    /**
     * @var list<string|null> fully qualified names filled by NameResolver; null stands for anonymous class
     */
    private array $currentClassStack = [];

    /**
     * @param array<string, array<value-of<MemberType>, array<string, int>>> $visibilityChanges className => [memberType => [memberName => newVisibility]]
     */
    public function __construct(
        private readonly array $visibilityChanges,
    )
    {
    }

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof ClassLike) {
            $this->currentClassStack[] = $node->namespacedName?->toString();
        }

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        if ($node instanceof ClassLike) {
            array_pop($this->currentClassStack);
            return null;
        }

        $currentClass = $this->getCurrentClass();

        if ($currentClass === null) {
            return null;
        }

        $changes = $this->visibilityChanges[$currentClass] ?? [];

        if ($node instanceof ClassMethod) {
            $newVisibility = $changes[MemberType::METHOD->value][$node->name->name] ?? null;

            if ($newVisibility !== null) {
                $node->flags = $this->withVisibility($node->flags, $newVisibility, dropFinal: $node->name->toLowerString() !== '__construct');
            }

            foreach ($node->params as $param) {
                if (!$param->isPromoted() || !$param->var instanceof Variable || !is_string($param->var->name)) {
                    continue;
                }

                $newVisibility = $changes[MemberType::PROPERTY->value][$param->var->name] ?? null;

                if ($newVisibility !== null) {
                    $param->flags = $this->withVisibility($param->flags, $newVisibility, dropFinal: false);
                }
            }
        }

        if ($node instanceof ClassConst) {
            $names = [];

            foreach ($node->consts as $const) {
                $names[] = $const->name->name;
            }

            $newVisibility = $this->getGroupVisibility($changes[MemberType::CONSTANT->value] ?? [], $names);

            if ($newVisibility !== null) {
                $node->flags = $this->withVisibility($node->flags, $newVisibility, dropFinal: true);
            }
        }

        if ($node instanceof Property) {
            $names = [];

            foreach ($node->props as $prop) {
                $names[] = $prop->name->name;
            }

            $newVisibility = $this->getGroupVisibility($changes[MemberType::PROPERTY->value] ?? [], $names);

            if ($newVisibility !== null) {
                $node->flags = $this->withVisibility($node->flags, $newVisibility, dropFinal: false);
            }
        }

        return null;
    }

    /**
     * One declaration can hold several members with one shared modifier.
     * The change applies only when each of them has a change; the widest one wins.
     *
     * @param array<string, int> $changes
     * @param list<string> $names
     */
    private function getGroupVisibility(
        array $changes,
        array $names,
    ): ?int
    {
        $visibilities = [];

        foreach ($names as $name) {
            if (!isset($changes[$name])) {
                return null;
            }

            $visibilities[] = $changes[$name];
        }

        return count($visibilities) === 0 ? null : min($visibilities); // PUBLIC < PROTECTED < PRIVATE
    }

    private function withVisibility(
        int $flags,
        int $newVisibility,
        bool $dropFinal,
    ): int
    {
        $flags = ($flags & ~Modifiers::VISIBILITY_MASK) | $newVisibility;

        if ($dropFinal && $newVisibility === Modifiers::PRIVATE) {
            $flags &= ~Modifiers::FINAL; // PHP rejects final on private constants and warns on private methods
        }

        return $flags;
    }

    private function getCurrentClass(): ?string
    {
        $lastKey = array_key_last($this->currentClassStack);
        return $lastKey === null ? null : $this->currentClassStack[$lastKey];
    }

}
