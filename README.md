# Resume Studio

Resume Studio is a Laravel and Vue workspace for résumés and CVs. The current local app supports email registration, verification, sign-in, and private résumé drafts. Use fictional data in this stage.

## Local setup

Use PHP 8.4 with `pdo_mysql` and the Laravel extensions, Composer, Node.js 22.18 or a supported newer LTS release, npm, and a disposable MySQL 8 database.

1. Copy `.env.example` to `.env`. Set `APP_ENV=local`, configure your local database, and keep `MAIL_MAILER=log`.
2. Run `composer install`, `php artisan key:generate`, and `php artisan migrate --seed`.
3. Run `npm ci` and `npm run build`.
4. Run `php artisan serve --host=127.0.0.1 --port=8000 --no-reload` and open [Resume Studio](http://127.0.0.1:8000).

Open the latest verification link for your synthetic address in `storage/logs/laravel.log` using the browser where you registered.

After verification, use **Create document** on the dashboard. Drafts appear in **Recent documents**. Normal members can save up to five.

Open a draft to edit contact details, professional summary, work experience, and skills. Use **Add section** for your own headings and text. The preview updates as you type, and the editor saves after a short pause. **Save draft** saves immediately. If an edit was interrupted, reopen the same tab in the same signed-in session and use **Recover edits** when offered.

Choose **Template** in the preview to switch between ATS Section Lines, Modern Two-Column, Editorial Serif, and Portfolio Grid. **Export PDF** downloads the last saved version in A4 or US Letter. **Version history** lets you restore an earlier save, and **Back to overview** asks before discarding edits that are still pending.

Open **Share résumé** to publish a saved version. Select which contact fields to show and whether to offer a PDF download. **Update published version** refreshes the snapshot, and **Revoke link** ends access. Links generated on the local server open from the same machine while it is running.

## Checks

Run `php artisan test`, `composer lint:check`, `composer types:check`, `npm run check`, `npm run types:check`, and `npm run build`. The default test database is in-memory SQLite. To verify MySQL behavior, set `DB_CONNECTION=mysql` and override `DB_DATABASE` with a separate disposable test schema before running the tests.

The application scaffold is based on the [official Laravel Vue Starter Kit](https://github.com/laravel/vue-starter-kit).
