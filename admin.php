<?php
session_start();
ob_start(); // allow headers inside included files
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'db.php';

/* ==========================
   AUTH CHECK
========================== */
$role = strtolower($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || $role !== 'admin') {
    header("Location: login.html");
    exit;
}

$admin_id = (int)$_SESSION['user_id'];
$name     = $_SESSION['name'] ?? 'Admin';
$page     = $_GET['page'] ?? 'dashboard';

/* =========================================================
   SUGGESTION NOTIFICATION (BELL)
   ✅ This project uses admin_email (NOT admin_id)
   Table expected:
   suggestions(
       id, user_id, name, email, admin_email,
       subject, message, is_read, created_at
   )
========================================================= */

/* ---- Resolve admin email from session OR DB ---- */
$adminEmail = $_SESSION['email'] ?? '';

if ($adminEmail === '') {
    $st = $conn->prepare("SELECT email FROM users WHERE id=? LIMIT 1");
    if ($st) {
        $st->bind_param("i", $admin_id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $adminEmail = $row['email'] ?? '';
        $st->close();

        if ($adminEmail) {
            $_SESSION['email'] = $adminEmail;
        }
    }
}

/* ---- Mark single suggestion as read ---- */
if (isset($_GET['action'], $_GET['sid']) && $_GET['action'] === 'read_suggestion') {
    $sid = (int)$_GET['sid'];

    if ($sid > 0 && $adminEmail !== '') {
        $u = $conn->prepare("UPDATE suggestions SET is_read = 1 WHERE id = ? AND admin_email = ? LIMIT 1");
        if ($u) {
            $u->bind_param("is", $sid, $adminEmail);
            $u->execute();
            $u->close();
        }
    }

    $return = $_GET['return'] ?? 'dashboard';
    header("Location: admin.php?page=" . urlencode($return));
    exit;
}

/* ---- Mark all suggestions as read ---- */
if (isset($_GET['action']) && $_GET['action'] === 'read_all_suggestions') {

    if ($adminEmail !== '') {
        $u = $conn->prepare("UPDATE suggestions SET is_read = 1 WHERE admin_email = ?");
        if ($u) {
            $u->bind_param("s", $adminEmail);
            $u->execute();
            $u->close();
        }
    }

    $return = $_GET['return'] ?? 'dashboard';
    header("Location: admin.php?page=" . urlencode($return));
    exit;
}

/* ---- Fetch unread count + latest suggestions ---- */
$unreadCount = 0;
$latestSuggestions = [];

if ($adminEmail !== '') {

    // Unread count
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS c
        FROM suggestions
        WHERE admin_email = ? AND is_read = 0
    ");
    if ($countStmt) {
        $countStmt->bind_param("s", $adminEmail);
        $countStmt->execute();
        $unreadCount = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $countStmt->close();
    }

    // Latest suggestions (for dropdown)
    $listStmt = $conn->prepare("
        SELECT id, user_id, name AS sender_name, subject, message, is_read, created_at
        FROM suggestions
        WHERE admin_email = ?
        ORDER BY created_at DESC
        LIMIT 6
    ");
    if ($listStmt) {
        $listStmt->bind_param("s", $adminEmail);
        $listStmt->execute();
        $rs = $listStmt->get_result();
        while ($row = $rs->fetch_assoc()) {
            $latestSuggestions[] = $row;
        }
        $listStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        /* ====== GLOBAL ====== */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            font-family: "Poppins", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: radial-gradient(circle at top, #ebecf0 0, #fafafc 40%, #f7f2f2 100%);
            color: #0d1013;
        }   
        a { text-decoration: none; color: inherit; }

        /* ====== HEADER / TOP BAR ====== */
        header {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(15, 23, 42, 0.98);
            border-bottom: 1px solid rgba(148, 163, 184, 0.45);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.8);
        }
        .header-inner {
            max-width: 1200px;
            margin: 0 auto;
            padding: 14px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        header h1 {
            font-size: 1.35rem;
            letter-spacing: 0.06em;
            font-weight: 600;
            color: #e5e7eb;
        }
        header h1 span { color: #22c55e; }

        .nav-buttons {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-nav {
            padding: 8px 16px;
            border-radius: 999px;
            font-size: 0.9rem;
            font-weight: 600;
            border: 1px solid transparent;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease, border-color 0.15s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-nav-green {
            background: #22c55e;
            color: #022c22;
            box-shadow: 0 0 18px rgba(34, 197, 94, 0.35);
        }
        .btn-nav-aqua {
            background: #06b6d4;
            color: #022c22;
            box-shadow: 0 0 18px rgba(6, 182, 212, 0.35);
        }
        .btn-nav:hover {
            transform: translateY(-1px);
            box-shadow: 0 0 22px rgba(148, 163, 184, 0.5);
            border-color: rgba(148, 163, 184, 0.6);
        }

        /* ===== NOTIFICATION BELL ===== */
        .notif-wrap { position: relative; display: inline-flex; align-items: center; }
        .notif-bell {
            position: relative;
            width: 40px; height: 40px;
            border-radius: 999px;
            border: 1px solid rgba(148,163,184,0.45);
            background: rgba(2,6,23,0.7);
            color: #e5e7eb;
            font-size: 18px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
        }
        .notif-bell:hover {
            transform: translateY(-1px);
            border-color: rgba(148,163,184,0.9);
            box-shadow: 0 0 18px rgba(148,163,184,0.35);
        }
        .notif-badge {
            position: absolute;
            top: -6px; right: -6px;
            min-width: 18px; height: 18px;
            padding: 0 5px;
            border-radius: 999px;
            background: #ef4444;
            color: white;
            font-size: 11px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #0b1120;
        }

        .notif-dropdown {
            position: absolute;
            right: 0;
            top: 50px;
            width: 320px;
            background: #0b1120;
            border: 1px solid rgba(148,163,184,0.35);
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.8);
            overflow: hidden;
            display: none;
            z-index: 2000;
        }
        .notif-dropdown.show { display: block; }

        .notif-head {
            padding: 12px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(15,23,42,0.95);
            font-weight: 600;
            border-bottom: 1px solid rgba(148,163,184,0.2);
        }
        .notif-head small { color: #9ca3af; font-weight: 500; }

        .notif-empty {
            padding: 16px 14px;
            color: #9ca3af;
            font-size: 0.9rem;
        }

        .notif-item {
            display: block;
            padding: 12px 14px;
            border-bottom: 1px solid rgba(148,163,184,0.12);
            color: #e5e7eb;
        }
        .notif-item.unread { background: rgba(34,197,94,0.08); }
        .notif-item.read { opacity: 0.75; }

        .notif-title { font-size: 0.95rem; font-weight: 600; margin-bottom: 2px; }
        .notif-meta  { font-size: 0.75rem; color: #94a3b8; margin-bottom: 4px; }
        .notif-msg   { font-size: 0.82rem; color: #cbd5e1; }
        .notif-time  { font-size: 0.7rem; color: #64748b; margin-top: 6px; }

        .notif-footer {
            padding: 10px 14px;
            background: rgba(15,23,42,0.95);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .notif-footer a {
            font-size: 0.8rem;
            color: #38bdf8;
        }
        .notif-footer a.markall {
            color: #a7f3d0;
        }

        /* ====== MAIN WRAPPER ====== */
        .page-wrapper {
            max-width: 1200px;
            margin: 30px auto 40px;
            padding: 0 20px;
        }

        /* ====== ADMIN DASHBOARD CARDS ====== */
        .dashboard-container { text-align: center; }
        .dashboard-container h2 {
            font-size: 1.6rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            margin-bottom: 10px;
        }
        .dashboard-subtitle {
            font-size: 0.9rem;
            color: #9ca3af;
            margin-bottom: 28px;
        }

        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 26px;
            margin-top: 10px;
        }

        .card {
            background: radial-gradient(circle at top, #020617 0, #020617 60%, #000 100%);
            border-radius: 18px;
            padding: 26px 20px;
            color: #e5e7eb;
            border: 1px solid rgba(59, 130, 246, 0.5);
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.9);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 1rem;
            font-weight: 500;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            position: relative;
            overflow: hidden;
        }
        .card::before {
            content: "";
            position: absolute;
            inset: -35%;
            background: radial-gradient(circle at top, rgba(34, 197, 94, 0.08), transparent 60%);
            opacity: 0;
            transition: opacity 0.18s ease;
            pointer-events: none;
        }
        .card:hover {
            transform: translateY(-6px);
            box-shadow: 0 26px 60px rgba(15, 23, 42, 0.95);
            border-color: rgba(243, 243, 246, 0.7);
        }
        .card:hover::before { opacity: 1; }
        .card img {
            width: 80px; height: 80px;
            object-fit: contain;
            margin-bottom: 8px;
            filter: drop-shadow(0 0 14px rgba(148, 163, 184, 0.6));
        }
        .card-title { font-size: 1.05rem; margin-top: 6px; }
        .card-sub { font-size: 0.8rem; color: #9ca3af; }

        /* ====== GENERIC .container / .btn FOR INCLUDED PAGES ====== */
        .container {
            width: 100%;
            margin: 25px auto 0;
            background: rgba(15, 23, 42, 0.96);
            padding: 20px 22px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
        }

        .btn {
            display: inline-block;
            padding: 8px 14px;
            border-radius: 10px;
            border: none;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            background: #22c55e;
            color: #022c22;
            transition: .15s ease;
        }
        .btn:hover { filter: brightness(1.05); transform: translateY(-1px); }
        .btn.small { padding: 4px 10px; font-size: 0.75rem; }
        .btn.secondary {
            background: #0f172a;
            color: #e5e7eb;
            border: 1px solid #4b5563;
        }

        /* helpful form styles for sem/subject pages */
        .container form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .container input[type="text"],
        .container select {
            padding: 9px 10px;
            border-radius: 8px;
            border: 1px solid rgba(148,163,184,0.35);
            background: rgba(2,6,23,0.6);
            color: #e5e7eb;
            outline: none;
            min-width: 220px;
        }
        .container hr {
            border: none;
            border-top: 1px solid rgba(148,163,184,0.2);
            margin: 18px 0;
            width: 100%;
        }

        /* Small screens */
        @media (max-width: 640px) {
            .header-inner { flex-direction: column; align-items: flex-start; }
            .nav-buttons { width: 100%; justify-content: flex-start; flex-wrap: wrap; }
            .page-wrapper { margin-top: 20px; }
            .notif-dropdown { width: 92vw; }
        }
    </style>
</head>
<body>

<header>
    <div class="header-inner">
        <h1>Admin Panel – <span><?= htmlspecialchars($name) ?></span></h1>

        <div class="nav-buttons">

            <!-- 🔔 Suggestions Notification -->
            <div class="notif-wrap">
                <button type="button" class="notif-bell" id="notifBell" title="Suggestions">
                    🔔
                    <?php if ($unreadCount > 0): ?>
                        <span class="notif-badge"><?= $unreadCount ?></span>
                    <?php endif; ?>
                </button>

                <div class="notif-dropdown" id="notifDropdown">
                    <div class="notif-head">
                        <span>Suggestions</span>
                        <small><?= $unreadCount ?> unread</small>
                    </div>

                    <?php if ($adminEmail === ''): ?>
                        <div class="notif-empty">Admin email not found. Please re-login.</div>

                    <?php elseif (empty($latestSuggestions)): ?>
                        <div class="notif-empty">No suggestions yet.</div>

                    <?php else: ?>
                        <?php foreach ($latestSuggestions as $s):
                            $sid    = (int)$s['id'];
                            $sub    = trim($s['subject'] ?? '');
                            $msg    = trim($s['message'] ?? '');
                            $sender = $s['sender_name'] ?? 'Student';
                            $isRead = (int)$s['is_read'] === 1;
                        ?>
                            <a class="notif-item <?= $isRead ? 'read' : 'unread' ?>"
                               href="admin.php?action=read_suggestion&sid=<?= $sid ?>&return=<?= htmlspecialchars($page) ?>">
                                <div class="notif-title">
                                    <?= htmlspecialchars($sub !== '' ? $sub : 'Suggestion') ?>
                                </div>
                                <div class="notif-meta">
                                    from <?= htmlspecialchars($sender) ?>
                                </div>
                                <div class="notif-msg">
                                    <?= htmlspecialchars(mb_strimwidth($msg, 0, 70, '...')) ?>
                                </div>
                                <div class="notif-time">
                                    <?= htmlspecialchars($s['created_at']) ?>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="notif-footer">
                        <a class="markall"
                           href="admin.php?action=read_all_suggestions&return=<?= htmlspecialchars($page) ?>">
                            Mark all read
                        </a>
                        <a href="admin.php?page=suggestions">View all</a>
                    </div>
                </div>
            </div>

            <a href="admin.php" class="btn-nav btn-nav-green">Dashboard</a>
            <a href="logout.php" class="btn-nav btn-nav-aqua">Logout</a>
        </div>
    </div>
</header>

<div class="page-wrapper">
<?php
// ROUTER
if ($page === 'dashboard') {
?>
    <div class="dashboard-container">
        <h2>ADMIN DASHBOARD</h2>
        <p class="dashboard-subtitle">Manage notes, students and semester/subject settings from here.</p>

        <div class="card-grid">
            <a href="admin.php?page=notes" class="card">
                <img src="https://cdn-icons-png.flaticon.com/512/1827/1827300.png" alt="Notes icon">
                <div class="card-title">Notes Management</div>
                <div class="card-sub">Approve, reject or delete uploaded notes</div>
            </a>

            <a href="admin.php?page=students" class="card">
                <img src="https://cdn-icons-png.flaticon.com/512/3135/3135810.png" alt="Student icon">
                <div class="card-title">Student Management</div>
                <div class="card-sub">View, ban or unban students</div>
            </a>

            <a href="admin.php?page=sem_sub" class="card">
                <img src="https://cdn-icons-png.flaticon.com/512/2995/2995620.png" alt="Semester icon">
                <div class="card-title">Semester & Subject</div>
                <div class="card-sub">Manage semester & subject list</div>
            </a>

          
        </div>
    </div>
<?php
} elseif ($page === 'notes') {
    include 'notes-management.php';
} elseif ($page === 'sem_sub') {
    include 'sem-sub-management.php';
} elseif ($page === 'students') {
    include 'students-management.php';
} elseif ($page === 'suggestions') {
    if (file_exists('suggestions-management.php')) {
        include 'suggestions-management.php';
    } else {
        echo '<div class="container"><h2>Suggestions</h2><p>Create <b>suggestions-management.php</b> to view all suggestions here.</p></div>';
    }
}
?>
</div>

<?php
if (file_exists('footer.php')) {
    include 'footer.php';
}
?>

<script>
    const bell = document.getElementById("notifBell");
    const dd   = document.getElementById("notifDropdown");

    if (bell && dd) {
        bell.addEventListener("click", (e) => {
            e.stopPropagation();
            dd.classList.toggle("show");
        });

        document.addEventListener("click", () => {
            dd.classList.remove("show");
        });
    }
</script>

<?php ob_end_flush(); ?>
</body>
</html>
