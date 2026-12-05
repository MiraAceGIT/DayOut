<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Transit;

use App\Core\Orm\Connection;
use App\Model\Transit\LocalStopProvider;
use App\Model\Transit\TransitException;
use App\Model\Transit\TransitStopImporter;
use PDO;
use RuntimeException;
use Tests\TestCase;

final class LocalStopProviderTest extends TestCase
{
    private const HEADER = "\xEF\xBB\xBFid;route_long_name;stop_id;stop_name;stop_lon;stop_lat;operatorname;shortname;bookingrules;mode;pointgeo;nom_commune;code_insee";

    private const FAR_TRAM = 'IDFM:C01389;T1;IDFM:4;Loin;2.4543;48.9078;RATP;T1;;Tramway;;Bobigny;93008';

    private Connection $db;
    private LocalStopProvider $provider;

    public function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE transit_stop_lines (stop_id TEXT, line_id TEXT, stop_name TEXT, line_code TEXT, mode TEXT,
            latitude REAL, longitude REAL, PRIMARY KEY (stop_id, line_id))');
        $this->db = new Connection($pdo);
        $this->provider = new LocalStopProvider($this->db);
    }

    /** @return resource */
    private static function csv(string $content)
    {
        $csv = fopen('php://memory', 'r+') ?: throw new RuntimeException('php://memory unavailable');
        fwrite($csv, $content);
        rewind($csv);
        return $csv;
    }

    private function import(string ...$rows): int
    {
        return (new TransitStopImporter($this->db))->import(self::csv(self::HEADER . "\n" . implode("\n", $rows) . "\n"));
    }

    public function testFindsImportedStopsAroundAPointWithAllTheirLines(): void
    {
        $count = $this->import(
            'IDFM:C01374;4;IDFM:1;Cité;2.3470;48.8549;RATP;4;;Metro;;Paris;75104',
            'IDFM:C01374;4;IDFM:1;Cité;2.3470;48.8549;RATP;4;;Metro;;Paris;75104',
            'IDFM:C01047;47;IDFM:2;Parvis;2.3495;48.8535;RATP;47;;Bus;;Paris;75104',
            'IDFM:C01021;21;IDFM:2;Parvis;2.3495;48.8535;RATP;21;;Bus;;Paris;75104',
            'IDFM:C01999;Funi;IDFM:3;Gare basse;2.3499;48.8531;RATP;FUNI;;Funicular;;Paris;75118',
            self::FAR_TRAM,
        );

        $stops = $this->provider->stopsAround(48.853, 2.3499);

        $this->assertSame(4, $count, 'duplicate and funicular rows skipped');
        $this->assertSame([
            ['name' => 'Cité', 'mode' => 'metro', 'lat' => 48.8549, 'lng' => 2.347, 'lines' => ['4']],
            ['name' => 'Parvis', 'mode' => 'bus', 'lat' => 48.8535, 'lng' => 2.3495, 'lines' => ['47', '21']],
        ], $stops);
    }

    public function testNothingAroundLetsTheNextProviderAnswer(): void
    {
        $this->import(self::FAR_TRAM);

        $this->assertThrows(TransitException::class, fn () => $this->provider->stopsAround(48.853, 2.3499));
    }

    public function testAMissingTableLetsTheNextProviderAnswer(): void
    {
        $provider = new LocalStopProvider(new Connection(new PDO('sqlite::memory:')));

        $this->assertThrows(TransitException::class, fn () => $provider->stopsAround(48.853, 2.3499));
    }

    public function testAnImportReplacesThePreviousReferential(): void
    {
        $this->import(self::FAR_TRAM);
        $this->import('IDFM:C01047;47;IDFM:2;Parvis;2.3495;48.8535;RATP;47;;Bus;;Paris;75104');

        $this->assertSame([['stop_id' => 'IDFM:2']], $this->db->select('SELECT stop_id FROM transit_stop_lines'));
    }

    public function testRejectsAFileWithoutTheExpectedColumns(): void
    {
        $csv = self::csv("foo;bar\n1;2\n");

        $this->assertThrows(RuntimeException::class, fn () => (new TransitStopImporter($this->db))->import($csv));
    }
}
