<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/bootstrap.php';
start_admin_session();
if (!empty($_SESSION['admin_id'])) redirect('index.php');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_csrf();
    $until=(int)($_SESSION['retry_after']??0);
    if(time()<$until){$error='Too many attempts. Please wait one minute.';}
    else {
        try {
            $stmt=db()->prepare('SELECT id,username,password_hash FROM catalogue_admins WHERE username=?');
            $stmt->execute([post('username')]); $admin=$stmt->fetch();
            if ($admin && password_verify(post('password'),$admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION=['admin_id'=>(int)$admin['id'],'username'=>$admin['username'],'last_seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];
                redirect('index.php');
            }
            $_SESSION['attempts']=(int)($_SESSION['attempts']??0)+1;
            if($_SESSION['attempts']>=5){$_SESSION['retry_after']=time()+60;$_SESSION['attempts']=0;}
            $error='Invalid username or password.';
        } catch(PDOException $ex){$error='Database unavailable. Complete the installation first.';}
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administrator Login | TZEVAOT</title><link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css"><link rel="stylesheet" href="../assets/theme.css"></head><body class="tz-auth login-page"><main class="login-panel panel"><a href="../index.php" class="brand"><img src="../assets/logo.webp" alt=""><div><strong>TZEVAOT</strong><span>MUSIC ACADEMY</span><em>High Sounding Psaltery</em></div></a><h1>Administrator Login</h1><p class="muted">Manage the public music catalogue.</p><?php if($error):?><p class="notice" role="alert"><?=e($error)?></p><?php endif;?><form method="post" class="fields"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label>Username<input name="username" required maxlength="80" autocomplete="username"></label><label>Password<input name="password" required type="password" autocomplete="current-password"></label><button class="primary">Sign in</button></form><a class="back" href="../index.php">← Back to public website</a></main><p class="login-credit">Developed by Process Faida Technology and Digital Solutions</p></body></html>
