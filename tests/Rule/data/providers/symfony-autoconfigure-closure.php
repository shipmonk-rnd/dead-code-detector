<?php declare(strict_types = 1);

namespace SymfonyAutoconfigureClosure;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

#[Autoconfigure(
    tags: [
        ['app.handler' => static function (string $class): array {
            return ['key' => $class::getType()];
        }],
    ],
    calls: [['setUp']],
    constructor: 'create',
)]
class Handler
{

    public static function create(): self
    {
        return new self();
    }

    public static function getType(): string
    {
        return 'handler';
    }

    public function setUp(): void
    {
    }

    public function unusedMethod(): void // error: Unused SymfonyAutoconfigureClosure\Handler::unusedMethod
    {
    }

}

enum Mode
{

    case Strict;

}

#[Autoconfigure(null, [[self::SETTER, [Mode::Strict]]])]
class PositionalHandler
{

    private const SETTER = 'setMode';

    public function setMode(Mode $mode): void
    {
    }

    public function unusedMethod(): void // error: Unused SymfonyAutoconfigureClosure\PositionalHandler::unusedMethod
    {
    }

}

#[Autoconfigure(tags: [['app.handler' => self::getTagAttributes(...)]], calls: [['boot']])]
class CallableHandler
{

    /**
     * @return array<string, string>
     */
    public static function getTagAttributes(string $class): array
    {
        return ['key' => $class];
    }

    public function boot(): void
    {
    }

    public function unusedMethod(): void // error: Unused SymfonyAutoconfigureClosure\CallableHandler::unusedMethod
    {
    }

}
