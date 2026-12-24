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
    $stmt=db()->query("SELECT id,name,email,role,voice,active,joined FROM users ORDER BY name");
    json_response($stmt->fetchAll());
}
if($method==='POST'){
    require_admin(); $d=body();
    if(empty($d['name'])||empty($d['email'])||empty($d['password'])) json_response(['error'=>'Name, E-Mail und Passwort erforderlich'],400);
    $hash=password_hash($d['password'],PASSWORD_DEFAULT);
    $upsert=!empty($d['upsert']);
    if($upsert){
        // Check if email exists
        $existing=db()->prepare("SELECT id FROM users WHERE email=?");
        $existing->execute([$d['email']]);
        $row=$existing->fetch();
        if($row){
            // Update existing
            db()->prepare("UPDATE users SET name=?,password_hash=?,voice=?,active=1 WHERE id=?")
                ->execute([$d['name'],$hash,$d['voice']??'Bariton',$row['id']]);
            json_response(['id'=>$row['id'],'ok'=>true,'updated'=>true]);
        }
    }
    $token=bin2hex(random_bytes(16));
    $stmt=db()->prepare("INSERT INTO users (name,email,password_hash,role,voice,active,joined,ical_token) VALUES (?,?,?,?,?,1,CURDATE(),?)");
    $stmt->execute([$d['name'],$d['email'],$hash,$d['role']??'member',$d['voice']??'Bariton',$token]);
    json_response(['id'=>db()->lastInsertId(),'ok'=>true]);
}
if($method==='PUT'){
    $d=body(); $id=(int)($d['id']??0);
    if($me['role']!=='admin'&&$me['id']!=$id) json_response(['error'=>'Keine Berechtigung'],403);
    $fields=[];$params=[];
    if(!empty($d['name'])){$fields[]='name=?';$params[]=$d['name'];}
    if(!empty($d['email'])){$fields[]='email=?';$params[]=$d['email'];}
    if(!empty($d['voice'])){$fields[]='voice=?';$params[]=$d['voice'];}
    if($me['role']==='admin'){
        if(isset($d['role'])){$fields[]='role=?';$params[]=$d['role'];}
        if(isset($d['active'])){$fields[]='active=?';$params[]=(int)$d['active'];}
    }
    if(!empty($d['password'])){$fields[]='password_hash=?';$params[]=password_hash($d['password'],PASSWORD_DEFAULT);}
    if(empty($fields)) json_response(['error'=>'Nichts zu aktualisieren'],400);
    $params[]=$id;
    db()->prepare("UPDATE users SET ".implode(',',$fields)." WHERE id=?")->execute($params);
    json_response(['ok'=>true]);
}

if($method==='DELETE'){
    require_admin();
    $id=(int)($_GET['id']??0);
    if(!$id) json_response(['error'=>'ID fehlt'],400);
    // Don't allow deleting yourself
    $me2=require_auth();
    if($me2['id']===$id) json_response(['error'=>'Eigenen Account nicht l\u00f6schbar'],403);
    db()->prepare("DELETE FROM rsvp WHERE user_id=?")->execute([$id]);
    db()->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
    json_response(['ok'=>true]);
}
