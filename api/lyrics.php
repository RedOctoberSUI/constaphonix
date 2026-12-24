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
    $lyrics=db()->query("SELECT * FROM lyrics ORDER BY title")->fetchAll();
    foreach($lyrics as &$l){
        if(!empty($l['b2_key'])){
            try{ $l['pdf_url']=b2_signed_url($l['b2_key'],3600); }
            catch(Exception $e){ $l['pdf_url']=null; }
        }
    }
    json_response($lyrics);
}

if($method==='POST'){
    require_admin();
    if(!empty($_FILES['pdf'])){
        $file=$_FILES['pdf'];
        if(strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))!=='pdf') json_response(['error'=>'Nur PDF'],400);
        $b2key='lyrics/'.uniqid('',true).'.pdf';
        try{ b2_upload($file['tmp_name'],$b2key,'application/pdf'); }
        catch(Exception $e){ json_response(['error'=>'Upload fehlgeschlagen: '.$e->getMessage()],500); }
        $stmt=db()->prepare("INSERT INTO lyrics (title,type,b2_key,content) VALUES (?,?,?,?)");
        $stmt->execute([$_POST['title']??'Unbekannt','pdf',$b2key,'']);
        json_response(['id'=>db()->lastInsertId(),'ok'=>true]);
    }
    $d=body();
    if(empty($d['title'])) json_response(['error'=>'Titel erforderlich'],400);
    $stmt=db()->prepare("INSERT INTO lyrics (title,type,content) VALUES (?,?,?)");
    $stmt->execute([$d['title'],$d['type']??'text',$d['content']??'']);
    json_response(['id'=>db()->lastInsertId(),'ok'=>true]);
}

if($method==='DELETE'){
    require_admin();
    $id=(int)($_GET['id']??0);
    $row=db()->prepare("SELECT b2_key FROM lyrics WHERE id=?"); $row->execute([$id]);
    $l=$row->fetch();
    if($l&&!empty($l['b2_key'])) try{ b2_delete($l['b2_key']); } catch(Exception $e){}
    db()->prepare("DELETE FROM lyrics WHERE id=?")->execute([$id]);
    json_response(['ok'=>true]);
}

if($method==='PUT'){
    require_admin();
    $d=body();$id=(int)($d['id']??0);
    if(!$id)json_response(['error'=>'ID fehlt'],400);
    $fields=[];$params=[];
    if(isset($d['title'])){$fields[]='title=?';$params[]=$d['title'];}
    if(isset($d['content'])){$fields[]='content=?';$params[]=$d['content'];}
    if(isset($d['type'])){$fields[]='type=?';$params[]=$d['type'];}
    if(empty($fields))json_response(['error'=>'Nichts zu aktualisieren'],400);
    $params[]=$id;
    db()->prepare("UPDATE lyrics SET ".implode(',',$fields)." WHERE id=?")->execute($params);
    json_response(['ok'=>true]);
}
