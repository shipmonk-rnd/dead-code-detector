<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Transformer;

use LogicException;
use PhpParser\Lexer;
use PhpParser\Node;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser as PhpTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\Parser\Php8;
use PhpParser\PrettyPrinter\Standard as PhpPrinter;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;

final class RemoveDeadCodeTransformer
{

    private readonly Lexer $phpLexer;

    private readonly Parser $phpParser;

    private readonly PhpTraverser $cloningTraverser;

    private readonly PhpTraverser $removingTraverser;

    private readonly PhpPrinter $phpPrinter;

    private readonly RemoveClassMemberVisitor $removingVisitor;

    /**
     * @param array<string, array<value-of<MemberType>, array<string, mixed>>> $deadMembersByClass className => [type => [memberName => mixed]]
     * @param array<string, mixed> $deadClasses className => mixed
     */
    public function __construct(
        array $deadMembersByClass,
        array $deadClasses,
    )
    {
        $this->phpLexer = new Lexer();
        $this->phpParser = new Php8($this->phpLexer);

        $this->cloningTraverser = new PhpTraverser();
        $this->cloningTraverser->addVisitor(new CloningVisitor());

        $this->removingTraverser = new PhpTraverser();
        $this->removingTraverser->addVisitor(new NameResolver(null, ['replaceNodes' => false]));
        $this->removingVisitor = new RemoveClassMemberVisitor($deadMembersByClass, $deadClasses);
        $this->removingTraverser->addVisitor($this->removingVisitor);

        $this->phpPrinter = new PhpPrinter();
    }

    /**
     * @return string|null Null when the removal of a dead class leaves no code in the file
     */
    public function transformCode(string $oldCode): ?string
    {
        $oldAst = $this->phpParser->parse($oldCode);

        if ($oldAst === null) {
            throw new LogicException('Failed to parse the code');
        }

        $oldTokens = $this->phpParser->getTokens();
        $newAst = $this->removingTraverser->traverse($this->cloningTraverser->traverse($oldAst));

        if ($this->removingVisitor->isClassRemoved() && !$this->hasCode($newAst)) {
            return null;
        }

        return $this->phpPrinter->printFormatPreserving($newAst, $oldAst, $oldTokens);
    }

    /**
     * @param array<Node> $nodes
     */
    private function hasCode(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node instanceof Namespace_) {
                if ($this->hasCode($node->stmts)) {
                    return true;
                }

                continue;
            }

            if (!$node instanceof Declare_ && !$node instanceof Use_ && !$node instanceof GroupUse && !$node instanceof Nop) {
                return true;
            }
        }

        return false;
    }

}
