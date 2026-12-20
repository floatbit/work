<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/time-functions.php';
function respondTime($body, $status=200) { http_response_code($status); echo json_encode($body); exit; }
function timeRow($row) {
    $row['id'] = (int)$row['id']; $row['due_ms'] = (int)$row['due_ms'];
    $row['days'] = json_decode($row['days'], true); $row['recurring'] = (bool)$row['recurring'];
    if ($row['kind'] === 'alarm' && $row['recurring']) $row['next_occurrence_ms'] = nextAlarmMs((int)$row['hour24'], (int)$row['minute'], $row['days'], $row['timezone'], max($row['due_ms'], (int)floor(microtime(true)*1000)));
    return $row;
}
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET','POST','PATCH','DELETE'], true)) { header('Allow: GET, POST, PATCH, DELETE'); respondTime(['error'=>'Method not allowed.'],405); }
if ($method !== 'GET') {
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) respondTime(['error'=>'JSON required.'],415);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin && parse_url($origin, PHP_URL_HOST) !== explode(':',$_SERVER['HTTP_HOST'])[0]) respondTime(['error'=>'Origin not allowed.'],403);
    $data = json_decode(file_get_contents('php://input'),true);
    if (!is_array($data)) respondTime(['error'=>'Invalid JSON.'],400);
}
try {
    $c=require __DIR__.'/../config/database.php';
    $address=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];
    $db=new PDO('mysql:'.$address.';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $now=(int)floor(microtime(true)*1000);
    if ($method==='GET') {
        $q=$db->prepare("UPDATE time_entries SET state='ringing' WHERE state='scheduled' AND due_ms <= ?"); $q->execute([$now]);
        respondTime(['entries'=>array_map('timeRow',$db->query('SELECT * FROM time_entries ORDER BY due_ms, id')->fetchAll()),'server_ms'=>$now]);
    }
    $id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT);
    if ($method==='DELETE') {
        if (!$id) respondTime(['error'=>'Invalid timer or alarm.'],422);
        $q=$db->prepare('DELETE FROM time_entries WHERE id=?');$q->execute([$id]);
        if (!$q->rowCount()) respondTime(['error'=>'Timer or alarm no longer exists.'],404);
        respondTime(['ok'=>true]);
    }
    if (($data['action'] ?? '')==='toggle') {
        if (!isset($data['enabled']) || !is_bool($data['enabled'])) respondTime(['error'=>'Choose on or off.'],422);
        $db->beginTransaction();
        $q=$db->prepare("SELECT * FROM time_entries WHERE id=? AND kind='alarm' FOR UPDATE");$q->execute([$id]);$row=$q->fetch();
        if (!$row) {$db->rollBack();respondTime(['error'=>'Alarm no longer exists.'],404);}
        $due=(int)$row['due_ms'];$state='disabled';
        if ($data['enabled']) {
            $due=nextAlarmMs((int)$row['hour24'],(int)$row['minute'],json_decode($row['days'],true),$row['timezone'],$now,!(bool)$row['recurring']);
            if (!$due) {$db->rollBack();respondTime(['error'=>'Could not calculate the next alarm time.'],422);}
            $state='scheduled';
        }
        $q=$db->prepare('UPDATE time_entries SET state=?,due_ms=? WHERE id=?');$q->execute([$state,$due,$id]);$db->commit();
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=?');$q->execute([$id]);respondTime(['entry'=>timeRow($q->fetch())]);
    }
    if (($data['action'] ?? '')==='restart') {
        $db->beginTransaction();
        $q=$db->prepare("SELECT * FROM time_entries WHERE id=? AND kind='timer' FOR UPDATE");$q->execute([$id]);$row=$q->fetch();
        if (!$row) {$db->rollBack();respondTime(['error'=>'Timer no longer exists.'],404);}
        $duration=(int)$row['duration_ms'];
        if ($duration<60000) {$db->rollBack();respondTime(['error'=>'This timer has no saved duration. Create a new timer.'],422);}
        $q=$db->prepare("UPDATE time_entries SET state='scheduled',due_ms=? WHERE id=?");$q->execute([$now+$duration,$id]);$db->commit();
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=?');$q->execute([$id]);respondTime(['entry'=>timeRow($q->fetch()),'server_ms'=>$now]);
    }
    if (($data['action'] ?? '')==='stop') {
        $db->beginTransaction();
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();
        if (!$row) {$db->rollBack();respondTime(['error'=>'Timer or alarm no longer exists.'],404);}
        if ($row['kind']==='timer') {
            $q=$db->prepare("UPDATE time_entries SET state='disabled' WHERE id=?");$q->execute([$id]);
        } elseif ($row['state']==='ringing' || ($row['state']==='scheduled' && (int)$row['due_ms'] <= $now)) {
            if ($row['kind']==='alarm' && $row['recurring']) {
                $next=nextAlarmMs((int)$row['hour24'],(int)$row['minute'],json_decode($row['days'],true),$row['timezone'],$now);
                $q=$db->prepare("UPDATE time_entries SET state='scheduled',due_ms=? WHERE id=?");$q->execute([$next,$id]);
            } else { $q=$db->prepare("UPDATE time_entries SET state='done' WHERE id=?");$q->execute([$id]); }
        }
        $db->commit();
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=?');$q->execute([$id]);respondTime(['entry'=>timeRow($q->fetch())]);
    }
    $editing=$method==='PATCH';$old=null;
    if($editing) {
        if(!$id) respondTime(['error'=>'Invalid timer or alarm.'],422);
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=?');$q->execute([$id]);$old=$q->fetch();
        if(!$old)respondTime(['error'=>'Timer or alarm no longer exists.'],404);
        if(($data['kind']??$old['kind'])!==$old['kind'])respondTime(['error'=>'Timer and alarm types cannot be changed.'],422);
        $data['kind']=$old['kind'];
    }
    $kind=$data['kind'] ?? '';
    $label=trim($data['label'] ?? '');
    $tz=$data['timezone'] ?? '';
    if (!in_array($tz,DateTimeZone::listIdentifiers(),true)) respondTime(['error'=>'Choose a valid timezone.'],422);
    if (mb_strlen($label)>100) respondTime(['error'=>'Keep the label under 100 characters.'],422);
    $hour=null;$minute=null;$recurring=false;$days=[];
    if ($kind==='timer') {
        $hours=filter_var($data['hours'] ?? null,FILTER_VALIDATE_INT);$minutes=filter_var($data['minutes'] ?? null,FILTER_VALIDATE_INT);
        if ($hours===false || $hours<0 || $hours>999 || $minutes===false || $minutes<0 || $minutes>59 || ($hours*60+$minutes)<1) respondTime(['error'=>'Set at least 1 minute (hours 0–999, minutes 0–59).'],422);
        $due=$now+($hours*60+$minutes)*60000;
    } elseif ($kind==='alarm') {
        $hour=filter_var($data['hour'] ?? null,FILTER_VALIDATE_INT);$minute=filter_var($data['minute'] ?? null,FILTER_VALIDATE_INT);
        $period=$data['period'] ?? '';
        if ($hour===false || $hour<1 || $hour>12 || $minute===false || $minute<0 || $minute>59 || !in_array($period,['AM','PM'],true)) respondTime(['error'=>'Enter an hour (1–12), minutes (0–59), and AM or PM.'],422);
        $hour=$hour%12+($period==='PM'?12:0);
        if (!isset($data['recurring']) || !is_bool($data['recurring'])) respondTime(['error'=>'Choose today or recurring.'],422);
        $recurring=$data['recurring'];
        if ($recurring) {
            $days=$data['days'] ?? [];
            if (!is_array($days) || !$days || count($days)>7) respondTime(['error'=>'Select at least one day.'],422);
            foreach ($days as $day) if (!is_int($day) || $day<0 || $day>6) respondTime(['error'=>'Invalid alarm day.'],422);
            $days=array_values(array_unique($days));sort($days);
        }
        $due=nextAlarmMs($hour,$minute,$days,$tz,$now,!$recurring);
        if (!$due) respondTime(['error'=>'Could not calculate the next alarm time.'],422);
    } else respondTime(['error'=>'Choose timer or alarm.'],422);
    $duration=$kind==='timer'?($hours*60+$minutes)*60000:null;
    if($editing) {
        $db->beginTransaction();
        $q=$db->prepare('SELECT * FROM time_entries WHERE id=? FOR UPDATE');$q->execute([$id]);$latest=$q->fetch();
        if(!$latest){$db->rollBack();respondTime(['error'=>'Timer or alarm no longer exists.'],404);}
        $wasOff=$latest['state']==='disabled'||($kind==='timer'&&$latest['state']==='done');
        $state=$wasOff?'disabled':'scheduled';
        // A label-only timer edit leaves the running countdown and ringing state intact.
        if($kind==='timer' && (int)$latest['duration_ms']===$duration){$due=(int)$latest['due_ms'];$state=$latest['state'];}
        $q=$db->prepare('UPDATE time_entries SET label=?,due_ms=?,state=?,hour24=?,minute=?,recurring=?,days=?,timezone=?,duration_ms=? WHERE id=?');
        $q->execute([$label,$due,$state,$hour,$minute,(int)$recurring,json_encode($days),$tz,$duration,$id]);$db->commit();
    } else {
        $q=$db->prepare('INSERT INTO time_entries (kind,label,due_ms,hour24,minute,recurring,days,timezone,duration_ms) VALUES (?,?,?,?,?,?,?,?,?)');
        $q->execute([$kind,$label,$due,$hour,$minute,(int)$recurring,json_encode($days),$tz,$duration]);$id=$db->lastInsertId();
    }
    $q=$db->prepare('SELECT * FROM time_entries WHERE id=?');$q->execute([$id]);respondTime(['entry'=>timeRow($q->fetch()),'server_ms'=>$now],$editing?200:201);
} catch(Throwable $e) { if(isset($db) && $db->inTransaction()) $db->rollBack();error_log('Time entries: '.$e->getMessage());respondTime(['error'=>'Could not save timers and alarms. Check the database connection.'],503); }
