<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Cache-Control: no-store');
function settingsReply($data, $status=200) { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET','POST','PATCH'], true)) { header('Allow: GET, POST, PATCH'); settingsReply(['error'=>'Method not allowed.'],405); }
if ($method !== 'GET') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin && parse_url($origin, PHP_URL_HOST) !== explode(':', $_SERVER['HTTP_HOST'])[0]) settingsReply(['error'=>'Origin not allowed.'],403);
}
try {
    $c = require __DIR__.'/../config/database.php';
    $a = $c['socket'] ? 'unix_socket='.$c['socket'] : 'host='.$c['host'].';port='.$c['port'];
    $db = new PDO('mysql:'.$a.';dbname='.$c['database'].';charset=utf8mb4', $c['username'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    if (($_GET['resource'] ?? '') === 'eyedropper') {
        if ($method === 'PATCH') settingsReply(['error'=>'Method not allowed.'],405);
        if ($method === 'GET') {
            $image = $db->query('SELECT name,mime,image FROM app_settings_images WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            if (!$image) settingsReply(['exists'=>false]);
            header('Content-Type: '.$image['mime']); header('X-Content-Type-Options: nosniff');
            header('X-Image-Name: '.rawurlencode($image['name'])); echo $image['image']; exit;
        }
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== 0) settingsReply(['error'=>'Choose an image file.'],415);
        $file = $_FILES['image'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] < 1 || $file['size'] > 20*1024*1024) settingsReply(['error'=>'Choose an image under 20 MB.'],422);
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime'], ['image/png','image/jpeg','image/gif','image/webp','image/avif','image/bmp'],true) || $info[0]*$info[1]>40000000) settingsReply(['error'=>'Choose a supported image under 40 megapixels.'],422);
        // Import an old browser image only when there is no shared image yet.
        $import = ($_POST['import'] ?? '') === '1';
        $query = $db->prepare($import ? 'INSERT IGNORE INTO app_settings_images (id,name,mime,image) VALUES (1,?,?,?)' : 'INSERT INTO app_settings_images (id,name,mime,image) VALUES (1,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),mime=VALUES(mime),image=VALUES(image)');
        $query->execute([mb_substr(basename($_POST['name'] ?? $file['name']),0,255),$info['mime'],file_get_contents($file['tmp_name'])]);
        settingsReply(['saved'=>true]);
    }
    if ($method !== 'GET') {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) settingsReply(['error'=>'JSON required.'],415);
        $raw = file_get_contents('php://input',false,null,0,1048577);
        if (strlen($raw)>1048576) settingsReply(['error'=>'Settings request is too large.'],413);
        $body = json_decode($raw,true);
        $values = $body['settings'] ?? null;
        if (!is_array($values) || count($values)>80) settingsReply(['error'=>'Invalid settings.'],422);
        $allowed = ['work-expanded-notes','work-show-archived','work-theme','work-board','work-hide-completed','work-column-widths','work-undo-cards','work-show-stocks','work-scratchpad-expanded','work-weather-expanded','work-ambient-sound','work-ambient-volume','work-ambient-expanded','work-ambient-playing','work-tools-layout','work-tools-order','work-tools-last','work-tools-tab','work-calculator-history','work-tools-string-length','work-tools-lorem-size','work-tools-server-access-draft','work-tools-ssh-draft','work-tools-theme-path-draft','work-tools-case-text','work-tools-ratio','work-tools-ratio-history','work-tools-color-limit','work-tools-colors','work-tools-dns-propagation-result','work-tools-dns-records-result','work-tools-dns-propagation-domain','work-tools-dns-propagation-type','work-tools-dns-propagation-empty','work-tools-dns-records-domain','work-tools-dns-records-type','work-tools-dns-records-empty'];
        foreach ($values as $key=>$value) {
            if (!in_array($key,$allowed,true) || !is_string($value) || strlen($value)>262144) settingsReply(['error'=>'Invalid setting key or value.'],422);
        }
        $db->beginTransaction();
        $query = $db->prepare($method==='POST' ? 'INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES (?,?)' : 'INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        foreach ($values as $key=>$value) $query->execute([$key,$value]);
        $db->commit();
    }
    $settings = $db->query('SELECT setting_key,setting_value FROM app_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    settingsReply(['settings'=>(object)$settings]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Shared settings: '.$e->getMessage());
    settingsReply(['error'=>'Shared settings are unavailable. Check MySQL and run the database migration.'],503);
}
