<?php declare(strict_types = 1);

namespace GroupingClasses;

class UsedOnlyByDead
{
    public const VALUE = 1;

    public static function self(): int
    {
        return self::VALUE;
    }
}

class Dead
{
    public static function call(): int
    {
        return UsedOnlyByDead::self();
    }
}

class First
{
    public function __construct(?Second $second)
    {
    }
}

class Second
{
    public function __construct(?First $first)
    {
    }
}
