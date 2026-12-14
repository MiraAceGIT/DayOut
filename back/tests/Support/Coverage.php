<?php
declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Couverture des tests (extension pcov) ecrite au format Clover, lu par SonarCloud.
 * Activee par COVERAGE_CLOVER=chemin/du/rapport.xml (job SonarCloud de la CI).
 */
final class Coverage
{
    public static function start(): void
    {
        if (!extension_loaded('pcov')) {
            throw new RuntimeException('COVERAGE_CLOVER : extension pcov absente.');
        }
        \pcov\start();
    }

    /** Ne garde que les fichiers sous $sourceDir (le code de l'appli, pas les tests ni vendor). */
    public static function writeClover(string $path, string $sourceDir): void
    {
        \pcov\stop();
        $prefix = rtrim(str_replace('\\', '/', $sourceDir), '/') . '/';

        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('coverage');
        $xml->writeAttribute('generated', (string) time());
        $xml->startElement('project');

        $files = \pcov\collect();
        ksort($files);
        foreach ($files as $file => $lines) {
            $file = str_replace('\\', '/', $file);
            if (!str_starts_with($file, $prefix)) {
                continue;
            }
            ksort($lines);
            $xml->startElement('file');
            $xml->writeAttribute('name', $file);
            foreach ($lines as $line => $hits) {
                $xml->startElement('line');
                $xml->writeAttribute('num', (string) $line);
                $xml->writeAttribute('type', 'stmt');
                $xml->writeAttribute('count', (string) max(0, $hits)); // pcov : -1 = ligne jamais executee
                $xml->endElement();
            }
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Dossier du rapport de couverture non cree : $dir");
        }
        if (file_put_contents($path, $xml->outputMemory()) === false) {
            throw new RuntimeException("Rapport de couverture non ecrit : $path");
        }
    }
}
