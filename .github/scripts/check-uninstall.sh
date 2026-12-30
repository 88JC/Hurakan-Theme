#!/usr/bin/env bash
# Exercise the packaged scripts against a disposable color-only Panel fixture.
set -euo pipefail
theme="$(cd "$1" && pwd)"
cd "$(mktemp -d)"
mkdir -p public storage bootstrap/cache vendor resources/views/{layouts,templates}
touch .env vendor/autoload.php
echo '{"name":"pterodactyl/panel","require":{"laravel/framework":"^8.0"}}' > composer.json
echo '<head></head>' > original
wrapper=resources/views/templates/wrapper.blade.php
cp original "$wrapper"
cp original resources/views/layouts/admin.blade.php
cat > bootstrap/app.php <<'PHP'
<?php
return new class {
    function make($name) { return $this; }
    function bootstrap() {}
    function repositoryExists() { return true; }
    function getMigrationFiles($path) { return []; }
    function getRepository() { return $this; }
    function getRan() { return []; }
    function isDownForMaintenance() { return is_file('storage/down'); }
};
function database_path($path) { return $path; }
PHP
cat > artisan <<'PHP'
<?php
if ($argv[1] === 'down') touch('storage/down');
if ($argv[1] === 'up') unlink('storage/down');
if ($argv[1] === 'view:clear' && file_exists('fail-once')) {
    unlink('fail-once');
    exit(1);
}
PHP

backups=storage/hurakan-backups
css=public/themes/hurakan/palette-legacy.css
bash "$theme/install.sh" --check
test ! -f "$backups/current.json"
bash "$theme/install.sh"
test ! -f storage/down
first=("$backups"/install-*)
cp "$wrapper" themed
echo test > public/unrelated.txt
bash "$theme/install.sh" "$PWD"
echo 'local change' >> "$wrapper"
if bash "$theme/uninstall.sh"; then exit 1; fi
grep -q 'local change' "$wrapper"
cp themed "$wrapper"
echo 'corrupt backup' >> "${first[0]}/$wrapper"
if bash "$theme/uninstall.sh" --check; then exit 1; fi
cmp themed "$wrapper"
cp original "${first[0]}/$wrapper"
bash "$theme/uninstall.sh" --check
cmp themed "$wrapper"
touch fail-once
if bash "$theme/uninstall.sh"; then exit 1; fi
cmp themed "$wrapper"
test -f "$css"
test ! -f storage/down
touch storage/down
bash "$theme/uninstall.sh"
test -f storage/down
cmp original "$wrapper"
test ! -f "$css"
test -f public/unrelated.txt
test ! -f "$backups/current.json"

# Earlier installers only wrote changes.json and the original files.
mkdir "$backups/install-legacy01"
php "$theme/install.php" "$PWD" --managed "$backups/install-legacy01"
bash "$theme/uninstall.sh" "$PWD" --backup install-legacy01
cmp original "$wrapper"
test ! -f "$css"
