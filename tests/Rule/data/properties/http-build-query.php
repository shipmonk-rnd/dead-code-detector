<?php declare(strict_types = 1);

namespace HttpBuildQuery;

use JsonSerializable;

final class Query
{
    public string $search = 'a';
    public ?NestedQuery $nested = null;

    /** @var list<ListedQuery> */
    public array $list = [];
    private ?HiddenQuery $hidden = null;
}

final class NestedQuery
{
    public string $prop = 'a';
}

final class ListedQuery
{
    public string $prop = 'a';
}

final class HiddenQuery
{
    public string $prop = 'a'; // error: Property HttpBuildQuery\HiddenQuery::$prop is never read
}

final class QueryBuiltFromInside
{
    private ?PrivatelyNestedQuery $nested = null;

    public function toString(): string
    {
        return http_build_query($this);
    }
}

final class PrivatelyNestedQuery
{
    public string $prop = 'a';
}

final class JsonSerializableQuery implements JsonSerializable
{
    public string $prop = 'a';

    public function jsonSerialize(): mixed
    {
        return [];
    }
}

final class UnusedQuery
{
    public string $prop = 'a'; // error: Property HttpBuildQuery\UnusedQuery::$prop is never read
}

function test(): void
{
    http_build_query(new Query());
    http_build_query(new JsonSerializableQuery());
    (new QueryBuiltFromInside())->toString();
    new UnusedQuery();
}
