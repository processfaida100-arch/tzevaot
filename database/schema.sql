CREATE DATABASE IF NOT EXISTS tzevaot_catalogue CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tzevaot_catalogue;
CREATE TABLE IF NOT EXISTS catalogue_admins (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(80) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS catalogue_categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL UNIQUE,
 icon VARCHAR(20) NOT NULL DEFAULT 'music',
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 published TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS catalogue_songs (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_id INT UNSIGNED NOT NULL,
 title VARCHAR(200) NOT NULL,
 composer VARCHAR(160) NOT NULL DEFAULT '',
 published TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX public_index (published,category_id,created_at),
 CONSTRAINT catalogue_song_category FOREIGN KEY(category_id) REFERENCES catalogue_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT IGNORE INTO catalogue_categories(name,icon,sort_order,published) VALUES
('Hymns','book',1,1),('Worship Songs','flame',2,1),('Piano Pieces','piano',3,1),('Violin Pieces','violin',4,1),('Choir Music','choir',5,1),('Church Hymnals','book',6,1);
