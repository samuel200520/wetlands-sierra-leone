
<?php
session_start();
require_once "db.php";

if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit();
}

$message = "";

if (isset($_GET["registered"])) {
    $message = "Registration successful. Please log in.";
}

if (
    isset($_GET["password_reset"]) &&
    $_GET["password_reset"] === "success"
) {
    $message = "Your password has been reset successfully. Please log in.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $message = "Please fill in all fields.";

    } else {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, username, password, role
             FROM users WHERE email = ?"
        );

        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify(
            $password,
            $user["password"]
        )) {

            session_regenerate_id(true);

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["role"] = $user["role"];

            header("Location: dashboard.php");
            exit();

        } else {

            $message = "Invalid email or password.";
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

    <title>Login | Wetlands Sierra Leone</title>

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

        <h2>Welcome Back</h2>

        <p class="login-text">
            Login to access your member dashboard
        </p>

        <?php if ($message !== ""): ?>

            <p class="form-message">
                <?php echo htmlspecialchars($message); ?>
            </p>

        <?php endif; ?>

        <form method="post">

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                autocomplete="email"
                required
            >

            <label for="password">Password</label>

            <input
                type="password"
                id="password"
                name="password"
                autocomplete="current-password"
                required
            >

            <button type="submit" name="login">
                Login
            </button>

        </form>

        <p class="forgot-password">
            <a href="forgot_password.php">
                Forgot Password?
            </a>
        </p>

        <p class="account-text">
            Don't have an account?
            <a href="signup.php">Create Account</a>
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
