<?php
declare(strict_types=1);

namespace Tests\Unit;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class ArchitectureTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src';

    /** Seules fonctionnalites autorisees a lire le DAO d'une autre (voir README, dependances entre fonctionnalites). */
    private const SHARED_DAO = ['Session' => ['User']];

    public function testCoreAndSharedDoNotDependOnTheApplication(): void
    {
        $this->assertSame([], $this->violations(['Core', 'Shared'], '/^App\\\\(Model|Controller)\\\\/'));
    }

    public function testModelDoesNotDependOnControllersNorOnTheHttpLayer(): void
    {
        $this->assertSame([], $this->violations(['Model'], '/^App\\\\(Controller|Core\\\\Http)\\\\/'));
    }

    public function testControllersReachDataOnlyThroughServices(): void
    {
        $this->assertSame([], $this->violations(['Controller'], '/^App\\\\Model\\\\(\w+\\\\)+\w+Dao$/'));
    }

    public function testCommonModelDoesNotDependOnFeatures(): void
    {
        $this->assertSame([], $this->violations(['Model/Common'], '/^App\\\\Model\\\\(?!Common\\\\)/'));
    }

    public function testAFeatureNeverUsesTheDaoOfAnother(): void
    {
        $found = [];
        foreach ($this->featureUses() as $feature => $uses) {
            foreach ($uses as [$file, $dependency, $class]) {
                if (str_ends_with($class, 'Dao') && !in_array($dependency, self::SHARED_DAO[$feature] ?? [], true)) {
                    $found[] = "$feature/$file uses $dependency\\$class";
                }
            }
        }
        $this->assertSame([], $found);
    }

    public function testFeaturesDependOnEachOtherWithoutCycles(): void
    {
        $graph = [];
        foreach ($this->featureUses() as $feature => $uses) {
            $graph[$feature] = array_values(array_unique(array_column($uses, 1)));
        }
        foreach (array_keys($graph) as $feature) {
            $cycle = $this->cycleFrom($feature, $graph, [$feature]);
            $this->assertSame(null, $cycle === null ? null : implode(' -> ', $cycle));
        }
    }

    /**
     * @param array<string, list<string>> $graph
     * @param list<string> $path
     * @return list<string>|null
     */
    private function cycleFrom(string $feature, array $graph, array $path): ?array
    {
        foreach ($graph[$feature] ?? [] as $next) {
            if ($next === $path[0]) {
                return [...$path, $next];
            }
            if (!in_array($next, $path, true) && ($cycle = $this->cycleFrom($next, $graph, [...$path, $next])) !== null) {
                return $cycle;
            }
        }
        return null;
    }

    /** @return array<string, list<array{0: string, 1: string, 2: string}>> fonctionnalite => [fichier, fonctionnalite utilisee, classe] */
    private function featureUses(): array
    {
        $uses = [];
        foreach (glob(self::SRC . '/Model/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $feature = basename($dir);
            $uses[$feature] = [];
            if ($feature === 'Common') {
                continue;
            }
            foreach ($this->usesIn("Model/$feature") as [$file, $use]) {
                // Sous-namespace compris : App\Model\User\Registration\X appartient a la fonctionnalite User.
                if (preg_match('/^App\\\\Model\\\\(\w+)\\\\(?:\w+\\\\)*(\w+)$/', $use, $m) === 1 && $m[1] !== $feature && $m[1] !== 'Common') {
                    $uses[$feature][] = [$file, $m[1], $m[2]];
                }
            }
        }
        return $uses;
    }

    /**
     * @param list<string> $dirs
     * @return list<string>
     */
    private function violations(array $dirs, string $forbidden): array
    {
        $found = [];
        foreach ($dirs as $dir) {
            foreach ($this->usesIn($dir) as [$file, $use]) {
                if (preg_match($forbidden, $use) === 1) {
                    $found[] = "$dir/$file uses $use";
                }
            }
        }
        return $found;
    }

    /** @return list<array{0: string, 1: string}> [fichier, classe importee] */
    private function usesIn(string $dir): array
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SRC . "/$dir"));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/^use\s+([^;\s]+)/m', (string) file_get_contents($file->getPathname()), $uses);
            foreach ($uses[1] as $use) {
                $found[] = [$file->getFilename(), $use];
            }
        }
        return $found;
    }
}
