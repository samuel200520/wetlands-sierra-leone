
<?php
// Start the session if it has not already started.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Connect to the existing Wetlands database.
require_once __DIR__ . "/../db.php";

// Check whether the visitor is logged in.
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit();
}

// Always confirm the role from the database.
// Do not rely only on a stored session role.
$user_id = (int) $_SESSION["user_id"];

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, username, role
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$admin_user = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

// Only administrators may access this folder.
if (
    !$admin_user ||
    $admin_user["role"] !== "admin"
) {
    http_response_code(403);

    exit(
        "<h2>403 - Access Denied</h2>
         <p>Only authorized administrators can access this page.</p>
         <a href='../dashboard.php'>Return to Dashboard</a>"
    );
}

// Store the verified admin information.
$_SESSION["role"] = "admin";
$_SESSION["username"] = $admin_user["username"];

function adminEscape($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
