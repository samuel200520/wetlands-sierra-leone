
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id) {
    header("Location: community.php");
    exit();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT d.id, d.title, d.message, d.created_at,
            u.username
     FROM discussions d
     JOIN users u ON d.user_id = u.id
     WHERE d.id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$discussion = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if (!$discussion) {
    http_response_code(404);
    exit("Discussion not found.");
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $reply = trim($_POST["reply"] ?? "");

        if ($reply === "") {
            $error = "Please enter your reply.";
        } elseif (mb_strlen($reply) > 3000) {
            $error = "Your reply must not exceed 3000 characters.";
        } else {

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO discussion_replies
                 (discussion_id, user_id, reply)
                 VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "iis",
                $id,
                $user_id,
                $reply
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header(
                    "Location: discussion.php?id=" . $id
                );
                exit();
            }

            $error = "Unable to post your reply.";
            mysqli_stmt_close($stmt);
        }
    }
}

// Load all replies
$stmt = mysqli_prepare(
    $conn,
    "SELECT dr.reply, dr.created_at, u.username
     FROM discussion_replies dr
     JOIN users u ON dr.user_id = u.id
     WHERE dr.discussion_id = ?
     ORDER BY dr.created_at ASC, dr.id ASC"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$replies = mysqli_fetch_all(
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

    <title><?php echo e($discussion["title"]); ?></title>
    <link rel="stylesheet" href="style.css?v=9">
</head>

<body class="community-page">

<header class="community-header">
    <img src="logo.png" alt="Wetlands Logo" width="85">

    <h1>Wetlands Sierra Leone</h1>
    <p>Community Discussion Forum</p>

    <nav class="community-nav">
        <a href="dashboard.php">Dashboard</a>
        <a href="community.php">All Discussions</a>
        <a href="resources.php">Resources</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="community-container">

    <a href="community.php" class="community-back">
        ← Back to Discussions
    </a>

    <article class="discussion-full">

        <h2><?php echo e($discussion["title"]); ?></h2>

        <p class="discussion-meta">
            Posted by
            <strong>
                <?php echo e($discussion["username"]); ?>
            </strong>

            · <?php echo e(
                date(
                    "d M Y, h:i A",
                    strtotime($discussion["created_at"])
                )
            ); ?>
        </p>

        <div class="discussion-message">
            <?php echo nl2br(e(
                $discussion["message"]
            )); ?>
        </div>

    </article>

    <section class="replies-section">

        <h3>
            Member Replies (<?php echo count($replies); ?>)
        </h3>

        <?php if (!$replies): ?>
            <p>
                No replies yet. Be the first
                to join this discussion.
            </p>
        <?php endif; ?>

        <?php foreach ($replies as $item): ?>

            <div class="reply-card">

                <div class="reply-author">
                    <strong>
                        <?php echo e($item["username"]); ?>
                    </strong>

                    <span>
                        <?php echo e(
                            date(
                                "d M Y, h:i A",
                                strtotime($item["created_at"])
                            )
                        ); ?>
                    </span>
                </div>

                <p>
                    <?php echo nl2br(e($item["reply"])); ?>
                </p>

            </div>

        <?php endforeach; ?>

    </section>

    <section class="community-create">

        <h3>Post a Reply</h3>

        <?php if ($error !== ""): ?>
            <div class="community-error">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST"
              action="discussion.php?id=<?php echo $id; ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?php echo e(
                       $_SESSION["csrf_token"]
                   ); ?>">

            <label for="reply">Your Reply</label>

            <textarea
                id="reply"
                name="reply"
                rows="5"
                maxlength="3000"
                placeholder="Write your reply..."
                required><?php echo e(
                    $_POST["reply"] ?? ""
                ); ?></textarea>

            <button type="submit">
                Post Reply
            </button>

        </form>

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
