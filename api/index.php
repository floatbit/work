<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/order-functions.php';
function reply($data, $status = 200) { http_response_code($status); echo json_encode($data); exit; }
function itemWithTags($item) {
    global $db;
    $item['checklist'] = json_decode($item['checklist'] ?? '[]', true) ?: [];
    unset($item['undo_token'], $item['deleted_at']);
    $item['tags'] = json_decode($item['tags'] ?? '[]', true) ?: [];
    $q=$db->prepare('SELECT id,name,mime,bytes,width,height FROM attachments WHERE item_id=? ORDER BY id');$q->execute([$item['id']]);
    $item['attachments']=$q->fetchAll();return $item;
}
function recentTags($db) {
    $q = $db->query('SELECT name FROM global_tags ORDER BY last_used_at DESC, id DESC');
    return $q->fetchAll(PDO::FETCH_COLUMN);
}
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) { header('Allow: GET, POST, PATCH, DELETE'); reply(['error' => 'Method not allowed.'], 405); }
if ($method !== 'GET') {
    // JSON requests and same-origin checks prevent cross-site form mutations.
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) reply(['error' => 'JSON required.'], 415);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin && parse_url($origin, PHP_URL_HOST) !== explode(':', $_SERVER['HTTP_HOST'])[0]) reply(['error' => 'Origin not allowed.'], 403);
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) reply(['error' => 'Invalid JSON.'], 400);
}
try {
    $cfg = require __DIR__ . '/../config/database.php';
    $address = $cfg['socket'] ? 'unix_socket=' . $cfg['socket'] : 'host=' . $cfg['host'] . ';port=' . $cfg['port'];
    $db = new PDO('mysql:' . $address . ';dbname=' . $cfg['database'] . ';charset=utf8mb4', $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if (($_GET['resource'] ?? '') === 'scratchpad') {
        if ($method === 'GET') reply($db->query('SELECT content,version FROM scratchpad WHERE id=1')->fetch());
        if ($method !== 'PATCH') reply(['error'=>'Method not allowed.'],405);
        if (!is_string($data['content']??null) || strlen($data['content'])>200000) reply(['error'=>'Keep your scratchpad under 200 KB.'],422);
        $q=$db->prepare('UPDATE scratchpad SET content=?,version=version+1 WHERE id=1 AND version=?');$q->execute([$data['content'],(int)($data['version']??-1)]);
        if(!$q->rowCount())reply(['error'=>'Scratchpad changed in another tab. Copy your text, then reopen the scratchpad to load the latest version.'],409);
        reply(['version'=>(int)$data['version']+1]);
    }
    if (($_GET['resource'] ?? '') === 'boards') {
        if ($method === 'GET') reply(['boards' => $db->query("SELECT b.*, (SELECT COUNT(*) FROM items i WHERE i.board_id=b.id AND i.type='todo' AND i.completed=0 AND i.deleted_at IS NULL) AS todo_count FROM boards b ORDER BY b.id")->fetchAll()]);
        if ($method !== 'POST') reply(['error' => 'Method not allowed.'], 405);
        $name = trim($data['name'] ?? '');
        if (!$name || mb_strlen($name) > 100) reply(['error' => 'Give your board a name (up to 100 characters).'], 422);
        $query = $db->prepare('INSERT INTO boards (name) VALUES (?)'); $query->execute([$name]);
        reply(['board' => ['id' => (int)$db->lastInsertId(), 'name' => $name]], 201);
    }
    $trashResource=($_GET['resource']??'')==='trash';
    if ($trashResource && $method==='GET') {
        $scope=filter_var($_GET['board']??0,FILTER_VALIDATE_INT);
        if ($scope===false || $scope<0) reply(['error'=>'Invalid board.'],422);
        $db->exec('DELETE FROM items WHERE deleted_at<NOW()-INTERVAL 30 DAY');
        $sql='SELECT i.*,b.name AS board_name,UNIX_TIMESTAMP(i.deleted_at)*1000 AS deleted_ms,UNIX_TIMESTAMP(i.deleted_at+INTERVAL 30 DAY)*1000 AS expires_ms FROM items i JOIN boards b ON b.id=i.board_id WHERE i.deleted_at IS NOT NULL AND i.deleted_at>=NOW()-INTERVAL 30 DAY';
        $query=$db->prepare($sql.($scope?' AND i.board_id=?':'').' ORDER BY b.id,i.deleted_at DESC,i.id DESC');
        $query->execute($scope?[$scope]:[]);
        reply(['items'=>array_map('itemWithTags',$query->fetchAll())]);
    }
    if ($trashResource && ($method!=='POST'||($data['action']??'')!=='restore')) reply(['error'=>'Use POST to restore an item from Trash.'],405);
    $boardId = filter_var($_GET['board'] ?? 1, FILTER_VALIDATE_INT);
    if (!$boardId || $boardId < 1) reply(['error' => 'Invalid board.'], 422);
    $query = $db->prepare('SELECT id FROM boards WHERE id = ?'); $query->execute([$boardId]);
    if (!$query->fetchColumn()) reply(['error' => 'Board no longer exists.'], 404);
    if ($method === 'GET') {
        $query = $db->prepare('SELECT * FROM items WHERE board_id = ? AND deleted_at IS NULL ORDER BY type, pinned DESC, position, id'); $query->execute([$boardId]);
        reply(['items' => array_map('itemWithTags', $query->fetchAll()), 'recent_tags' => recentTags($db)]);
    }
    require __DIR__ . '/link-groups.php';
    if (($data['action'] ?? '') === 'restore') {
        if($method!=='POST')reply(['error'=>'Use POST to restore.'],405);
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if (!$id) reply(['error'=>'Invalid item.'],422);
        if (!$trashResource && !is_string($data['token']??null)) reply(['error'=>'Invalid recovery token.'],422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare('UPDATE items SET deleted_at=NULL,undo_token=NULL WHERE id=? AND board_id=? AND deleted_at IS NOT NULL AND deleted_at>=NOW()-INTERVAL 30 DAY'.($trashResource?'':' AND undo_token=?'));
        $args=[$id,$boardId];if(!$trashResource)$args[]=$data['token'];$q->execute($args);
        if(!$q->rowCount()){$db->rollBack();reply(['error'=>'This item was already restored or its 30-day recovery period has expired.'],404);}
        $db->commit();
        $q=$db->prepare('SELECT * FROM items WHERE id=? AND board_id=?');$q->execute([$id,$boardId]);reply(['item'=>itemWithTags($q->fetch())]);
    }
    if (($data['action'] ?? '') === 'pin') {
        if($method!=='POST')reply(['error'=>'Use POST to pin a card.'],405);
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if(!isset($data['pinned'])||!is_bool($data['pinned']))reply(['error'=>'Choose pinned or unpinned.'],422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare('SELECT type FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL FOR UPDATE');$q->execute([$id,$boardId]);$type=$q->fetchColumn();
        if(!$type){$db->rollBack();reply(['error'=>'Card no longer exists on this board.'],404);}
        $q=$db->prepare('UPDATE items SET pinned=? WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([(int)$data['pinned'],$id,$boardId]);
        $order=moveItemToTop($db,$id,$boardId,$type);$db->commit();
        $q=$db->prepare('SELECT * FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([$id,$boardId]);reply(['item'=>itemWithTags($q->fetch()),'order'=>$order]);
    }
    if (($data['action'] ?? '') === 'markdown-task') {
        if ($method!=='POST') reply(['error'=>'Use POST to update a checkbox.'],405);
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        $line=$data['line']??null;
        if (!$id||!is_int($line)||$line<0||!is_bool($data['checked']??null)||!is_string($data['expected_content']??null)) reply(['error'=>'Invalid checkbox change.'],422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare("SELECT * FROM items WHERE id=? AND board_id=? AND type IN ('todo','note') AND deleted_at IS NULL FOR UPDATE");$q->execute([$id,$boardId]);$item=$q->fetch();
        if (!$item) {$db->rollBack();reply(['error'=>'Card no longer exists on this board.'],404);}
        if ($item['content']!==$data['expected_content']) {$db->rollBack();reply(['error'=>'This description changed in another window. Refresh the board before changing its checkboxes.'],409);}
        $lines=explode("\n",$item['content']);
        $pattern='/^((?:[\t ]*>[\t ]?)*[\t ]*(?:(?:[-+*]|\d+[.)])[\t ]+)?\[)([ xX]?)(\])/';
        if (!isset($lines[$line])||!preg_match($pattern,$lines[$line])) {$db->rollBack();reply(['error'=>'Checkbox no longer exists. Refresh the board.'],422);}
        $lines[$line]=preg_replace_callback($pattern,fn($m)=>$m[1].($data['checked']?'x':' ').$m[3],$lines[$line],1);
        $q=$db->prepare('UPDATE items SET content=? WHERE id=? AND board_id=?');$q->execute([implode("\n",$lines),$id,$boardId]);
        $q=$db->prepare('SELECT * FROM items WHERE id=? AND board_id=?');$q->execute([$id,$boardId]);$item=$q->fetch();$db->commit();
        reply(['item'=>itemWithTags($item)]);
    }
    if (($data['action'] ?? '') === 'archive') {
        if ($method !== 'POST') reply(['error'=>'Use POST to archive a note.'],405);
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if (!isset($data['archived']) || !is_bool($data['archived'])) reply(['error'=>'Choose archived or active.'],422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare('SELECT type FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL FOR UPDATE');$q->execute([$id,$boardId]);
        if ($q->fetchColumn() !== 'note') {$db->rollBack();reply(['error'=>'Only notes can be archived.'],422);}
        $q=$db->prepare('UPDATE items SET archived=? WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([(int)$data['archived'],$id,$boardId]);
        $order=moveItemToTop($db,$id,$boardId,'note');$db->commit();
        $q=$db->prepare('SELECT * FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([$id,$boardId]);
        reply(['item'=>itemWithTags($q->fetch()),'order'=>$order]);
    }
    if (($data['action'] ?? '') === 'move') {
        if($method!=='POST')reply(['error'=>'Use POST to move a card.'],405);
        $id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT);$target=$data['target_type']??'';
        if(!in_array($target,['todo','note'],true))reply(['error'=>'Move cards between To-dos and Notes.'],422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare('SELECT type FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL FOR UPDATE');$q->execute([$id,$boardId]);$source=$q->fetchColumn();
        if(!$source){$db->rollBack();reply(['error'=>'Card no longer exists on this board.'],404);}
        if(!in_array($source,['todo','note'],true)){$db->rollBack();reply(['error'=>'Links must stay in the Links column.'],422);}
        $q=$db->prepare('UPDATE items SET type=?,completed=0,archived=0 WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([$target,$id,$boardId]);
        $order=moveItemToTop($db,$id,$boardId,$target);$db->commit();
        $q=$db->prepare('SELECT * FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL');$q->execute([$id,$boardId]);
        reply(['item'=>itemWithTags($q->fetch()),'order'=>$order]);
    }
    if (($data['action'] ?? '') === 'float') {
        if ($method !== 'POST') reply(['error'=>'Use POST to update link order.'],405);
        $id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $q=$db->prepare('SELECT type,link_group FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL FOR UPDATE');$q->execute([$id,$boardId]);$link=$q->fetch();$type=$link['type']??null;
        if($type!=='link') {$db->rollBack();reply(['error'=>'Link no longer exists on this board.'],404);}
        if(!empty($link['link_group'])){$q=$db->prepare("SELECT id FROM items WHERE board_id=? AND type='link' AND deleted_at IS NULL ORDER BY pinned DESC,position,id");$q->execute([$boardId]);$order=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}else{$order=moveItemToTop($db,$id,$boardId,$type);}$db->commit();reply(['order'=>$order]);
    }
    if (($data['action'] ?? '') === 'reorder') {
        if ($method !== 'POST') reply(['error' => 'Use POST to reorder.'], 405);
        $type = $data['type'] ?? '';
        $ids = $data['ids'] ?? null;
        if (!in_array($type, ['todo', 'note', 'link'], true) || !is_array($ids) || count($ids) !== count(array_unique($ids))) reply(['error' => 'Invalid order.'], 422);
        $db->beginTransaction();lockBoardOrder($db,$boardId);
        $query = $db->prepare('SELECT id,pinned FROM items WHERE type = ? AND board_id = ? AND deleted_at IS NULL ORDER BY id FOR UPDATE'); $query->execute([$type, $boardId]);
        $rows=$query->fetchAll();$existing=array_map('intval',array_column($rows,'id'));$pinStates=array_column($rows,'pinned','id');
        $supplied = array_map('intval', $ids); sort($supplied);
        if ($existing !== $supplied) { $db->rollBack(); reply(['error' => 'The board changed. Refresh and try again.'], 409); }
        $unpinnedSeen=false;foreach($ids as $itemId){if(empty($pinStates[(int)$itemId]))$unpinnedSeen=true;elseif($unpinnedSeen){$db->rollBack();reply(['error'=>'Pinned cards must stay above unpinned cards.'],422);}}
        $query = $db->prepare('UPDATE items SET position = ? WHERE id = ? AND type = ? AND board_id = ?');
        foreach ($ids as $position => $id) $query->execute([$position, (int)$id, $type, $boardId]);
        $db->commit(); reply(['ok' => true]);
    }
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($method === 'DELETE') {
        if (!$id) reply(['error' => 'Invalid item.'], 422);
        $token=bin2hex(random_bytes(32));
        $db->exec('DELETE FROM items WHERE deleted_at<NOW()-INTERVAL 30 DAY');
        $query = $db->prepare('UPDATE items SET deleted_at=NOW(),undo_token=? WHERE id = ? AND board_id = ? AND deleted_at IS NULL'); $query->execute([$token,$id, $boardId]);
        if (!$query->rowCount()) reply(['error' => 'Item no longer exists.'], 404);
        reply(['ok' => true,'token'=>$token]);
    }
    if ($method === 'PATCH') {
        $query = $db->prepare('SELECT * FROM items WHERE id = ? AND board_id = ? AND deleted_at IS NULL'); $query->execute([$id, $boardId]); $old = $query->fetch();
        if (!$old) reply(['error' => 'Item no longer exists.'], 404);
        if (isset($data['type']) && $data['type'] !== $old['type']) reply(['error' => 'Cards must stay in their column.'], 422);
        if (isset($data['board_id']) && (int)$data['board_id'] !== $boardId) reply(['error' => 'Cards must stay on their board.'], 422);
        $data = array_replace(itemWithTags($old), $data);
    }
    $type = $data['type'] ?? '';
    $title = trim($data['title'] ?? ''); $content = trim($data['content'] ?? '');
    $linkKind=$type==='link'?($data['link_kind']??'url'):'url';
    if (!in_array($linkKind,['url','snippet'],true)) reply(['error'=>'Choose a link or snippet.'],422);
    if ($linkKind==='snippet') {
        $content=$data['content']??'';
        if (!is_string($content)||!trim($content)||mb_strlen($content)>4096) reply(['error'=>'Enter a snippet (up to 4096 characters).'],422);
    }
    $url = $type === 'link' && $linkKind==='url' ? trim($data['url'] ?? '') : null;
    $due = $type === 'todo' ? ($data['due_date'] ?? null) : null; $due = $due ?: null;
    if (!in_array($type, ['todo', 'note', 'link'], true) || !$title || mb_strlen($title) > 255 || strlen($content) > 60000) reply(['error' => 'Add a title (up to 255 characters) and keep text under 60 KB.'], 422);
    if ($type === 'link' && $linkKind==='url' && (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))) reply(['error' => 'Enter a valid http or https URL.'], 422);
    if ($due && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || date('Y-m-d', strtotime($due)) !== $due)) reply(['error' => 'Enter a valid due date.'], 422);
    $tags = $data['tags'] ?? [];
    if (!is_array($tags) || count($tags) > 20) reply(['error' => 'Use up to 20 tags per card.'], 422);
    $normalized = [];
    foreach ($tags as $tag) {
        if (!is_string($tag) || !trim($tag) || mb_strlen(trim($tag)) > 40) reply(['error' => 'Tags must have between 1 and 40 characters.'], 422);
        $tag = trim($tag); $normalized[mb_strtolower($tag)] = $tag;
    }
    $tags = array_values($normalized);
    // Reuse the saved spelling of existing tags so suggestions and filters agree.
    $lookup = $db->prepare('SELECT name FROM global_tags WHERE name=?');
    foreach ($tags as &$tag) { $lookup->execute([$tag]); $tag = $lookup->fetchColumn() ?: $tag; } unset($tag);
    $checklist=$data['checklist']??[];
    if(!is_array($checklist)||count($checklist)>100)reply(['error'=>'Use up to 100 checklist steps.'],422);
    foreach($checklist as &$step){
        if(!is_array($step)||!is_string($step['text']??null)||mb_strlen($step['text'])>500)reply(['error'=>'Checklist steps must be text under 500 characters.'],422);
        $step=['text'=>trim($step['text']),'done'=>!empty($step['done'])];
    }unset($step);
    $checklist=array_values(array_filter($checklist,fn($step)=>$step['text']!==''));
    $values = [$title, $content, $url, $type === 'todo' && !empty($data['completed']) ? 1 : 0, $due, json_encode($tags),json_encode($checklist),$linkKind];
    $db->beginTransaction();lockBoardOrder($db,$boardId);
    if ($method === 'POST') {
        $query = $db->prepare('SELECT position FROM items WHERE type = ? AND board_id = ? AND deleted_at IS NULL ORDER BY position DESC LIMIT 1 FOR UPDATE'); $query->execute([$type, $boardId]); $last = $query->fetchColumn();
        $query = $db->prepare('INSERT INTO items (title, content, url, completed, due_date, tags, checklist, link_kind, type, position, board_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $query->execute(array_merge($values, [$type, $last === false ? 0 : (int)$last + 1, $boardId])); $id = $db->lastInsertId();
    } else {
        $query = $db->prepare('UPDATE items SET title=?, content=?, url=?, completed=?, due_date=?, tags=?, checklist=?, link_kind=? WHERE id=? AND board_id=? AND deleted_at IS NULL'); $query->execute(array_merge($values, [$id, $boardId]));
    }
    if ($type==='link' && array_key_exists('link_group',$data)) {
        $key=$data['link_group'];
        if ($key!==null && (!is_string($key)||strlen($key)>40)) {$db->rollBack();reply(['error'=>'Invalid group.'],422);}
        if ($key) {
            $g=$db->prepare("SELECT link_group_name FROM items WHERE board_id=? AND link_group=? AND type='link' AND deleted_at IS NULL LIMIT 1 FOR UPDATE");$g->execute([$boardId,$key]);$name=$g->fetchColumn();
            if ($name===false) {$db->rollBack();reply(['error'=>'Group no longer exists on this board.'],409);}
        }
        $g=$db->prepare('UPDATE items SET link_group=?,link_group_name=? WHERE id=? AND board_id=?');$g->execute([$key?:null,$key?$name:null,$id,$boardId]);
    }
    if (in_array($type, ['todo', 'note', 'link'], true)) {
        $tagQuery = $db->prepare('INSERT INTO global_tags (name, last_used_at) VALUES (?, CURRENT_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE last_used_at=CURRENT_TIMESTAMP(6)');
        foreach ($tags as $tag) $tagQuery->execute([$tag]);
    }
    if($type==='note' && $method==='POST') moveItemToTop($db,$id,$boardId,$type);
    $db->commit();
    $query = $db->prepare('SELECT * FROM items WHERE id=? AND board_id=? AND deleted_at IS NULL'); $query->execute([$id, $boardId]); $savedItem=itemWithTags($query->fetch());
    $orderQuery=$db->prepare('SELECT id FROM items WHERE board_id=? AND type=? AND deleted_at IS NULL ORDER BY pinned DESC,position,id');$orderQuery->execute([$boardId,$type]);
    reply(['item' => $savedItem, 'recent_tags' => recentTags($db), 'order'=>array_map('intval',$orderQuery->fetchAll(PDO::FETCH_COLUMN))], $method === 'POST' ? 201 : 200);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Work database: ' . $e->getMessage());
    reply(['error' => 'Cannot reach the board database. Check MySQL, database/schema.sql, and your local database configuration.'], 503);
} catch (Throwable $e) { error_log($e->getMessage()); reply(['error' => 'Something went wrong. Please try again.'], 500); }
