
<?php
session_start();
require_once "db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (
        $username === "" ||
        $email === "" ||
        $password === ""
    ) {
        $message = "Please fill in all fields.";

    } elseif (mb_strlen($username) > 100) {
        $message = "Username must be 100 characters or fewer.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email.";

    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";

    } else {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id FROM users WHERE email = ?"
        );

        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {

            $message = "This email is already registered.";

        } else {

            $hashed = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $insert = mysqli_prepare(
                $conn,
                "INSERT INTO users (username, email, password)
                 VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $insert,
                "sss",
                $username,
                $email,
                $hashed
            );

            if (mysqli_stmt_execute($insert)) {
                header("Location: login.php?registered=1");
                exit();
            }

            $message = "Registration failed. Try again.";

            mysqli_stmt_close($insert);
        }

        mysqli_stmt_close($stmt);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>Signup | Wetlands Sierra Leone</title>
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

        <h2>Create Account</h2>

        <p class="login-text">
            Join our conservation community
        </p>

        <?php if ($message !== ""): ?>
            <p class="form-message">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <form method="post">

            <label for="username">Username</label>
            <input
                type="text"
                id="username"
                name="username"
                maxlength="100"
                autocomplete="username"
                required>

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="150"
                autocomplete="email"
                required>

            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                autocomplete="new-password"
                required>

            <button type="submit" name="signup">
                Sign Up
            </button>

        </form>

        <p class="account-text">
            Already have an account?
            <a href="login.php">Login</a>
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
