<?php
// sem-sub-management.php

// make sure DB connection exists (comes from admin.php)
if (!isset($conn)) {
    require 'db.php';
}

$msg = '';
$err = '';

/*
 |---------------------------------------------------
 |  HANDLE FORM ACTIONS (NO header() HERE)
 |---------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ADD SEMESTER
    if (isset($_POST['add_semester'])) {
        $sem = trim($_POST['new_semester'] ?? '');

        if ($sem !== '') {
            $stmt = $conn->prepare("INSERT INTO semesters (semester_name) VALUES (?)");
            if ($stmt) {
                $stmt->bind_param("s", $sem);
                if ($stmt->execute()) {
                    $msg = "Semester '{$sem}' added.";
                } else {
                    $err = "Failed to add semester.";
                }
                $stmt->close();
            } else {
                $err = "Prepare failed (add_semester): " . $conn->error;
            }
        }
    }

    // DELETE SEMESTER  (and its subjects)
    if (isset($_POST['delete_semester'])) {
        $sid = (int)($_POST['semester_id'] ?? 0);

        if ($sid > 0) {
            // delete subjects of this semester first (optional but clean)
            $stmtSub = $conn->prepare("DELETE FROM subjects WHERE semester = ?");
            if ($stmtSub) {
                $stmtSub->bind_param("i", $sid);
                $stmtSub->execute();
                $stmtSub->close();
            }

            $stmt = $conn->prepare("DELETE FROM semesters WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $sid);
                if ($stmt->execute()) {
                    $msg = "Semester deleted (and its subjects removed).";
                } else {
                    $err = "Failed to delete semester. It may be used somewhere else.";
                }
                $stmt->close();
            } else {
                $err = "Prepare failed (delete_semester): " . $conn->error;
            }
        }
    }

    // ADD SUBJECT
    if (isset($_POST['add_subject'])) {
        $sid = (int)($_POST['sem_id'] ?? 0);
        $sub = trim($_POST['new_subject'] ?? '');

        if ($sid > 0 && $sub !== '') {
            $stmt = $conn->prepare("INSERT INTO subjects (semester, subject_name) VALUES (?, ?)");
            if ($stmt) {
                $stmt->bind_param("is", $sid, $sub);
                if ($stmt->execute()) {
                    $msg = "Subject '{$sub}' added.";
                } else {
                    $err = "Failed to add subject.";
                }
                $stmt->close();
            } else {
                $err = "Prepare failed (add_subject): " . $conn->error;
            }
        }
    }

    // DELETE SUBJECT
    if (isset($_POST['delete_subject'])) {
        $subid = (int)($_POST['subject_id'] ?? 0);

        if ($subid > 0) {
            $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $subid);
                if ($stmt->execute()) {
                    $msg = "Subject deleted.";
                } else {
                    $err = "Failed to delete subject.";
                }
                $stmt->close();
            } else {
                $err = "Prepare failed (delete_subject): " . $conn->error;
            }
        }
    }
}

/*
 |---------------------------------------------------
 | FETCH DATA AFTER CHANGES
 |---------------------------------------------------
*/
$semesters  = $conn->query("SELECT id, semester_name FROM semesters ORDER BY semester_name+0, semester_name");
$semesters2 = $conn->query("SELECT id, semester_name FROM semesters ORDER BY semester_name+0, semester_name");

$subjects = $conn->query("
    SELECT s.id, s.subject_name, sem.semester_name 
    FROM subjects s 
    JOIN semesters sem ON s.semester = sem.id
    ORDER BY sem.semester_name+0, sem.semester_name, s.subject_name
");
?>

<div class="container">
    <h2>Semester & Subject Management</h2>

    <?php if ($msg): ?>
        <p style="color:#4ade80; margin-top:10px;"><?= htmlspecialchars($msg) ?></p>
    <?php endif; ?>
    <?php if ($err): ?>
        <p style="color:#fca5a5; margin-top:10px;"><?= htmlspecialchars($err) ?></p>
    <?php endif; ?>

    <!-- ADD SEMESTER -->
    <form method="POST" style="margin:20px 0;">
        <input type="text" name="new_semester" placeholder="Add New Semester (e.g. 4)" required>
        <button type="submit" name="add_semester" class="btn">Add Semester</button>
    </form>

    <!-- DELETE SEMESTER -->
    <form method="POST" style="margin:20px 0;">
        <select name="semester_id" required>
            <option value="">Select Semester to Delete</option>
            <?php while ($s = $semesters->fetch_assoc()): ?>
                <option value="<?= (int)$s['id'] ?>">
                    <?= htmlspecialchars($s['semester_name']) ?>
                </option>
            <?php endwhile; ?>
        </select>
        <button type="submit" name="delete_semester" class="btn secondary"
                onclick="return confirm('Delete this semester and all its subjects?');">
            Delete Semester
        </button>
    </form>

    <hr style="border-color:#1f2937; margin:20px 0;">

    <!-- ADD SUBJECT -->
    <form method="POST" style="margin:20px 0;">
        <select name="sem_id" required>
            <option value="">Select Semester</option>
            <?php while ($s2 = $semesters2->fetch_assoc()): ?>
                <option value="<?= (int)$s2['id'] ?>">
                    <?= htmlspecialchars($s2['semester_name']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <input type="text" name="new_subject" placeholder="New Subject Name" required>
        <button type="submit" name="add_subject" class="btn">Add Subject</button>
    </form>

    <!-- DELETE SUBJECT -->
    <form method="POST" style="margin:20px 0;">
        <select name="subject_id" required>
            <option value="">Select Subject to Delete</option>
            <?php while ($sub = $subjects->fetch_assoc()): ?>
                <option value="<?= (int)$sub['id'] ?>">
                    <?= htmlspecialchars($sub['subject_name']) ?> (Sem <?= htmlspecialchars($sub['semester_name']) ?>)
                </option>
            <?php endwhile; ?>
        </select>
        <button type="submit" name="delete_subject" class="btn secondary"
                onclick="return confirm('Delete this subject?');">
            Delete Subject
        </button>
    </form>
</div>
