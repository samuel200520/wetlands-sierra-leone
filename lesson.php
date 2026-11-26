
<?php
session_start();
require_once "db.php";

// Check if the member is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];

// Escape HTML safely
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Get logged-in member information
$navStmt = mysqli_prepare(
    $conn,
    "SELECT username, role
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($navStmt, "i", $user_id);
mysqli_stmt_execute($navStmt);

$navUser = mysqli_fetch_assoc(
    mysqli_stmt_get_result($navStmt)
);

mysqli_stmt_close($navStmt);

if (!$navUser) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

$navName = $navUser["username"] ?? "Member";
$navRole = $navUser["role"] ?? "member";

$navInitial = mb_strtoupper(
    mb_substr($navName, 0, 1)
);

// Get lesson ID
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    header("Location: resources.php");
    exit();
}

// Fetch the selected lesson
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        id,
        title,
        description,
        resource_type,
        content,
        video_url,
        duration_minutes
     FROM resources
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$lesson = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if (!$lesson) {
    http_response_code(404);
    exit("Lesson not found.");
}

// Remember that this member opened the lesson
$_SESSION["opened_lessons"][$id] = true;

// Extract YouTube video ID
function youtubeId($url) {
    if (!$url) {
        return null;
    }

    $parts = parse_url($url);

    if (!$parts || empty($parts["host"])) {
        return null;
    }

    $host = strtolower($parts["host"]);
    $host = preg_replace('/^www\./', '', $host);

    $videoId = null;

    if ($host === "youtu.be") {

        $videoId = trim(
            $parts["path"] ?? "",
            "/"
        );

    } elseif (
        $host === "youtube.com" ||
        $host === "m.youtube.com"
    ) {

        parse_str(
            $parts["query"] ?? "",
            $query
        );

        $videoId = $query["v"] ?? null;

        if (
            !$videoId &&
            preg_match(
                '~^/(?:embed|shorts)/([^/]+)~',
                $parts["path"] ?? "",
                $matches
            )
        ) {
            $videoId = $matches[1];
        }
    }

    return is_string($videoId) &&
        preg_match(
            '/^[A-Za-z0-9_-]{11}$/',
            $videoId
        )
        ? $videoId
        : null;
}

$videoId = youtubeId($lesson["video_url"]);

// Check if lesson is completed
$progressStmt = mysqli_prepare(
    $conn,
    "SELECT status
     FROM resource_progress
     WHERE user_id = ?
       AND resource_id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param(
    $progressStmt,
    "ii",
    $user_id,
    $id
);

mysqli_stmt_execute($progressStmt);

$progress = mysqli_fetch_assoc(
    mysqli_stmt_get_result($progressStmt)
);

mysqli_stmt_close($progressStmt);

$isCompleted = (
    ($progress["status"] ?? "") === "completed"
);

// Sidebar icons
$icons = [
    "home" => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-8h6v8"/>',

    "user" => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',

    "calendar" => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',

    "book" => '<path d="M12 7v14M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4-3 4 4 0 0 0-4-3z"/>',

    "chat" => '<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 0 1 12.5 3a8.5 8.5 0 0 1 8.5 8.5z"/>',

    "shield" => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',

    "logout" => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
];

function lessonIcon($paths) {
    return '<svg aria-hidden="true"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round">'
        . $paths .
        '</svg>';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#123f31">

    <title>
        <?= e($lesson["title"]) ?> | Wetlands Sierra Leone
    </title>

    <link rel="stylesheet" href="style.css?v=24">
</head>

<body class="member-page lesson-modern">

<div class="app">

    <!-- Sidebar -->
    <aside class="sidebar">

        <a href="dashboard.php" class="brand">

            <img src="logo.png"
                 alt="Wetlands Sierra Leone logo">

            <span>
                <strong>
                    Wetlands<br>Sierra Leone
                </strong>

                <small>Member Portal</small>
            </span>

        </a>

        <p class="nav-title">Workspace</p>

        <nav class="nav" aria-label="Main navigation">

            <a href="dashboard.php">
                <?= lessonIcon($icons["home"]) ?>
                Overview
            </a>

            <a href="profile.php">
                <?= lessonIcon($icons["user"]) ?>
                My Profile
            </a>

            <a href="events.php">
                <?= lessonIcon($icons["calendar"]) ?>
                Events &amp; Workshops
            </a>

            <a href="resources.php"
               class="active"
               aria-current="page">
                <?= lessonIcon($icons["book"]) ?>
                Learning Centre
            </a>

            <a href="community.php">
                <?= lessonIcon($icons["chat"]) ?>
                Community Forum
            </a>

            <?php if ($navRole === "admin"): ?>

                <a href="admin/dashboard.php">
                    <?= lessonIcon($icons["shield"]) ?>
                    Admin Panel
                </a>

            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom nav">

            <a href="logout.php">
                <?= lessonIcon($icons["logout"]) ?>
                Sign out
            </a>

        </div>

    </aside>

    <!-- Main area -->
    <div class="main">

        <header class="topbar">

            <span class="topbar-title">
                Learning Centre / Lesson
            </span>

            <div class="topbar-right">

                <span class="member-label">
                    <?= e($navName) ?>
                </span>

                <a href="profile.php"
                   class="avatar"
                   aria-label="My profile">
                    <?= e($navInitial) ?>
                </a>

            </div>

        </header>

        <main class="content">

            <a href="resources.php"
               class="lesson-back-link">
                ← Back to Learning Centre
            </a>

            <!-- Lesson heading -->
            <section class="lesson-modern-heading">

                <p class="eyebrow">
                    Environmental education
                </p>

                <h1><?= e($lesson["title"]) ?></h1>

                <p>
                    <?= e($lesson["description"]) ?>
                </p>

                <div class="lesson-modern-meta">

                    <span class="lesson-modern-type">
                        <?= e($lesson["resource_type"]) ?>
                    </span>

                    <span class="lesson-modern-time">
                        ⏱
                        <?= (int) $lesson["duration_minutes"] ?>
                        minutes
                    </span>

                    <?php if ($isCompleted): ?>

                        <span class="lesson-modern-completed">
                            ✓ Completed
                        </span>

                    <?php else: ?>

                        <span class="lesson-modern-pending">
                            In progress
                        </span>

                    <?php endif; ?>

                </div>

            </section>

            <!-- Lesson content -->
            <article class="lesson-modern-panel">

                <?php if ($videoId): ?>

                    <section class="lesson-modern-section">

                        <h2>Watch the Tutorial</h2>

                        <p>
                            Watch this educational video
                            carefully before taking the quiz.
                        </p>

                        <div class="lesson-modern-video">

                            <iframe
                                src="https://www.youtube-nocookie.com/embed/<?= e($videoId) ?>"
                                title="<?= e($lesson["title"]) ?>"
                                loading="lazy"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                allowfullscreen>
                            </iframe>

                        </div>

                    </section>

                <?php elseif (
                    strtolower($lesson["resource_type"]) === "video"
                ): ?>

                    <section class="lesson-modern-section">

                        <h2>Video Tutorial</h2>

                        <p>
                            This video is not available yet.
                            Please check again later.
                        </p>

                    </section>

                <?php endif; ?>

                <?php if (!empty($lesson["content"])): ?>

                    <section class="lesson-modern-section">

                        <h2>Learning Material</h2>

                        <div class="lesson-modern-article">
                            <?= nl2br(e($lesson["content"])) ?>
                        </div>

                    </section>

                <?php endif; ?>

                <?php if (
                    !$videoId &&
                    empty($lesson["content"]) &&
                    strtolower($lesson["resource_type"]) !== "video"
                ): ?>

                    <section class="lesson-modern-section">

                        <h2>Learning Material</h2>

                        <p>
                            Content for this lesson has
                            not been added yet.
                        </p>

                    </section>

                <?php endif; ?>

            </article>

            <!-- Quiz call to action -->
            <section class="lesson-modern-quiz">

                <div>

                    <p class="eyebrow">
                        Test your knowledge
                    </p>

                    <h2>Ready for the Lesson Quiz?</h2>

                    <p>
                        Complete the quiz to test what
                        you've learned. You need a score
                        of at least 70% to pass.
                    </p>

                </div>

                <a href="quiz.php?id=<?= $id ?>"
                   class="lesson-modern-quiz-btn">
                    <?= $isCompleted
                        ? "Take Quiz Again"
                        : "Take Lesson Quiz" ?>
                    →
                </a>

            </section>

            <footer class="footer">

                &copy; <?= date("Y") ?>
                Wetlands Sierra Leone ·
                Protecting wetlands, supporting communities.

            </footer>

        </main>

    </div>

</div>

<!-- Mobile navigation -->
<nav class="mobile-nav"
     aria-label="Mobile navigation">

    <a href="dashboard.php">
        <?= lessonIcon($icons["home"]) ?>
        Home
    </a>

    <a href="events.php">
        <?= lessonIcon($icons["calendar"]) ?>
        Events
    </a>

    <a href="resources.php"
       class="active"
       aria-current="page">
        <?= lessonIcon($icons["book"]) ?>
        Learn
    </a>

    <a href="community.php">
        <?= lessonIcon($icons["chat"]) ?>
        Forum
    </a>

    <a href="profile.php">
        <?= lessonIcon($icons["user"]) ?>
        Profile
    </a>

</nav>

</body>
</html>
