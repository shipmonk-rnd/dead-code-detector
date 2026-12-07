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
            '["excluder",2,1,true,"Clazz","method",1,1,"_",7,null,null,null,"CONSTANT",true,-1,false]',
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
            '["excluder",2,1,true,"Clazz","method",1,1,"\/app\/index.php",7,null,null,null,"CONSTANT",true,0,false]',
        ];

        yield 'class usage from class-level code' => [
            '/app/index.php',
            new CollectedUsage(
                new ClassUsage(
                    new UsageOrigin(className: 'Clazz', memberName: null, memberType: null, accessType: null, fileName: '/app/index.php', line: 7, provider: null, note: null),
                    new ClassRef('Other'),
                ),
                null,
            ),
            '[null,4,1,true,"Clazz",null,null,null,"_",7,null,null,"Other",null,false,null,false]',
        ];

        yield 'virtual usage that needs a used class' => [
            '/app/index.php',
            new CollectedUsage(
                new ClassMethodUsage(
                    new UsageOrigin(className: null, memberName: null, memberType: null, accessType: null, fileName: null, line: null, provider: 'Provider', note: 'note', onlyIfClassIsUsed: true),
                    new ClassMethodRef('Clazz', 'method', possibleDescendant: false),
                ),
                null,
            ),
            '[null,1,1,true,null,null,null,null,null,null,"Provider","note","Clazz","method",false,null,true]',
        ];
    }

}
