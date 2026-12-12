<?php declare(strict_types = 1);

namespace ShipMonk\PHPStan\DeadCode\Compatibility;

use PHPUnit\Framework\TestCase;
use function file_put_contents;
use function mkdir;
use function rmdir;
use function symlink;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class LegacyUsageCacheCleanerTest extends TestCase
{

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/' . uniqid('dcd-test-legacy-usage-cache-', true);

        self::assertTrue(mkdir($this->tmpDir));
        self::assertNotFalse(file_put_contents($this->tmpDir . '/resultCache.php', '<?php return [];'));
    }

    protected function tearDown(): void
    {
        unlink($this->tmpDir . '/resultCache.php');
        rmdir($this->tmpDir);
    }

    public function testDeletesLegacyDirectory(): void
    {
        self::assertTrue(mkdir($this->tmpDir . '/dcd/0a', recursive: true));
        self::assertTrue(mkdir($this->tmpDir . '/dcd/ff'));
        self::assertNotFalse(file_put_contents($this->tmpDir . '/dcd/0a/1b2c.dat', 'usage'));
        self::assertNotFalse(file_put_contents($this->tmpDir . '/dcd/0a/3d4e.dat', 'usage'));
        self::assertNotFalse(file_put_contents($this->tmpDir . '/dcd/ff/5f6a.dat', 'usage'));

        (new LegacyUsageCacheCleaner($this->tmpDir))->clean();

        self::assertDirectoryDoesNotExist($this->tmpDir . '/dcd');
        self::assertFileExists($this->tmpDir . '/resultCache.php');
    }

    public function testDoesNotFollowSymlinks(): void
    {
        $outsideDir = $this->tmpDir . '/outside';

        self::assertTrue(mkdir($outsideDir));
        self::assertNotFalse(file_put_contents($outsideDir . '/keep.txt', 'keep'));
        self::assertTrue(mkdir($this->tmpDir . '/dcd'));
        self::assertTrue(symlink($outsideDir, $this->tmpDir . '/dcd/link'));

        (new LegacyUsageCacheCleaner($this->tmpDir))->clean();

        self::assertDirectoryDoesNotExist($this->tmpDir . '/dcd');
        self::assertFileExists($outsideDir . '/keep.txt');

        unlink($outsideDir . '/keep.txt');
        rmdir($outsideDir);
    }

    public function testDoesNothingWithoutLegacyDirectory(): void
    {
        (new LegacyUsageCacheCleaner($this->tmpDir))->clean();

        self::assertFileExists($this->tmpDir . '/resultCache.php');
    }

}
