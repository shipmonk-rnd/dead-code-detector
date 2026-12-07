<?php declare(strict_types = 1);

namespace DeadClassReferences;

use Attribute;
use Exception;

class ViaNew {}

class ViaStaticCall
{
    public static function call(): void {}
}

class ViaStaticProperty
{
    public static int $value = 0;
}

class ViaConstant
{
    public const VALUE = 1;
}

class ViaClassConstant {}
class ViaInstanceof {}
class ViaCatch extends Exception {}
class ViaParamType {}
class ViaNullableParamType {}
class ViaUnionType {}
class ViaReturnType {}
class ViaClosureParamType {}
class ViaArrowFunctionReturnType {}
class ViaPhpDocParam {}
class ViaPhpDocReturn {}
class ViaPhpDocGeneric {}
class ViaPhpDocThrows extends Exception {}
class ViaInlineVar {}
class ViaClassString {}
class ViaString {}
class ViaPropertyType {}
class ViaPropertyPhpDoc {}
class ViaPromotedPropertyType {}
class ViaClassPhpDoc {}
class ViaMethodParamType {}
class ViaMethodPhpDoc {}

#[Attribute]
class ViaAttribute {}

interface ViaImplements {}
interface ViaInterfaceExtends {}
abstract class ViaExtends {}
trait ViaTraitUse {}

interface ExtendingInterface extends ViaInterfaceExtends {}

enum ViaEnumCase
{
    case One;
}

class Unreferenced {} // error: Unused class DeadClassReferences\Unreferenced

interface UnreferencedInterface {} // error: Unused interface DeadClassReferences\UnreferencedInterface

enum UnreferencedEnum // error: Unused enum DeadClassReferences\UnreferencedEnum
{
    case One; // error: Unused DeadClassReferences\UnreferencedEnum::One
}

class ReferencedOnlyByItself // error: Unused class DeadClassReferences\ReferencedOnlyByItself
{
    public static function create(): self // error: Unused DeadClassReferences\ReferencedOnlyByItself::create
    {
        return new ReferencedOnlyByItself();
    }
}

/**
 * @property ViaClassPhpDoc $magic
 */
#[ViaAttribute]
class Holder extends ViaExtends implements ViaImplements, ExtendingInterface
{

    use ViaTraitUse;

    public ?ViaPropertyType $typed = null;

    /**
     * @var ViaPropertyPhpDoc|null
     */
    public $documented = null;

    public function __construct(
        public ?ViaPromotedPropertyType $promoted = null,
    )
    {
    }

    /**
     * @param list<ViaMethodPhpDoc> $list
     */
    public function method(?ViaMethodParamType $param, array $list): void
    {
    }

}

/**
 * @param ViaPhpDocParam $param
 * @param array<string, ViaPhpDocGeneric> $generic
 * @param class-string<ViaClassString> $classString
 * @return ViaPhpDocReturn|null
 * @throws ViaPhpDocThrows
 */
function test(
    ViaParamType $typed,
    ?ViaNullableParamType $nullable,
    ViaUnionType|int $union,
    $param,
    array $generic,
    string $classString,
    mixed $mixed,
): ?ViaReturnType
{
    new ViaNew();
    ViaStaticCall::call();
    echo ViaStaticProperty::$value;
    echo ViaConstant::VALUE;
    echo ViaClassConstant::class;
    echo ViaEnumCase::One->name;
    echo 'DeadClassReferences\ViaString';

    if ($mixed instanceof ViaInstanceof) {
        return null;
    }

    try {
        echo 1;
    } catch (ViaCatch $e) {
        echo 2;
    }

    /** @var ViaInlineVar $inline */
    $inline = $mixed;

    $closure = static function (ViaClosureParamType $closureParam): void {};
    $arrow = static fn (): ?ViaArrowFunctionReturnType => null;

    $holder = new Holder();
    $holder->method(null, []);
    echo $holder->typed === null ? 1 : 0;
    echo $holder->documented === null ? 1 : 0;
    echo $holder->promoted === null ? 1 : 0;

    return null;
}
