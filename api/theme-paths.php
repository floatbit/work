<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function pathReply($data,$status=200){http_response_code($status);echo json_encode($data);exit;}
$method=$_SERVER['REQUEST_METHOD'];
if(!in_array($method,['GET','POST','DELETE'],true)){header('Allow: GET, POST, DELETE');pathReply(['error'=>'Method not allowed.'],405);}
if($method!=='GET'){
    if(stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)pathReply(['error'=>'JSON required.'],415);
    $origin=$_SERVER['HTTP_ORIGIN']??'';
    if($origin&&parse_url($origin,PHP_URL_HOST)!==explode(':',$_SERVER['HTTP_HOST'])[0])pathReply(['error'=>'Origin not allowed.'],403);
    $data=json_decode(file_get_contents('php://input'),true);
    if(!is_array($data))pathReply(['error'=>'Invalid JSON.'],400);
}
try{
    $c=require __DIR__.'/../config/database.php';
    $address=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];
    $db=new PDO('mysql:'.$address.';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if($method==='GET')pathReply(['presets'=>$db->query('SELECT id,app_name,theme_name FROM theme_path_presets ORDER BY app_name COLLATE utf8mb4_unicode_ci,theme_name COLLATE utf8mb4_unicode_ci,id')->fetchAll()]);
    if($method==='DELETE'){
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<1)pathReply(['error'=>'Invalid preset.'],422);
        $q=$db->prepare('DELETE FROM theme_path_presets WHERE id=?');$q->execute([$id]);
        pathReply(['ok'=>true]);
    }
    $names=[];
    foreach(['app_name','theme_name'] as $key){
        $value=is_string($data[$key]??null)?trim($data[$key]):'';
        if($key==='theme_name'&&$value===''&&(!isset($data[$key])||is_string($data[$key])))$value=$names[0];
        if(!$value||in_array($value,['.','..'],true)||mb_strlen($value)>191||preg_match('~[\x00-\x1F\x7F/\\\\]~u',$value))pathReply(['error'=>'Enter app and theme folder names (up to 191 characters each), without slashes or line breaks.'],422);
        $names[]=$value;
    }
    // A pair is a preset: concurrent saves reuse the same row, without losing other presets.
    $q=$db->prepare('INSERT INTO theme_path_presets (app_name,theme_name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');$q->execute($names);
    $q=$db->prepare('SELECT id,app_name,theme_name FROM theme_path_presets WHERE app_name=? AND theme_name=?');$q->execute($names);
    pathReply(['preset'=>$q->fetch()],201);
}catch(PDOException $e){error_log('Work theme paths: '.$e->getMessage());pathReply(['error'=>'Could not load or save theme paths. Check the database connection.'],503);}
