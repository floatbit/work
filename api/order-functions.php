<?php
function lockBoardOrder($db,$boardId) { $q=$db->prepare('SELECT id FROM boards WHERE id=? FOR UPDATE');$q->execute([$boardId]); }
// Caller owns the transaction. Return the new order for this one column.
function moveItemToTop($db, $id, $boardId, $type) {
    $q=$db->prepare('SELECT id,pinned FROM items WHERE board_id=? AND type=? AND deleted_at IS NULL ORDER BY pinned DESC,position,id FOR UPDATE');$q->execute([$boardId,$type]);
    $pinned=[];$regular=[];$targetPinned=false;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if((int)$row['id']===(int)$id){$targetPinned=(bool)$row['pinned'];continue;}
        if($row['pinned'])$pinned[]=(int)$row['id'];else $regular[]=(int)$row['id'];
    }
    if($targetPinned)array_unshift($pinned,(int)$id);else array_unshift($regular,(int)$id);
    $ids=array_merge($pinned,$regular);
    $q=$db->prepare('UPDATE items SET position=? WHERE id=? AND board_id=? AND type=?');
    foreach($ids as $position=>$itemId)$q->execute([$position,$itemId,$boardId,$type]);
    return $ids;
}
