<?php declare(strict_types = 1);

namespace VisibilityVendorFloor;

class MyException extends \Exception {
    protected $message = 'default'; // no error - Exception::$message is protected

    public function describe(): string { // no error - used externally
        return $this->message . $this->line();
    }

    protected function line(): string { // error: Method VisibilityVendorFloor\MyException::line has useless protected visibility (can be private)
        return (string) $this->getLine();
    }
}

function test(): void {
    (new MyException())->describe();
}

class MyIterator extends \ArrayIterator {
    protected function helper(): int { // error: Method VisibilityVendorFloor\MyIterator::helper has useless protected visibility (can be private)
        return 1;
    }

    public function count(): int { // no error - ArrayIterator::count() is public
        return $this->helper() + parent::count();
    }

    public function own(): int { // no error - used externally
        return $this->count();
    }
}

function testIterator(): void {
    (new MyIterator())->own();
}
