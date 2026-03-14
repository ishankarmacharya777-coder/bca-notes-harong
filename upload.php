<?php
session_start();
require_once "db.php";

/* -------------------- AUTH CHECK -------------------- */
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$message = "";

/* Check if user is banned */
$checkUser = $conn->prepare("SELECT name, is_banned FROM users WHERE id = ? LIMIT 1");
$checkUser->bind_param("i", $user_id);
$checkUser->execute();
$userRow = $checkUser->get_result()->fetch_assoc();
$checkUser->close();

if (!empty($userRow['is_banned'])) {
    session_destroy();
    header("Location: login.php?banned=1");
    exit;
}
$user_name = $userRow['name'] ?? 'Student';

/* -------------------- AUTO-SEED SEMESTERS & SUBJECTS -------------------- */
$check = $conn->query("SELECT COUNT(*) AS c FROM semesters");
$rowC  = $check->fetch_assoc();
if ((int)$rowC['c'] === 0) {
    $defaultData = [
        '1' => ["Computer Fundamentals","Society and Technology","Digital Logic","Mathematics I","English I"],
        '2' => ["English II","Mathematics II","Financial Accounting","Microprocessor & Architecture","C Programming"],
        '3' => ["Data Structures & Algorithms","System Analysis & Design","Web Technology","OOP in Java","Probability & Statistics I"],
        '4' => ["Database Management System","Numerical Methods","Operating System","Software Engineering","Scripting Languages","Project I"],
        '5' => ["Computer Graphics and Animation","Computer Networking","Introduction to Management",".NET Technology","MIS & E-Business"],
        '6' => ["Mobile Programming","Distributed Systems","Applied Economics","Network Programming","Advanced Java Programming","Project II"],
        '7' => ["Cyber Law and Professional Ethics","Cloud Computing","Elective I","Elective II"],
        '8' => ["Operation Research","Project III","Elective III","Elective IV"]
    ];

    $semStmt = $conn->prepare("INSERT INTO semesters (semester_name) VALUES (?)");
    $subStmt = $conn->prepare("INSERT INTO subjects (semester, subject_name) VALUES (?, ?)");

    if ($semStmt && $subStmt) {
        foreach ($defaultData as $semNumber => $subjects) {
            $sem_name = (string)$semNumber;
            $semStmt->bind_param("s", $sem_name);
            $semStmt->execute();
            $semId = $conn->insert_id;

            foreach ($subjects as $subName) {
                $subStmt->bind_param("is", $semId, $subName);
                $subStmt->execute();
            }
        }
    }
    if ($semStmt) $semStmt->close();
    if ($subStmt) $subStmt->close();
}

/* -------------------- DELETE NOTE -------------------- */
if (isset($_GET['delete'])) {
    $note_id = (int)$_GET['delete'];

    $stmt = $conn->prepare("SELECT filename, status FROM notes WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $note_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 1) {
        $row = $res->fetch_assoc();
        if ($row['status'] === 'pending' || $row['status'] === 'rejected') {
            // delete file
            if (file_exists("uploads/" . $row['filename'])) {
                unlink("uploads/" . $row['filename']);
            }
            $del = $conn->prepare("DELETE FROM notes WHERE id = ? AND user_id = ?");
            $del->bind_param("ii", $note_id, $user_id);
            $del->execute();
            $del->close();
            $message = "Note deleted successfully!";
        } else {
            $message = "Cannot delete an approved note!";
        }
    }
    $stmt->close();
}

/* -------------------- LOAD NOTE FOR EDIT -------------------- */
$editNote = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM notes WHERE id=? AND user_id=?");
    $stmt->bind_param("ii", $edit_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 1) {
        $editNote = $res->fetch_assoc();
    }
    $stmt->close();
}

/* -------------------- HANDLE UPLOAD -------------------- */
if (isset($_POST['upload'])) {
    $title    = trim($_POST['title'] ?? '');
    $semester = trim($_POST['semester'] ?? '');
    $subject  = trim($_POST['subject'] ?? '');

    if ($title === '' || $semester === '' || $subject === '') {
        $message = "Please fill in all fields.";
    } elseif (!isset($_FILES['note']) || $_FILES['note']['error'] !== 0) {
        $message = "Please select a file!";
    } else {
        $originalName = $_FILES['note']['name'];
        $fileName     = time() . "_" . preg_replace('/\s+/', '_', $originalName);
        $filePath     = "uploads/" . $fileName;

        if (!is_dir("uploads")) mkdir("uploads", 0777, true);

        if (move_uploaded_file($_FILES['note']['tmp_name'], $filePath)) {
            $stmt = $conn->prepare("INSERT INTO notes (user_id, title, semester, subject, filename, original_name, status)
                                    VALUES (?, ?, ?, ?, ?, ?, 'pending')");
            $stmt->bind_param("isssss", $user_id, $title, $semester, $subject, $fileName, $originalName);
            if ($stmt->execute()) {
                $message = "Note uploaded successfully!";
            } else $message = "Database error while saving note.";
            $stmt->close();
        } else $message = "File upload failed!";
    }
}

/* -------------------- HANDLE UPDATE -------------------- */
if (isset($_POST['update_note'])) {
    $note_id  = (int)$_POST['note_id'];
    $title    = trim($_POST['title'] ?? '');
    $semester = trim($_POST['semester'] ?? '');
    $subject  = trim($_POST['subject'] ?? '');

    if ($title === '' || $semester === '' || $subject === '') {
        $message = "All fields are required for update.";
    } else {
        $check = $conn->prepare("SELECT filename, status FROM notes WHERE id=? AND user_id=?");
        $check->bind_param("ii", $note_id, $user_id);
        $check->execute();
        $res = $check->get_result();
        if ($res->num_rows === 1) {
            $row = $res->fetch_assoc();

            if ($row['status'] === 'approved') {
                $message = "Cannot update an approved note!";
            } else {
                $oldFile = $row['filename'];

                if (!empty($_FILES['note']['name'])) {
                    $newName = time() . "_" . preg_replace('/\s+/', '_', $_FILES['note']['name']);
                    $path = "uploads/" . $newName;
                    move_uploaded_file($_FILES['note']['tmp_name'], $path);
                    if (file_exists("uploads/" . $oldFile)) unlink("uploads/" . $oldFile);
                    $stmt = $conn->prepare("UPDATE notes SET title=?, semester=?, subject=?, filename=?, original_name=?, status='pending' WHERE id=? AND user_id=?");
                    $stmt->bind_param("sssssii", $title, $semester, $subject, $newName, $_FILES['note']['name'], $note_id, $user_id);
                } else {
                    $stmt = $conn->prepare("UPDATE notes SET title=?, semester=?, subject=?, status='pending' WHERE id=? AND user_id=?");
                    $stmt->bind_param("sssii", $title, $semester, $subject, $note_id, $user_id);
                }

                $stmt->execute();
                $stmt->close();
                $message = "Note updated successfully!";
            }
        }
        $check->close();
    }
}

/* -------------------- FETCH USER NOTES -------------------- */
$myNotes = $conn->prepare("SELECT * FROM notes WHERE user_id=? ORDER BY id DESC");
$myNotes->bind_param("i", $user_id);
$myNotes->execute();
$notes_result = $myNotes->get_result();

/* -------------------- FETCH SEMESTERS & SUBJECTS -------------------- */
$semRes = $conn->query("SELECT id, semester_name FROM semesters ORDER BY semester_name ASC");
$semesters = [];
while ($row = $semRes->fetch_assoc()) $semesters[] = $row;

$subRes = $conn->query("SELECT s.id, s.subject_name, sem.semester_name FROM subjects s JOIN semesters sem ON s.semester=sem.id ORDER BY sem.semester_name ASC, s.subject_name ASC");
$subjectsMap = [];
while ($row = $subRes->fetch_assoc()) {
    $semName = $row['semester_name'];
    if (!isset($subjectsMap[$semName])) $subjectsMap[$semName] = [];
    $subjectsMap[$semName][] = $row['subject_name'];
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Upload Notes</title>
<script>
/* -------------------- DYNAMIC SUBJECT DROPDOWN -------------------- */

// PHP passes this JSON from subjects grouped by semester
const subjectsBySemester = <?php
echo json_encode($subjectsMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
?>;

function loadSubjects() {
    const semSelect = document.getElementById("semester");
    const semName   = semSelect.value;
    const subjectSelect = document.getElementById("subject");

    // Reset
    subjectSelect.innerHTML = "<option value=''>Select Subject</option>";

    if (subjectsBySemester[semName]) {
        subjectsBySemester[semName].forEach(function(sub) {
            const opt = document.createElement("option");
            opt.value = sub;
            opt.textContent = sub;
            subjectSelect.appendChild(opt);
        });
    }
}
</script>
<!-- CSS and JS for styling and subject dropdown -->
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
    background: #0f172a;
    color:white;
    text-decoration:none;
    border-radius:999px;
    font-weight:600;
    font-size:13px;
    border:1px solid #334155;
    transition: background .15s, transform .1s, box-shadow .15s;
}
.header a:hover {
    background:#38bdf8;
    color:#020617;
    box-shadow:0 6px 16px rgba(56,189,248,0.35);
    transform:translateY(-1px);
}

/* Upload card */
.container {
    max-width: 520px;
    margin: 25px auto 10px;
    padding: 22px 24px 24px;
    background: radial-gradient(circle at top left, #1f2937, #020617 55%, #020617 100%);
    border-radius: 18px;
    box-shadow: 0 20px 45px rgba(0,0,0,0.7);
    color:#f9fafb;
    border:1px solid rgba(148,163,184,0.18);
}
.container h3 {
    margin-top:0;
    margin-bottom:12px;
    letter-spacing:.06em;
    text-transform:uppercase;
    font-size:14px;
    color:#a5b4fc;
}

label {
    display:block;
    font-size:13px;
    margin-top:10px;
    margin-bottom:4px;
    color:#e5e7eb;
}

input[type="text"],
select,
input[type="file"] {
    width: 100%;
    padding: 8px 10px;
    margin: 2px 0 8px;
    box-sizing:border-box;
    border-radius:10px;
    border:1px solid #4b5563;
    background:#020617;
    color:#e5e7eb;
    font-size:13px;
    outline:none;
    transition:border-color .15s, box-shadow .15s, background .15s;
}
input[type="text"]::placeholder {
    color:#6b7280;
}
input[type="text"]:focus,
select:focus,
input[type="file"]:focus {
    border-color:#38bdf8;
    box-shadow:0 0 0 1px rgba(56,189,248,0.45);
    background:#020617;
}

button {
    width: 100%;
    background: linear-gradient(135deg,#22c55e,#16a34a);
    padding: 10px;
    color: #020617;
    border: none;
    cursor:pointer;
    font-weight:700;
    font-size:14px;
    border-radius:999px;
    margin-top:10px;
    box-shadow:0 10px 24px rgba(34,197,94,0.35);
    transition:transform .12s, box-shadow .12s, filter .12s;
}
button:hover {
    filter:brightness(1.06);
    transform:translateY(-1px);
}
button:active {
    transform:translateY(0);
    box-shadow:0 6px 16px rgba(34,197,94,0.35);
}

.message {
    padding:8px 10px;
    background:#fef9c3;
    border-radius:8px;
    margin-bottom:10px;
    color:#854d0e;
    font-size:13px;
    border:1px solid #facc15;
}

/* Uploaded notes table */
.table-box {
    width: 92%;
    margin: 18px auto 30px;
    color:white;
}
.table-box h3 {
    margin:0 0 10px;
    font-size:14px;
    letter-spacing:.05em;
    text-transform:uppercase;
    color:#bfdbfe;
}
table {
    width: 100%;
    border-collapse: collapse;
    background: #020617;
    border-radius: 12px;
    overflow:hidden;
    box-shadow:0 16px 30px rgba(0,0,0,0.6);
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
    font-size:11px;
    letter-spacing:.08em;
}
table tr:nth-child(even) {
    background:#030712;
}
table tr:hover {
    background:#1f2937;
}
table a {
    color:#38bdf8;
    text-decoration:none;
    font-weight:500;
}
table a:hover {
    text-decoration:underline;
}

.status-pending {
    color:#fbbf24;
    font-weight:bold;
}
.status-approved {
    color:#22c55e;
    font-weight:bold;
}
.status-rejected {
    color:#ef4444;
    font-weight:bold;
}

.reason-box {
    font-size: 11px;
    color: #b91c1c;
    margin-top: 4px;
    background: #fee2e2;
    padding: 4px 6px;
    border-left: 3px solid #ef4444;
    border-radius: 4px;
    text-align:left;
}
</style>
<script>
const subjectsBySemester = <?= json_encode($subjectsMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;

function loadSubjects() {
    const semSelect = document.getElementById("semester");
    const semName = semSelect.value;
    const subjectSelect = document.getElementById("subject");
    subjectSelect.innerHTML = "<option value=''>Select Subject</option>";
    if(subjectsBySemester[semName]){
        subjectsBySemester[semName].forEach(sub => {
            let opt = document.createElement("option");
            opt.value = sub;
            opt.textContent = sub;
            if("<?= $editNote['subject'] ?? '' ?>" === sub) opt.selected = true;
            subjectSelect.appendChild(opt);
        });
    }
}
</script>
</head>
<body onload="loadSubjects()">

<div class="header">
    <a href="logout.php">Logout</a>
    <a href="download.php">Download Notes</a>
    <a href="dashboard.php">Dashboard</a>
</div>

<div class="container">
<h3><?= $editNote ? "Edit Note" : "Upload Note" ?></h3>
<?php if($message!==""): ?>
<p class="message"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form action="" method="POST" enctype="multipart/form-data">
<?php if($editNote): ?>
<input type="hidden" name="note_id" value="<?= $editNote['id'] ?>">
<?php endif; ?>

<label>Select Semester</label>
<select id="semester" name="semester" onchange="loadSubjects()" required>
<option value="">Select Semester</option>
<?php foreach($semesters as $sem): ?>
<option value="<?= $sem['semester_name'] ?>" <?= ($editNote && $editNote['semester']==$sem['semester_name'])?'selected':'' ?>><?= $sem['semester_name'] ?> Semester</option>
<?php endforeach; ?>
</select>

<label>Select Subject</label>
<select id="subject" name="subject" required>
<option value="">Select Subject</option>
</select>

<label>Title</label>
<input type="text" name="title" value="<?= $editNote['title'] ?? '' ?>" placeholder="Enter note title..." required>

<label>Select File</label>
<input type="file" name="note">

<button type="submit" name="<?= $editNote ? 'update_note' : 'upload' ?>"><?= $editNote ? 'Update Note' : 'Upload Note' ?></button>
</form>
</div>

<div class="table-box">
<h3>Your Uploaded Notes</h3>
<table>
<tr><th>ID</th><th>Semester</th><th>Subject</th><th>Title</th><th>File</th><th>Status</th><th>Action</th></tr>
<?php while($note=$notes_result->fetch_assoc()): ?>
<tr>
<td><?= $note['id'] ?></td>
<td><?= htmlspecialchars($note['semester']) ?></td>
<td><?= htmlspecialchars($note['subject']) ?></td>
<td><?= htmlspecialchars($note['title']) ?></td>
<td><a href="uploads/<?= htmlspecialchars($note['filename']) ?>" target="_blank">View</a></td>
<td><?= ucfirst($note['status']) ?></td>
<td>
<?php if($note['status']!=='approved'): ?>
<a href="upload.php?edit=<?= $note['id'] ?>">Edit</a> | 
<a href="upload.php?delete=<?= $note['id'] ?>" onclick="return confirm('Delete this note?')">Delete</a>
<?php else: ?>
Approved - No action
<?php endif; ?>
</td>
</tr>
<?php endwhile; ?>
</table>
</div>
</body>
</html>