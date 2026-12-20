# TZEVAOT Music Academy — Public Catalogue
**High Sounding Psaltery**
Developed by Process Faida Technology and Digital Solutions

## Hosted TZEVAOT

- Public site and academy login: https://tzevaot-seven.vercel.app/
- GitHub: https://github.com/processfaida100-arch/tzevaot
- Vercel: https://vercel.com/process13/tzevaot
- Supabase: https://supabase.com/dashboard/project/jggfojfhxmitlyodgzjx

The hosted PHP app uses the private PostgreSQL schema `tzevaot` through Supabase's session pooler. Configure `TZEVAOT_POSTGRES_DSN`, `TZEVAOT_POSTGRES_USER`, and `TZEVAOT_POSTGRES_PASSWORD` as server-only variables in Vercel. The app database role requires schema usage, table read/write access and identity sequence usage in that schema. PHP sessions and new private music uploads are stored in PostgreSQL. The hosted upload limit is 4 MB total per request.

To reproduce the database, apply the files in `supabase/migrations` in order. Provision an academy administrator through a trusted database connection using a PHP `password_hash()` value. The hosted router exposes the app pages and assets explicitly.

## Installation (Windows 10 / XAMPP)
1. Extract the ZIP into C:\xampp\htdocs\TZEVAOT-Public-Catalogue (ensure index.php is directly inside that folder).
2. Start Apache and MySQL in XAMPP Control Panel.
3. Open http://localhost/TZEVAOT-Public-Catalogue/ to see the public website. If the database has not been set up, a clearly marked demo appears.
4. Open http://localhost/phpmyadmin/ and import database/schema.sql. It creates a separate database called tzevaot_catalogue and six editable categories. No existing academy tables are modified.
5. Edit config.php if MySQL credentials/port differ from XAMPP defaults. For production, use a dedicated limited-privilege database account and turn demo_when_unavailable off.
6. Open Command Prompt and run:
   `C:\xampp\php\php.exe "C:\xampp\htdocs\TZEVAOT-Public-Catalogue\database\create_admin.php"`
   Choose your own username and a strong password (at least 12 characters). Password input is visible in the terminal; use a private screen. No default credentials are supplied.
7. On the public footer, click Administrator Login. Sign in, add categories or music listings, and select Publish to make them visible.
8. The live database starts with no song listings; demo titles are illustrative only. Enter approved real data through the dashboard.

## Features
- Responsive public homepage, original emblem extracted from supplied artwork, cropped piano and violin imagery from supplied homepage reference, navy/orange palette.
- Public search by music title, category or composer; category counts; pagination and five recent listings.
- Administration: create, edit, publish/hide categories and individual songs. Hiding a category hides every title in it, even if individually published. The public catalogue is metadata-only; no playback or download routes.
- Username/password authentication, hashed passwords, session expiry, CSRF tokens, prepared PDO queries and escaped output. Login attempt throttling is session-based; deploy behind additional server-level rate-limiting and HTTPS in production.
- Footer includes Academy contacts, Developer credit and Administrator Login; no admin link in main navigation.

## Integration
This is a standalone, non-destructive module. It does not replace the existing MatthiasMusicSystem / TZEVAOT application or share its authentication automatically. To integrate with the existing dashboard, first inspect its auth and database schema, link the public catalogue management section, then adapt the session authorization and catalogue database connection. Do not overwrite existing project files blindly.

## Runtime requirements
PHP 8.2+ (PDO MySQL and mbstring), Apache 2.4, MySQL/MariaDB, UTF-8. The database folder and includes are denied via .htaccess. Use Apache with AllowOverride enabled. On production, prefer storing credentials outside the public document root and restricting database user privileges; do not publicly expose any music storage from the original system.

## Verification checklist
- Public page loads and is usable on desktop, tablet and phone.
- Category/search filters and View More work.
- Published item appears; draft and hidden-category items do not.
- Unauthorized access to admin/index.php redirects to login.
- No media files, paths, audio controls or download links appear in public listings.
- Confirm contact details before deploying and enter actual catalogue metadata.
