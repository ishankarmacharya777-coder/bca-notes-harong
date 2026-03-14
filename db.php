<?php
include 'header.php';

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "notes_db";

$conn = new mysqli("localhost","root","","notes_db");
if ($conn->connect_error) {
    die("Connection failed: ".$conn->connect_error);
}
?>
