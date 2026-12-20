<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function sshReply($data,$status=200){http_response_code($status);echo json_encode($data);exit;}
$method=$_SERVER['REQUEST_METHOD'];
if(!in_array($method,['GET','POST','DELETE'],true)){header('Allow: GET, POST, DELETE');sshReply(['error'=>'Method not allowed.'],405);}
if($method!=='GET'){
    if(stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)sshReply(['error'=>'JSON required.'],415);
    $origin=$_SERVER['HTTP_ORIGIN']??'';
    if($origin&&parse_url($origin,PHP_URL_HOST)!==explode(':',$_SERVER['HTTP_HOST'])[0])sshReply(['error'=>'Origin not allowed.'],403);
    $data=json_decode(file_get_contents('php://input'),true);
    if(!is_array($data))sshReply(['error'=>'Invalid JSON.'],400);
}
try{
    $c=require __DIR__.'/../config/database.php';
    $address=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];
    $db=new PDO('mysql:'.$address.';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if($method==='GET')sshReply(['presets'=>$db->query('SELECT id,command FROM ssh_command_presets ORDER BY command COLLATE utf8mb4_unicode_ci,id')->fetchAll()]);
    if($method==='DELETE'){
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<1)sshReply(['error'=>'Invalid preset.'],422);
        $q=$db->prepare('DELETE FROM ssh_command_presets WHERE id=?');$q->execute([$id]);
        sshReply(['ok'=>true]);
    }
    $command=is_string($data['command']??null)?trim($data['command']):'';
    if(!$command||mb_strlen($command)>4096||preg_match('/[\x00-\x08\x0A-\x1F\x7F]/u',$command))sshReply(['error'=>'Enter a single-line command (up to 4096 characters).'],422);
    $hash=hash('sha256',$command);
    $q=$db->prepare('INSERT INTO ssh_command_presets (command,command_hash) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');$q->execute([$command,$hash]);
    $q=$db->prepare('SELECT id,command FROM ssh_command_presets WHERE command_hash=?');$q->execute([$hash]);
    sshReply(['preset'=>$q->fetch()],201);
}catch(PDOException $e){error_log('Work SSH commands: '.$e->getMessage());sshReply(['error'=>'Could not load or save SSH commands. Check the database connection.'],503);}
