BEGIN;
ALTER TABLE tzevaot.music_categories ADD COLUMN donut_color varchar(7);
CREATE TABLE tzevaot.php_sessions (
    id varchar(128) PRIMARY KEY,
    payload text NOT NULL,
    expires_at timestamptz NOT NULL
);
CREATE INDEX php_sessions_expires_idx ON tzevaot.php_sessions (expires_at);
REVOKE ALL ON tzevaot.php_sessions FROM PUBLIC, anon, authenticated;
COMMIT;
