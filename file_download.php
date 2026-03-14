<?php
require_once "db.php";
include 'header.php';
include "home_button.php";

if (!isset($_GET['id'])) {
    die("No file selected.");
}

$id = intval($_GET['id']);

$stmt = $conn->prepare("SELECT file_path FROM notes WHERE id = ? AND status='approved'");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows == 0) {
    die("File not found or not approved.");
}

$row = $res->fetch_assoc();

$file = $row['file_path'];
$filename = basename($file);

if (!file_exists($file)) {
    die("File missing from server.");
}

header("Content-Type: application/octet-stream");
header("Content-Disposition: attachment; filename=" . $filename);
header("Content-Length: " . filesize($file));

readfile($file);
exit;
?>
