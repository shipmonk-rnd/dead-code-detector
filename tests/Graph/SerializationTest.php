<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Graph;

use LogicException;
use PHPStan\TrinaryLogic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Enum\MemberType;

final class SerializationTest extends TestCase
{

    #[DataProvider('provideData')]
    public function testSerialization(
        string $filePath,
        CollectedUsage $expected,
        string $serialized,
    ): void
    {
        self::assertSame($serialized, $expected->serialize($filePath));
        self::assertEquals($expected, CollectedUsage::deserialize($serialized, $filePath));
    }

    public function testNestedFormatOfOlderVersionsFails(): void
    {
        $nested = '{"e":null,"t":1,"a":1,"p":true,"o":{"c":"Clazz","m":"method","a":1,"t":1,"f":"_","l":7,"p":null,"n":null},"m":{"c":"Clazz","m":"other","d":false,"e":null}}';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Please clear the PHPStan result cache and re-run the analysis.');

        CollectedUsage::deserialize($nested, '/app/index.php');
    }

    /**
     * @return iterable<string, array{string, CollectedUsage, string}>
     */
    public static function provideData(): iterable
    {
        yield 'path optimized' => [
            '/app/index.php',
            new CollectedUsage(
                new ClassConstantUsage(
                    new UsageOrigin(className: 'Clazz', memberName: 'method', memberType: MemberType::METHOD, accessType: AccessType::READ, fileName: '/app/index.php', line: 7, provider: null, note: null),
                    new ClassConstantRef(null, 'CONSTANT', possibleDescendant: true, isEnumCase: TrinaryLogic::createNo()),
                ),
                'excluder',
            ),
            '["excluder",2,1,true,"Clazz","method",1,1,"_",7,null,null,null,"CONSTANT",true,-1]',
        ];

        yield 'path differs' => [
            '/app/different.php',
            new CollectedUsage(
                new ClassConstantUsage(
                    new UsageOrigin(className: 'Clazz', memberName: 'method', memberType: MemberType::METHOD, accessType: AccessType::READ, fileName: '/app/index.php', line: 7, provider: null, note: null),
                    new ClassConstantRef(null, 'CONSTANT', possibleDescendant: true, isEnumCase: TrinaryLogic::createMaybe()),
                ),
                'excluder',
            ),
            '["excluder",2,1,true,"Clazz","method",1,1,"\/app\/index.php",7,null,null,null,"CONSTANT",true,0]',
        ];

        yield 'copied property' => [
            '/app/index.php',
            new CollectedUsage(
                new ClassPropertyUsage(
                    new UsageOrigin(className: 'Clazz', memberName: 'method', memberType: MemberType::METHOD, accessType: AccessType::READ, fileName: '/app/index.php', line: 7, provider: null, note: null),
                    new ClassPropertyRef('Clazz', 'property', possibleDescendant: true),
                    AccessType::READ,
                    copiedTo: new ClassPropertyRef('Target', 'promoted', possibleDescendant: false),
                ),
                null,
            ),
            '[null,3,1,true,"Clazz","method",1,1,"_",7,null,null,"Clazz","property",true,null,"Target","promoted"]',
        ];
    }

}
