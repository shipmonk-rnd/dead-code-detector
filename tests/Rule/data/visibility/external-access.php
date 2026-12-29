<?php declare(strict_types = 1);

namespace VisibilityExternalAccess;

class Callables {
    public function run(): array { // no error - used externally
        $data = [2, 1];
        usort($data, [$this, 'compare']);
        return [$data, $this->bound(...), $this->direct()];
    }

    public function compare(int $a, int $b): int { // no error - a callable array is invoked from another scope
        return $a <=> $b;
    }

    public function bound(): int { // error: Method VisibilityExternalAccess\Callables::bound has useless public visibility (can be private)
        return 1;
    }

    public function direct(): int { // error: Method VisibilityExternalAccess\Callables::direct has useless public visibility (can be private)
        return 2;
    }
}

class Encoded {
    public int $exported = 1; // no error - json_encode() reads public properties only
    public int $internal = 2; // no error - same, json_encode() reads it

    public function toJson(): string { // no error - used externally
        return json_encode($this, JSON_THROW_ON_ERROR) . $this->internal;
    }
}

class NotEncoded {
    public int $internal = 2; // error: Property VisibilityExternalAccess\NotEncoded::$internal has useless public visibility (can be private)

    public function get(): int { // no error - used externally
        return $this->internal;
    }
}

#[\Attribute]
class Marker {
    public function __construct(public int $value = 0) {} // error: Property VisibilityExternalAccess\Marker::$value has useless public visibility (can be private)

    #[Marker(1)]
    public function self(): self { // no error - used externally
        return new self($this->value);
    }
}

function test(): void {
    (new Callables())->run();
    (new Encoded())->toJson();
    (new NotEncoded())->get();
    (new Marker())->self();
    (new \ReflectionMethod(Marker::class, 'self'))->getAttributes()[0]->newInstance();
}
