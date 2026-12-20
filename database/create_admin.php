<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/includes/bootstrap.php';
echo "TZEVAOT catalogue administrator setup\nUsername: ";
$username = trim((string)fgets(STDIN));
echo "Password (input visible; choose at least 12 characters): ";
$password = rtrim((string)fgets(STDIN), "\r\n");
if ($username === '' || strlen($username)>80 || strlen($password)<12 || strlen($password)>72) { fwrite(STDERR,"Invalid username or password length (12–72 bytes).\n"); exit(1); }
try {
    $stmt=db()->prepare('INSERT INTO catalogue_admins(username,password_hash) VALUES(?,?)');
    $stmt->execute([$username,password_hash($password,PASSWORD_DEFAULT)]);
    echo "Administrator created.\n";
} catch (PDOException $e) { fwrite(STDERR,"Could not create administrator. Check database import, configuration and username uniqueness.\n"); exit(1); }
