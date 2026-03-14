<?php
// notes-management.php

// make sure DB connection exists (comes from admin.php)
if (!isset($conn)) {
    require 'db.php';
}

/* -------------------- READ FILTERS FROM GET -------------------- */

$search          = trim($_GET['search'] ?? '');
$filter_semester = trim($_GET['filter_semester'] ?? '');
$filter_subject  = trim($_GET['filter_subject'] ?? '');

/*
 |---------------------------------------------------
 | ACTION HANDLER  (approve / reject / delete)
 |---------------------------------------------------
*/
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id     = (int)$_GET['id'];
    $action = $_GET['action'];

    // APPROVE NOTE
    if ($action === 'approve') {

        $stmt = $conn->prepare("UPDATE notes SET status = 'approved' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }

    // REJECT NOTE  (adds strike, auto-ban after 3)
    elseif ($action === 'reject' && $_SERVER['REQUEST_METHOD'] === 'POST') {

        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            $reason = null;
        }

        // 1) mark note as rejected
        $stmt = $conn->prepare("UPDATE notes SET status='rejected', reject_reason=? WHERE id=?");
        if (!$stmt) {
            die("SQL Error: " . $conn->error);
        }
        $stmt->bind_param("si", $reason, $id);
        $stmt->execute();
        $stmt->close();

        // 2) get uploader
        $stmtUser = $conn->prepare("SELECT user_id FROM notes WHERE id=? LIMIT 1");
        $stmtUser->bind_param("i", $id);
        $stmtUser->execute();
        $resUser = $stmtUser->get_result();
        $userId = 0;
        if ($rowU = $resUser->fetch_assoc()) {
            $userId = (int)$rowU['user_id'];
        }
        $stmtUser->close();

        if ($userId > 0) {
            // 3) add 1 strike
            $conn->query("UPDATE users SET strikes = strikes + 1 WHERE id = {$userId}");

            // 4) auto-ban after 3 strikes
            $checkRes = $conn->query("SELECT strikes FROM users WHERE id = {$userId} LIMIT 1");
            if ($checkRow = $checkRes->fetch_assoc()) {
                if ((int)$checkRow['strikes'] >= 3) {
                    $conn->query("UPDATE users SET is_banned = 1 WHERE id = {$userId}");
                }
            }
        }
    }

    // DELETE NOTE
   // DELETE NOTE
elseif ($action === 'delete') {

    // first, delete related ratings to satisfy foreign key
    $delRatings = $conn->prepare("DELETE FROM ratings WHERE note_id = ?");
    $delRatings->bind_param("i", $id);
    $delRatings->execute();
    $delRatings->close();

    // get file name
    $stmt = $conn->prepare("SELECT filename FROM notes WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res  = $stmt->get_result();

    if ($res->num_rows > 0) {
        $file = $res->fetch_assoc()['filename'];
        $path = __DIR__ . "/uploads/" . $file;

        if (file_exists($path)) {
            unlink($path);
        }
    }
    $stmt->close();

    // now delete the note itself
    $del = $conn->prepare("DELETE FROM notes WHERE id=?");
    $del->bind_param("i", $id);
    $del->execute();
    $del->close();
}
    header("Location: admin.php?page=notes");
    exit;
}

/*
 |---------------------------------------------------
 | FETCH DATA FOR FILTER DROPDOWNS
 |---------------------------------------------------
*/

// all semesters
$semRes = $conn->query("SELECT DISTINCT semester_name FROM semesters ORDER BY semester_name+0, semester_name");
$semesterOptions = [];
while ($row = $semRes->fetch_assoc()) {
    $semesterOptions[] = $row['semester_name'];
}

// all subjects (for "All Semesters" case)
$subRes = $conn->query("SELECT DISTINCT subject_name FROM subjects ORDER BY subject_name ASC");
$subjectOptions = [];
while ($row = $subRes->fetch_assoc()) {
    $subjectOptions[] = $row['subject_name'];
}

// map semester -> subjects
$mapRes = $conn->query("
    SELECT sem.semester_name, s.subject_name
    FROM subjects s
    JOIN semesters sem ON s.semester = sem.id
    ORDER BY sem.semester_name+0, sem.semester_name, s.subject_name
");
$subjectsMap = [];
while ($row = $mapRes->fetch_assoc()) {
    $semName = $row['semester_name'];
    if (!isset($subjectsMap[$semName])) {
        $subjectsMap[$semName] = [];
    }
    // avoid duplicates
    if (!in_array($row['subject_name'], $subjectsMap[$semName], true)) {
        $subjectsMap[$semName][] = $row['subject_name'];
    }
}

/*
 |---------------------------------------------------
 | FETCH NOTES (WITH FILTERS)
 |---------------------------------------------------
*/

$sql = "
    SELECT n.*, u.name AS uploader
    FROM notes n
    JOIN users u ON n.user_id = u.id
";

$where  = [];
$params = [];
$types  = '';

// semester filter
if ($filter_semester !== '') {
    $where[]  = "n.semester = ?";
    $types   .= "s";
    $params[] = $filter_semester;
}

// subject filter
if ($filter_subject !== '') {
    $where[]  = "n.subject = ?";
    $types   .= "s";
    $params[] = $filter_subject;
}

// search filter (title, subject, uploader)
if ($search !== '') {
    $where[]  = "(n.title LIKE ? OR n.subject LIKE ? OR u.name LIKE ?)";
    $types   .= "sss";
    $like     = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY n.upload_date DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Query prepare error: " . $conn->error);
}
if ($where) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$all = $stmt->get_result();
?>

<style>
/* ========== NOTES MANAGEMENT STYLES ========== */
.notes-container {
    width: 90%;
    margin: 30px auto;
    background: rgba(15, 23, 42, 0.95);
    padding: 20px 24px;
    border-radius: 16px;
    box-shadow: 0 15px 35px rgba(0,0,0,0.6);
    color: #f9fafb;
    font-family: 'Poppins', sans-serif;
}
.notes-container h2 {
    margin-top: 0;
    margin-bottom: 12px;
    letter-spacing: .03em;
}
.notes-filter-form {
    margin-bottom: 15px;
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}
.notes-filter-form input[type="text"],
.notes-filter-form select {
    padding: 6px 8px;
    border-radius: 8px;
    border: 1px solid #4b5563;
    background: #020617;
    color: #e5e7eb;
    min-width: 180px;
}
.notes-filter-form input::placeholder {
    color: #6b7280;
}
.notes-filter-form .btn {
    padding: 7px 12px;
}

/* Buttons */
.btn {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 999px;
    border: none;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    background: #22c55e;
    color: #0b1120;
}
.btn.small {
    padding: 4px 10px;
    font-size: 12px;
}
.btn.secondary {
    background: #0f172a;
    color: #e5e7eb;
    border: 1px solid #4b5563;
}
.btn:hover {
    filter: brightness(1.05);
}

/* Table */
.notes-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
    background: #020617;
    border-radius: 10px;
    overflow: hidden;
}
.notes-table th,
.notes-table td {
    padding: 8px 10px;
    font-size: 13px;
    border-bottom: 1px solid #1f2937;
    text-align: left;
}
.notes-table th {
    background: #111827;
    color: #e5e7eb;
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: .08em;
}
.notes-table tr:nth-child(even) {
    background: #f5f6f7;
}
.notes-table tr:hover {
    background: #96acd8;
}
.notes-table tr:nth-child(odd) {
    background: #f8f7f7;
}
.notes-table tr:hover {
    background: #96acd8;
}
.uploader-link {
    color: #38bdf8; 
    text-decoration: none;
    cursor: pointer;
}
.uploader-link:hover {
    text-decoration: underline;
}

/* Status pill */
.status-pill {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
}
.status-pending {
    background: rgba(251, 191, 36, 0.1);
    color: #fbbf24;
}
.status-approved {
    background: rgba(34, 197, 94, 0.1);
    color: #22c55e;
}
.status-rejected {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

/* ---------- PROFILE MODAL ---------- */
.profile-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.75);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}
.profile-modal-content {
    background: #0b1120;
    border-radius: 12px;
    width: 80%;
    height: 80%;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 0 25px rgba(0,0,0,0.8);
}
.profile-modal-header {
    padding: 8px 14px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    background:#1f2937;
    color:#f9fafb;
}
.profile-modal-header button {
    background:#ef4444;
    border:none;
    color:white;
    padding:4px 10px;
    border-radius:4px;
    cursor:pointer;
}
.profile-modal-body {
    flex:1;
}
#profileFrameNotes {
    width:100%;
    height:100%;
    border:0;
}
</style>

<div class="notes-container">
    <h2>Notes Management</h2>
   
    <!-- FILTER & SEARCH BAR -->
    <form method="get" class="notes-filter-form">
        <input type="hidden" name="page" value="notes">

        <input type="text"
               name="search"
               placeholder="Search by title, subject or uploader"
               value="<?= htmlspecialchars($search) ?>">

        <select id="filter_semester"
                name="filter_semester"
                onchange="updateSubjectOptions()">
            <option value="">All Semesters</option>
            <?php foreach ($semesterOptions as $sem): ?>
                <option value="<?= htmlspecialchars($sem) ?>"
                    <?= $filter_semester === $sem ? 'selected' : '' ?>>
                    <?= htmlspecialchars($sem) ?> Semester
                </option>
            <?php endforeach; ?>
        </select>

        <select id="filter_subject"
                name="filter_subject"
                style="min-width:180px;">
            <!-- options will be filled by JS -->
            <option value="">All Subjects</option>
        </select>

        <button type="submit" class="btn">Filter</button>
        <a href="admin.php?page=notes" class="btn secondary">Reset</a>
    </form>

    <!-- REJECT REASON POPUP -->
    <div id="rejectBox"
         style="display:none; position:fixed; top:25%; left:50%; transform:translate(-50%, -50%);
         background:white; padding:25px; box-shadow:0 0 10px black; z-index:9999; border-radius:10px;">

        <h3 style="color:black; margin-top:0;">Enter Reason for Rejection</h3>

        <form method="POST" id="rejectForm">
            <textarea name="reason" required
                      placeholder="Write reason..."
                      style="width:300px; height:100px; resize:vertical;"></textarea><br><br>

            <button type="submit"
                    style="padding:8px 16px; background:red; color:white; border:none; border-radius:6px; cursor:pointer;">
                Submit
            </button>

            <button type="button" onclick="hideRejectBox()"
                    style="padding:8px 16px; background:gray; color:white; border:none; border-radius:6px; cursor:pointer; margin-left:8px;">
                Cancel
            </button>
        </form>
    </div>

    <!-- PROFILE POPUP MODAL -->
    <div id="profileModalNotes" class="profile-modal-overlay">
        <div class="profile-modal-content">
            <div class="profile-modal-header">
                <span>Student Profile</span>
                <button type="button" id="closeProfileModalNotes">Close</button>
            </div>
            <div class="profile-modal-body">
                <iframe id="profileFrameNotes" src=""></iframe>
            </div>
        </div>
    </div>

    <script>
    // PHP → JS maps
    const subjectsBySemester = <?=
        json_encode($subjectsMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    ?>;
    const allSubjects = <?=
        json_encode($subjectOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    ?>;
    const currentSubject = <?= json_encode($filter_subject, JSON_HEX_TAG); ?>;

    function updateSubjectOptions() {
        const semSel = document.getElementById('filter_semester');
        const subSel = document.getElementById('filter_subject');
        const selectedSem = semSel.value;

        // reset
        subSel.innerHTML = '<option value="">All Subjects</option>';

        let list = [];

        if (selectedSem && subjectsBySemester[selectedSem]) {
            // show only subjects of this semester
            list = subjectsBySemester[selectedSem];
        } else {
            // show all subjects when no semester selected
            list = allSubjects;
        }

        list.forEach(function (sub) {
            const opt = document.createElement('option');
            opt.value = sub;
            opt.textContent = sub;
            if (sub === currentSubject) {
                opt.selected = true;
            }
            subSel.appendChild(opt);
        });
    }

    // call once when page loads so filters stay in sync
    window.addEventListener('DOMContentLoaded', updateSubjectOptions);

    function openRejectBox(id) {
        document.getElementById('rejectBox').style.display = 'block';
        document.getElementById('rejectForm').action =
            "admin.php?page=notes&action=reject&id=" + id;
    }

    function hideRejectBox() {
        document.getElementById('rejectBox').style.display = 'none';
    }

    // ------- PROFILE POPUP LOGIC -------
    window.addEventListener('DOMContentLoaded', function () {
        // open on uploader click
        document.querySelectorAll('.uploader-link').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                const userId = this.getAttribute('data-user-id');
                const frame  = document.getElementById('profileFrameNotes');
                frame.src    = 'profile.php?id=' + encodeURIComponent(userId);

                document.getElementById('profileModalNotes').style.display = 'flex';
            });
        });

        // close button
        document.getElementById('closeProfileModalNotes').addEventListener('click', function () {
            document.getElementById('profileModalNotes').style.display = 'none';
            document.getElementById('profileFrameNotes').src = '';
        });

        // close when clicking outside
        document.getElementById('profileModalNotes').addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
                document.getElementById('profileFrameNotes').src = '';
            }
        });
    });
    </script>

    <table class="notes-table">
        <tr>
            <th>Semester</th>
            <th>Subject</th>
            <th>Title</th>
            <th>Uploader</th>
            <th>Status</th>
            <th>Uploaded</th>
            <th>File</th>
            <th>Action</th>
        </tr>

        <?php while ($r = $all->fetch_assoc()) { 
            $statusClass = 'status-' . strtolower($r['status']);
        ?>
        <tr>
            <td><?= htmlspecialchars($r['semester']) ?></td>
            <td><?= htmlspecialchars($r['subject']) ?></td>
            <td><?= htmlspecialchars($r['title']) ?></td>

            <!-- uploader name → popup profile -->
            <td>
                <a href="#"
                   class="uploader-link"
                   data-user-id="<?= (int)$r['user_id']; ?>">
                    <?= htmlspecialchars($r['uploader']); ?>
                </a>
            </td>

            <td>
                <span class="status-pill <?= htmlspecialchars($statusClass); ?>">
                    <?= htmlspecialchars(ucfirst($r['status'])); ?>
                </span>
            </td>
            <td><?= htmlspecialchars($r['upload_date']) ?></td>

            <td>
                <?php 
                $filePath = "uploads/" . $r['filename'];
                if (file_exists($filePath)) {
                    echo '<a class="btn small" href="'.$filePath.'" target="_blank">View</a>';
                } else {
                    echo '<span style="color:red;">Missing File</span>';
                }
                ?>
            </td>

            <td>
                <?php if ($r['status'] === "pending") { ?>
                    <a class="btn small"
                       href="admin.php?page=notes&action=approve&id=<?= $r['id'] ?>">
                        Approve
                    </a>

                    <a class="btn small secondary" href="#"
                       onclick="openRejectBox(<?= $r['id'] ?>)">
                        Reject
                    </a>
                <?php } ?>

                <a class="btn small secondary"
                   href="admin.php?page=notes&action=delete&id=<?= $r['id'] ?>"
                   onclick="return confirm('Are you sure you want to delete this note?')">
                    Delete
                </a>
            </td>
        </tr>
        <?php } ?>
    </table>
</div>
