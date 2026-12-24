<?php
require_once 'config.php';
$token=$_GET['token']??'';
$personal=isset($_GET['personal'])&&$_GET['personal']==='1';

if($token==='all'){
    // Public feed - all rehearsals
    $userId=null;
    $proben=db()->query("SELECT * FROM rehearsals ORDER BY date ASC")->fetchAll();
} else {
    $stmt=db()->prepare("SELECT id FROM users WHERE ical_token=? AND active=1");
    $stmt->execute([$token]); $user=$stmt->fetch();
    if(!$user){ http_response_code(403); echo "Ungültiger Link"; exit; }
    $userId=$user['id'];
    if($personal){
        $proben=db()->query("SELECT r.* FROM rehearsals r JOIN rsvp rv ON rv.rehearsal_id=r.id WHERE rv.user_id=$userId AND rv.status IN ('yes','maybe') ORDER BY r.date ASC")->fetchAll();
    } else {
        $proben=db()->query("SELECT * FROM rehearsals ORDER BY date ASC")->fetchAll();
    }
}

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="constaphonix.ics"');
echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Constaphonix//Probenkalender//DE\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nX-WR-CALNAME:Constaphonix\r\nX-WR-TIMEZONE:Europe/Zurich\r\n";
foreach($proben as $p){
    $dt=str_replace('-','',$p['date']).'T'.str_replace(':','',substr($p['time']??'19:30:00',0,5)).'00';
    echo "BEGIN:VEVENT\r\nUID:probe-{$p['id']}@constaphonix.ch\r\nDTSTART:{$dt}\r\nDTEND:{$dt}\r\nSUMMARY:".addslashes($p['title'])."\r\n";
    if(!empty($p['location'])) echo "LOCATION:".addslashes($p['location'])."\r\n";
    echo "END:VEVENT\r\n";
}
echo "END:VCALENDAR\r\n";
