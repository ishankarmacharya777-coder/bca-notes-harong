

<?php
session_start();
include 'header.php';
include 'db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.html");
    exit;
}
$name = $_SESSION['name'];

$all = $conn->query("
  SELECT dh.download_time, u1.name AS downloader, n.title, n.subject, n.semester, u2.name AS uploader
  FROM download_history dh
  JOIN users u1 ON dh.user_id = u1.id
  JOIN notes n ON dh.note_id = n.id
  JOIN users u2 ON n.user_id = u2.id
  ORDER BY dh.download_time DESC
");
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin Download History</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
  <h1>Admin Panel - All Download History</h1>
  <nav>
    <a href="admin.php">Dashboard</a>
    <a href="admin_history.php" class="active">History</a>
    <a href="logout.php">Logout</a>
  </nav>
</header>

<div class="container">
  <div class="table-container">
    <h2>Download Activity Log</h2>
    <table>
      <tr>
        <th>Downloader</th>
        <th>Note Title</th>
        <th>Subject</th>
        <th>Semester</th>
        <th>Uploader</th>
        <th>Download Time</th>
      </tr>
      <?php while ($r = $all->fetch_assoc()) { ?>
        <tr>
          <td><?php echo htmlspecialchars($r['downloader']); ?></td>
          <td><?php echo htmlspecialchars($r['title']); ?></td>
          <td><?php echo htmlspecialchars($r['subject']); ?></td>
          <td><?php echo htmlspecialchars($r['semester']); ?></td>
          <td><?php echo htmlspecialchars($r['uploader']); ?></td>
          <td><?php echo $r['download_time']; ?></td>
        </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>© 2025 Online Notes Sharing</footer>
</body>
</html>
