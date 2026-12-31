<?php
if (PHP_SAPI !== 'cli' || !isset($root, $changes)) {
    exit(1);
}
if (($argv[2] ?? '') === '--check') {
    echo "Hurakan source check passed. No files written.\n";
    exit(0);
}


$managed = ($argv[2] ?? '') === '--managed';
$backup = "$root/storage/hurakan-backups/" . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
if ($managed) {
    $backup = realpath($argv[3] ?? '');
    if (!$backup || dirname($backup) !== realpath("$root/storage/hurakan-backups") || is_file("$backup/changes.json")) {
        throw new RuntimeException('Invalid installer backup directory.');
    }
}
$pending = [];
foreach (array_reverse($changes, true) as $file => $content) {
    $path = "$root/$file";
    $previous = is_file($path) ? readSource($path) : null;
    if ($content === $previous) {
        continue;
    }
    if ($previous !== null) {
        putFile("$backup/$file", $previous);
    }
    $pending[$file] = $previous;
}

if ($managed) {
    // Save the recovery plan before the first Panel file is written.
    putFile("$backup/changes.json", json_encode(array_map(static function ($old) {
        return $old !== null;
    }, $pending), JSON_THROW_ON_ERROR));
}
$written = [];
try {
    foreach ($pending as $file => $previous) {
        $written[$file] = $previous;
        if ($changes[$file] === null) {
            if (!unlink("$root/$file")) throw new RuntimeException("Cannot remove retired file: $file");
        } else {
            putFile("$root/$file", $changes[$file]);
        }
    }
} catch (Throwable $error) {
    foreach (array_reverse($written, true) as $file => $previous) {
        if ($previous === null) {
            if (is_file("$root/$file")) {
                unlink("$root/$file");
            }
        } else {
            putFile("$root/$file", $previous);
        }
    }
    throw $error;
}
echo $pending ? "Hurakan installed. Previous files: $backup\n" : "Hurakan already installed.\n";
