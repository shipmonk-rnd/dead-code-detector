<?php declare(strict_types = 1);

namespace VendorConstructors;

use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Output\Output;

class UnusedConstructorException extends RuntimeException
{
    public function __construct() // error: Unused VendorConstructors\UnusedConstructorException::__construct
    {
        parent::__construct('message');
    }
}

abstract class BaseException extends RuntimeException
{
}

class UnusedConstructorChildException extends BaseException
{
    public function __construct() // error: Unused VendorConstructors\UnusedConstructorChildException::__construct
    {
        parent::__construct('message');
    }
}

class NewException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

class NewStaticException extends RuntimeException
{
    final public function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function create(): static
    {
        return new static('message');
    }
}

abstract class ParentException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

class ChildException extends ParentException
{
    public function __construct()
    {
        parent::__construct('message');
    }
}

abstract class InheritedParentException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

class InheritedConstructorException extends InheritedParentException
{
}

class UnusedConstructorOutput extends Output
{
    public function __construct() // error: Unused VendorConstructors\UnusedConstructorOutput::__construct
    {
        parent::__construct();
    }

    protected function doWrite(string $message, bool $newline): void
    {
    }
}

abstract class BaseOutput extends Output
{
}

class UnusedConstructorChildOutput extends BaseOutput
{
    public function __construct() // error: Unused VendorConstructors\UnusedConstructorChildOutput::__construct
    {
        parent::__construct();
    }

    protected function doWrite(string $message, bool $newline): void
    {
    }
}

class NewOutput extends Output
{
    public function __construct()
    {
        parent::__construct();
    }

    protected function doWrite(string $message, bool $newline): void
    {
    }
}

function testAll(): void
{
    new NewException('message');
    NewStaticException::create();
    new ChildException();
    new InheritedConstructorException('message');
    new NewOutput();
}
