# UIS Jalur

UIS Jalur supports academic LNPT appraisal for Universiti Islam Selangor. It uses Laravel, Livewire and Filament. Public self-registration is disabled.

## Run locally on Windows

From the repository directory, put the installed PHP 8.4 first on PATH for this PowerShell session:

```powershell
$env:Path = "C:\Users\User\php84;$env:Path"
php --ini
composer check-platform-reqs --lock
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
if (!(Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }
if (Select-String -Path .env -Pattern '^APP_KEY=\s*$' -Quiet) { php artisan key:generate }
php artisan migrate
npm.cmd ci
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

The default local database is SQLite. Keep an existing APP_KEY and database when setting up a populated checkout. Enable `intl`, `mbstring`, `openssl`, `pdo_sqlite`, `zip`, `fileinfo` and `gd` in PHP. The upload test uses GD to build a sample image.

Open the [local login page](http://localhost:8000/login). For a fresh database, create an admin in a second PowerShell session using PHP 8.4:

```powershell
& 'C:\Users\User\php84\php.exe' artisan lnpt:create-admin local-admin@example.test --name='Local Admin' --generate
```

## Admin setup

- The admin home first opens Kitaran setup when there is no cycle.
- Add Fakulti before Jabatan, Jabatan before Kakitangan, and Sesi Akademik before Kursus. Blocked menu items are visible with their prerequisite.
- Fakulti, Jabatan, Sesi Akademik, Kursus and Kakitangan each have administrator-only **Import Excel** and **Export Excel** actions. Kitaran offers the combined workbook. Download the template and use the Panduan worksheet to find the fields. Use Excel dates or YYYY-MM-DD. Imports add records, preserve existing data and roll back when a row is invalid.
- On a local instance, administrators can open **Simulate** to enable 300 fictional profiles, turn on page-specific cursor overlays, and view a paged activity log. A small subset is active at a time. The simulator animates cursors without submitting forms or recording real input.
- The login footer links to Terms and Privacy. These drafts need UIS review before publication.

## Tests and deployment

Run `php artisan test` with PHP 8.4. The automated tests use in-memory SQLite.

For the existing Docker deployment, see [deployment](docs/deployment.md). The Firebase Hosting configuration is in [deploy/firebase/firebase.json](deploy/firebase/firebase.json). It targets a Cloud Run service and requires project billing and a persistent backend database. The Firebase staging configuration is separate from the local SQLite setup.

Set `APP_URL` to the canonical HTTPS address in a deployed environment. The app generates `/robots.txt` and `/sitemap.xml` from this setting.

The project reference vault is at `D:\Project\directory\uis-jalur`. Start with its `Mula Di Sini.md` for instruments, meeting minutes, workflow requirements and archived prototypes.
