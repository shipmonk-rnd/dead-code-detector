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

class UnusedConstructorDateTime extends \DateTimeImmutable
{
    public function __construct() // error: Unused BuiltinProvider\UnusedConstructorDateTime::__construct
    {
        parent::__construct('now');
    }
}

class InfoBySetInfoClass extends \SplFileInfo
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class FileBySetFileClass extends \SplFileObject
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class InfoByGetFileInfo extends \SplFileInfo
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class InfoByGetPathInfo extends \SplFileInfo
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class InfoByClassString extends \SplFileInfo
{
    public function __construct(string $filename)
    {
        parent::__construct($filename);
    }
}

class InfoByDeadCode extends \SplFileInfo
{
    public function __construct(string $filename) // error: Unused BuiltinProvider\InfoByDeadCode::__construct
    {
        parent::__construct($filename);
    }
}

class UnusedConstructorInfo extends \SplFileInfo
{
    public function __construct(string $filename) // error: Unused BuiltinProvider\UnusedConstructorInfo::__construct
    {
        parent::__construct($filename);
    }
}

class NotFileInfo
{
    public function __construct() // error: Unused BuiltinProvider\NotFileInfo::__construct
    {
    }
}

class IteratorBySetIteratorClass extends \ArrayIterator
{
    public function __construct(array $array = []) // error: Unused BuiltinProvider\IteratorBySetIteratorClass::__construct
    {
        parent::__construct($array);
    }
}

class InfoClassSetter
{
    public function setInfoClass(string $class): void
    {
    }

    public function dead(\SplFileInfo $info): void // error: Unused BuiltinProvider\InfoClassSetter::dead
    {
        $info->setInfoClass(InfoByDeadCode::class);
    }
}

/**
 * @param class-string<InfoByClassString> $infoClass
 */
function testAll(
    \SplFileInfo $info,
    \DirectoryIterator $directoryIterator,
    ?\SplFileObject $file,
    \ArrayObject $arrayObject,
    InfoClassSetter $infoClassSetter,
    string $infoClass,
): void
{
    new NewException('message');
    NewStaticException::create();
    new ChildException();

    $info->setInfoClass(InfoBySetInfoClass::class);
    $directoryIterator->setFileClass(FileBySetFileClass::class);
    $file?->getFileInfo(InfoByGetFileInfo::class);
    $info->getPathInfo(InfoByGetPathInfo::class);
    $info->getFileInfo($infoClass);

    $infoClassSetter->setInfoClass(NotFileInfo::class);
    $arrayObject->setIteratorClass(IteratorBySetIteratorClass::class); // ArrayObject::getIterator() does not call the constructor
}
