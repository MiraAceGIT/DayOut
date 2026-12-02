<?php
declare(strict_types=1);

namespace Tests\Unit;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class ArchitectureTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src';

    public function testCoreAndSharedDoNotDependOnTheApplication(): void
    {
        $this->assertSame([], $this->violations(['Core', 'Shared'], '/^App\\\\(Model|Controller)\\\\/'));
    }

    public function testModelDoesNotDependOnControllers(): void
    {
        $this->assertSame([], $this->violations(['Model'], '/^App\\\\Controller\\\\/'));
    }

    public function testCommonModelDoesNotDependOnFeatures(): void
    {
        $this->assertSame([], $this->violations(['Model/Common'], '/^App\\\\Model\\\\(?!Common\\\\)/'));
    }

    /**
     * @param list<string> $dirs
     * @return list<string>
     */
    private function violations(array $dirs, string $forbidden): array
    {
        $found = [];
        foreach ($dirs as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SRC . "/$dir"));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all('/^use\s+([^;\s]+)/m', (string) file_get_contents($file->getPathname()), $uses);
                foreach ($uses[1] as $use) {
                    if (preg_match($forbidden, $use) === 1) {
                        $found[] = "$dir/{$file->getFilename()} uses $use";
                    }
                }
            }
        }
        return $found;
    }
}
