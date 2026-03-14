<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'db.php';

// If someone opens register.php directly
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: register.html");
    exit;
}

// Get form data
$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$password_raw = $_POST['password'] ?? '';

// ---------- VALIDATION ----------

// Name validation (ONLY characters allowed)
if (!preg_match("/^[a-zA-Z ]+$/", $name)) {
    echo "Name must contain only letters.";
    exit;
}

// Email validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "Invalid email format.";
    exit;
}

// Password validation
if (strlen($password_raw) < 6) {
    echo "Password must be at least 6 characters.";
    exit;
}

// Default role
$role = "student";

// Hash password
$hashed_password = password_hash($password_raw, PASSWORD_DEFAULT);


// ---------- CHECK DUPLICATE EMAIL ----------

$stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo "Email already registered.";
    exit;
}

$stmt->close();


// ---------- INSERT USER ----------

$insert = $conn->prepare("INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)");
$insert->bind_param("ssss", $name, $email, $hashed_password, $role);

if ($insert->execute()) {

    // AUTO LOGIN
    $_SESSION['user_id'] = $insert->insert_id;
    $_SESSION['name'] = $name;
    $_SESSION['role'] = $role;

    header("Location: index.html");
    exit;

} else {
    echo "Registration failed.";
}

$conn->close();
?>