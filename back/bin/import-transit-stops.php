<?php
declare(strict_types=1);

// Usage : php bin/import-transit-stops.php [fichier.csv]
// Sans argument, telecharge le referentiel IDFM "arrets-lignes" (open data, ~15 Mo, sans cle).

use App\Core\Database;
use App\Model\Transit\TransitStopImporter;

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/vendor/autoload.php';

/** @var App\Core\Config $config */
$config = require APP_ROOT . '/config/config.php';

$source = $argv[1] ?? TransitStopImporter::SOURCE_URL;
echo "Lecture de $source ...\n";
$csv = fopen($source, 'r', false, stream_context_create(['http' => ['timeout' => 120]]));
if ($csv === false) {
    fwrite(STDERR, "Impossible d'ouvrir $source\n");
    exit(1);
}

$count = (new TransitStopImporter(Database::connection($config)))->import($csv);
fclose($csv);
echo "$count couples arret/ligne importes dans transit_stop_lines.\n";
