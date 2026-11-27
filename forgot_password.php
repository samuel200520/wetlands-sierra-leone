
<?php
session_start();

require_once "db.php";
require_once __DIR__ . "/vendor/autoload.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } else {

        // Find the registered user
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, username, email FROM users WHERE email = ?"
        );

        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        // Always show the same message to protect user accounts
        $message = "If an account exists with that email, a password reset link will be sent.";

        if ($user) {

            // Generate a secure random token
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash("sha256", $token);

            // Link expires after 30 minutes
            $expiresAt = date(
                "Y-m-d H:i:s",
                time() + (30 * 60)
            );

            // Remove previous unused reset requests for this user
            $delete = mysqli_prepare(
                $conn,
                "DELETE FROM password_resets WHERE user_id = ? AND used_at IS NULL"
            );

            mysqli_stmt_bind_param($delete, "i", $user["id"]);
            mysqli_stmt_execute($delete);
            mysqli_stmt_close($delete);

            // Save hashed token
            $insert = mysqli_prepare(
                $conn,
                "INSERT INTO password_resets (user_id, token_hash, expires_at)
                 VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $insert,
                "iss",
                $user["id"],
                $tokenHash,
                $expiresAt
            );

            mysqli_stmt_execute($insert);
            mysqli_stmt_close($insert);

            // Build reset link
            $baseUrl = getenv("APP_URL");

            if (!$baseUrl) {
                $baseUrl = "http://localhost/web-programming";
            }

            $resetLink = rtrim($baseUrl, "/") .
                "/reset_password.php?token=" .
                urlencode($token);

            // Send email through Gmail SMTP
            try {

                $mail = new PHPMailer(true);

                $mail->isSMTP();
                $mail->Host = getenv("MAIL_HOST");
                $mail->SMTPAuth = true;
                $mail->Username = getenv("MAIL_USERNAME");
                $mail->Password = getenv("MAIL_PASSWORD");
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = (int) getenv("MAIL_PORT");

                $mail->setFrom(
                    getenv("MAIL_USERNAME"),
                    "Wetlands Sierra Leone"
                );

                $mail->addAddress(
                    $user["email"],
                    $user["username"]
                );

                $mail->isHTML(true);
                $mail->Subject = "Password Reset - Wetlands Sierra Leone";

                $mail->Body = "
                    <h2>Password Reset Request</h2>

                    <p>Hello " .
                    htmlspecialchars($user["username"], ENT_QUOTES, "UTF-8") .
                    ",</p>

                    <p>We received a request to reset your
                    Wetlands Sierra Leone account password.</p>

                    <p>Click the button below to create a new password:</p>

                    <p>
                        <a href='" .
                        htmlspecialchars($resetLink, ENT_QUOTES, "UTF-8") .
                        "' style='background:#16834a;color:white;
                        padding:12px 20px;text-decoration:none;
                        border-radius:5px;display:inline-block;'>
                        Reset My Password
                        </a>
                    </p>

                    <p>This link expires in 30 minutes.</p>

                    <p>If you did not request this reset, you can
                    safely ignore this email.</p>

                    <p>Wetlands Sierra Leone Team</p>
                ";

                $mail->AltBody =
                    "Hello " . $user["username"] .
                    ", reset your password using this link: " .
                    $resetLink .
                    ". This link expires in 30 minutes.";

                $mail->send();

            } catch (Exception $e) {

                error_log(
                    "Password reset email error: " . $mail->ErrorInfo
                );

                $message = "We could not send the reset email right now. Please try again later.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Forgot Password | Wetlands Sierra Leone</title>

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

        <h2>Forgot Password?</h2>

        <p class="login-text">
            Enter your registered email address and
            we will send you a password reset link.
        </p>

        <?php if ($message !== ""): ?>
            <p class="form-message">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <form method="POST">

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email address"
                autocomplete="email"
                required
            >

            <button type="submit">
                Send Reset Link
            </button>

        </form>

        <p class="account-text">
            Remember your password?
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
