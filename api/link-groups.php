<?php
// Link groups retain each individual item's identity, tags, pin and Trash history.
if (in_array($data['action'] ?? '', ['link-group','link-ungroup','link-group-name','link-group-collapse'], true)) {
    if ($method!=='POST') reply(['error'=>'Use POST for link groups.'],405);
    $sourceId=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
    if (!$sourceId) reply(['error'=>'Invalid link.'],422);
    $db->beginTransaction();lockBoardOrder($db,$boardId);
    $q=$db->prepare("SELECT * FROM items WHERE id=? AND board_id=? AND type='link' AND deleted_at IS NULL FOR UPDATE");
    $q->execute([$sourceId,$boardId]);$source=$q->fetch();
    if (!$source) {$db->rollBack();reply(['error'=>'Link no longer exists on this board.'],404);}
    $action=$data['action'];
    if ($action==='link-group') {
        $targetId=filter_var($data['target']??null,FILTER_VALIDATE_INT);
        if (!$targetId || $targetId===$sourceId) {$db->rollBack();reply(['error'=>'Choose another link.'],422);}
        $q->execute([$targetId,$boardId]);$target=$q->fetch();
        if (!$target) {$db->rollBack();reply(['error'=>'Target link no longer exists on this board.'],404);}
        $key=$target['link_group'] ?: bin2hex(random_bytes(16));
        $name=$target['link_group_name'] ?: 'New group';
        $q=$db->prepare('UPDATE items SET link_group=?,link_group_name=?,link_group_collapsed=? WHERE board_id=? AND id IN (?,?)');
        $q->execute([$key,$name,(int)$target['link_group_collapsed'],$boardId,$sourceId,$targetId]);
    } elseif ($action==='link-ungroup') {
        $q=$db->prepare('UPDATE items SET link_group=NULL,link_group_name=NULL,link_group_collapsed=0 WHERE id=? AND board_id=?');$q->execute([$sourceId,$boardId]);
    } else {
        if (!$source['link_group']) {$db->rollBack();reply(['error'=>'This link is no longer in a group.'],409);}
        if ($action==='link-group-name') {
            $name=is_string($data['name']??null)?trim($data['name']):'';
            if (!$name || mb_strlen($name)>100) {$db->rollBack();reply(['error'=>'Give your group a name (up to 100 characters).'],422);}
            $q=$db->prepare('UPDATE items SET link_group_name=? WHERE board_id=? AND link_group=?');$q->execute([$name,$boardId,$source['link_group']]);
        } else {
            if (!is_bool($data['collapsed']??null)) {$db->rollBack();reply(['error'=>'Invalid collapsed setting.'],422);}
            $q=$db->prepare('UPDATE items SET link_group_collapsed=? WHERE board_id=? AND link_group=?');$q->execute([(int)$data['collapsed'],$boardId,$source['link_group']]);
        }
    }
    $q=$db->prepare("SELECT * FROM items WHERE board_id=? AND type='link' AND deleted_at IS NULL ORDER BY pinned DESC,position,id");$q->execute([$boardId]);$links=$q->fetchAll();
    $db->commit();reply(['items'=>array_map('itemWithTags',$links),'group'=>$key??$source['link_group']]);
}
