<?php
if (!isset($conn)) {
    require 'db.php';
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminEmail = $_SESSION['email'] ?? '';

/* Fallback fetch admin email by id */
if ($adminEmail === '') {
    $aid = (int)($_SESSION['user_id'] ?? 0);
    if ($aid > 0) {
        $st = $conn->prepare("SELECT email FROM users WHERE id=? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $aid);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $adminEmail = $row['email'] ?? '';
            $st->close();
            if ($adminEmail) {
                $_SESSION['email'] = $adminEmail;
            }
        }
    }
}

/* ACTIONS */
if (isset($_POST['mark_read'])) {
    $sid = (int)($_POST['sid'] ?? 0);
    if ($sid > 0) {
        $st = $conn->prepare("UPDATE suggestions SET is_read=1 WHERE id=?");
        if ($st) {
            $st->bind_param("i", $sid);
            $st->execute();
            $st->close();
        }
    }
    header("Location: admin.php?page=suggestions");
    exit;
}

if (isset($_POST['delete_suggestion'])) {
    $sid = (int)($_POST['sid'] ?? 0);
    if ($sid > 0) {
        $st = $conn->prepare("DELETE FROM suggestions WHERE id=?");
        if ($st) {
            $st->bind_param("i", $sid);
            $st->execute();
            $st->close();
        }
    }
    header("Location: admin.php?page=suggestions");
    exit;
}

/* FETCH */
$suggestions = [];
if ($adminEmail !== '') {
    $st = $conn->prepare("
        SELECT id, user_id, name, email, admin_email, subject, message, is_read, created_at
        FROM suggestions
        WHERE admin_email = ?
        ORDER BY created_at DESC
    ");
    if ($st) {
        $st->bind_param("s", $adminEmail);
        $st->execute();
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) {
            $suggestions[] = $row;
        }
        $st->close();
    }
}
?>

<div class="container">
    <h2>User Suggestions</h2>
    <p style="color:#9ca3af; margin:6px 0 18px;">
        Showing suggestions sent to: <strong><?= htmlspecialchars($adminEmail ?: 'Unknown Admin') ?></strong>
    </p>

    <?php if (!$adminEmail): ?>
        <div style="padding:10px; background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.35); border-radius:10px;">
            Admin email not found in session. Please re-login.
        </div>
    <?php endif; ?>

    <?php if (empty($suggestions)): ?>
        <div style="padding:14px; background:rgba(255,255,255,0.06); border:1px solid rgba(148,163,184,0.25); border-radius:12px;">
            No suggestions yet.
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; margin-top:12px;">
                <thead>
                    <tr style="background:rgba(255,255,255,0.06);">
                        <th style="padding:10px; text-align:left;">From</th>
                        <th style="padding:10px; text-align:left;">Email</th>
                        <th style="padding:10px; text-align:left;">Subject</th>
                        <th style="padding:10px; text-align:left;">Message</th>
                        <th style="padding:10px; text-align:center;">Status</th>
                        <th style="padding:10px; text-align:center;">Date</th>
                        <th style="padding:10px; text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($suggestions as $s): ?>
                    <tr style="border-bottom:1px solid rgba(148,163,184,0.18);">
                        <td style="padding:10px;"><?= htmlspecialchars($s['name']) ?></td>
                        <td style="padding:10px;"><?= htmlspecialchars($s['email']) ?></td>
                        <td style="padding:10px;"><?= htmlspecialchars($s['subject']) ?></td>
                        <td style="padding:10px;"><?= nl2br(htmlspecialchars($s['message'])) ?></td>
                        <td style="padding:10px; text-align:center;">
                            <?php if ((int)$s['is_read'] === 1): ?>
                                <span style="padding:3px 8px; border-radius:999px; font-size:11px; background:#22c55e; color:#052e1a;">Read</span>
                            <?php else: ?>
                                <span style="padding:3px 8px; border-radius:999px; font-size:11px; background:#f97316; color:#1f1300;">Unread</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding:10px; text-align:center;"><?= htmlspecialchars($s['created_at']) ?></td>
                        <td style="padding:10px; text-align:center;">
                            <?php if ((int)$s['is_read'] === 0): ?>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="sid" value="<?= (int)$s['id'] ?>">
                                <button class="btn small" name="mark_read">Mark Read</button>
                            </form>
                            <?php endif; ?>

                            <form method="post" style="display:inline;">
                                <input type="hidden" name="sid" value="<?= (int)$s['id'] ?>">
                                <button class="btn small secondary" name="delete_suggestion"
                                        onclick="return confirm('Delete this suggestion?')">
                                    Delete
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
