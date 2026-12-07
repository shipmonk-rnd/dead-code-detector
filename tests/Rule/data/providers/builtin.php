<?php

namespace BuiltinProvider;

class MyIterator implements \IteratorAggregate
{
    public function getIterator(): \Traversable
    {
        yield 1;
    }
}

class MyException extends \Exception {
    protected $message;
    public $dead; // error: Property BuiltinProvider\MyException::$dead is never read // error: Property BuiltinProvider\MyException::$dead is never written

}

class UnusedConstructorException extends \RuntimeException
{
    private function __construct(string $message, ?\Throwable $previous = null) // error: Unused BuiltinProvider\UnusedConstructorException::__construct
    {
        parent::__construct($message, 0, $previous);
    }
}

class NewException extends \RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}

class NewStaticException extends \RuntimeException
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

class ParentException extends \RuntimeException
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

class InheritedConstructorException extends NewException
{
}

class UnusedConstructorDateTime extends \DateTimeImmutable
{
    public function __construct() // error: Unused BuiltinProvider\UnusedConstructorDateTime::__construct
    {
        parent::__construct('now');
    }
}

class UnusedConstructorIterator extends \ArrayIterator
{
    public function __construct(array $array = []) // error: Unused BuiltinProvider\UnusedConstructorIterator::__construct
    {
        parent::__construct($array);
    }
}

// PHP calls the constructor of a SplFileInfo child when it gets its name, e.g. in SplFileInfo::setInfoClass()
class MyFileInfo extends \SplFileInfo
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class MyFileObject extends \SplFileObject
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

function testAll(\ArrayObject $arrayObject): void
{
    new NewException('message');
    NewStaticException::create();
    new ChildException();
    new InheritedConstructorException('message');

    $arrayObject->setIteratorClass(UnusedConstructorIterator::class); // ArrayObject::getIterator() does not call the constructor
}
