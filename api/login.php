<?php
require_once 'config.php';
session_start();
$method=$_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
if($method==='OPTIONS') exit;

if($method==='POST'){
    $d=body(); $email=trim($d['email']??''); $pw=$d['password']??'';
    if(!$email||!$pw) json_response(['error'=>'E-Mail und Passwort erforderlich'],400);
    $stmt=db()->prepare("SELECT * FROM users WHERE email=? AND active=1");
    $stmt->execute([$email]); $user=$stmt->fetch();
    if(!$user||!password_verify($pw,$user['password_hash'])) json_response(['error'=>'E-Mail oder Passwort falsch'],401);
    ini_set('session.gc_maxlifetime',SESSION_LIFETIME);
    session_regenerate_id(true);
    $_SESSION['user_id']=$user['id']; $_SESSION['user_role']=$user['role'];
    json_response(['id'=>$user['id'],'name'=>$user['name'],'email'=>$user['email'],'role'=>$user['role'],'voice'=>$user['voice'],'joined'=>$user['joined'],'ical_token'=>$user['ical_token']]);
}
if($method==='DELETE'){ session_destroy(); json_response(['ok'=>true]); }
if($method==='GET'){
    if(!empty($_SESSION['user_id'])){
        $stmt=db()->prepare("SELECT id,name,email,role,voice,joined,ical_token FROM users WHERE id=?");
        $stmt->execute([$_SESSION['user_id']]); $user=$stmt->fetch();
        json_response($user?:['error'=>'User nicht gefunden']);
    }
    json_response(['error'=>'Nicht eingeloggt'],401);
}
