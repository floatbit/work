<?php
function requireWorkLogin(bool $api, ?string $localHash = null): void {
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: frame-ancestors 'none'; form-action 'self'");
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (!$secure && $localHash === null) {
        if (!$api && $_SERVER['REQUEST_METHOD']==='GET') header('Location: https://work.floatbit.com/');
        else http_response_code(403);
        exit;
    }
    $hash = $localHash ?? trim(file_get_contents(__DIR__.'/password.hash'));
    if (!$hash) { http_response_code(503); exit; }
    session_name($secure ? '__Host-Work' : 'WorkLocal');
    session_start(['use_strict_mode'=>1,'cookie_secure'=>$secure,'cookie_httponly'=>1,'cookie_samesite'=>'Lax','cookie_path'=>'/','gc_maxlifetime'=>86400]);
    $key = hash('sha256',$hash);
    if (($_SESSION['work']??null)===$key && ($_SESSION['until']??0)>time()) {
        session_write_close();
        return;
    }
    if ($api) {
        http_response_code(401);
        header('Content-Type: application/json');
        exit('{"error":"Please reload and sign in to Work."}');
    }
    $failed = $_SERVER['REQUEST_METHOD']==='POST';
    if ($failed) {
        $password = $_POST['password']??null;
        if (is_string($password) && password_verify($password,$hash)) {
            session_regenerate_id(true);
            $_SESSION=['work'=>$key,'until'=>time()+86400];
            header('Location: /',true,303);
            exit;
        }
        sleep(1);
        http_response_code(401);
    }
?>
<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · Work</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0d1220;color:#edf0fa;font:15px system-ui}
form{width:min(360px,92vw);background:#192337;border:1px solid #303d58;border-radius:16px;padding:32px}
h1{font-size:23px;margin:0 0 26px}input,button{display:block;width:100%;border-radius:7px;padding:12px;font:inherit}
input{margin:8px 0 16px;border:1px solid #485673;background:#101827;color:inherit}input:focus{outline:2px solid #aaaaff}
button{background:#aaaaff;color:#101827;font-weight:650;border:none;cursor:pointer}p{color:#ffb7ad}
</style>
<form method="post" action="/"><h1>Work</h1>
<label>Password<input type="password" name="password" autocomplete="current-password" required autofocus></label>
<?php if ($failed): ?><p role="alert">Incorrect password. Try again.</p><?php endif ?>
<button>Sign in</button></form></html>
<?php
    exit;
}
