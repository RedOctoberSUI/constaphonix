<?php
require_once 'config.php';
$method=$_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
if($method==='OPTIONS') exit;
$me=require_auth();

if($method==='GET'){
    $songs=db()->query("SELECT * FROM songs ORDER BY lied,title")->fetchAll();
    // Generate signed URLs for all songs
    foreach($songs as &$s){
        if(!empty($s['b2_key'])){
            try{ $s['stream_url']=b2_signed_url($s['b2_key'],3600); }
            catch(Exception $e){ $s['stream_url']=null; }
        } else {
            $s['stream_url']=null;
        }
    }
    json_response($songs);
}

if($method==='POST'){
    require_admin();
    if(empty($_FILES['audio'])) json_response(['error'=>'Keine Datei'],400);
    $file=$_FILES['audio'];
    $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
    $allowed=['mp3','wav','ogg','flac','m4a','aac'];
    if(!in_array($ext,$allowed)) json_response(['error'=>'Nur MP3/WAV/OGG/FLAC/M4A erlaubt'],400);
    $mimes=['mp3'=>'audio/mpeg','wav'=>'audio/wav','ogg'=>'audio/ogg','flac'=>'audio/flac','m4a'=>'audio/mp4','aac'=>'audio/aac'];
    $mime=$mimes[$ext]??'audio/mpeg';
    $b2key='songs/'.uniqid('',true).'.'.$ext;
    try{
        b2_upload($file['tmp_name'],$b2key,$mime);
    } catch(Exception $e){
        json_response(['error'=>'Upload zu Backblaze fehlgeschlagen: '.$e->getMessage()],500);
    }
    $stmt=db()->prepare("INSERT INTO songs (title,description,lied,stimmlage,b2_key,downloadable) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$_POST['title']??'Unbekannt',$_POST['description']??'',$_POST['lied']??'',$_POST['stimmlage']??'',$b2key,(int)($_POST['downloadable']??0)]);
    json_response(['id'=>db()->lastInsertId(),'ok'=>true]);
}

if($method==='DELETE'){
    require_admin();
    $id=(int)($_GET['id']??0);
    $row=db()->prepare("SELECT b2_key FROM songs WHERE id=?"); $row->execute([$id]);
    $song=$row->fetch();
    if($song&&!empty($song['b2_key'])){
        try{ b2_delete($song['b2_key']); } catch(Exception $e){}
    }
    db()->prepare("DELETE FROM songs WHERE id=?")->execute([$id]);
    json_response(['ok'=>true]);
}

if($method==='PUT'){
    require_admin();
    $d=body();$id=(int)($d['id']??0);
    if(!$id)json_response(['error'=>'ID fehlt'],400);
    $fields=[];$params=[];
    if(isset($d['title'])){$fields[]='title=?';$params[]=$d['title'];}
    if(isset($d['lied'])){$fields[]='lied=?';$params[]=$d['lied'];}
    if(isset($d['stimmlage'])){$fields[]='stimmlage=?';$params[]=$d['stimmlage'];}
    if(isset($d['description'])){$fields[]='description=?';$params[]=$d['description'];}
    if(isset($d['downloadable'])){$fields[]='downloadable=?';$params[]=(int)$d['downloadable'];}
    if(empty($fields))json_response(['error'=>'Nichts zu aktualisieren'],400);
    $params[]=$id;
    db()->prepare("UPDATE songs SET ".implode(',',$fields)." WHERE id=?")->execute($params);
    json_response(['ok'=>true]);
}
