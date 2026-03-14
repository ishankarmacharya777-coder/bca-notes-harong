<?php
session_start();
require_once "db.php";

// Must login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

/* ------------------ HANDLE RATING SUBMIT ------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rate_note_id'], $_POST['stars'])) {
    $noteId = (int)($_POST['rate_note_id'] ?? 0);
    $stars  = (int)($_POST['stars'] ?? 0);

    if ($noteId > 0 && $stars >= 1 && $stars <= 5) {
        // Get real uploader from DB (do NOT trust hidden input)
        $ownerStmt = $conn->prepare("SELECT user_id FROM notes WHERE id = ? AND status = 'approved' LIMIT 1");
        $ownerStmt->bind_param("i", $noteId);
        $ownerStmt->execute();
        $ownerRes = $ownerStmt->get_result();
        $noteRow = $ownerRes->fetch_assoc();
        $ownerStmt->close();

        if ($noteRow) {
            $uploaderId = (int)$noteRow['user_id'];

            // Prevent self-rating
            if ($uploaderId !== $user_id) {
                $rateStmt = $conn->prepare("
                    INSERT INTO ratings (note_id, rater_id, uploader_id, stars)
                    VALUES (?,?,?,?)
                    ON DUPLICATE KEY UPDATE stars = VALUES(stars), updated_at = CURRENT_TIMESTAMP
                ");
                $rateStmt->bind_param("iiii", $noteId, $user_id, $uploaderId, $stars);
                $rateStmt->execute();
                $rateStmt->close();
            }
        }
    }

    // avoid form re-submit
    header("Location: download.php");
    exit;
}

/* ------------------------------------
   BCA SUBJECT LIST
-------------------------------------*/
$bcaSubjects = [
    "1" => ["Computer Fundamentals","Society and Technology","Digital Logic","Mathematics I","English I"],
    "2" => ["English II","Mathematics II","Financial Accounting","Microprocessor & Architecture","C Programming"],
    "3" => ["Data Structures & Algorithms","System Analysis & Design","Web Technology","OOP in Java","Probability & Statistics I"],
    "4" => ["Database Management System","Numerical Methods","Operating System","Software Engineering","Scripting Languages","Project I"],
    "5" => ["Computer Graphics and Animation","Computer Networking","Introduction to Management","Dot Net Technology","Mis & E-Business"],
    "6" => ["Mobile Programming","Distributed Systems","Applied Economics","Network Programming","Advanced Java Programming","Project II"],
    "7" => ["Cyber law and proffessional Ethics","Cloud Computing","Elective I","Elective II"],
    "8" => ["Operation Research","Project III","Elective III","Elective IV"]
];

/* ---- FILTER VALUES ---- */
$search         = trim($_GET['search'] ?? "");
$semesterFilter = isset($_GET['semester']) ? strval($_GET['semester']) : "";
$subjectFilter  = trim($_GET['subject'] ?? "");

/* ---- SQL QUERY (safe prepared statement) ---- */
$query = "SELECT notes.*, 
                 users.name AS uploader,
                 r.stars AS my_rating
          FROM notes
          JOIN users ON notes.user_id = users.id
          LEFT JOIN ratings r
             ON r.note_id = notes.id
            AND r.rater_id = ?
          WHERE notes.status='approved'
            AND notes.title LIKE ?";

$like = "%$search%";

if ($semesterFilter !== "") {
    $query .= " AND notes.semester = ?";
}
if ($subjectFilter !== "") {
    $query .= " AND notes.subject = ?";
}

$query .= " ORDER BY notes.id DESC";

$stmt = $conn->prepare($query);

// Bind params based on selected filters
if ($semesterFilter !== "" && $subjectFilter !== "") {
    $stmt->bind_param("isss", $user_id, $like, $semesterFilter, $subjectFilter);
} elseif ($semesterFilter !== "") {
    $stmt->bind_param("iss", $user_id, $like, $semesterFilter);
} elseif ($subjectFilter !== "") {
    $stmt->bind_param("iss", $user_id, $like, $subjectFilter);
} else {
    $stmt->bind_param("is", $user_id, $like);
}

$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html>
<head>
<title>Download Notes</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>
body {
    font-family: 'Poppins', system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
    background: linear-gradient(135deg,#000,#0f2027,#203a43,#2c5364);
    margin:0;
    min-height:100vh;
}

/* Top nav */
.header {
    width:100%;
    padding:12px 24px;
    box-sizing:border-box;
    display:flex;
    justify-content:flex-end;
    gap:10px;
}
.header a {
    display:inline-block;
    padding:8px 14px;
    background:#0f172a;
    color:white;
    text-decoration:none;
    border-radius:999px;
    font-weight:600;
    font-size:13px;
    border:1px solid #334155;
    transition: background .15s, transform .1s, box-shadow .15s, color .15s;
}
.header a:hover {
    background:#38bdf8;
    color:#020617;
    box-shadow:0 6px 16px rgba(56,189,248,0.35);
    transform:translateY(-1px);
}

/* Main container */
.container {
    width: 92%;
    margin: 20px auto 30px;
    color:#f9fafb;
    background: rgba(15,23,42,0.95);
    padding: 20px 24px;
    border-radius: 16px;
    box-shadow: 0 18px 40px rgba(0,0,0,0.75);
    border:1px solid rgba(148,163,184,0.25);
}
.container h2 {
    margin-top:0;
    margin-bottom:14px;
    letter-spacing:.05em;
    text-transform:uppercase;
    font-size:15px;
    color:#bfdbfe;
}

/* Filter bar */
.container > form {
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    align-items:center;
    margin-bottom:10px;
}
select, input[type="text"] {
    padding: 7px 9px;
    border-radius: 10px;
    border:1px solid #4b5563;
    background:#020617;
    color:#e5e7eb;
    font-size:13px;
    min-width:170px;
    outline:none;
    transition:border-color .15s, box-shadow .15s, background .15s;
}
input[type="text"]::placeholder {
    color:#6b7280;
}
select:focus,
input[type="text"]:focus {
    border-color:#38bdf8;
    box-shadow:0 0 0 1px rgba(56,189,248,0.45);
}

/* Filter button only (top search form) */
.container > form button[type="submit"] {
    padding:8px 14px;
    border:1px solid #cbd5e1;
    border-radius:999px;
    background:#ffffff;
    color:#0f172a;
    font-weight:600;
    cursor:pointer;
    box-shadow:0 10px 24px rgba(255,255,255,0.12);
    font-size:13px;
    transition:transform .12s, box-shadow .12s, filter .12s;
}
.container > form button[type="submit"]:hover {
    filter:brightness(0.97);
    transform:translateY(-1px);
    box-shadow:0 12px 24px rgba(255,255,255,0.18);
}

/* Table styling */
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
    background:#020617;
    border-radius:12px;
    overflow:hidden;
    box-shadow:0 16px 30px rgba(0,0,0,0.65);
}
table th, table td {
    padding: 9px 10px;
    border-bottom: 1px solid #1f2937;
    text-align: center;
    font-size:13px;
    color:#e5e7eb;
}
table th {
    background:#111827;
    text-transform:uppercase;
    letter-spacing:.08em;
    font-size:11px;
}
table tr:nth-child(even) {
    background:#030712;
}
table tr:hover {
    background:#1f2937;
}

/* View/Download links */
table a {
    color:#38bdf8;
    text-decoration:none;
    font-weight:500;
}
table a:hover {
    text-decoration:underline;
}

table td a button {
    padding: 7px 12px;
    border:none;
    border-radius:999px;
    background:#2563eb;
    color:white;
    font-size:12px;
    font-weight:600;
    cursor:pointer;
    box-shadow:0 10px 20px rgba(37,99,235,0.4);
    transition:background .15s, transform .1s, box-shadow .15s;
}
table td a button:hover {
    background:#1d4ed8;
    transform:translateY(-1px);
}

/* uploader profile link */
.profile-link {
    color:#38bdf8;
    cursor:pointer;
    text-decoration:none;
    font-weight:500;
}
.profile-link:hover {
    text-decoration:underline;
}

/* rating stars (WHITE) */
.star-btn {
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
    font-size: 20px;
    cursor: pointer;
    color: #ffffff !important; /* white stars */
    padding: 0 2px;
    line-height: 1;
    transition: transform .08s, opacity .08s;
}
.star-btn:hover {
    transform: translateY(-1px);
    opacity: 0.9;
}
.star-btn:disabled {
    cursor: not-allowed;
    opacity: 0.45;
}

/* ---------- PROFILE MODAL ---------- */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.7);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}
.modal-content {
    background: #020617;
    border-radius: 12px;
    width: 80%;
    height: 80%;
    box-shadow: 0 20px 40px rgba(0,0,0,0.85);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border:1px solid #334155;
}
.modal-header {
    padding: 8px 14px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    background:#111827;
    color:#f9fafb;
    font-size:14px;
}
.modal-header button {
    background:#ef4444;
    border:none;
    color:white;
    padding:4px 10px;
    border-radius:999px;
    cursor:pointer;
    font-size:12px;
    font-weight:600;
}
.modal-header button:hover {
    filter:brightness(1.05);
}
.modal-body {
    flex:1;
    background:#020617;
}
#profileFrame {
    width:100%;
    height:100%;
    border:0;
}
</style>
</head>
<body>

<div class="header">
    <a href="logout.php">Logout</a>
    <a href="upload.php">Upload Notes</a>
    <a href="dashboard.php">Dashboard</a>
</div>

<div class="container">
<h2>Download Approved Notes</h2>

<form method="GET">
    <!-- SEMESTER DROPDOWN -->
    <select name="semester" onchange="this.form.submit()">
        <option value="">-- Select Semester --</option>
        <?php
        foreach ($bcaSubjects as $sem => $subList) {
            $selected = ($semesterFilter == $sem) ? "selected" : "";
            echo "<option value=\"".htmlspecialchars($sem, ENT_QUOTES, 'UTF-8')."\" $selected>$sem Semester</option>";
        }
        ?>
    </select>

    <!-- SUBJECT DROPDOWN -->
    <select name="subject" <?= $semesterFilter == "" ? "disabled" : "" ?>>
        <option value="">-- Select Subject --</option>
        <?php
        if ($semesterFilter != "" && isset($bcaSubjects[$semesterFilter])) {
            foreach ($bcaSubjects[$semesterFilter] as $sub) {
                $sel = ($subjectFilter == $sub) ? "selected" : "";
                echo "<option value=\"".htmlspecialchars($sub, ENT_QUOTES, 'UTF-8')."\" $sel>".htmlspecialchars($sub, ENT_QUOTES, 'UTF-8')."</option>";
            }
        }
        ?>
    </select>

    <input type="text" name="search" placeholder="Search title..." value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
    <button type="submit">Search</button>
    <input type="button" name="" id="" value="Reset Filters" onclick="window.location='download.php'"   style="background:#ef4444; border:none; color:white; padding:8px 14px;
     border-radius:999px; cursor:pointer; font-size:13px; font-weight:600;"   >
</form>

<table>
<tr>
    <th>ID</th>
    <th>Semester</th>
    <th>Subject</th>
    <th>Title</th>
    <th>Uploaded By</th>
    <th>File</th>
    <th>Download</th>
    <th>Rate Uploader</th>
</tr>

<?php while ($row = $result->fetch_assoc()) {
    $filePath = "uploads/" . $row['filename'];
    $currentRating = (int)($row['my_rating'] ?? 0);
?>
<tr>
    <td><?= (int)$row['id']; ?></td>
    <td><?= htmlspecialchars($row['semester'], ENT_QUOTES, 'UTF-8'); ?></td>
    <td><?= htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
    <td><?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8'); ?></td>

    <!-- uploader name -> open profile popup -->
    <td>
        <a href="#"
           class="profile-link"
           data-user-id="<?= (int)$row['user_id']; ?>">
           <?= htmlspecialchars($row['uploader'], ENT_QUOTES, 'UTF-8'); ?>
        </a>
    </td>

    <td><a href="<?= htmlspecialchars($filePath, ENT_QUOTES, 'UTF-8'); ?>" target="_blank">View</a></td>
    <td><a href="<?= htmlspecialchars($filePath, ENT_QUOTES, 'UTF-8'); ?>" download><button type="button">Download</button></a></td>

    <!-- rating stars -->
    <td>
        <?php if ((int)$row['user_id'] === $user_id): ?>
            <span style="color:#94a3b8; font-size:12px;">rating not available</span>
        <?php else: ?>
            <form method="post" style="display:inline;">
                <input type="hidden" name="rate_note_id" value="<?= (int)$row['id']; ?>">
                <?php
                for ($s = 1; $s <= 5; $s++) {
                    $starChar = ($s <= $currentRating) ? '★' : '☆';
                    echo '<button class="star-btn" type="submit" name="stars" value="'.$s.'" title="Rate '.$s.' star">'.$starChar.'</button>';
                }
                ?>
            </form>
        <?php endif; ?>
    </td>
</tr>
<?php } ?>

</table>
</div>

<!-- PROFILE MODAL -->
<div id="profileModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <span>Student Profile</span>
            <button type="button" id="closeModalBtn">Close</button>
        </div>
        <div class="modal-body">
            <iframe id="profileFrame" src=""></iframe>
        </div>
    </div>
</div>

<script>
// open profile modal
document.querySelectorAll('.profile-link').forEach(function(link) {
    link.addEventListener('click', function (e) {
        e.preventDefault();
        var userId = this.getAttribute('data-user-id');
        var frame  = document.getElementById('profileFrame');
        frame.src  = 'profile.php?id=' + encodeURIComponent(userId);

        document.getElementById('profileModal').style.display = 'flex';
    });
});

// close modal
document.getElementById('closeModalBtn').addEventListener('click', function () {
    document.getElementById('profileModal').style.display = 'none';
    document.getElementById('profileFrame').src = '';
});

// close when clicking outside
document.getElementById('profileModal').addEventListener('click', function(e) {
    if (e.target === this) {
        this.style.display = 'none';
        document.getElementById('profileFrame').src = '';
    }
});
</script>

<?php include 'footer.php'; ?>
</body>
</html>