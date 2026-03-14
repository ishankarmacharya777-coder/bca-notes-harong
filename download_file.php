<?php
session_start();

include "home_button.php";

require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    exit("Login required.");
}

if (!isset($_GET['id'])) exit("No file selected.");

$id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT * FROM notes WHERE id=? AND status='approved'");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows != 1) exit("File not found or not approved.");

$note = $res->fetch_assoc();
$file = "uploads/" . $note['filename'];

if (!file_exists($file)) exit("File missing.");

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $note['original_name'] . '"');
readfile($file);
exit;
?>
