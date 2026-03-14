<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$name = $_SESSION['name'] ?? 'Student';
$role = $_SESSION['role'] ?? 'student';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>User Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Poppins', sans-serif;
    background: radial-gradient(circle at top, #cfd4d8 0, #f2f2f5 45%, #f0ebeb 100%);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

/* TOP BAR --------------------------------------------------*/
.top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 26px;
    background: rgba(15, 23, 42, 0.98);
    border-bottom: 1px solid rgba(148, 163, 184, 0.25);
}

.top-title {
    font-size: 22px;
    font-weight: 600;
    color: #f9fafb;
    letter-spacing: 0.04em;
}

/* right side header group */
.top-actions{
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Suggestion button (header) */
.suggest-btn{
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 16px;
    border-radius: 999px;
    background: #06b6d4;
    color: #02151c;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 0 18px rgba(6, 182, 212, 0.35);
    transition: transform 0.1s ease, box-shadow 0.1s ease, filter 0.1s ease;
}
.suggest-btn:hover{
    transform: translateY(-1px);
    box-shadow: 0 0 24px rgba(6, 182, 212, 0.7);
    filter: brightness(1.05);
}

/* Logout button */
.logout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 18px;
    border-radius: 999px;
    background: #ef4444;
    color: #f9fafb;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 0 18px rgba(239, 68, 68, 0.45);
    transition: transform 0.1s ease, box-shadow 0.1s ease, background 0.1s ease;
}
.logout-btn:hover {
    background: #dc2626;
    transform: translateY(-1px);
    box-shadow: 0 0 24px rgba(239, 68, 68, 0.7);
}

/* MAIN PANEL ----------------------------------------------*/
.main-wrapper {
    flex: 1;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    padding: 40px 0 60px;
}

.dashboard-shell {
    width: 90%;
    max-width: 1200px;
    background: radial-gradient(circle at top left, #111827 0, #020617 70%);
    padding: 32px 30px 40px;
    border-radius: 18px;
    box-shadow: 0 22px 45px rgba(0, 0, 0, 0.7);
    border: 1px solid rgba(148, 163, 184, 0.16);
}

.welcome-text {
    font-size: 26px;
    font-weight: 600;
    color: #f9fafb;
    margin-bottom: 26px;
}

/* GRID CARDS ----------------------------------------------*/
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 28px;
    margin-top: 10px;
}

.card {
    background: radial-gradient(circle at top, #020617 0, #020617 60%, #000 100%);
    border-radius: 16px;
    padding: 26px 22px 26px;
    text-align: center;
    border: 1px solid rgba(30, 64, 175, 0.5);
    box-shadow: 0 18px 35px rgba(15, 23, 42, 0.9);
    position: relative;
    overflow: hidden;
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.card::before {
    content: "";
    position: absolute;
    inset: -40%;
    background: radial-gradient(circle at top, rgba(34, 197, 94, 0.06), transparent 60%);
    opacity: 0;
    transition: opacity 0.18s ease;
    pointer-events: none;
}

.card:hover {
    transform: translateY(-6px);
    box-shadow: 0 26px 50px rgba(6, 60, 136, 0.9);
    border-color: rgba(52, 211, 153, 0.8);
}
.card:hover::before {
    opacity: 1;
}

.card img {
    width: 64px;
    height: 64px;
    margin-bottom: 18px;
}

.card h3 {
    color: #e5e7eb;
    margin-bottom: 10px;
    font-size: 18px;
}

.card p {
    color: #9ca3af;
    font-size: 13px;
    margin-bottom: 18px;
}

.card a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 4px;
    padding: 9px 20px;
    border-radius: 999px;
    background: radial-gradient(circle at top left, #22c55e, #16a34a);
    color: #020617;
    font-weight: 600;
    font-size: 14px;
    text-decoration: none;
    box-shadow: 0 0 30px rgba(34, 197, 94, 0.5);
    transition: transform 0.12s ease, box-shadow 0.12s ease, background 0.12s ease;
}
.card a:hover {
    transform: translateY(-1px);
    background: radial-gradient(circle at top left, #4ade80, #16a34a);
    box-shadow: 0 0 40px rgba(74, 222, 128, 0.8);
}

/* FOOTER stays at bottom */
footer {
    margin-top: auto;
}
</style>
</head>
<body>

<header class="top-bar">
    <div class="top-title">Online BCA Notes Sharing</div>

    <div class="top-actions">
        <!-- ✅ Suggestion button -->
        <a href="contact.php" class="suggest-btn">Suggestion</a>

        <a href="logout.php" class="logout-btn">Logout</a>
    </div>
</header>

<div class="main-wrapper">
    <div class="dashboard-shell">
        <div class="welcome-text">
            Welcome, <?php echo htmlspecialchars($name); ?>
        </div>

        <?php if ($role === 'student' || $role === 'user'): ?>
        <div class="grid">
            <!-- Upload Notes -->
            <div class="card">
                <img src="upload 1.png" alt="Upload Icon">
                <h3>Upload Notes</h3>
                <p>Share your BCA notes with friends, seniors and juniors.</p>
                <a href="upload.php">Go</a>
            </div>

            <!-- Download Notes -->
            <div class="card">
                <img src="download 1.png" alt="Download Icon">
                <h3>View Notes</h3>
                <p>Find approved notes semester-wise and subject-wise.</p>
                <a href="download.php">Go</a>
            </div>

            <!-- Student Portfolio -->
            <div class="card">
                <img src="image.png" alt="Profile Icon">
                <h3>My Portfolio</h3>
                <p>View your profile, bio, stats and uploaded notes.</p>
                <a href="profile.php">View</a>
            </div>

        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>
