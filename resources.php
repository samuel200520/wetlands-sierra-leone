
<?php
session_start();
require_once __DIR__ . "/db.php";

// Check login
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];

// Escape output safely
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Get member information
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

// Search and filter
$search = trim((string) ($_GET["search"] ?? ""));
$category = trim((string) ($_GET["category"] ?? ""));

$categories = [
    "Article",
    "Video",
    "Tutorial",
    "Guide",
    "PDF"
];

if (!in_array($category, $categories, true)) {
    $category = "";
}

$searchTerm = "%" . $search . "%";

// Fetch learning resources
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        r.id,
        r.title,
        r.description,
        r.resource_type,
        r.duration_minutes,
        rp.status AS progress_status
     FROM resources r
     LEFT JOIN resource_progress rp
       ON r.id = rp.resource_id
      AND rp.user_id = ?
     WHERE (
        r.title LIKE ?
        OR r.description LIKE ?
     )
     AND (
        ? = ''
        OR r.resource_type = ?
     )
     ORDER BY r.id DESC"
);

mysqli_stmt_bind_param(
    $stmt,
    "issss",
    $user_id,
    $searchTerm,
    $searchTerm,
    $category,
    $category
);

mysqli_stmt_execute($stmt);

$resources = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmt);

// Total lessons
$totalResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM resources"
);

$total = (int) mysqli_fetch_assoc(
    $totalResult
)["total"];

// Completed lessons
$progressStmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM resource_progress
     WHERE user_id = ?
     AND status = 'completed'"
);

mysqli_stmt_bind_param(
    $progressStmt,
    "i",
    $user_id
);

mysqli_stmt_execute($progressStmt);

$completed = (int) mysqli_fetch_assoc(
    mysqli_stmt_get_result($progressStmt)
)["total"];

mysqli_stmt_close($progressStmt);

// Calculate percentage
$percentage = $total > 0
    ? min(100, round(($completed / $total) * 100))
    : 0;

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

function resourceIcon($paths) {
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

    <title>Learning Centre | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="style.css?v=23">
</head>

<body class="member-page resources-modern">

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
                <?= resourceIcon($icons["home"]) ?>
                Overview
            </a>

            <a href="profile.php">
                <?= resourceIcon($icons["user"]) ?>
                My Profile
            </a>

            <a href="events.php">
                <?= resourceIcon($icons["calendar"]) ?>
                Events &amp; Workshops
            </a>

            <a href="resources.php"
               class="active"
               aria-current="page">
                <?= resourceIcon($icons["book"]) ?>
                Learning Centre
            </a>

            <a href="community.php">
                <?= resourceIcon($icons["chat"]) ?>
                Community Forum
            </a>

            <?php if ($navRole === "admin"): ?>

                <a href="admin/dashboard.php">
                    <?= resourceIcon($icons["shield"]) ?>
                    Admin Panel
                </a>

            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom nav">

            <a href="logout.php">
                <?= resourceIcon($icons["logout"]) ?>
                Sign out
            </a>

        </div>

    </aside>

    <!-- Main content -->
    <div class="main">

        <header class="topbar">

            <span class="topbar-title">
                Learning Centre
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

            <!-- Page heading -->
            <section class="resources-heading">

                <p class="eyebrow">
                    Environmental education
                </p>

                <h1>Learning Centre</h1>

                <p>
                    Explore educational articles,
                    conservation guides, video tutorials
                    and interactive quizzes.
                </p>

            </section>

            <!-- Progress panel -->
            <section class="resources-progress-panel">

                <div class="resources-progress-top">

                    <div>

                        <p class="resources-progress-label">
                            Your learning journey
                        </p>

                        <h2>My Learning Progress</h2>

                        <p>
                            <?= $completed ?>
                            of
                            <?= $total ?>
                            lessons completed
                        </p>

                    </div>

                    <div class="resources-progress-percent">
                        <?= $percentage ?>%
                    </div>

                </div>

                <div class="resources-progress-track"
                     role="progressbar"
                     aria-label="Learning progress"
                     aria-valuenow="<?= $percentage ?>"
                     aria-valuemin="0"
                     aria-valuemax="100">

                    <div class="resources-progress-fill"
                         style="width: <?= $percentage ?>%">
                    </div>

                </div>

                <p class="resources-progress-note">
                    Complete a lesson quiz with at least
                    70% to earn progress.
                </p>

            </section>

            <!-- Search filters -->
            <section class="resources-search-panel">

                <form method="GET"
                      action="resources.php"
                      class="resources-search-form">

                    <div class="resources-search-field">

                        <label for="search">
                            Search learning materials
                        </label>

                        <input
                            type="search"
                            id="search"
                            name="search"
                            placeholder="Search lessons..."
                            value="<?= e($search) ?>">

                    </div>

                    <div class="resources-category-field">

                        <label for="category">
                            Category
                        </label>

                        <select id="category"
                                name="category">

                            <option value="">
                                All categories
                            </option>

                            <?php foreach ($categories as $type): ?>

                                <option
                                    value="<?= e($type) ?>"
                                    <?= $category === $type
                                        ? "selected"
                                        : "" ?>>

                                    <?= e($type) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <button type="submit"
                            class="resources-search-btn">
                        Search
                    </button>

                    <a href="resources.php"
                       class="resources-clear-btn">
                        Clear
                    </a>

                </form>

            </section>

            <!-- Lessons -->
            <section class="resources-lessons">

                <div class="resources-section-heading">

                    <div>

                        <p class="eyebrow">
                            Browse and learn
                        </p>

                        <h2>Available Lessons</h2>

                    </div>

                    <span class="resources-result-count">
                        <?= count($resources) ?>
                        result(s)
                    </span>

                </div>

                <div class="resources-card-grid">

                    <?php if (!$resources): ?>

                        <div class="resources-empty">

                            <h3>No lessons found</h3>

                            <p>
                                Try another search or
                                choose a different category.
                            </p>

                            <a href="resources.php">
                                View all lessons
                            </a>

                        </div>

                    <?php else: ?>

                        <?php foreach ($resources as $resource): ?>

                            <?php
                            $type = $resource["resource_type"]
                                ?? "Article";

                            $isVideo = strtolower($type) === "video";

                            $done = (
                                $resource["progress_status"]
                                === "completed"
                            );
                            ?>

                            <article class="resources-lesson-card">

                                <div class="resources-card-top">

                                    <span class="resources-type-badge">

                                        <?= $isVideo ? "▶" : "📖" ?>

                                        <?= e($type) ?>

                                    </span>

                                    <?php if ($done): ?>

                                        <span class="resources-done-badge">
                                            ✓ Completed
                                        </span>

                                    <?php else: ?>

                                        <span class="resources-pending-badge">
                                            Not completed
                                        </span>

                                    <?php endif; ?>

                                </div>

                                <h3>
                                    <?= e($resource["title"]) ?>
                                </h3>

                                <p class="resources-lesson-description">
                                    <?= e($resource["description"]) ?>
                                </p>

                                <p class="resources-lesson-duration">
                                    ⏱
                                    <?= (int) $resource["duration_minutes"] ?>
                                    minutes
                                </p>

                                <a class="resources-open-btn"
                                   href="lesson.php?id=<?= (int) $resource["id"] ?>">

                                    <?= $done
                                        ? "Review Lesson"
                                        : ($isVideo
                                            ? "Watch Tutorial"
                                            : "Start Learning") ?>

                                    <span aria-hidden="true">→</span>

                                </a>

                            </article>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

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
        <?= resourceIcon($icons["home"]) ?>
        Home
    </a>

    <a href="events.php">
        <?= resourceIcon($icons["calendar"]) ?>
        Events
    </a>

    <a href="resources.php"
       class="active"
       aria-current="page">
        <?= resourceIcon($icons["book"]) ?>
        Learn
    </a>

    <a href="community.php">
        <?= resourceIcon($icons["chat"]) ?>
        Forum
    </a>

    <a href="profile.php">
        <?= resourceIcon($icons["user"]) ?>
        Profile
    </a>

</nav>

</body>
</html>
