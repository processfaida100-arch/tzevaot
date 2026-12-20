TZEVAOT V5.2 — Music Library upgrade (for V5.1)
1. Back up existing TZEVAOT folder and database.
2. In phpMyAdmin select tzevaot_v5 (or database configured in config.php), import library-upgrade.sql. No DROP or DELETE statements. Existing legacy scores/categories are retained but not migrated.
3. Merge this TZEVAOT folder into C:\xampp\htdocs\TZEVAOT; replace dashboard.php. Keep existing bootstrap.php, config.php, assets/logo.webp and login files.
4. Start Apache/MySQL, sign in and open Music Library. Create category, create composition, then upload PDF or MIDI. Originals stored in C:\xampp\private_storage\TZEVAOT (outside htdocs). PHP mysqli, mysqlnd, mbstring, fileinfo required. Set upload_max_filesize=25M and post_max_size=100M or higher as needed; restart Apache. Application allows 15 files per batch, 25 MB per PDF, 15 MB per MIDI, subject to PHP limits.
5. Dashboard totals/search still use legacy scores table; new library records are independent. No public store publishing or migration is included. No live MySQL or browser test performed in build environment.
