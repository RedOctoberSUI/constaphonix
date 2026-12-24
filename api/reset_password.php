<?php
require_once 'config.php';
$method=$_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if($method==='OPTIONS') exit;
if($method==='POST'){
    $d=body();
    if(!empty($d['email'])&&empty($d['token'])){
        $stmt=db()->prepare("SELECT id FROM users WHERE email=? AND active=1");
        $stmt->execute([$d['email']]); $user=$stmt->fetch();
        if($user){
            $token=bin2hex(random_bytes(32));
            $expires=date('Y-m-d H:i:s',time()+3600);
            db()->prepare("UPDATE users SET reset_token=?,reset_expires=? WHERE id=?")->execute([$token,$expires,$user['id']]);
            $link=SITE_URL."/?reset=".$token;
            mail($d['email'],"Passwort zurücksetzen – ".SITE_NAME,"Klicke auf folgenden Link:\n\n$link\n\nGültig 1 Stunde.\n\n– ".SITE_NAME,"From: ".MAIL_FROM);
        }
        json_response(['ok'=>true]);
    }
    if(!empty($d['token'])&&!empty($d['password'])){
        $stmt=db()->prepare("SELECT id FROM users WHERE reset_token=? AND reset_expires>NOW()");
        $stmt->execute([$d['token']]); $user=$stmt->fetch();
        if(!$user) json_response(['error'=>'Token ungültig'],400);
        db()->prepare("UPDATE users SET password_hash=?,reset_token=NULL,reset_expires=NULL WHERE id=?")->execute([password_hash($d['password'],PASSWORD_DEFAULT),$user['id']]);
        json_response(['ok'=>true]);
    }
}
