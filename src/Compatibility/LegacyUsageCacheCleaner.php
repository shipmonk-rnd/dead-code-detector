<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Compatibility;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;
use function is_dir;
use function rmdir;
use function unlink;

/**
 * Deletes the usage cache directory that older DCD versions kept in tmpDir, because PHPStan never deletes it
 */
final class LegacyUsageCacheCleaner
{

    private readonly string $cacheDir;

    public function __construct(string $tmpDir)
    {
        $this->cacheDir = $tmpDir . '/dcd';
    }

    /**
     * Failures are silent: a parallel PHPStan process can delete the same files, and a leftover must not fail the analysis
     */
    public function clean(): void
    {
        if (!is_dir($this->cacheDir)) {
            return;
        }

        try {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->cacheDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->isDir() && !$file->isLink()) {
                    @rmdir($file->getPathname());
                } else {
                    @unlink($file->getPathname());
                }
            }
        } catch (UnexpectedValueException $e) {
            return;
        }

        @rmdir($this->cacheDir);
    }

}
