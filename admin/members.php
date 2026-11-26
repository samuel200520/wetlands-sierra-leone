
<?php
require_once __DIR__ . "/auth.php";

if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$search = trim($_GET["search"] ?? "");

// Handle role changes
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $targetId = filter_input(
        INPUT_POST,
        "user_id",
        FILTER_VALIDATE_INT
    );
    $newRole = $_POST["role"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
        $error = "Invalid request. Please refresh the page.";

    } elseif (
        !$targetId ||
        !in_array($newRole, ["member", "admin"], true)
    ) {
        $error = "Invalid member or role.";

    } elseif ($targetId === (int)$admin_user["id"]) {
        $error = "You cannot change your own administrator role.";

    } else {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users SET role = ? WHERE id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "si",
            $newRole,
            $targetId
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header("Location: members.php?updated=1");
            exit();
        }

        $error = "Unable to update the member role.";
        mysqli_stmt_close($stmt);
    }
}

// Search registered users
$sql = "
    SELECT id, username, email, role, created_at
    FROM users
    WHERE username LIKE ? OR email LIKE ?
    ORDER BY created_at DESC, id DESC
";

$term = "%" . $search . "%";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ss", $term, $term);
mysqli_stmt_execute($stmt);

$members = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Manage Members | Wetlands Sierra Leone</title>
    <link rel="stylesheet" href="../style.css?v=39">
</head>

<body class="admin-page">

<header class="admin-header">
    <img src="../logo.png"
         alt="Wetlands Sierra Leone Logo"
         width="80">

    <h1>Wetlands Sierra Leone</h1>
    <p>Member Management</p>

    <nav class="admin-nav">
        <a href="dashboard.php">Admin Dashboard</a>
        <a href="members.php">Manage Members</a>
        <a href="../dashboard.php">Member Dashboard</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="admin-container">

    <section class="admin-welcome">
        <h2>Manage Registered Members</h2>
        <p>
            View registered users, search for accounts
            and manage administrator permissions.
        </p>
    </section>

    <?php if (isset($_GET["updated"])): ?>
        <div class="admin-alert-success">
            Member role updated successfully.
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="admin-alert-error">
            <?php echo adminEscape($error); ?>
        </div>
    <?php endif; ?>

    <section class="admin-member-search">
        <form method="GET" action="members.php">
            <input
                type="search"
                name="search"
                placeholder="Search by username or email..."
                value="<?php echo adminEscape($search); ?>">

            <button type="submit">Search</button>

            <a href="members.php">Clear</a>
        </form>
    </section>

    <section class="admin-recent">
        <h2>
            Registered Users
            (<?php echo count($members); ?>)
        </h2>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Joined</th>
                        <th>Current Role</th>
                        <th>Manage Role</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$members): ?>
                    <tr>
                        <td colspan="6">
                            No matching members found.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($members as $member): ?>
                    <tr>
                        <td>
                            <?php echo (int)$member["id"]; ?>
                        </td>

                        <td>
                            <?php echo adminEscape(
                                $member["username"]
                            ); ?>
                        </td>

                        <td>
                            <?php echo adminEscape(
                                $member["email"]
                            ); ?>
                        </td>

                        <td>
                            <?php echo adminEscape(
                                date(
                                    "d M Y",
                                    strtotime($member["created_at"])
                                )
                            ); ?>
                        </td>

                        <td>
                            <span class="admin-role">
                                <?php echo adminEscape(
                                    ucfirst($member["role"])
                                ); ?>
                            </span>
                        </td>

                        <td>
                            <?php if (
                                (int)$member["id"] ===
                                (int)$admin_user["id"]
                            ): ?>

                                <strong>Your Account</strong>

                            <?php else: ?>

                                <form method="POST"
                                      class="admin-role-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo adminEscape(
                                            $_SESSION["admin_csrf_token"]
                                        ); ?>">

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?php echo (int)$member["id"]; ?>">

                                    <select name="role">
                                        <option value="member"
                                            <?php echo
                                                $member["role"] === "member"
                                                ? "selected" : "";
                                            ?>>
                                            Member
                                        </option>

                                        <option value="admin"
                                            <?php echo
                                                $member["role"] === "admin"
                                                ? "selected" : "";
                                            ?>>
                                            Admin
                                        </option>
                                    </select>

                                    <button type="submit">
                                        Save
                                    </button>
                                </form>

                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<footer class="wetland-footer">
    <p class="footer-copy">
        &copy; 2026 Samuel Malikie Siaka |
        Student ID: 905004664 |
        Business Information Technology
    </p>
</footer>

</body>
</html>
