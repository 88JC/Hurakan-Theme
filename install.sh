#!/usr/bin/env bash
set -euo pipefail
theme="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
panel="$(cd "${1:-/var/www/pterodactyl}" && pwd)"
cd "$panel"

fail() { echo "Hurakan: $*" >&2; exit 1; }
require_tool() { command -v "$1" >/dev/null || fail "Missing command: $1"; }
require_tool php
[[ -f vendor/autoload.php && -f .env ]] || fail "Install Composer dependencies and configure the Panel .env first."
for dir in storage bootstrap/cache public; do
    [[ -d "$dir" && -w "$dir" ]] || fail "Cannot write to $panel/$dir."
done
mode="$(php "$theme/install.php" "$panel" --mode)"
php "$theme/install.php" "$panel" --check
check="$theme/production/panel-check.php"
state="$(php "$check")"
[[ "$state" == online || "$state" == offline ]] || fail "Unable to determine Panel maintenance status."

if [[ "$mode" == react ]]; then
    require_tool node
    require_tool yarn
    [[ "$(yarn --version)" == 1.* ]] || fail "Install Yarn Classic 1.x."
    node -e '
        const requirement = (require("./package.json").engines || {}).node || "";
        const min = requirement.match(/^>=\s*([\d.]+)$/);
        if (min) {
            const actual = process.versions.node.split(".").map(Number);
            for (const [i, value] of min[1].split(".").entries()) {
                if (actual[i] > Number(value)) break;
                if (actual[i] < Number(value)) {
                    console.error("Panel requires Node.js " + requirement);
                    process.exit(1);
                }
            }
        }
    '
    yarn install --frozen-lockfile --non-interactive --production=false
    if (( $(node -p 'Number(process.versions.node.split(".")[0])') >= 17 )); then
        export NODE_OPTIONS="${NODE_OPTIONS:-} --openssl-legacy-provider"
    fi
fi

mkdir -p storage/hurakan-backups
backup="$(mktemp -d storage/hurakan-backups/install-XXXXXXXX)"
echo "Backup: $panel/$backup"
if [[ "$mode" == react && -d public/assets ]]; then
    cp -a public/assets "$backup/assets"
fi

restore_files() {
    if [[ -f "$backup/changes.json" ]]; then
        php -r '
            $dir = $argv[1];
            $files = json_decode(file_get_contents("$dir/changes.json"), true, 512, JSON_THROW_ON_ERROR);
            foreach ($files as $file => $existed) {
                if ($existed ? !copy("$dir/$file", $file) : (is_file($file) && !unlink($file))) exit(1);
            }
        ' "$backup" || return 1
        if [[ -d "$backup/assets" ]]; then
            cp -a "$backup/assets/." public/assets/ || return 1
        fi
        php artisan view:clear || return 1
    fi
}

reopen() {
    if [[ "$state" == online ]]; then
        php artisan up || return 1
        php "$check" online || return 1
    fi
}

recover() {
    local status=$?
    trap - EXIT
    if ! restore_files || ! reopen; then
        echo "Recovery incomplete. Check $panel/$backup and Panel status before continuing." >&2
    else
        echo "Installation failed. Previous Panel files and maintenance state restored." >&2
    fi
    exit "$status"
}

trap recover EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
if [[ "$state" == online ]]; then
    php artisan down
fi
umask 022
php "$theme/install.php" "$panel" --managed "$backup"
if [[ "$mode" == react ]]; then
    NODE_ENV=production yarn run webpack --mode production
    php -r '
        $manifest = json_decode(file_get_contents("public/assets/manifest.json"), true, 512, JSON_THROW_ON_ERROR);
        $main = $manifest["main.js"]["src"] ?? $manifest["main.js"] ?? "";
        if (!$main || !is_file("public/" . ltrim($main, "/"))) exit(1);
    '
    php artisan config:clear
    php artisan route:clear
fi
chmod -R a+rX public/themes/hurakan
php artisan view:clear
if [[ "$mode" == react ]]; then
    php artisan queue:restart
fi
reopen
trap - EXIT INT TERM
echo "Hurakan installed ($mode)."
