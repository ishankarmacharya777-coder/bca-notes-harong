<?php
session_start();
require_once "db.php";

/* ==========================
   ONLY LOGGED-IN STUDENTS
========================== */
$role = strtolower($_SESSION['role'] ?? '');
if (empty($_SESSION['user_id']) || $role !== 'student') {
    header("Location: login.html?next=contact.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

/* ==========================
   Prefill from DB
========================== */
$prefillName  = $_SESSION['name'] ?? '';
$prefillEmail = $_SESSION['email'] ?? '';

if ($prefillEmail === '') {
    $meStmt = $conn->prepare("SELECT name, email FROM users WHERE id = ? LIMIT 1");
    if (!$meStmt) die("Prepare failed (me): " . $conn->error);

    $meStmt->bind_param("i", $user_id);
    $meStmt->execute();
    $me = $meStmt->get_result()->fetch_assoc();
    $meStmt->close();

    if ($me) {
        $prefillName  = $prefillName ?: ($me['name'] ?? '');
        $prefillEmail = $me['email'] ?? '';
        $_SESSION['email'] = $prefillEmail;
    }
}

/* ==========================
   Fetch Admins
========================== */
$admins = [];
$adminRes = $conn->query("SELECT name, email FROM users WHERE role='admin' ORDER BY name ASC");
if ($adminRes) {
    while ($row = $adminRes->fetch_assoc()) {
        $admins[] = $row;
    }
}

if (!$admins) {
    $admins = [
        ['name' => 'Admin 1', 'email' => 'isankarmacharya63@gmail.com'],
        ['name' => 'Admin 2', 'email' => 'surjita22@gmail.com'],
    ];
}

$success = "";
$error   = "";

/* ==========================
   Submit Suggestion
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['name'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $admin_email = trim($_POST['admin_email'] ?? '');
    $subject     = trim($_POST['subject'] ?? '');
    $message     = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $admin_email === '' || $subject === '' || $message === '') {
        $error = "Please fill all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email.";
    } else {
        $adminEmails = array_map(fn($a) => strtolower($a['email']), $admins);
        if (!in_array(strtolower($admin_email), $adminEmails, true)) {
            $error = "Invalid admin selection.";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO suggestions (user_id, name, email, admin_email, subject, message)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            if (!$stmt) {
                die("Prepare failed (insert suggestion): " . $conn->error);
            }

            $stmt->bind_param("isssss", $user_id, $name, $email, $admin_email, $subject, $message);

            if ($stmt->execute()) {
                $success = "Thanks! Your suggestion has been sent.";
                $_POST = []; // clear form
            } else {
                $error = "Execute failed: " . $stmt->error;
            }

            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Suggestions</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    :root{
        --bg1:#000; --bg2:#0f2027; --bg3:#203a43; --bg4:#2c5364;
        --panel: rgba(255,255,255,0.08);
        --border: rgba(148,163,184,0.35);
        --text:#f8fafc; --muted:#cbd5e1;
        --accent:#06b6d4; --btn:#22c55e;
        --danger:#ef4444;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    body{
        font-family:'Poppins', sans-serif;
        min-height:100vh;
        background: linear-gradient(135deg,var(--bg1),var(--bg2),var(--bg3),var(--bg4));
        color:var(--text);
        padding:30px 16px 60px;
    }
    .wrap{
        max-width: 900px;
        margin: 0 auto;
        display:grid;
        grid-template-columns: 1fr 1.2fr;
        gap: 24px;
    }
    @media (max-width: 820px){ .wrap{grid-template-columns:1fr} }
    .card{
        background: var(--panel);
        border: 1px solid var(--border);
        border-radius: 16px;
        padding: 22px;
        box-shadow: 0 18px 45px rgba(0,0,0,0.45);
        backdrop-filter: blur(10px);
    }
    h1{font-size: 1.6rem;margin-bottom: 12px;}
    label{
        display:block; margin: 10px 0 6px;
        font-size: 0.92rem; color: var(--muted);
    }
    input, select, textarea{
        width: 100%; padding: 10px 12px;
        border-radius: 10px;
        border: 1px solid rgba(148,163,184,0.35);
        background: rgba(2,6,23,0.65);
        color: var(--text);
        outline: none;
    }
    textarea{min-height: 140px; resize: vertical;}
    .row{
        display:grid; grid-template-columns: 1fr 1fr; gap: 12px;
    }
    @media (max-width: 520px){ .row{grid-template-columns:1fr} }
    .btn{
        display:inline-flex; align-items:center; justify-content:center;
        padding: 10px 16px; border-radius: 999px; border: 0;
        font-weight: 600; cursor: pointer; text-decoration:none;
        color: #062e1a; background: var(--btn);
        margin-top: 14px;
        box-shadow: 0 10px 26px rgba(34,197,94,0.35);
    }
    .btn.secondary{
        background: transparent; color: var(--text);
        border: 1px solid var(--border); box-shadow:none;
        margin-left: 8px;
    }
    .msg{
        padding: 10px 12px; border-radius: 10px;
        margin-bottom: 12px; font-size: 0.92rem;
    }
    .msg.success{
        background: rgba(34,197,94,0.12);
        border: 1px solid rgba(34,197,94,0.35);
        color: #86efac;
    }
    .msg.error{
        background: rgba(239,68,68,0.12);
        border: 1px solid rgba(239,68,68,0.35);
        color: #fca5a5;
    }
</style>
</head>
<body>

<div class="wrap">

    <div class="card">
        <h1>Admin Contacts</h1>
        <p style="color:var(--muted); margin-bottom:10px;">
            Only logged-in students can send suggestions.
        </p>
        <div style="margin-top:18px;">
            <a class="btn secondary" href="dashboard.php">Dashboard</a>
            <a class="btn secondary" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="card">
        <h1>Send a Suggestion</h1>

        <?php if ($success): ?>
            <div class="msg success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="msg error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="row">
                <div>
                    <label>Your Name</label>
                    <input type="text" name="name" required
                           value="<?= htmlspecialchars($_POST['name'] ?? $prefillName) ?>">
                </div>
                <div>
                    <label>Your Email</label>
                    <input type="email" name="email" required
                           value="<?= htmlspecialchars($_POST['email'] ?? $prefillEmail) ?>">
                </div>
            </div>

            <label>Choose Admin</label>
            <select name="admin_email" required>
                <option value="">-- Select Admin --</option>
                <?php foreach ($admins as $a): ?>
                    <option value="<?= htmlspecialchars($a['email']) ?>"
                        <?= (!empty($_POST['admin_email']) && $_POST['admin_email'] === $a['email']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($a['name']) ?> (<?= htmlspecialchars($a['email']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Subject</label>
            <input type="text" name="subject" required
                   value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>">

            <label>Your Message</label>
            <textarea name="message" required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>

            <button class="btn" type="submit">Send Suggestion</button>
        </form>
    </div>

</div>

<?php if (file_exists('footer.php')) include 'footer.php'; ?>
</body>
</html>
