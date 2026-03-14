<?php
session_start();
require 'db.php';

// Must be logged in
if (empty($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}

$logged_id = (int)$_SESSION['user_id'];
$role      = $_SESSION['role'] ?? 'student';

// where Back button should go
$backUrl = ($role === 'admin') ? 'admin.php' : 'dashboard.php';

// Which profile to view? own or ?id=
$view_id  = isset($_GET['id']) ? (int)$_GET['id'] : $logged_id;
$isOwner  = ($view_id === $logged_id);

/* -------- Fetch user info -------- */
$stmt = $conn->prepare("
    SELECT id, name, email, role, profile_bio, current_semester, faculty, roll_no, avatar
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->bind_param("i", $view_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$profile) {
    http_response_code(404);
    echo "User not found.";
    exit;
}

/* -------- Handle profile update (only owner) -------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isOwner) {

    $bio      = trim($_POST['profile_bio'] ?? '');
    $faculty  = trim($_POST['faculty'] ?? '');
    $semester = trim($_POST['current_semester'] ?? '');
    $roll_no  = trim($_POST['roll_no'] ?? '');

    $avatarPath = $profile['avatar'] ?? null;

    // avatar upload
    if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $uploadDir = __DIR__ . '/avatars/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $newName   = 'u'.$logged_id.'_'.time().'.'.$ext;
            $fullPath  = $uploadDir . $newName;
            $relative  = 'avatars/' . $newName;

            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $fullPath)) {
                $avatarPath = $relative;
            }
        }
    }

    $upd = $conn->prepare("
        UPDATE users
        SET profile_bio = ?, faculty = ?, current_semester = ?, roll_no = ?, avatar = ?
        WHERE id = ?
        LIMIT 1
    ");
    $upd->bind_param("sssssi", $bio, $faculty, $semester, $roll_no, $avatarPath, $logged_id);
    $upd->execute();
    $upd->close();

    header("Location: profile.php");
    exit;
}

/* -------- Notes stats -------- */
$stmt2 = $conn->prepare("
    SELECT
        COUNT(*) AS total_notes,
        SUM(status = 'approved') AS approved_notes,
        SUM(status = 'pending')  AS pending_notes,
        SUM(status = 'rejected') AS rejected_notes
    FROM notes
    WHERE user_id = ?
");
$stmt2->bind_param("i", $view_id);
$stmt2->execute();
$stats = $stmt2->get_result()->fetch_assoc();
$stmt2->close();

/* -------- Rating stats (for uploader) -------- */
$ratingStmt = $conn->prepare("
    SELECT AVG(stars) AS avg_rating,
           COUNT(*)   AS total_ratings
    FROM ratings
    WHERE uploader_id = ?
");
$ratingStmt->bind_param("i", $view_id);
$ratingStmt->execute();
$ratingRow = $ratingStmt->get_result()->fetch_assoc();
$ratingStmt->close();

$avgRating    = $ratingRow['avg_rating'] !== null ? (float)$ratingRow['avg_rating'] : 0;
$totalRatings = (int)($ratingRow['total_ratings'] ?? 0);
$roundedStars = (int)round($avgRating);

/* -------- Recent notes -------- */
$stmt3 = $conn->prepare("
    SELECT title, subject, semester, status, upload_date
    FROM notes
    WHERE user_id = ? 
    " . ($isOwner ? "" : " AND status = 'approved' ") . "
    ORDER BY upload_date DESC
    LIMIT 10
");
$stmt3->bind_param("i", $view_id);
$stmt3->execute();
$notes = $stmt3->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Portfolio</title>
<link rel="stylesheet" href="style.css">
<style>
body {
    font-family: 'Poppins', sans-serif;
    background: linear-gradient(135deg,#000,#0f2027,#203a43,#2c5364);
    margin:0;
}
.container {
    width: 90%;
    margin: 30px auto;
    background: #020617dd;
    padding: 25px;
    border-radius: 20px;
    color:#f9fafb;
    box-shadow: 0 18px 40px rgba(0,0,0,0.65);
}
.header {
    display:flex;
    justify-content:space-between;
    align-items:center;
}
.header a {
    text-decoration:none;
    color:#0f172a;
    background:#22c55e;
    padding:8px 16px;
    border-radius:999px;
    font-weight:600;
    box-shadow:0 6px 16px rgba(34,197,94,0.45);
    transition:transform .12s ease, box-shadow .12s ease, background .12s ease;
}
.header a:hover {
    background:#4ade80;
    transform:translateY(-1px);
    box-shadow:0 10px 26px rgba(34,197,94,0.6);
}
.profile-card {
    display:flex;
    gap:24px;
    margin-top:24px;
    flex-wrap:wrap;
}
.profile-main {
    flex:2;
}
.profile-side {
    flex:1;
    background:#020617;
    padding:18px;
    border-radius:14px;
    box-shadow:0 10px 26px rgba(0,0,0,0.6);
}
.avatar-box {
    margin-bottom:15px;
}
.avatar-img {
    width:120px;
    height:120px;
    border-radius:50%;
    object-fit:cover;
    border:3px solid #22c55e;
    box-shadow:0 10px 24px rgba(34,197,94,0.35);
}
.avatar-placeholder {
    width:120px;
    height:120px;
    border-radius:50%;
    background:#1f2937;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:40px;
    font-weight:bold;
    box-shadow:0 10px 24px rgba(15,23,42,0.8);
}
.stat-box {
    display:grid;
    grid-template-columns: repeat(auto-fit,minmax(120px,1fr));
    gap:10px;
    margin-top:10px;
}
.stat {
    background:#020617;
    padding:10px;
    border-radius:10px;
    text-align:center;
    border:1px solid #1e293b;
}
.notes-table {
    margin-top:30px;
    border-radius:16px;
    overflow:hidden;
    box-shadow:0 16px 40px rgba(0,0,0,0.7);
    background:#020617;
}
.notes-table h4 {
    margin:0;
    padding:12px 18px;
    background:linear-gradient(90deg,#0f172a,#1d4ed8);
    color:#e5f2ff;
    font-size:16px;
    letter-spacing:.04em;
}
.notes-table table {
    width:100%;
    border-collapse:collapse;
    background:#f9fafb;
    color:#0f172a;
}
.notes-table th,
.notes-table td {
    padding:10px 12px;
    border:1px solid #d1d5db;
    text-align:center;
    font-size:14px;
}
/* header row */
.notes-table tr:first-child th {
    background:#0f4fd8;
    color:#f9fafb;
    border-bottom:1px solid #1e40af;
    text-transform:uppercase;
    letter-spacing:.08em;
    font-size:12px;
}
/* zebra rows */
.notes-table tr:nth-child(even) td {
    background:#eef2ff;
}
.notes-table tr:nth-child(odd) td {
    background:#ffffff;
}
/* hover */
.notes-table tr:not(:first-child):hover td {
    background:#dbeafe;
}

/* status badge */
.badge {
    padding:4px 10px;
    border-radius:999px;
    font-size:11px;
    color:white;
    font-weight:600;
}
.badge.pending  { background:#f97316;}
.badge.approved { background:#22c55e;}
.badge.rejected { background:#ef4444;}

input[type="text"], textarea {
    width:100%;
    padding:6px 8px;
    margin:4px 0 10px;
    border-radius:6px;
    border:1px solid #4b5563;
    background:#020617;
    color:#e5e7eb;
}
input[type="text"]:focus,
textarea:focus {
    outline:none;
    border-color:#22c55e;
    box-shadow:0 0 0 1px rgba(34,197,94,0.6);
}
button.save-btn {
    padding:8px 14px;
    background:#22c55e;
    border:none;
    color:#0f172a;
    border-radius:999px;
    cursor:pointer;
    font-weight:600;
    box-shadow:0 8px 20px rgba(34,197,94,0.55);
}
button.save-btn:hover {
    background:#4ade80;
}

/* rating box on profile */
.rating-box {
    margin-top:15px;
    padding:10px;
    background:#020617;
    border-radius:10px;
    text-align:center;
    border:1px solid #1e293b;
}
.rating-stars {
    font-size:18px;
    color:#fbbf24;
    margin-bottom:4px;
}
.rating-number {
    font-size:20px;
    font-weight:700;
}
.rating-count {
    font-size:12px;
    color:#9ca3af;
}
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <h2>Student Portfolio</h2>
        <a href="<?php echo htmlspecialchars($backUrl); ?>">Back to Dashboard</a>
    </div>

    <div>
        <h3>Profile of <?php echo htmlspecialchars($profile['name']); ?></h3>
    </div>

    <div class="profile-card">
        <div class="profile-main">

            <!-- Avatar -->
            <div class="avatar-box">
                <?php if (!empty($profile['avatar'])): ?>
                    <img src="<?php echo htmlspecialchars($profile['avatar']); ?>"
                         alt="Avatar"
                         class="avatar-img">
                <?php else: ?>
                    <div class="avatar-placeholder">
                        <?php echo strtoupper($profile['name'][0]); ?>
                    </div>
                <?php endif; ?>
            </div>

            <p><strong>Email:</strong> <?php echo htmlspecialchars($profile['email']); ?></p>
            <?php if (!empty($profile['faculty'])): ?>
                <p><strong>Faculty:</strong> <?php echo htmlspecialchars($profile['faculty']); ?></p>
            <?php endif; ?>
            <?php if (!empty($profile['current_semester'])): ?>
                <p><strong>Current Semester:</strong> <?php echo htmlspecialchars($profile['current_semester']); ?></p>
            <?php endif; ?>
            <?php if (!empty($profile['roll_no'])): ?>
                <p><strong>Roll No:</strong> <?php echo htmlspecialchars($profile['roll_no']); ?></p>
            <?php endif; ?>

            <p><strong>Bio:</strong><br>
            <?php
            echo !empty($profile['profile_bio'])
                ? nl2br(htmlspecialchars($profile['profile_bio']))
                : '<em>No bio added yet.</em>';
            ?>
            </p>

            <?php if ($isOwner): ?>
                <hr>
                <h4>Edit Your Profile</h4>
                <form method="post" enctype="multipart/form-data">
                    <label>Profile Image</label><br>
                    <input type="file" name="avatar" accept="image/*"><br><br>

                    <label>Faculty</label>
                    <input type="text" name="faculty"
                           value="<?php echo htmlspecialchars($profile['faculty'] ?? ''); ?>">

                    <label>Current Semester</label>
                    <input type="text" name="current_semester"
                           value="<?php echo htmlspecialchars($profile['current_semester'] ?? ''); ?>">

                    <label>Roll No</label>
                    <input type="text" name="roll_no"
                           value="<?php echo htmlspecialchars($profile['roll_no'] ?? ''); ?>">

                    <label>Bio</label>
                    <textarea name="profile_bio" rows="4"><?php
                        echo htmlspecialchars($profile['profile_bio'] ?? '');
                    ?></textarea>

                    <button type="submit" class="save-btn">Save Profile</button>
                </form>
            <?php endif; ?>

        </div>

        <div class="profile-side">
            <h4>Stats</h4>
            <div class="stat-box">
                <div class="stat">
                    <div>Total Notes</div>
                    <strong><?php echo (int)$stats['total_notes']; ?></strong>
                </div>
                <div class="stat">
                    <div>Approved</div>
                    <strong><?php echo (int)$stats['approved_notes']; ?></strong>
                </div>
                <div class="stat">
                    <div>Pending</div>
                    <strong><?php echo (int)$stats['pending_notes']; ?></strong>
                </div>
                <div class="stat">
                    <div>Rejected</div>
                    <strong><?php echo (int)$stats['rejected_notes']; ?></strong>
                </div>
            </div>

            <!-- Rating box -->
            <div class="rating-box">
                <div class="rating-stars">
                    <?php
                    if ($totalRatings > 0) {
                        for ($i = 1; $i <= 5; $i++) {
                            echo $i <= $roundedStars ? '★' : '☆';
                        }
                    } else {
                        echo '☆☆☆☆☆';
                    }
                    ?>
                </div>
                <div class="rating-number">
                    <?php echo $totalRatings > 0 ? number_format($avgRating, 1) . ' / 5' : 'No ratings yet'; ?>
                </div>
                <?php if ($totalRatings > 0): ?>
                    <div class="rating-count">
                        <?php echo $totalRatings; ?> rating<?php echo $totalRatings > 1 ? 's' : ''; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="notes-table">
        <h4>Recent Notes</h4>
        <table>
            <tr>
                <th>Title</th>
                <th>Subject</th>
                <th>Semester</th>
                <th>Status</th>
                <th>Uploaded</th>
              
            </tr>
            <?php while ($n = $notes->fetch_assoc()): ?>
            <tr>
                <td><?php echo htmlspecialchars($n['title']); ?></td>
                <td><?php echo htmlspecialchars($n['subject']); ?></td>
                <td><?php echo htmlspecialchars($n['semester']); ?></td>
                <td>
                    <span class="badge <?php echo strtolower($n['status']); ?>">
                        <?php echo ucfirst($n['status']); ?>
                    </span>
                </td>
                <td><?php echo htmlspecialchars($n['upload_date']); ?></td>

            </tr>
            <?php endwhile; ?>
        </table>
    </div>
</div>

</body>
</html>
