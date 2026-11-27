
<?php
session_start();

require_once "db.php";

$message = "";
$token = trim($_GET["token"] ?? $_POST["token"] ?? "");
$validToken = false;
$resetId = null;

// Check that the reset token is valid
if ($token !== "" && ctype_xdigit($token) && strlen($token) === 64) {

    $tokenHash = hash("sha256", $token);

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, user_id, expires_at
         FROM password_resets
         WHERE token_hash = ? AND used_at IS NULL
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "s", $tokenHash);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $reset = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    if ($reset && strtotime($reset["expires_at"]) > time()) {
        $validToken = true;
        $resetId = $reset["id"];
    }
}

if (!$validToken) {
    $message = "This password reset link is invalid, expired, or has already been used.";
}

// Process new password
if ($_SERVER["REQUEST_METHOD"] === "POST" && $validToken) {

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (strlen($password) < 8) {

        $message = "Your password must contain at least 8 characters.";

    } elseif ($password !== $confirmPassword) {

        $message = "Passwords do not match.";

    } else {

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        mysqli_begin_transaction($conn);

        try {

            // Update user's password
            $update = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET password = ?
                 WHERE id = (
                     SELECT user_id
                     FROM password_resets
                     WHERE id = ?
                 )"
            );

            mysqli_stmt_bind_param(
                $update,
                "si",
                $hashedPassword,
                $resetId
            );

            mysqli_stmt_execute($update);

            if (mysqli_stmt_affected_rows($update) !== 1) {
                throw new Exception("Password update failed.");
            }

            mysqli_stmt_close($update);

            // Mark reset token as used
            $markUsed = mysqli_prepare(
                $conn,
                "UPDATE password_resets
                 SET used_at = NOW()
                 WHERE id = ? AND used_at IS NULL"
            );

            mysqli_stmt_bind_param(
                $markUsed,
                "i",
                $resetId
            );

            mysqli_stmt_execute($markUsed);

            if (mysqli_stmt_affected_rows($markUsed) !== 1) {
                throw new Exception("Reset link could not be marked as used.");
            }

            mysqli_stmt_close($markUsed);

            mysqli_commit($conn);

            header("Location: login.php?password_reset=success");
            exit();

        } catch (Exception $e) {

            mysqli_rollback($conn);

            error_log("Password reset error: " . $e->getMessage());

            $message = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Reset Password | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="style.css?v=20">
</head>

<body class="auth-page">

<div class="login-box">

    <div class="login-header">
        <img src="logo.png" alt="Wetlands Sierra Leone Logo">

        <h1>Wetlands Sierra Leone</h1>

        <p>Protecting Wetlands, Supporting Communities</p>
    </div>

    <div class="login-form">

        <h2>Reset Password</h2>

        <p class="login-text">
            Create a new password for your account.
        </p>

        <?php if ($message !== ""): ?>
            <p class="form-message">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <?php if ($validToken): ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="token"
                    value="<?php echo htmlspecialchars($token); ?>"
                >

                <label for="password">New Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <label for="confirm_password">Confirm New Password</label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button type="submit">
                    Update Password
                </button>

            </form>

        <?php else: ?>

            <p class="account-text">
                <a href="forgot_password.php">
                    Request a new reset link
                </a>
            </p>

        <?php endif; ?>

        <p class="account-text">
            <a href="login.php">Back to Login</a>
        </p>

    </div>

</div>

<footer class="wansan-footer">
    <p class="footer-copy">
        &copy; <?php echo date("Y"); ?>
        Wetlands Sierra Leone |
        Web Programming Final Project
    </p>
</footer>

</body>
</html>
