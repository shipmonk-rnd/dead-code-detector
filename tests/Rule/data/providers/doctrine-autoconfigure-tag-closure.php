<?php declare(strict_types = 1);

namespace DoctrineAutoconfigureTagClosure;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(attributes: static function (string $class): array {
    return ['key' => $class::getType()];
})]
interface HandlerInterface
{

    public static function getType(): string;

}

#[AutoconfigureTag('doctrine.event_listener', ['event' => 'myCustomEvent'])]
class Handler implements HandlerInterface
{

    public static function getType(): string
    {
        return 'handler';
    }

    public function myCustomEvent(): void
    {
    }

    public function unusedMethod(): void // error: Unused DoctrineAutoconfigureTagClosure\Handler::unusedMethod
    {
    }

}

#[AutoconfigureTag('doctrine.event_listener', static function (string $class): array {
    return ['event' => $class::getType()];
})]
class InvokableListener implements HandlerInterface
{

    public static function getType(): string
    {
        return 'listener';
    }

    public function __invoke(): void
    {
    }

    public function unusedMethod(): void // error: Unused DoctrineAutoconfigureTagClosure\InvokableListener::unusedMethod
    {
    }

}

#[AutoconfigureTag(self::TAG, ['event' => self::EVENT])]
class ConstantListener
{

    private const TAG = 'doctrine.event_listener';
    private const EVENT = 'myConstantEvent';

    public function myConstantEvent(): void
    {
    }

    public function unusedMethod(): void // error: Unused DoctrineAutoconfigureTagClosure\ConstantListener::unusedMethod
    {
    }

}
