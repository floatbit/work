<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function accessReply($data,$status=200){http_response_code($status);echo json_encode($data);exit;}
$method=$_SERVER['REQUEST_METHOD'];
if(!in_array($method,['GET','POST','PATCH','DELETE'],true)){header('Allow: GET, POST, PATCH, DELETE');accessReply(['error'=>'Method not allowed.'],405);}
if($method!=='GET'){
 if(stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)accessReply(['error'=>'JSON required.'],415);
 $origin=$_SERVER['HTTP_ORIGIN']??'';if($origin&&parse_url($origin,PHP_URL_HOST)!==explode(':',$_SERVER['HTTP_HOST'])[0])accessReply(['error'=>'Origin not allowed.'],403);
 $data=json_decode(file_get_contents('php://input'),true);if(!is_array($data))accessReply(['error'=>'Invalid JSON.'],400);
}
try{
 $c=require __DIR__.'/../config/database.php';$address=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];
 $db=new PDO('mysql:'.$address.';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 if($method==='GET')accessReply(['presets'=>$db->query('SELECT id,ssh_command,app_name,theme_name FROM server_access_presets ORDER BY app_name,theme_name,ssh_command,id')->fetchAll()]);
 if(in_array($method,['PATCH','DELETE'],true)){$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)accessReply(['error'=>'Invalid entry.'],422);}
 if($method==='DELETE'){$q=$db->prepare('DELETE FROM server_access_presets WHERE id=?');$q->execute([$id]);accessReply(['ok'=>true]);}
 foreach(['ssh_command','app_name','theme_name'] as $key)if(isset($data[$key])&&!is_string($data[$key]))accessReply(['error'=>'Invalid entry text.'],422);
 $ssh=trim($data['ssh_command']??'');$app=trim($data['app_name']??'');$theme=trim($data['theme_name']??'');
 if(mb_strlen($ssh)>4096||preg_match('/[\x00-\x08\x0A-\x1F\x7F]/u',$ssh))accessReply(['error'=>'Enter a single-line SSH command (up to 4096 characters).'],422);
 if(!$ssh&&!$app)accessReply(['error'=>'Enter an SSH command or app name.'],422);
 if($theme&&!$app)accessReply(['error'=>'Enter the app name for this theme.'],422);
 if($app){$theme=$theme?:$app;foreach([$app,$theme] as $name)if(in_array($name,['.','..'],true)||mb_strlen($name)>191||preg_match('~[\x00-\x1F\x7F/\\\\]~u',$name))accessReply(['error'=>'Use folder names without slashes or line breaks (up to 191 characters).'],422);}
 $hash=hash('sha256',$ssh."\0".$app."\0".$theme);
 if($method==='PATCH'){
  $q=$db->prepare('SELECT id FROM server_access_presets WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())accessReply(['error'=>'Entry no longer exists.'],404);
  $q=$db->prepare('UPDATE server_access_presets SET ssh_command=?,app_name=?,theme_name=?,entry_hash=? WHERE id=?');$q->execute([$ssh,$app,$theme,$hash,$id]);
 }else{$q=$db->prepare('INSERT INTO server_access_presets (ssh_command,app_name,theme_name,entry_hash) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');$q->execute([$ssh,$app,$theme,$hash]);$id=$db->lastInsertId();}
 $q=$db->prepare('SELECT id,ssh_command,app_name,theme_name FROM server_access_presets WHERE id=?');$q->execute([$id]);accessReply(['preset'=>$q->fetch()],$method==='POST'?201:200);
}catch(PDOException $e){if($e->getCode()==='23000')accessReply(['error'=>'That entry already exists. Delete the duplicate or edit this entry.'],409);error_log('Work server access: '.$e->getMessage());accessReply(['error'=>'Could not load or save server entries. Check the database connection.'],503);}
