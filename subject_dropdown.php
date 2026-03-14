<?php
$subjects = [
    "1st" => ["C Programming", "Digital Logic", "Mathematics I", "English"],
    "2nd" => ["OOP in Java", "Data Structures", "Discrete Mathematics", "Microprocessor"],
    "3rd" => ["DBMS", "Web Technology", "Statistics", "Computer Architecture"],
    "4th" => ["Operating System", "Software Engineering", "Networking", "Numerical Methods"],
    "5th" => ["AI", "Simulation", "MIS", "Cryptography"],
    "6th" => ["Project", "E-commerce", "Mobile Programming", "Cloud Computing"]
];

// When semester selected, show subjects
$semesterFilter = $_GET['semester'] ?? "";

echo '<select name="subject" onchange="this.form.submit()">';
echo '<option value="">-- Select Subject --</option>';

if (isset($subjects[$semesterFilter])) {
    foreach ($subjects[$semesterFilter] as $sub) {
        $selected = ($sub == ($_GET['subject'] ?? "")) ? "selected" : "";
        echo "<option value='$sub' $selected>$sub</option>";
    }
}

echo "</select>";
?>
