<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Transformer;

use LogicException;
use PhpParser\Lexer;
use PhpParser\NodeTraverser as PhpTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\Parser\Php8;
use PhpParser\PrettyPrinter\Standard as PhpPrinter;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;

final class ChangeVisibilityTransformer
{

    private readonly Parser $phpParser;

    private readonly PhpTraverser $cloningTraverser;

    private readonly PhpTraverser $changingTraverser;

    private readonly PhpPrinter $phpPrinter;

    /**
     * @param array<string, array<value-of<MemberType>, array<string, int>>> $visibilityChanges className => [memberType => [memberName => newVisibility]]
     */
    public function __construct(
        array $visibilityChanges,
    )
    {
        $this->phpParser = new Php8(new Lexer());

        $this->cloningTraverser = new PhpTraverser();
        $this->cloningTraverser->addVisitor(new CloningVisitor());

        $this->changingTraverser = new PhpTraverser();
        $this->changingTraverser->addVisitor(new NameResolver(null, ['replaceNodes' => false]));
        $this->changingTraverser->addVisitor(new ChangeVisibilityVisitor($visibilityChanges));

        $this->phpPrinter = new PhpPrinter();
    }

    public function transformCode(string $oldCode): string
    {
        $oldAst = $this->phpParser->parse($oldCode);

        if ($oldAst === null) {
            throw new LogicException('Failed to parse the code');
        }

        $oldTokens = $this->phpParser->getTokens();
        $newAst = $this->changingTraverser->traverse($this->cloningTraverser->traverse($oldAst));
        return $this->phpPrinter->printFormatPreserving($newAst, $oldAst, $oldTokens);
    }

}
