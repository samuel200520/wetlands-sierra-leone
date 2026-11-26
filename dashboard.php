
<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];

$stmt = mysqli_prepare(
    $conn,
    'SELECT username, role FROM users WHERE id = ? LIMIT 1'
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$user) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit();
}

function dashEscape($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$username = $user['username'];
$isAdmin = $user['role'] === 'admin';

$_SESSION['username'] = $username;
$_SESSION['role'] = $user['role'];

// Learning progress
$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM resource_progress
     WHERE user_id = ? AND status = 'completed'"
);

mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);

$completedLessons = (int) mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
)['total'];

mysqli_stmt_close($stmt);

$totalResult = mysqli_query(
    $conn,
    'SELECT COUNT(*) AS total FROM resources'
);

$totalLessons = (int) mysqli_fetch_assoc($totalResult)['total'];

$progressPercent = $totalLessons > 0
    ? min(100, (int) round($completedLessons * 100 / $totalLessons))
    : 0;

// Event registrations
$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM event_registrations
     WHERE user_id = ?
       AND status IN ('registered', 'attended')"
);

mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);

$myEvents = (int) mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
)['total'];

mysqli_stmt_close($stmt);

// Upcoming events
$stmt = mysqli_prepare(
    $conn,
    'SELECT id, title, event_date, location
     FROM events
     WHERE event_date >= NOW()
     ORDER BY event_date ASC
     LIMIT 3'
);

mysqli_stmt_execute($stmt);

$upcomingEvents = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmt);

$firstName = trim(
    explode(' ', trim($username))[0] ?? $username
);

// Sidebar icons
$icons = [
    'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-8h6v8"/>',
    'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    'book' => '<path d="M12 7v14M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4 3 4 4 0 0 0-4-3z"/>',
    'chat' => '<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 0 1 12.5 3a8.5 8.5 0 0 1 8.5 8.5z"/>',
    'award' => '<circle cx="12" cy="8" r="6"/><path d="m8.2 13-1 9 4.8-2.5L16.8 22l-1-9"/>',
    'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
];

function dashIcon($paths) {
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

    <title>My Dashboard | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="style.css?v=20">
</head>

<body class="member-page">

<div class="app">

    <aside class="sidebar">

        <a href="dashboard.php" class="brand">
            <img src="logo.png"
                 alt="Wetlands Sierra Leone logo">

            <span>
                <strong>Wetlands<br>Sierra Leone</strong>
                <small>Member Portal</small>
            </span>
        </a>

        <p class="nav-title">Workspace</p>

        <nav class="nav" aria-label="Main navigation">

            <a href="dashboard.php"
               class="active"
               aria-current="page">
                <?= dashIcon($icons['home']) ?>
                Overview
            </a>

            <a href="profile.php">
                <?= dashIcon($icons['user']) ?>
                My Profile
            </a>

            <a href="events.php">
                <?= dashIcon($icons['calendar']) ?>
                Events &amp; Workshops
            </a>

            <a href="resources.php">
                <?= dashIcon($icons['book']) ?>
                Learning Centre
            </a>

            <a href="community.php">
                <?= dashIcon($icons['chat']) ?>
                Community Forum
            </a>

            <a href="certificate.php">
                <?= dashIcon($icons['award']) ?>
                My Certificate
            </a>

            <?php if ($isAdmin): ?>
                <a href="admin/dashboard.php">
                    <?= dashIcon($icons['shield']) ?>
                    Admin Panel
                </a>
            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom nav">
            <a class="signout" href="logout.php">
                <?= dashIcon($icons['logout']) ?>
                Sign out
            </a>
        </div>

    </aside>

    <div class="main">

        <header class="topbar">

            <span class="topbar-title">
                Member overview
            </span>

            <div class="topbar-right">

                <span class="member-label">
                    <?= dashEscape($username) ?>
                </span>

                <a href="profile.php"
                   class="avatar"
                   aria-label="View profile">
                    <?= dashEscape(
                        mb_strtoupper(
                            mb_substr($firstName, 0, 1)
                        )
                    ) ?>
                </a>

            </div>

        </header>

        <main class="content">

            <section class="hero">

                <p class="eyebrow">
                    Your conservation community
                </p>

                <h1>
                    Welcome back,
                    <?= dashEscape($firstName) ?>.
                </h1>

                <p>
                    Small actions make a lasting difference.
                    Explore upcoming activities, grow your
                    knowledge, and help protect Sierra
                    Leone's wetlands.
                </p>

                <a class="primary-link" href="events.php">
                    Explore upcoming events
                    <span aria-hidden="true">↗</span>
                </a>

            </section>

            <section class="section">

                <div class="section-heading">
                    <h2>Your activity</h2>

                    <a class="text-link" href="resources.php">
                        Go to Learning Centre →
                    </a>
                </div>

                <div class="overview">

                    <div class="panel progress-panel">

                        <p class="panel-label">
                            Learning progress
                        </p>

                        <div class="progress-number">
                            <?= $progressPercent ?>%
                            <span>completed</span>
                        </div>

                        <div class="track"
                             role="progressbar"
                             aria-label="Learning progress"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             aria-valuenow="<?= $progressPercent ?>">

                            <div class="fill"
                                 style="width:<?= $progressPercent ?>%">
                            </div>

                        </div>

                        <p class="support-text">
                            <?= $completedLessons ?>
                            of <?= $totalLessons ?>
                            learning resources completed
                        </p>

                    </div>

                    <div class="panel activity-panel">

                        <p class="panel-label">
                            Your event registrations
                        </p>

                        <p class="activity-value">
                            <?= $myEvents ?>
                        </p>

                        <p class="support-text">
                            Registered or attended activities
                        </p>

                    </div>

                </div>

            </section>

            <section class="section">

                <div class="section-heading">
                    <h2>Upcoming events</h2>

                    <a class="text-link" href="events.php">
                        View all events →
                    </a>
                </div>

                <div class="events">

                    <?php if (!$upcomingEvents): ?>

                        <p class="empty">
                            There are no upcoming events
                            scheduled yet. Check back soon
                            for new conservation activities.
                        </p>

                    <?php else: ?>

                        <?php foreach ($upcomingEvents as $event): ?>

                            <?php
                                $timestamp = strtotime(
                                    $event['event_date']
                                );
                            ?>

                            <a class="event" href="events.php">

                                <span class="datebox">
                                    <strong>
                                        <?= date('d', $timestamp) ?>
                                    </strong>

                                    <span>
                                        <?= strtoupper(
                                            date('M', $timestamp)
                                        ) ?>
                                    </span>
                                </span>

                                <span class="event-info">

                                    <h3>
                                        <?= dashEscape(
                                            $event['title']
                                        ) ?>
                                    </h3>

                                    <p>
                                        <?= dashEscape(
                                            $event['location']
                                        ) ?>
                                        ·
                                        <?= date(
                                            'g:i A',
                                            $timestamp
                                        ) ?>
                                    </p>

                                </span>

                                <span class="event-arrow">
                                    ↗
                                </span>

                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </section>

            <section class="section">

                <div class="section-heading">
                    <h2>Explore more</h2>
                </div>

                <div class="quick-links">

                    <a class="quick-link" href="profile.php">
                        <?= dashIcon($icons['user']) ?>
                        Update profile
                    </a>

                    <a class="quick-link" href="resources.php">
                        <?= dashIcon($icons['book']) ?>
                        Continue learning
                    </a>

                    <a class="quick-link" href="community.php">
                        <?= dashIcon($icons['chat']) ?>
                        Join a discussion
                    </a>

                    <a class="quick-link" href="certificate.php">
                        <?= dashIcon($icons['award']) ?>
                        My Certificate
                    </a>

                    <?php if ($isAdmin): ?>
                        <a class="quick-link"
                           href="admin/dashboard.php">
                            <?= dashIcon($icons['shield']) ?>
                            Admin dashboard
                        </a>
                    <?php endif; ?>

                </div>

            </section>

            <footer class="footer">
                &copy; <?= date('Y') ?>
                Wetlands Sierra Leone ·
                Protecting wetlands, supporting communities.
            </footer>

        </main>

    </div>

</div>

<nav class="mobile-nav" aria-label="Mobile navigation">

    <a href="dashboard.php"
       class="active"
       aria-current="page">
        <?= dashIcon($icons['home']) ?>
        Home
    </a>

    <a href="events.php">
        <?= dashIcon($icons['calendar']) ?>
        Events
    </a>

    <a href="resources.php">
        <?= dashIcon($icons['book']) ?>
        Learn
    </a>

    <a href="community.php">
        <?= dashIcon($icons['chat']) ?>
        Forum
    </a>

    <a href="profile.php">
        <?= dashIcon($icons['user']) ?>
        Profile
    </a>

</nav>

</body>
</html>
