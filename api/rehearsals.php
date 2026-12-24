<?php
require_once 'config.php';
$method=$_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
if($method==='OPTIONS') exit;
$me=require_auth();

if($method==='GET'){
    $proben=db()->query("
        SELECT r.*,
            SUM(CASE WHEN rv.status='yes'   THEN 1 ELSE 0 END) as count_yes,
            SUM(CASE WHEN rv.status='maybe' THEN 1 ELSE 0 END) as count_maybe,
            SUM(CASE WHEN rv.status='no'    THEN 1 ELSE 0 END) as count_no
        FROM rehearsals r LEFT JOIN rsvp rv ON rv.rehearsal_id=r.id
        GROUP BY r.id ORDER BY r.date ASC
    ")->fetchAll();

    // My RSVP
    $stmt=db()->prepare("SELECT rehearsal_id,status FROM rsvp WHERE user_id=?");
    $stmt->execute([$me['id']]);
    $myRsvp=[];
    foreach($stmt->fetchAll() as $row) $myRsvp[$row['rehearsal_id']]=$row['status'];

    // Voice counts for ALL users (yes + maybe), full name as key
    $voiceYes=[]; $voiceMaybe=[];
    $vcRows=db()->query("SELECT rv.rehearsal_id,rv.status,u.voice FROM rsvp rv JOIN users u ON u.id=rv.user_id")->fetchAll();
    foreach($vcRows as $row){
        if($row['status']==='yes')   $voiceYes[$row['rehearsal_id']][$row['voice']]=($voiceYes[$row['rehearsal_id']][$row['voice']]??0)+1;
        if($row['status']==='maybe') $voiceMaybe[$row['rehearsal_id']][$row['voice']]=($voiceMaybe[$row['rehearsal_id']][$row['voice']]??0)+1;
    }

    // Full RSVP map for admin
    $allRsvp=[];
    if($me['role']==='admin'){
        $rows=db()->query("SELECT rv.rehearsal_id,rv.user_id,rv.status FROM rsvp rv")->fetchAll();
        foreach($rows as $row) $allRsvp[$row['rehearsal_id']][$row['user_id']]=$row['status'];
    }

    foreach($proben as &$p){
        $p['my_rsvp']=$myRsvp[$p['id']]??null;
        $p['rsvp_map']=$allRsvp[$p['id']]??[];
        $p['voice_counts']=$voiceYes[$p['id']]??[];
        $p['voice_counts_yes']=$voiceYes[$p['id']]??[];
        $p['voice_counts_maybe']=$voiceMaybe[$p['id']]??[];
        $p['count_yes']=(int)$p['count_yes'];
        $p['count_maybe']=(int)$p['count_maybe'];
        $p['count_no']=(int)$p['count_no'];
    }

    // Attendance
    $total=(int)db()->query("SELECT COUNT(*) as c FROM rehearsals")->fetch()['c'];
    $att=db()->prepare("SELECT COUNT(*) as c FROM rsvp rv JOIN rehearsals r ON r.id=rv.rehearsal_id WHERE rv.user_id=? AND rv.status='yes'");
    $att->execute([$me['id']]); $attended=(int)$att->fetch()['c'];
    $pct=$total>0?round($attended/$total*100):null;

    json_response(['rehearsals'=>$proben,'attendance'=>['total'=>$total,'attended'=>$attended,'pct'=>$pct]]);
}

if($method==='POST'){
    $d=body();
    if(isset($d['rsvp'])){
        $rid=(int)$d['rehearsal_id']; $status=$d['rsvp'];
        if(!in_array($status,['yes','maybe','no',''])) json_response(['error'=>'Ungültig'],400);
        if($status==='') db()->prepare("DELETE FROM rsvp WHERE user_id=? AND rehearsal_id=?")->execute([$me['id'],$rid]);
        else db()->prepare("INSERT INTO rsvp (user_id,rehearsal_id,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status=?")->execute([$me['id'],$rid,$status,$status]);
        json_response(['ok'=>true]);
    }
    require_admin();

    // Batch-Import: {"import":[{title,date,time,time_to,location},...]}
    if(isset($d['import'])&&is_array($d['import'])){
        $created=0;$updated=0;$skipped=[];
        $pdo=db();
        $sel=$pdo->prepare("SELECT id FROM rehearsals WHERE title=? AND date=?");
        $ins=$pdo->prepare("INSERT INTO rehearsals (title,date,time,time_to,location) VALUES (?,?,?,?,?)");
        $upd=$pdo->prepare("UPDATE rehearsals SET time=?,time_to=?,location=? WHERE id=?");
        $pdo->beginTransaction();
        try{
            foreach($d['import'] as $i=>$r){
                $title=trim((string)($r['title']??''));
                $date=trim((string)($r['date']??''));
                $okDate=preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$date,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
                if($title===''||!$okDate){$skipped[]=$i+1;continue;}
                $time=(!empty($r['time'])&&preg_match('/^\d{1,2}:\d{2}/',$r['time']))?$r['time']:'19:30';
                $to=(!empty($r['time_to'])&&preg_match('/^\d{1,2}:\d{2}/',$r['time_to']))?$r['time_to']:null;
                $loc=!empty($r['location'])?$r['location']:DEFAULT_LOCATION;
                $sel->execute([$title,$date]);
                $ex=$sel->fetch();
                if($ex){$upd->execute([$time,$to,$loc,$ex['id']]);$updated++;}
                else{$ins->execute([$title,$date,$time,$to,$loc]);$created++;}
            }
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            json_response(['error'=>'Import fehlgeschlagen: '.$e->getMessage()],500);
        }
        json_response(['ok'=>true,'created'=>$created,'updated'=>$updated,'skipped'=>$skipped]);
    }

    if(empty($d['title'])||empty($d['date'])) json_response(['error'=>'Titel und Datum erforderlich'],400);
    $loc=!empty($d['location'])?$d['location']:DEFAULT_LOCATION;
    try{
        $stmt=db()->prepare("INSERT INTO rehearsals (title,date,time,time_to,location) VALUES (?,?,?,?,?)");
        $stmt->execute([$d['title'],$d['date'],$d['time']??'19:30',$d['time_to']??null,$loc]);
    }catch(PDOException $e){
        if(($e->errorInfo[1]??0)==1062) json_response(['error'=>'Eine Probe mit gleichem Titel und Datum existiert bereits'],409);
        throw $e;
    }
    json_response(['id'=>db()->lastInsertId(),'ok'=>true]);
}

if($method==='PUT'){
    require_admin(); $d=body(); $id=(int)$d['id'];
    $loc=!empty($d['location'])?$d['location']:DEFAULT_LOCATION;
    try{
        db()->prepare("UPDATE rehearsals SET title=?,date=?,time=?,time_to=?,location=? WHERE id=?")
            ->execute([$d['title'],$d['date'],$d['time'],$d['time_to']??null,$loc,$id]);
    }catch(PDOException $e){
        if(($e->errorInfo[1]??0)==1062) json_response(['error'=>'Eine Probe mit gleichem Titel und Datum existiert bereits'],409);
        throw $e;
    }
    json_response(['ok'=>true]);
}

if($method==='DELETE'){
    require_admin(); $id=(int)($_GET['id']??0);
    db()->prepare("DELETE FROM rsvp WHERE rehearsal_id=?")->execute([$id]);
    db()->prepare("DELETE FROM rehearsals WHERE id=?")->execute([$id]);
    json_response(['ok'=>true]);
}
