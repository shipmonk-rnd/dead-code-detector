<?php declare(strict_types = 1);

namespace VisibilityTraitReadsHolder;

trait ValidateTexts {
    public function validate(): int { // no error - used externally
        return strlen($this->title) + $this->length() + self::LIMIT + $this->ownHelper();
    }

    public function ownHelper(): int { // error: Method VisibilityTraitReadsHolder\ValidateTexts::ownHelper() is used only in classes that use the trait, it can be private
        return 1;
    }
}

final class Input {
    use ValidateTexts;

    public const LIMIT = 10; // error: Constant VisibilityTraitReadsHolder\Input::LIMIT is used only in its class hierarchy, it can be protected

    public function __construct(
        public string $title, // error: Property VisibilityTraitReadsHolder\Input::$title is used only in its class hierarchy, it can be protected
        public string $own, // error: Property VisibilityTraitReadsHolder\Input::$own is used only in its class, it can be private
    ) {}

    public function length(): int { // error: Method VisibilityTraitReadsHolder\Input::length() is used only in its class hierarchy, it can be protected
        return strlen($this->own);
    }
}

function test(): void {
    (new Input('a', 'b'))->validate();
}
