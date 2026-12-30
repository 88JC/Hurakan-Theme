<?php
// Run from the Panel root, using its own Composer platform checks and Laravel configuration.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (($argv[1] ?? '') === 'online') {
    exit($app->isDownForMaintenance() ? 1 : 0);
}
$migrator = $app->make('migrator');
if (!$migrator->repositoryExists() || array_diff(
    array_keys($migrator->getMigrationFiles(database_path('migrations'))),
    $migrator->getRepository()->getRan()
)) {
    fwrite(STDERR, "Panel migrations are missing. Complete the Panel installation or update first.\n");
    exit(1);
}
echo $app->isDownForMaintenance() ? 'offline' : 'online';
