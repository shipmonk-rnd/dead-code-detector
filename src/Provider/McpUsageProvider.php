<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

use Composer\InstalledVersions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\BetterReflection\Reflector\Exception\IdentifierNotFound;
use PHPStan\Node\InClassNode;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;

/**
 * The discovery of mcp/sdk registers MCP elements (tools, resources, resource templates and prompts)
 * of each concrete class in the scanned directories, see Mcp\Server\Capability\Discovery\Discoverer::processFile():
 * - an attribute on the class registers its public non-static __invoke() method,
 * - otherwise, an attribute on a method registers each public non-static non-abstract method declared in the class,
 *   except the constructor, the destructor and __invoke().
 *
 * The class declaring the handler method is instantiated by the PSR-11 container or by `new $className()`,
 * see Mcp\Server\Capability\Registry\ReferenceHandler::getClassInstance(), so its constructor is called too.
 *
 * Each attributed class is handled, although the discovery registers only classes in the scanned directories
 * and only the first class of each file.
 */
final class McpUsageProvider implements ActivatableUsageProvider
{

    /**
     * The namespace changed from Mcp\Capability\Attribute to Mcp\Server\Capability\Attribute in mcp/sdk 0.10.
     */
    private const ELEMENT_ATTRIBUTES = [
        'Mcp\Server\Capability\Attribute\McpTool',
        'Mcp\Server\Capability\Attribute\McpResource',
        'Mcp\Server\Capability\Attribute\McpResourceTemplate',
        'Mcp\Server\Capability\Attribute\McpPrompt',
        'Mcp\Capability\Attribute\McpTool',
        'Mcp\Capability\Attribute\McpResource',
        'Mcp\Capability\Attribute\McpResourceTemplate',
        'Mcp\Capability\Attribute\McpPrompt',
    ];

    private readonly bool $enabled;

    public function __construct(?bool $enabled)
    {
        $this->enabled = $enabled ?? InstalledVersions::isInstalled('mcp/sdk');
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @return list<ClassMethodUsage>
     */
    public function getUsages(
        Node $node,
        Scope $scope,
    ): array
    {
        if (!$node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            return [];
        }

        $nativeReflection = $node->getClassReflection()->getNativeReflection();
        $handlers = $this->getHandlerMethods($nativeReflection);

        if ($handlers === []) {
            return [];
        }

        $usages = [];

        foreach ($handlers as $handler) {
            $usages[] = $this->createUsage($handler, 'MCP element handler registered by mcp/sdk discovery');

            // An inherited __invoke() makes the SDK instantiate the parent class declaring it
            $constructor = $handler->getDeclaringClass()->getConstructor();

            if ($constructor !== null) {
                $usages[] = $this->createUsage($constructor, 'MCP element handler class instantiated by mcp/sdk');
            }
        }

        return $usages;
    }

    /**
     * @param ReflectionClass<object> $class
     * @return list<ReflectionMethod>
     */
    private function getHandlerMethods(ReflectionClass $class): array
    {
        if ($class->isAbstract() || $class->isInterface() || $class->isTrait() || $class->isEnum()) {
            return [];
        }

        if ($class->hasMethod('__invoke')) {
            $invokeMethod = $class->getMethod('__invoke'); // @phpstan-ignore missingType.checkedException (checked by hasMethod)

            if ($invokeMethod->isPublic() && !$invokeMethod->isStatic() && $this->hasElementAttribute($class)) {
                return [$invokeMethod];
            }
        }

        $handlers = [];

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (
                $method->getDeclaringClass()->getName() !== $class->getName()
                || $method->isStatic()
                || $method->isAbstract()
                || $method->isConstructor()
                || $method->isDestructor()
                || $method->getName() === '__invoke'
            ) {
                continue;
            }

            if ($this->hasElementAttribute($method)) {
                $handlers[] = $method;
            }
        }

        return $handlers;
    }

    /**
     * @param ReflectionClass<object>|ReflectionMethod $classOrMethod
     */
    private function hasElementAttribute(ReflectionClass|ReflectionMethod $classOrMethod): bool
    {
        foreach (self::ELEMENT_ATTRIBUTES as $attribute) {
            if ($classOrMethod->getAttributes($attribute) !== []) {
                return true;
            }
        }

        // The discovery matches subclasses of the attributes too
        foreach (self::ELEMENT_ATTRIBUTES as $attribute) {
            try {
                /** @throws IdentifierNotFound */
                if ($classOrMethod->getAttributes($attribute, ReflectionAttribute::IS_INSTANCEOF) !== []) {
                    return true;
                }
            } catch (IdentifierNotFound $e) {
                // an unknown attribute on the class or method, see https://github.com/phpstan/phpstan/issues/9618
            }
        }

        return false;
    }

    private function createUsage(
        ReflectionMethod $method,
        string $note,
    ): ClassMethodUsage
    {
        return new ClassMethodUsage(
            UsageOrigin::createVirtual($this, VirtualUsageData::withNote($note)),
            new ClassMethodRef(
                $method->getDeclaringClass()->getName(),
                $method->getName(),
                possibleDescendant: false,
            ),
        );
    }

}
