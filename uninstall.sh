#!/usr/bin/env bash
set -euo pipefail
theme="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec bash "$theme/install.sh" --uninstall "$@"
