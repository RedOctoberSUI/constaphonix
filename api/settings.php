<?php
require_once 'config.php';
$method=$_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, PUT, OPTIONS');
if($method==='OPTIONS') exit;
$me=require_auth();

if($method==='GET'){
    $stmt=db()->query("SELECT * FROM settings");
    $settings=[];
    foreach($stmt->fetchAll() as $row) $settings[$row['key']]=$row['value'];
    json_response($settings);
}
if($method==='PUT'){
    require_admin(); $d=body();
    foreach($d as $k=>$v){
        db()->prepare("INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?")->execute([$k,$v,$v]);
    }
    json_response(['ok'=>true]);
}
