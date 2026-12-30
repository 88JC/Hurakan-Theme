<h1 align="center">
  <img src=".github/hurakan-banner.svg" width="100%" alt="Hurakan Theme for Pterodactyl Panel">
</h1>

<p align="center">
  A dark theme for <a href="https://pterodactyl.io">Pterodactyl Panel</a> with a responsive dashboard, a live server console, and a tabbed file editor.
</p>

> [!NOTE]
> The screenshots and features below show the React interface for **Panel 1.11–1.15**. On **Panel 1.0–1.10**, Hurakan changes the color palette only.

---

## Demo

![Server console with live logs, power controls, and resource usage](.github/screenshots/console.png)

<details>
<summary>View Screenshots</summary>

### Login

Open your Panel URL while signed out, or go directly to `/auth/login`.

![Login](.github/screenshots/login-1440.png)

### Dashboard

After signing in, select **Dashboard** in the sidebar to see your servers and their resource usage.

![Dashboard with server cards](.github/screenshots/dashboard.png)

### File Manager

Select a server from **Dashboard**, then open **Files** to browse folders, upload files, or create a new directory.

![File Manager with the directory tree and server file list](.github/screenshots/server-files.png)

### File Editor

Select a server from **Dashboard**, open **Files**, then click a text file to edit it. Use the **Explorer** sidebar to open additional files in tabs.

![Hurakan file editor with server.properties and eula.txt open in tabs](.github/screenshots/editor.png)

### Admin Overview

Sign in as a root administrator and open **Admin Panel → Overview** to check node capacity and review recent admin activity.

![Admin Overview with server counts, node capacity, and recent events](.github/screenshots/admin-overview.png)

### Hurakan Theme

Sign in as a root administrator and go to **Admin Panel → Hurakan Theme → Appearance** to preview and customize the Panel background.

![Hurakan Theme settings in the admin panel](.github/screenshots/theme-appearance.png)

### Console Customization

Open **Admin Panel → Hurakan Theme → Console** to preview changes to the terminal font, prompt, and background before saving.

![Terminal settings alongside the live console preview](.github/screenshots/theme-console.png)

### Maintenance Mode

Open **Admin Panel → Hurakan Theme → Maintenance** to preview the message users will see and set an optional end time. During maintenance, only root administrators can access the panel. Running servers stay online.

![Maintenance settings and a live preview of the maintenance page](.github/screenshots/theme-maintenance.png)

### Global Announcements

Go to **Admin Panel → Hurakan Theme → Announcements** to choose a banner type, write a message, and schedule when it appears. A maintenance announcement alone does not restrict access.

![Scheduled maintenance announcement with a dashboard banner preview](.github/screenshots/theme-announcements.png)

### Mail & Resend API

Open **Admin Panel → Hurakan Theme → Mail** and select **Resend API** as the mail provider. Choose **Sign-in code (OTP)** under **Email template** to preview a sample verification email without sending it.

![Resend API settings and a sample sign-in email with a six-digit code](.github/screenshots/admin-mail-resend.png)

</details>

---

## Features

- [x] Dark theme with responsive desktop and mobile layouts.
- [x] Live server status and CPU, memory, and disk usage statistics.
- [x] Customizable terminal with warning filters and downloadable console output.
- [x] File Manager with grid and list views.
- [x] VS Code-inspired editor with syntax highlighting and multiple tabs.
- [x] Redesigned admin panel with node capacity and recent activity.
- [x] Custom branding, backgrounds, accent colors, and glass effects.
- [x] Collapsible navigation, keyboard shortcuts, and server quick actions.
- [x] Scheduled announcements and maintenance mode with an optional end time.
- [x] Optional public registration and email sign-in codes.
- [x] Resend API integration with custom email templates and live previews.
- [x] Install or remove Hurakan with Bash scripts that verify backups and preserve maintenance mode.

---

## Installation

Back up your Panel files and database first. Use a working Pterodactyl installation with all Panel migrations applied. The React interface requires Yarn Classic 1.x and a Node.js version supported by your Panel.

If you already have the source code or an extracted archive, open the theme folder in Bash and run the installer directly. Change the Panel path if needed.

```bash
bash install.sh /var/www/pterodactyl
```

To download and install the latest published release over SSH, run the command below. Keep the extracted `hurakan-theme` directory for future updates and removal.

```bash
set -o pipefail && cd /var/www/pterodactyl &&
curl -fsSL https://github.com/88JC/Hurakan-Theme/releases/latest/download/panel.tar.gz | tar -xz && bash hurakan-theme/install.sh
```

The installer checks compatibility, backs up changed files and compiled assets in `storage/hurakan-backups/`, and builds the React interface when supported. Keep the entire backup directory, including `current.json`. Updates reuse the original backups. Both scripts preserve the Panel's maintenance status.

<details>
<summary>Manual installation via SFTP</summary>

1. Download **panel.tar.gz** from the [latest release](https://github.com/88JC/Hurakan-Theme/releases/latest) and extract it on your computer.
2. Use WinSCP or FileZilla to upload the extracted `hurakan-theme` folder to your home directory on the Panel host.
3. Open SSH or a hosting terminal with the same account and run the installer.

```bash
bash "$HOME/hurakan-theme/install.sh" /var/www/pterodactyl
```

</details>

<details>
<summary>Installation checks and recovery</summary>

To check an extracted installer without applying changes, run these commands from the Panel directory.

```bash
bash hurakan-theme/install.sh --check
```

Color-only installations skip Node.js and Yarn. Hurakan does not run database migrations.

If a build fails, the installer tries to restore the previous files and maintenance state. If recovery fails, check the backup path printed in the terminal and restore your Panel backup before running `php artisan up`.

</details>

On Panel 1.11–1.15, sign in as a root administrator and open **Admin Panel → Hurakan Theme**. For color-only installations, refresh the dashboard.

## Uninstallation

Back up your Panel first. From the theme folder, run `bash uninstall.sh /var/www/pterodactyl --check` to verify the backups, then `bash uninstall.sh /var/www/pterodactyl` to restore the original files.

If you used the SSH download command above, run both steps from the Panel directory.

```bash
cd /var/www/pterodactyl &&
bash hurakan-theme/uninstall.sh --check &&
bash hurakan-theme/uninstall.sh
```

For an SFTP installation, run `bash "$HOME/hurakan-theme/uninstall.sh" /var/www/pterodactyl`. Both scripts accept an explicit Panel path.

Uninstall restores tracked files, removes files added by the theme, and keeps the database, theme settings, and backups. If a tracked file or its backup has changed, the script stops. Save your local edits separately before resolving the conflict.

<details>
<summary>Earlier installations without current.json</summary>

Extract the latest Hurakan archive and locate the **first** installation backup under `storage/hurakan-backups/`. It must contain `changes.json` and the original Panel files. Replace `install-XXXXXXXX` with its directory name.

```bash
bash hurakan-theme/uninstall.sh --backup install-XXXXXXXX --check
bash hurakan-theme/uninstall.sh --backup install-XXXXXXXX
```

Legacy backups lack file hashes. Review the backup manually before restoring it. Post-install edits may be overwritten, and unused compiled assets may remain. If the original backup is missing, restore your own pre-installation backup. To update a legacy installation instead, pass the same `--backup` option to `install.sh`.

</details>

---

## Releases

Pushes to `main` publish one release for the highest version bump since the last stable release. GitHub Actions generates release notes and attaches `panel.tar.gz` and its SHA-256 checksum.

| Commit example | Version change |
| --- | --- |
| `fix(files): align the menu` | Patch |
| `feat(console): add log filters` | Minor |
| `feat(api)!: remove a setting` | Major |
| `docs: update installation steps` | No release |

`perf:` and `revert:` also trigger a patch. A `BREAKING CHANGE:` footer triggers a major release. When squash merging, use the same format for the final commit.

## Documentation

* [Panel Documentation](https://pterodactyl.io/panel/1.0/getting_started.html)
* [Wings Documentation](https://pterodactyl.io/wings/1.0/installing.html)
* [Community Guides](https://pterodactyl.io/community/about.html)
* [Hurakan Installation Guide](#installation)

---

## License

Pterodactyl® Panel code is licensed under the [MIT License](licenses/Pterodactyl-MIT.md). Copyright © Dane Everitt and contributors.

> Hurakan Theme is an independent project and is not affiliated with Pterodactyl® or its contributors.

Hurakan Theme's original code and modifications are licensed under the [GNU AGPLv3](LICENSE).

See [Third-party notices](THIRD-PARTY-NOTICES.md) for bundled fonts, icons, and other credits.
