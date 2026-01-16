<?php
$host='localhost';
$user='root';
$pass='';
$db='coffee_pos';

$mysqli=new mysqli($host,$user,$pass,$db);
if($mysqli->connect_errno){ die('DB Connection failed: '.$mysqli->connect_error); }
function h($s){ return htmlspecialchars($s ?? '',ENT_QUOTES,'UTF-8'); }
?>
