<?php declare(strict_types = 1);

namespace SymfonyUxClosure;

use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;

#[AsLiveComponent]
class Counter
{

    #[LiveProp(
        hydrateWith: 'hydrateOwner()',
        dehydrateWith: 'dehydrateOwner',
        serializationContext: ['circular_reference_handler' => static function (object $object): string {
            return $object::class;
        }],
        onUpdated: ['onOwnerUpdated'],
    )]
    public ?object $owner = null;

    #[LiveProp(true, 'hydrateTag', 'dehydrateTag()')]
    public string $tag = '';

    #[LiveProp(
        serializationContext: ['mode' => Mode::Strict],
        fieldName: 'getNameField()',
        onUpdated: self::ON_NAME_UPDATED,
        modifier: 'modifyName',
    )]
    public string $name = '';

    private const ON_NAME_UPDATED = 'onNameUpdated';

    #[LiveProp(fieldName: 'plainFieldName')]
    public string $plain = '';

    public function hydrateOwner(mixed $data): ?object
    {
        return null;
    }

    public function dehydrateOwner(?object $owner): mixed
    {
        return null;
    }

    public function onOwnerUpdated(): void
    {
    }

    public function hydrateTag(string $data): string
    {
        return $data;
    }

    public function dehydrateTag(string $tag): string
    {
        return $tag;
    }

    public function getNameField(): string
    {
        return 'name';
    }

    public function onNameUpdated(): void
    {
    }

    public function modifyName(LiveProp $prop): LiveProp
    {
        return $prop;
    }

    public function plainFieldName(): string // error: Unused SymfonyUxClosure\Counter::plainFieldName
    {
        return 'plain';
    }

    private function unusedMethod(): void // error: Unused SymfonyUxClosure\Counter::unusedMethod
    {
    }

}

enum Mode
{

    case Strict;

}
