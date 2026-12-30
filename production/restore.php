<?php
// CLI only. All paths in a recovery plan are relative to the Panel root.
if (PHP_SAPI !== 'cli' || !is_file('artisan')) {
    exit(1);
}

const BACKUPS = 'storage/hurakan-backups';
const CURRENT = BACKUPS . '/current.json';

function loadMap(string $path): array
{
    return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function writeMap(string $path, array $map): void
{
    $data = json_encode($map, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($path, $data, LOCK_EX) !== strlen($data)) {
        throw new RuntimeException("Cannot write $path");
    }
}

function checkedPath(string $file): void
{
    if (!preg_match('~^(app/|config/|routes/|resources/(scripts|views)/|public/(assets|themes/hurakan)/)~', $file)
        || preg_match('~(\\\\|:|//|(?:^|/)\.{1,2}(?:/|$)|\x00)~', $file)) {
        throw new RuntimeException("Unexpected backup path: $file");
    }
    for ($part = $file; $part !== '.'; $part = dirname($part)) {
        if (is_link($part)) throw new RuntimeException("Refusing symlink: $part");
    }
    if (file_exists($file) && !is_file($file)) throw new RuntimeException("Expected a file: $file");
}

function digest(string $path): ?string
{
    if (!is_file($path)) return null;
    $hash = hash_file('sha256', $path);
    if (!$hash) throw new RuntimeException("Cannot read $path");
    return $hash;
}

function assetFiles(string $dir): array
{
    if (!is_dir($dir)) return [];
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry->isLink()) throw new RuntimeException('Symlink in compiled assets');
        $files[] = str_replace('\\', '/', substr($entry->getPathname(), strlen($dir) + 1));
    }
    return $files;
}

function original(string $file, array $entry): string
{
    if (!preg_match('/^install-[a-zA-Z0-9]+$/D', $entry['backup'])) {
        throw new RuntimeException('Invalid backup reference');
    }
    $path = BACKUPS . '/' . $entry['backup'] . '/' . preg_replace('~^public/assets/~', 'assets/', $file);
    if ($entry['before'] !== null && (digest($path) !== $entry['before']
        || strpos(realpath($path), realpath(BACKUPS) . DIRECTORY_SEPARATOR) !== 0)) {
        throw new RuntimeException("Backup missing or modified: $path");
    }
    return $path;
}

function validatePlan(array $plan): void
{
    if (empty($plan['files'])) throw new RuntimeException('No managed files found.');
    foreach ($plan['files'] as $file => $entry) {
        checkedPath($file);
        original($file, $entry);
        if (digest($file) !== $entry['installed']) {
            throw new RuntimeException("File changed since installation: $file. Review your edits before continuing.");
        }
    }
}

function recordChanges(array $plan, string $dir, bool $legacy): array
{
    $changes = loadMap("$dir/changes.json");
    $wrapper = 'resources/views/templates/wrapper.blade.php';
    if ($legacy && (empty($changes[$wrapper]) || !is_file("$dir/$wrapper")
        || strpos(file_get_contents("$dir/$wrapper"), 'hurakan') !== false
        || strpos(file_get_contents($wrapper), 'hurakan') === false)) {
        throw new RuntimeException('Expected a themed Panel and its first installation backup.');
    }
    if ($plan['mode'] === 'react') {
        $assets = assetFiles("$dir/assets");
        // Legacy snapshots cannot distinguish newly compiled files from user assets.
        if (!$legacy) $assets = array_unique(array_merge($assets, assetFiles('public/assets')));
        foreach ($assets as $name) {
            $changes["public/assets/$name"] = is_file("$dir/assets/$name");
        }
    }
    foreach ($changes as $file => $existed) {
        checkedPath($file);
        $path = "$dir/" . preg_replace('~^public/assets/~', 'assets/', $file);
        $before = digest($path);
        if ($existed !== ($before !== null)) throw new RuntimeException("Incomplete backup: $path");
        $after = digest($file);
        if ($before === $after) continue;
        if (!isset($plan['files'][$file])) {
            $plan['files'][$file] = ['backup' => basename($dir), 'before' => $before];
        }
        $plan['files'][$file]['installed'] = $after;
    }
    return $plan;
}

function restorePlan(array $plan, string $dir): void
{
    $rollback = [];
    foreach ($plan['files'] as $file => $entry) {
        $rollback[$file] = is_file($file);
        if (!$rollback[$file]) continue;
        $parent = dirname("$dir/$file");
        if (!is_dir($parent) && !mkdir($parent, 0755, true)) throw new RuntimeException("Cannot create $parent");
        if (!copy($file, "$dir/$file")) throw new RuntimeException("Cannot save $file");
    }
    writeMap("$dir/changes.json", $rollback);
    foreach ($plan['files'] as $file => $entry) {
        if ($entry['before'] === null) {
            if (is_file($file) && !unlink($file)) throw new RuntimeException("Cannot remove $file");
        } else {
            $source = original($file, $entry);
            if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
            if (!copy($source, $file)) throw new RuntimeException("Cannot restore $file");
        }
    }
}

try {
    [, $action, $mode, $dir, $legacy] = $argv;
    $plan = is_file(CURRENT) ? loadMap(CURRENT) : ['mode' => $mode, 'files' => []];
    if ($plan['mode'] !== $mode) throw new RuntimeException('Panel architecture changed. Review your backup.');
    if ($legacy !== '') {
        if (is_file(CURRENT) || !preg_match('/^install-[a-zA-Z0-9]+$/D', $legacy)) {
            throw new RuntimeException('Use --backup only for a legacy installation without current.json.');
        }
        $plan = recordChanges($plan, BACKUPS . '/' . $legacy, true);
    }
    if ($action === 'record') {
        $plan = recordChanges($plan, $dir, false);
        validatePlan($plan);
        writeMap("$dir/current.json", $plan);
    } elseif ($action === 'restore' || $action === 'uninstall') {
        validatePlan($plan);
        if ($action === 'restore') restorePlan($plan, $dir);
        echo count($plan['files']) . " managed files checked.\n";
    } elseif ($action === 'install') {
        if ($plan['files']) validatePlan($plan);
        elseif (strpos(file_get_contents('resources/views/templates/wrapper.blade.php'), 'hurakan') !== false) {
            throw new RuntimeException('Existing Hurakan installation. Specify its original --backup install-XXXXXXXX.');
        }
    } else {
        throw new RuntimeException('Unknown action.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Hurakan: " . $error->getMessage() . "\n");
    exit(1);
}
