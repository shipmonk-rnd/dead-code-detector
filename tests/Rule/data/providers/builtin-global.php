<?php

// PHP 8 does not call a method named as its class as a constructor
class JsonSerialize implements \JsonSerializable
{
    public function jsonSerialize(): mixed
    {
        return [];
    }
}
