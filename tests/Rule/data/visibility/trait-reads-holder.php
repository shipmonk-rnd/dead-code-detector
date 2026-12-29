<?php declare(strict_types = 1);

namespace VisibilityTraitReadsHolder;

trait ValidateTexts {
    public function validate(): int { // no error - used externally
        return strlen($this->title) + $this->length() + self::LIMIT + $this->ownHelper();
    }

    public function ownHelper(): int { // error: Method VisibilityTraitReadsHolder\ValidateTexts::ownHelper has useless public visibility (can be private)
        return 1;
    }
}

final class Input {
    use ValidateTexts;

    public const LIMIT = 10; // error: Constant VisibilityTraitReadsHolder\Input::LIMIT has useless public visibility (can be protected)

    public function __construct(
        public string $title, // error: Property VisibilityTraitReadsHolder\Input::$title has useless public visibility (can be protected)
        public string $own, // error: Property VisibilityTraitReadsHolder\Input::$own has useless public visibility (can be private)
    ) {}

    public function length(): int { // error: Method VisibilityTraitReadsHolder\Input::length has useless public visibility (can be protected)
        return strlen($this->own);
    }
}

function test(): void {
    (new Input('a', 'b'))->validate();
}
