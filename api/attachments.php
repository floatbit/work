<?php
header('Cache-Control: no-store');
require __DIR__ . '/order-functions.php';
function imageReply($body,$status=200) { http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($body);exit; }
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','POST','DELETE'],true)) {header('Allow: GET, POST, DELETE');imageReply(['error'=>'Method not allowed.'],405);}
if($method!=='GET') {
    $origin=$_SERVER['HTTP_ORIGIN'] ?? '';
    if($origin && parse_url($origin,PHP_URL_HOST)!==explode(':',$_SERVER['HTTP_HOST'])[0]) imageReply(['error'=>'Origin not allowed.'],403);
    $contentType=$_SERVER['CONTENT_TYPE'] ?? '';
    if($method==='POST' && stripos($contentType,'multipart/form-data')!==0) imageReply(['error'=>'Choose an image file.'],415);
    if($method==='DELETE' && stripos($contentType,'application/json')!==0) imageReply(['error'=>'JSON required.'],415);
}
$board=filter_var($_GET['board'] ?? null,FILTER_VALIDATE_INT);$item=filter_var($_GET['item'] ?? null,FILTER_VALIDATE_INT);$id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT);
if(!$board || !$item) imageReply(['error'=>'Choose a card.'],422);
try {
    $c=require __DIR__.'/../config/database.php';$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];
    $db=new PDO('mysql:'.$a.';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    if($method!=='GET') {$db->beginTransaction();lockBoardOrder($db,$board);}
    $q=$db->prepare('SELECT type FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL'.($method!=='GET'?' FOR UPDATE':''));$q->execute([$item,$board]);$type=$q->fetchColumn();
    if(!$type) {if($db->inTransaction())$db->rollBack();imageReply(['error'=>'Card no longer exists on this board.'],404);}
    if(!in_array($type,['todo','note'],true)) {if($db->inTransaction())$db->rollBack();imageReply(['error'=>'Images can be attached to to-dos and notes.'],422);}
    if($method==='GET') {
        $q=$db->prepare('SELECT * FROM attachments WHERE id=? AND item_id=?');$q->execute([$id,$item]);$image=$q->fetch();
        if(!$image) imageReply(['error'=>'Image no longer exists.'],404);
        header('Content-Type: '.$image['mime']);header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="image-'.$image['id'].'"');header('Content-Length: '.$image['bytes']);echo $image['image'];exit;
    }
    if($method==='DELETE') {
        $q=$db->prepare('DELETE FROM attachments WHERE id=? AND item_id=?');$q->execute([$id,$item]);
        if(!$q->rowCount()){$db->rollBack();imageReply(['error'=>'Image no longer exists.'],404);}
        $order=$type==='note'?moveItemToTop($db,$item,$board,$type):null;$db->commit();
        imageReply(['ok'=>true,'order'=>$order]);
    }
    $file=$_FILES['image'] ?? null;
    if(!$file || is_array($file['error']) || $file['error']!==UPLOAD_ERR_OK) { $db->rollBack();imageReply(['error'=>'Could not upload the image. The server file limit is '.ini_get('upload_max_filesize').'.'],413); }
    if($file['size']>10*1024*1024) {$db->rollBack();imageReply(['error'=>'Images must be 10 MB or smaller.'],413);}
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$info=@getimagesize($file['tmp_name']);
    if(!in_array($mime,['image/jpeg','image/png','image/gif','image/webp','image/avif'],true) || !$info || $info[0]*$info[1]>40000000) {$db->rollBack();imageReply(['error'=>'Choose a PNG, JPEG, GIF, WebP, or AVIF image up to 40 megapixels.'],422);}
    $q=$db->prepare('SELECT COUNT(*) FROM attachments WHERE item_id=?');$q->execute([$item]);
    if((int)$q->fetchColumn()>=20) {$db->rollBack();imageReply(['error'=>'This card already has 20 images.'],422);}
    $name=mb_substr(basename($file['name']),0,255);
    $q=$db->prepare('INSERT INTO attachments (item_id,name,mime,bytes,width,height,image) VALUES (?,?,?,?,?,?,?)');
    $q->execute([$item,$name,$mime,$file['size'],$info[0],$info[1],file_get_contents($file['tmp_name'])]);$id=(int)$db->lastInsertId();$order=$type==='note'?moveItemToTop($db,$item,$board,$type):null;$db->commit();
    imageReply(['attachment'=>['id'=>$id,'name'=>$name,'mime'=>$mime,'bytes'=>(int)$file['size'],'width'=>$info[0],'height'=>$info[1]],'order'=>$order],201);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Image attachment: '.$e->getMessage());imageReply(['error'=>'Could not save the image. Please try again.'],503);}
