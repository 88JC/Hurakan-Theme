#!/usr/bin/env bash
set -euo pipefail
theme="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
fail() { echo "Hurakan: $*" >&2; exit 1; }
require_tool() { command -v "$1" >/dev/null || fail "Missing command: $1"; }
action=install
if [[ ${1:-} == --uninstall ]]; then action=uninstall; shift; fi
dry=false
legacy=''
panel=''
while (( $# )); do
    case "$1" in
        --help|-h) echo "Usage: bash $action.sh [PANEL_PATH] [--check] [--backup install-XXXXXXXX]"; exit 0 ;;
        --check) dry=true ;;
        --backup) [[ ${2:-} =~ ^install-[A-Za-z0-9]+$ ]] || fail "Expected an install-XXXXXXXX directory name."; legacy="$2"; shift ;;
        -*) fail "Unknown option: $1" ;;
        *) [[ -z "$panel" ]] || fail "Only one Panel path is allowed."; panel="$1" ;;
    esac
    shift
done
if [[ -z "$panel" ]]; then
    if [[ -f "$theme/../artisan" ]]; then panel="$theme/.."
    elif [[ -f artisan ]]; then panel="$PWD"
    else panel=/var/www/pterodactyl; fi
fi
cd "$panel"
panel="$PWD"
require_tool php
[[ -f vendor/autoload.php && -f .env ]] || fail "Install Composer dependencies and configure the Panel .env first."
for dir in storage bootstrap/cache public; do
    [[ -d "$dir" && -w "$dir" ]] || fail "Cannot write to $panel/$dir."
done
mode="$(php "$theme/install.php" "$panel" --mode)"
if [[ "$action" == install ]]; then
    php "$theme/install.php" "$panel" --check
fi
restore="$theme/production/restore.php"
backups=storage/hurakan-backups
if ! $dry; then
    mkdir -p "$backups"
    mkdir "$backups/.lock" || fail "Another Hurakan operation may be running. Check $backups/.lock."
    trap 'rmdir "$backups/.lock"' EXIT
fi
php "$restore" "$action" "$mode" '' "$legacy"
check="$theme/production/panel-check.php"
state="$(php "$check")"
[[ "$state" == online || "$state" == offline ]] || fail "Unable to determine Panel maintenance status."

if [[ "$mode" == react && "$action" == install ]]; then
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
    if ! $dry; then yarn install --frozen-lockfile --non-interactive --production=false; fi
    if (( $(node -p 'Number(process.versions.node.split(".")[0])') >= 17 )); then
        export NODE_OPTIONS="${NODE_OPTIONS:-} --openssl-legacy-provider"
    fi
fi

if $dry; then echo "Hurakan $action checks passed ($mode)."; exit 0; fi
backup="$(mktemp -d "$backups/$action-XXXXXXXX")"
echo "Backup: $panel/$backup"
if [[ "$action" == install && "$mode" == react && -d public/assets ]]; then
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
    trap - EXIT INT TERM
    if ! restore_files || ! reopen; then
        echo "Recovery incomplete. Check $panel/$backup and Panel status before continuing." >&2
    else
        echo "Hurakan $action failed. Previous Panel files and maintenance state restored." >&2
    fi
    rmdir "$backups/.lock" || true
    exit "$status"
}

trap recover EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
if [[ "$state" == online ]]; then
    php artisan down
fi
umask 022
if [[ "$action" == uninstall ]]; then
    if [[ "$mode" == react ]]; then
        php artisan route:clear
        php artisan config:clear
    fi
    php "$restore" restore "$mode" "$backup" "$legacy"
else
    php "$theme/install.php" "$panel" --managed "$backup"
fi
if [[ "$mode" == react && "$action" == install ]]; then
    NODE_ENV=production yarn run webpack --mode production
    php -r '
        $manifest = json_decode(file_get_contents("public/assets/manifest.json"), true, 512, JSON_THROW_ON_ERROR);
        $main = $manifest["main.js"]["src"] ?? $manifest["main.js"] ?? "";
        if (!$main || !is_file("public/" . ltrim($main, "/"))) exit(1);
    '
    php artisan config:clear
    php artisan route:clear
fi
if [[ "$action" == install ]]; then
    chmod -R a+rX public/themes/hurakan
    php "$restore" record "$mode" "$backup" "$legacy"
fi
php artisan view:clear
if [[ "$mode" == react ]]; then
    php artisan queue:restart
fi
reopen
if [[ "$action" == install ]]; then
    mv -f "$backup/current.json" "$backups/current.json"
elif [[ -f "$backups/current.json" ]]; then
    mv "$backups/current.json" "$backup/previous.json"
fi
trap - EXIT INT TERM
rmdir "$backups/.lock"
echo "Hurakan $action complete ($mode)."
