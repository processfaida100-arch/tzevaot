<?php
declare(strict_types=1);

final class PostgresSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private ?string $lockedId = null;

    public function __construct(private PDO $pdo) {}

    public function open(string $path, string $name): bool { return true; }

    public function close(): bool
    {
        if ($this->lockedId !== null) {
            $query = $this->pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(?, 0))');
            $query->execute([$this->lockedId]);
            $this->lockedId = null;
        }
        return true;
    }

    public function validateId(string $id): bool
    {
        $query = $this->pdo->prepare('SELECT 1 FROM php_sessions WHERE id = ? AND expires_at > CURRENT_TIMESTAMP');
        $query->execute([$id]);
        return (bool) $query->fetchColumn();
    }

    public function read(string $id): string
    {
        $this->close();
        $lock = $this->pdo->prepare('SELECT pg_advisory_lock(hashtextextended(?, 0))');
        $lock->execute([$id]);
        $this->lockedId = $id;

        $query = $this->pdo->prepare('SELECT payload FROM php_sessions WHERE id = ? AND expires_at > CURRENT_TIMESTAMP');
        $query->execute([$id]);
        return base64_decode((string) $query->fetchColumn(), true) ?: '';
    }

    public function write(string $id, string $data): bool
    {
        $query = $this->pdo->prepare("
            INSERT INTO php_sessions (id, payload, expires_at)
            VALUES (?, ?, CURRENT_TIMESTAMP + INTERVAL '30 minutes')
            ON CONFLICT (id) DO UPDATE SET payload = EXCLUDED.payload, expires_at = EXCLUDED.expires_at
        ");
        return $query->execute([$id, base64_encode($data)]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $query = $this->pdo->prepare("UPDATE php_sessions SET expires_at = CURRENT_TIMESTAMP + INTERVAL '30 minutes' WHERE id = ?");
        return $query->execute([$id]);
    }

    public function destroy(string $id): bool
    {
        $query = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = ?');
        return $query->execute([$id]);
    }

    public function gc(int $max_lifetime): int
    {
        return $this->pdo->exec('DELETE FROM php_sessions WHERE expires_at <= CURRENT_TIMESTAMP');
    }
}

function tzevaot_start_session(bool $catalogue = false): void
{
    ini_set('session.use_strict_mode', '1');
    if ($catalogue) {
        session_name('TZEVAOT_CATALOGUE_ADMIN');
    }
    $isVercel = getenv('VERCEL') === '1';
    if (getenv('TZEVAOT_POSTGRES_DSN')) {
        session_set_save_handler(new PostgresSessionHandler(db()), true);
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isVercel || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
