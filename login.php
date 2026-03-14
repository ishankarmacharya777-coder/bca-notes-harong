<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db.php';

/* ---------- CHECK REQUEST ---------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.html');
    exit;
}

/* ---------- GET FORM DATA ---------- */

$email    = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');
$roleSel  = strtolower(trim($_POST['role'] ?? ''));

/* ---------- VALIDATION ---------- */

// Empty validation
if ($email === '' || $password === '' || $roleSel === '') {
    echo "<script>
    alert('All fields are required.');
    window.location='login.html';
    </script>";
    exit;
}

// Email format validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "<script>
    alert('Invalid email format.');
    window.location='login.html';
    </script>";
    exit;
}

// Password length validation
if (strlen($password) < 6) {
    echo "<script>
    alert('Password must be at least 6 characters.');
    window.location='login.html';
    </script>";
    exit;
}

// Role validation
if (!in_array($roleSel, ['admin','student'])) {
    echo "<script>
    alert('Invalid role selected.');
    window.location='login.html';
    </script>";
    exit;
}

/* ---------- FETCH USER ---------- */

$stmt = $conn->prepare("
SELECT id, name, email, password, role,
IFNULL(is_banned,0) AS is_banned
FROM users
WHERE email = ?
LIMIT 1
");

$stmt->bind_param("s",$email);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows !== 1) {

    echo "<script>
    alert('No account found with this email.');
    window.location='login.html';
    </script>";
    exit;
}

$row = $res->fetch_assoc();

$db_pass   = $row['password'];
$db_role   = strtolower(trim($row['role']));
$is_banned = (int)$row['is_banned'];

/* ---------- PASSWORD VERIFY ---------- */

if (!password_verify($password,$db_pass) && $password !== $db_pass) {

    echo "<script>
    alert('Incorrect password.');
    window.location='login.html';
    </script>";
    exit;
}

/* ---------- BAN CHECK ---------- */

if ($roleSel === 'student' && $db_role === 'student' && $is_banned === 1) {

    echo "<script>
    alert('Your account has been banned. Contact administrator.');
    window.location='login.html';
    </script>";
    exit;
}

/* ---------- ADMIN WHITELIST ---------- */

$allowed_admins = [
'isankarmacharya63@gmail.com',
'surjita22@gmail.com'
];

/* ---------- ADMIN LOGIN ---------- */

if ($roleSel === 'admin') {

    if ($db_role !== 'admin' || !in_array(strtolower($email), $allowed_admins)) {

        echo "<script>
        alert('You are not authorized to login as admin.');
        window.location='login.html';
        </script>";
        exit;
    }

    $_SESSION['user_id'] = $row['id'];
    $_SESSION['name']    = $row['name'];
    $_SESSION['role']    = 'admin';

    header("Location: admin.php");
    exit;
}

/* ---------- STUDENT LOGIN ---------- */

if ($roleSel === 'student') {

    if (!in_array($db_role, ['student','admin'])) {

        echo "<script>
        alert('This account cannot access student dashboard.');
        window.location='login.html';
        </script>";
        exit;
    }

    $_SESSION['user_id'] = $row['id'];
    $_SESSION['name']    = $row['name'];
    $_SESSION['role']    = 'student';

    header("Location: dashboard.php");
    exit;
}

/* ---------- FALLBACK ---------- */

echo "<script>
alert('Invalid login attempt.');
window.location='login.html';
</script>";

$conn->close();
?>