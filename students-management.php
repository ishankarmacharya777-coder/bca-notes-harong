<?php
// student-management.php

// make sure DB connection exists (comes from admin.php)
if (!isset($conn)) {
    require 'db.php';
}

/* -------------------- READ FILTERS FROM GET -------------------- */

$search          = trim($_GET['search'] ?? '');
$filter_semester = trim($_GET['filter_semester'] ?? '');
$filter_status   = trim($_GET['filter_status'] ?? '');  // all / banned / active

/*
 |---------------------------------------------------
 | ACTION HANDLER  (ban / unban / reset strikes)
 |---------------------------------------------------
*/
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id     = (int)$_GET['id'];
    $action = $_GET['action'];

    if ($id > 0) {
        // MANUAL BAN
        if ($action === 'ban') {
            $stmt = $conn->prepare("UPDATE users SET is_banned = 1 WHERE id = ? AND role = 'student'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }

        // UNBAN
        if ($action === 'unban') {
            $stmt = $conn->prepare("UPDATE users SET is_banned = 0 WHERE id = ? AND role = 'student'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }

        // RESET STRIKES
        if ($action === 'reset_strikes') {
            $stmt = $conn->prepare("UPDATE users SET strikes = 0 WHERE id = ? AND role = 'student'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }
    }

    header("Location: admin.php?page=students");
    exit;
}

/*
 |---------------------------------------------------
 | FETCH SEMESTERS OPTIONS (FROM USERS.current_semester)
 |---------------------------------------------------
*/

$semRes = $conn->query("
    SELECT DISTINCT current_semester 
    FROM users 
    WHERE role = 'student' 
      AND current_semester IS NOT NULL 
      AND current_semester <> ''
    ORDER BY current_semester+0, current_semester
");
$semesterOptions = [];
if ($semRes) {
    while ($row = $semRes->fetch_assoc()) {
        $semesterOptions[] = $row['current_semester'];
    }
}

/*
 |---------------------------------------------------
 | FETCH STUDENTS (WITH FILTERS)
 |---------------------------------------------------
*/

$sql = "
    SELECT 
        id, name, email, role, current_semester, faculty, roll_no,
        strikes, is_banned
    FROM users
    WHERE role = 'student'
";

$where  = [];
$params = [];
$types  = '';

// search by name / email / roll
if ($search !== '') {
    $where[]  = "(name LIKE ? OR email LIKE ? OR roll_no LIKE ?)";
    $types   .= "sss";
    $like     = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
// semester filter
if ($filter_semester !== '') {
    $where[]  = "current_semester = ?";
    $types   .= "s";
    $params[] = $filter_semester;
}

// status filter
if ($filter_status === 'banned') {
    $where[] = "is_banned = 1";
} elseif ($filter_status === 'active') {
    $where[] = "is_banned = 0";
}

if ($where) {
    $sql .= " AND " . implode(" AND ", $where);
}

// sort by name (no created_at now)
$sql .= " ORDER BY name ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Query prepare error: " . $conn->error);
}

// Bind parameters ONLY if we have some (search or semester filter)
if ($types !== '' && !empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$students = $stmt->get_result();

?>

<style>
/* ========== STUDENT MANAGEMENT STYLES ========== */
.students-container {
    width: 90%;
    margin: 30px auto;
    background: rgba(15, 23, 42, 0.95);
    padding: 20px 24px;
    border-radius: 16px;
    box-shadow: 0 15px 35px rgba(0,0,0,0.6);
    color: #f9fafb;
    font-family: 'Poppins', sans-serif;
}
.students-container h2 {
    margin-top: 0;
    margin-bottom: 12px;
    letter-spacing: .03em;
}
.students-filter-form {
    margin-bottom: 15px;
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}
.students-filter-form input[type="text"],
.students-filter-form select {
    padding: 6px 8px;
    border-radius: 8px;
    border: 1px solid #4b5563;
    background: #020617;
    color: #e5e7eb;
    min-width: 180px;
}
.students-filter-form input::placeholder {
    color: #f9fafc;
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
    color: #eff0f3;
}
.btn.small {
    padding: 4px 10px;
    font-size: 12px;
}
.btn.secondary {
    background: #381c1c;
    color: #e5e7eb;
    border: 1px solid #4b5563;
}
.btn.danger {
    background: #ef4444;
    color: #f9fafb;
}
.btn.warning {
    background: #f97316;
    color: #0b1120;
}
.btn:hover {
    filter: brightness(1.05);
}

/* Table */
.students-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
    background: #020617;
    border-radius: 10px;
    overflow: hidden;
}
.students-table th,
.students-table td {
    padding: 8px 10px;
    font-size: 13px;
    border-bottom: 1px solid #1f2937;
    text-align: left;
}
.students-table th {
    background: #111827;
    color: #e5e7eb;
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: .08em;
}
.students-table tr:nth-child(even) {
    background: #5f666d;
}
.students-table tr:hover {
    background: #598fdb;
}
.students-table tr:nth-child(odd) {
    background: #5f666d;
}
.students-table tr:hover {
    background: #598fdb;
}

/* Chips / pills */
.semester-pill {
    display:inline-block;
    padding: 2px 8px;
    border-radius:999px;
    font-size:11px;
    background: rgba(56,189,248,0.1);
    color:#38bdf8;
}
.banned-pill {
    display:inline-block;
    padding: 2px 8px;
    border-radius:999px;
    font-size:11px;
    background: rgba(239,68,68,0.1);
    color:#fca5a5;
}
.active-pill {
    display:inline-block;
    padding: 2px 8px;
    border-radius:999px;
    font-size:11px;
    background: rgba(34,197,94,0.1);
    color:#86efac;
}
.strikes-pill {
    display:inline-block;
    padding: 2px 8px;
    border-radius:999px;
    font-size:11px;
    background: rgba(251,191,36,0.1);
    color:#facc15;
}
.profile-link {
    color:#38bdf8;
    text-decoration:none;
    cursor:pointer;
}
.profile-link:hover {
    text-decoration:underline;
}

/* ----- PROFILE POPUP MODAL ----- */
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
#profileFrameAdmin {
    width:100%;
    height:100%;
    border:0;
}
</style>

<div class="students-container">
    <h2>Student Management</h2>

    <!-- FILTER & SEARCH BAR -->
    <form method="get" class="students-filter-form">
        <input type="hidden" name="page" value="students">

        <input type="text"
               name="search"
               placeholder="Search by name, email or roll no"
               value="<?= htmlspecialchars($search) ?>">

        <select name="filter_semester">
            <option value="">All Semesters</option>
            <?php foreach ($semesterOptions as $sem): ?>
                <option value="<?= htmlspecialchars($sem) ?>"
                    <?= $filter_semester === $sem ? 'selected' : '' ?>>
                    Semester <?= htmlspecialchars($sem) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <!-- <select name="filter_status">
            <option value="" <?= $filter_status === '' ? 'selected' : '' ?>>All Status</option>
            <option value="active" <?= $filter_status === 'active' ? 'selected' : '' ?>>Active Only</option>
            <option value="banned" <?= $filter_status === 'banned' ? 'selected' : '' ?>>Banned Only</option>
        </select> -->

        <button type="submit" class="btn">Filter</button>
        <a href="admin.php?page=students" class="btn secondary">Reset</a>
    </form>

    <table class="students-table">
        <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Semester</th>
            <th>Faculty</th>
            <th>Roll No</th>
            <th>Strikes</th>
            <th>Status</th>
            <th>Action</th>
        </tr>

        <?php while ($s = $students->fetch_assoc()): ?>
            <?php
                $isBanned    = (int)$s['is_banned'] === 1;
                $strikeCount = (int)$s['strikes'];
            ?>
            <tr>
                <td>
                    <!-- Open profile in popup -->
                    <a href="#"
                       class="profile-link"
                       data-user-id="<?= (int)$s['id']; ?>">
                        <?= htmlspecialchars($s['name']); ?>
                    </a>
                </td>
                <td><?= htmlspecialchars($s['email']); ?></td>
                <td>
                    <?php if (!empty($s['current_semester'])): ?>
                        <span class="semester-pill">
                            Sem <?= htmlspecialchars($s['current_semester']); ?>
                        </span>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($s['faculty'] ?? '-'); ?></td>
                <td><?= htmlspecialchars($s['roll_no'] ?? '-'); ?></td>
                <td>
                    <span class="strikes-pill">
                        <?= $strikeCount; ?> strike<?= $strikeCount === 1 ? '' : 's'; ?>
                    </span>
                </td>
                <td>
                    <?php if ($isBanned): ?>
                        <span class="banned-pill">Banned</span>
                    <?php else: ?>
                        <span class="active-pill">Active</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($isBanned): ?>
                        <a class="btn small"
                           href="admin.php?page=students&action=unban&id=<?= $s['id']; ?>"
                           onclick="return confirm('Unban this student?');">
                            Unban
                        </a>
                    <?php else: ?>
                        <a class="btn small danger"
                           href="admin.php?page=students&action=ban&id=<?= $s['id']; ?>"
                           onclick="return confirm('Ban this student?');">
                            Ban
                        </a>
                    <?php endif; ?>

                    <a class="btn small warning"
                       href="admin.php?page=students&action=reset_strikes&id=<?= $s['id']; ?>"
                       onclick="return confirm('Reset strikes for this student?');">
                        Reset Strikes
                    </a>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<!-- PROFILE POPUP MODAL -->
<div id="profileModalAdmin" class="profile-modal-overlay">
    <div class="profile-modal-content">
        <div class="profile-modal-header">
            <span>Student Profile</span>
            <button type="button" id="closeProfileModalBtn">Close</button>
        </div>
        <div class="profile-modal-body">
            <iframe id="profileFrameAdmin" src=""></iframe>
        </div>
    </div>
</div>

<script>
// open profile modal when clicking student name
document.querySelectorAll('.profile-link').forEach(function (link) {
    link.addEventListener('click', function (e) {
        e.preventDefault();
        var userId = this.getAttribute('data-user-id');
        var frame  = document.getElementById('profileFrameAdmin');
        frame.src  = 'profile.php?id=' + encodeURIComponent(userId);

        document.getElementById('profileModalAdmin').style.display = 'flex';
    });
});

// close modal
document.getElementById('closeProfileModalBtn').addEventListener('click', function () {
    document.getElementById('profileModalAdmin').style.display = 'none';
    document.getElementById('profileFrameAdmin').src = '';
});

// close when clicking outside
document.getElementById('profileModalAdmin').addEventListener('click', function(e) {
    if (e.target === this) {
        this.style.display = 'none';
        document.getElementById('profileFrameAdmin').src = '';
    }
});
</script>
