<?php declare(strict_types = 1);

namespace PhpBench;

use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\ParamProviders;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
class SimpleBench
{

    public function setUp(): void
    {
    }

    public function tearDown(): void
    {
    }

    public function benchSimpleMethod(): void
    {
    }

    #[ParamProviders(['provideParams'])]
    public function benchWithParams(array $params): void
    {
    }

    #[ParamProviders('provideSingleStringParams')]
    public function benchWithSingleStringParams(array $params): void
    {
    }

    #[ParamProviders([1])]
    public function benchWithInvalidAttributeDontBreakIt(array $params): void
    {
    }

    public function provideParams(): array
    {
        return [];
    }

    public function provideSingleStringParams(): array
    {
        return [];
    }

}

class MethodLevelAttributesBench
{

    public function beforeMethod(): void
    {
    }

    public function afterMethod(): void
    {
    }

    #[BeforeMethods('beforeMethod')]
    #[AfterMethods('afterMethod')]
    public function benchSomething(): void
    {
    }

}

/**
 * @BeforeMethods("setUpAnnotation")
 * @AfterMethods({"tearDownAnnotation"})
 */
class AnnotationBench
{

    public function setUpAnnotation(): void
    {
    }

    public function tearDownAnnotation(): void
    {
    }

    public function benchAnnotationStyle(): void
    {
    }

    /**
     * @ParamProviders({"provideDataAnnotation"})
     */
    public function benchWithAnnotationParams(array $params): void
    {
    }

    public function provideDataAnnotation(): array
    {
        return [];
    }

}

class NotBenchmark
{

    public function benchSomething(): void // error: Unused PhpBench\NotBenchmark::benchSomething
    {
    }

}

abstract class AbstractOverridableBench
{

    #[ParamProviders('provideOverridable')]
    #[BeforeMethods('beforeOverridable')]
    public function benchInherited(array $params): void
    {
    }

    public function provideOverridable(): array
    {
        return [];
    }

    public function beforeOverridable(): void
    {
    }

}

final class OverridingBench extends AbstractOverridableBench
{

    public function provideOverridable(): array
    {
        return [['child']];
    }

    public function beforeOverridable(): void
    {
    }

}

abstract class BenchmarkBase
{

    public function benchDeclaredInBase(): void
    {
    }

}

final class ChildOfBaseBench extends BenchmarkBase
{
}

#[ParamProviders('provideForClass')]
class ClassParamsBench
{

    public function benchSomething(array $params): void
    {
    }

    public function provideForClass(): array
    {
        return [];
    }

    public function unusedHelper(): void // error: Unused PhpBench\ClassParamsBench::unusedHelper
    {
    }

}

/**
 * @ParamProviders({"provideForAnnotatedClass"})
 */
class AnnotationClassParamsBench
{

    public function benchSomething(array $params): void
    {
    }

    public function provideForAnnotatedClass(): array
    {
        return [];
    }

}

abstract class SharedSetupBenchCase
{

    public function setUpShared(): void
    {
    }

    public function provideShared(): array
    {
        return [];
    }

}

#[BeforeMethods('setUpShared')]
#[ParamProviders('provideShared')]
final class UsesSharedSetupBench extends SharedSetupBenchCase
{

    public function benchSomething(array $params): void
    {
    }

}

#[BeforeMethods('setUpFromParentAttribute')]
#[AfterMethods('tearDownFromParentAttribute')]
#[ParamProviders('provideFromParentAttribute')]
abstract class ParentAttributesBenchCase
{
}

final class UsesParentAttributesBench extends ParentAttributesBenchCase
{

    public function setUpFromParentAttribute(): void
    {
    }

    public function tearDownFromParentAttribute(): void
    {
    }

    public function provideFromParentAttribute(): array
    {
        return [];
    }

    public function benchSomething(array $params): void
    {
    }

    public function unusedHelper(): void // error: Unused PhpBench\UsesParentAttributesBench::unusedHelper
    {
    }

}

/**
 * @BeforeMethods({"setUpFromParentAnnotation"})
 * @AfterMethods({"tearDownFromParentAnnotation"})
 * @ParamProviders({"provideFromParentAnnotation"})
 */
abstract class ParentAnnotationsBenchCase
{
}

final class UsesParentAnnotationsBench extends ParentAnnotationsBenchCase
{

    public function setUpFromParentAnnotation(): void
    {
    }

    public function tearDownFromParentAnnotation(): void
    {
    }

    public function provideFromParentAnnotation(): array
    {
        return [];
    }

    public function benchSomething(array $params): void
    {
    }

}
