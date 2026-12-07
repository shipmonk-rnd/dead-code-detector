<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Provider;

final class VirtualUsageData
{

    private function __construct(
        private readonly string $note,
        private readonly bool $onlyIfClassIsUsed,
    )
    {
    }

    /**
     * @param string $note More detailed info why provider emitted this virtual usage
     */
    public static function withNote(string $note): self
    {
        return new self($note, onlyIfClassIsUsed: false);
    }

    /**
     * Declares that the member is used only if some other code uses its class.
     * Such usage does not keep the class alive, so the class can be reported as dead.
     *
     * Use this when nothing calls the member on its own, for example an override of a parent method.
     * Do not use this when the caller also finds and creates the class, for example a controller action.
     */
    public function onlyIfClassIsUsed(): self
    {
        return new self($this->note, onlyIfClassIsUsed: true);
    }

    public function isOnlyIfClassIsUsed(): bool
    {
        return $this->onlyIfClassIsUsed;
    }

    public function getNote(): string
    {
        return $this->note;
    }

}
