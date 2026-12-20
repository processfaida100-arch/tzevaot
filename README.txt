TZEVAOT V5 — standalone XAMPP installation
1. Back up existing TZEVAOT folder and databases. This package uses a NEW database tzevaot_v5; no migration from Matthias is included.
2. Copy TZEVAOT folder into C:\xampp\htdocs. Start Apache and MySQL.
3. Open http://localhost/TZEVAOT/setup.php and create your own administrator username and password (12+ characters). No default password. Setup creates tables automatically. Delete setup.php after successful installation.
4. Open http://localhost/TZEVAOT/ and use Admin Login in footer. Logout returns to public website.
5. If MySQL credentials differ, edit config.php. For production use a dedicated restricted DB user, HTTPS, and remove setup.php.
Admin modules support basic record entry/edit/delete. Dashboard metrics are real database totals, not screenshot figures. Music Library records are metadata only; no file upload, purchase, or download integration. Public V4 pages retained; public data integration pending. Schedule and payment records use text labels rather than relational foreign keys. Not a production-ready migration. PHP syntax checked; live MySQL and browser testing not available in build environment.
