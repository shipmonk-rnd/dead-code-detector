<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Transformer;

use LogicException;
use function file_get_contents;
use function file_put_contents;
use function unlink;

class FileSystem // phpcs:ignore SlevomatCodingStandard.Classes.RequireAbstractOrFinal -- mocking needed
{

    public function read(string $path): string
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new LogicException('Could not read file: ' . $path);
        }

        return $contents;
    }

    public function write(
        string $path,
        string $content,
    ): void
    {
        $success = file_put_contents($path, $content);

        if ($success === false) {
            throw new LogicException('Could not write to file: ' . $path);
        }
    }

    public function delete(string $path): void
    {
        if (!unlink($path)) {
            throw new LogicException('Could not delete file: ' . $path);
        }
    }

}
