<?php declare(strict_types = 1);

namespace SymfonyUxClosure;

use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;

#[AsLiveComponent]
class Counter
{

    #[LiveProp(
        hydrateWith: 'hydrateOwner',
        dehydrateWith: 'dehydrateOwner',
        serializationContext: ['circular_reference_handler' => static function (object $object): string {
            return $object::class;
        }],
        onUpdated: ['onOwnerUpdated'],
    )]
    public ?object $owner = null;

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

    private function unusedMethod(): void // error: Unused SymfonyUxClosure\Counter::unusedMethod
    {
    }

}
