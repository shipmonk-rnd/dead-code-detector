<?php declare(strict_types = 1);

namespace Symfony;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

#[Autoconfigure(constructor: 'create')]
class AutoconfiguredFactory {
    public static function create(): self {
        return new self();
    }
}
