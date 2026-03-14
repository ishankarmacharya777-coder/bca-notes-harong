<?php
include 'header.php';
include "home_button.php";
// hash.php — generate password hashes for one-time use
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Replace these with the plain passwords you want to hash
echo "Hash for 'isan123':\n";
echo password_hash('isan123', PASSWORD_DEFAULT) . "\n\n";

echo "Hash for 'surajita123':\n";
echo password_hash('surajita123', PASSWORD_DEFAULT) . "\n";
?>