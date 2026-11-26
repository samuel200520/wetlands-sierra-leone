
<?php
session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$message = "";
$error = "";

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Create security token
if (empty($_SESSION["events_csrf"])) {
    $_SESSION["events_csrf"] = bin2hex(random_bytes(32));
}

// Get logged-in user
$userStmt = mysqli_prepare(
    $conn,
    "SELECT username, role
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($userStmt, "i", $user_id);
mysqli_stmt_execute($userStmt);

$user = mysqli_fetch_assoc(
    mysqli_stmt_get_result($userStmt)
);

mysqli_stmt_close($userStmt);

if (!$user) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

$username = $user["username"];
$firstName = trim(
    explode(" ", trim($username))[0] ?? "Member"
);

$initial = mb_strtoupper(
    mb_substr($firstName, 0, 1)
);

// Handle registration and cancellation
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = (string) ($_POST["csrf_token"] ?? "");

    $event_id = filter_input(
        INPUT_POST,
        "event_id",
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";

    if (!hash_equals($_SESSION["events_csrf"], $token)) {

        $error = "Security check failed. Refresh the page and try again.";

    } elseif (!$event_id) {

        $error = "Invalid event selected.";

    } elseif ($action === "register") {

        $check = mysqli_prepare(
            $conn,
            "SELECT id FROM events
             WHERE id = ?
             AND event_date >= NOW()"
        );

        mysqli_stmt_bind_param(
            $check,
            "i",
            $event_id
        );

        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);

        $eventExists = mysqli_stmt_num_rows($check) > 0;

        mysqli_stmt_close($check);

        if (!$eventExists) {

            $error = "This event is no longer available.";

        } else {

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO event_registrations
                    (event_id, user_id, status)
                 VALUES (?, ?, 'registered')
                 ON DUPLICATE KEY UPDATE
                    status = IF(
                        status = 'cancelled',
                        'registered',
                        status
                    )"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ii",
                $event_id,
                $user_id
            );

            if (mysqli_stmt_execute($stmt)) {

                mysqli_stmt_close($stmt);

                header(
                    "Location: events.php?success=registered"
                );
                exit();

            } else {

                $error = "Unable to register for this event.";

            }

            mysqli_stmt_close($stmt);
        }

    } elseif ($action === "cancel") {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE event_registrations
             SET status = 'cancelled'
             WHERE event_id = ?
             AND user_id = ?
             AND status = 'registered'"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ii",
            $event_id,
            $user_id
        );

        $updated = mysqli_stmt_execute($stmt);

        $affected = mysqli_stmt_affected_rows($stmt);

        mysqli_stmt_close($stmt);

        if ($updated && $affected > 0) {

            header(
                "Location: events.php?success=cancelled"
            );
            exit();

        } else {

            $error = "No active registration was found.";

        }

    } else {

        $error = "Invalid action.";

    }
}

// Success messages
if (isset($_GET["success"])) {

    if ($_GET["success"] === "registered") {

        $message = "You have successfully registered for the event.";

    } elseif ($_GET["success"] === "cancelled") {

        $message = "Your event registration has been cancelled.";

    }
}

// Get all events and registration status
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        e.id,
        e.title,
        e.description,
        e.event_date,
        e.location,
        e.image_path,
        er.status AS registration_status
     FROM events e
     LEFT JOIN event_registrations er
       ON e.id = er.event_id
      AND er.user_id = ?
     ORDER BY e.event_date ASC"
);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $user_id
);

mysqli_stmt_execute($stmt);

$events = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmt);

// Count registrations
$countStmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM event_registrations
     WHERE user_id = ?
     AND status IN ('registered', 'attended')"
);

mysqli_stmt_bind_param(
    $countStmt,
    "i",
    $user_id
);

mysqli_stmt_execute($countStmt);

$registrationCount = (int) mysqli_fetch_assoc(
    mysqli_stmt_get_result($countStmt)
)["total"];

mysqli_stmt_close($countStmt);

// Count upcoming events
$upcomingCount = 0;

foreach ($events as $event) {

    if (strtotime($event["event_date"]) >= time()) {
        $upcomingCount++;
    }

}

// Browse filters (server-side, no JavaScript required)
$view = (string) ($_GET["view"] ?? "all");
if (!in_array($view, ["all", "upcoming", "mine"], true)) {
    $view = "all";
}
$registeredEventsCount = 0;
foreach ($events as $item) {
    if (in_array($item["registration_status"], ["registered", "attended"], true)) {
        $registeredEventsCount++;
    }
}
$visibleEvents = array_values(array_filter($events, function ($item) use ($view) {
    if ($view === "upcoming") {
        return strtotime($item["event_date"]) >= time();
    }
    if ($view === "mine") {
        return in_array($item["registration_status"], ["registered", "attended"], true);
    }
    return true;
}));

// Sidebar icons
$icons = [
    "home" => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-8h6v8"/>',
    "user" => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
    "calendar" => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    "book" => '<path d="M12 7v14M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4 3 4 4 0 0 0-4-3z"/>',
    "chat" => '<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 0 1 12.5 3a8.5 8.5 0 0 1 8.5 8.5z"/>',
    "shield" => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    "award" => '<circle cx="12" cy="8" r="6"/><path d="m8.5 13-1 9 4.5-2.5 4.5 2.5-1-9"/>',
    "logout" => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
];

function eventIcon($paths) {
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

    <title>Events & Workshops | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="style.css?v=23">
</head>

<body class="member-page events-modern">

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
                <?= eventIcon($icons["home"]) ?>
                Overview
            </a>

            <a href="profile.php">
                <?= eventIcon($icons["user"]) ?>
                My Profile
            </a>

            <a href="events.php"
               class="active"
               aria-current="page">
                <?= eventIcon($icons["calendar"]) ?>
                Events &amp; Workshops
            </a>

            <a href="resources.php">
                <?= eventIcon($icons["book"]) ?>
                Learning Centre
            </a>

            <a href="community.php">
                <?= eventIcon($icons["chat"]) ?>
                Community Forum
            </a>

            <a href="certificate.php">
                <?= eventIcon($icons["award"]) ?>
                My Certificate
            </a>

            <?php if ($user["role"] === "admin"): ?>

                <a href="admin/dashboard.php">
                    <?= eventIcon($icons["shield"]) ?>
                    Admin Panel
                </a>

            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom nav">

            <a href="logout.php">
                <?= eventIcon($icons["logout"]) ?>
                Sign out
            </a>

        </div>

    </aside>

    <!-- Main area -->
    <div class="main">

        <header class="topbar">

            <span class="topbar-title">
                Events & Workshops
            </span>

            <div class="topbar-right">

                <span class="member-label">
                    <?= e($username) ?>
                </span>

                <a href="profile.php"
                   class="avatar"
                   aria-label="View profile">

                    <?= e($initial) ?>

                </a>

            </div>

        </header>

        <main class="content">

            <!-- Introduction -->
            <section class="events-heading">

                <p class="eyebrow">
                    Get involved
                </p>

                <h1>Events & Workshops</h1>

                <p>
                    Take part in environmental activities,
                    conservation programmes and educational
                    workshops across Sierra Leone.
                </p>

            </section>

            <!-- Banner -->
            <section class="events-hero">

                <div>

                    <p class="events-hero-label">
                        Make a difference
                    </p>

                    <h2>
                        Every action helps protect
                        our wetlands.
                    </h2>

                    <p>
                        Join other members, learn new skills
                        and contribute to a greener future.
                    </p>

                </div>

                <div class="events-hero-symbol"
                     aria-hidden="true">
                    ✦
                </div>

            </section>

            <!-- Statistics -->
            <section class="events-stats">

                <div class="events-stat-card">

                    <span class="events-stat-label">
                        My active & attended events
                    </span>

                    <strong>
                        <?= $registrationCount ?>
                    </strong>

                    <span class="events-stat-caption">
                        Your event participation
                    </span>

                </div>

                <div class="events-stat-card">

                    <span class="events-stat-label">
                        Upcoming events
                    </span>

                    <strong>
                        <?= $upcomingCount ?>
                    </strong>

                    <span class="events-stat-caption">
                        Activities you can explore
                    </span>

                </div>

            </section>

            <!-- Messages -->
            <?php if ($message !== ""): ?>

                <div class="events-alert success"
                     role="status">

                    <?= e($message) ?>

                </div>

            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="events-alert error"
                     role="alert">

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <!-- Event listing -->
            <section class="events-section">

                <div class="section-heading">

                    <h2>Explore events</h2>

                    <span class="events-total">
                        <?= count($events) ?>
                        event(s)
                    </span>

                </div>

                <div class="events-grid">

                    <?php if (count($visibleEvents) === 0): ?>

                        <div class="events-empty">

                            <h3><?= $view === 'mine' ? 'You have no registered events yet' : ($view === 'upcoming' ? 'No upcoming events yet' : 'No events available yet') ?></h3>

                            <p>
                                New workshops and conservation
                                activities will appear here
                                when they are announced.
                            </p>

                        </div>

                    <?php else: ?>

                        <?php foreach ($visibleEvents as $event): ?>

                            <?php
                            $eventTimestamp = strtotime(
                                $event["event_date"]
                            );

                            $isUpcoming =
                                $eventTimestamp >= time();

                            $status =
                                $event["registration_status"];
                            ?>

                            <article class="events-card">
                                <?php if (!empty($event["image_path"]) && preg_match('~^uploads/events/[a-zA-Z0-9_.-]+$~', $event["image_path"])): ?>
                                    <img class="events-cover-image" src="<?= e($event["image_path"]) ?>" alt="<?= e($event["title"]) ?>" loading="lazy">
                                <?php endif; ?>

                                <div class="events-card-top">

                                    <div class="events-date-box">

                                        <strong>
                                            <?= date(
                                                "d",
                                                $eventTimestamp
                                            ) ?>
                                        </strong>

                                        <span>
                                            <?= strtoupper(
                                                date(
                                                    "M",
                                                    $eventTimestamp
                                                )
                                            ) ?>
                                        </span>

                                    </div>

                                    <?php if ($status === "attended"): ?>

                                        <span class="events-badge attended">
                                            Attended
                                        </span>

                                    <?php elseif ($status === "registered"): ?>

                                        <span class="events-badge registered">
                                            Registered
                                        </span>

                                    <?php elseif ($isUpcoming): ?>

                                        <span class="events-badge upcoming">
                                            Upcoming
                                        </span>

                                    <?php else: ?>

                                        <span class="events-badge ended">
                                            Event ended
                                        </span>

                                    <?php endif; ?>

                                </div>

                                <h3>
                                    <?= e($event["title"]) ?>
                                </h3>

                                <p class="events-card-description">
                                    <?= nl2br(
                                        e($event["description"])
                                    ) ?>
                                </p>

                                <div class="events-meta">

                                    <p>
                                        <?= eventIcon(
                                            $icons["calendar"]
                                        ) ?>

                                        <?= date(
                                            "l, d F Y",
                                            $eventTimestamp
                                        ) ?>
                                    </p>

                                    <p>
                                        <?= eventIcon(
                                            $icons["calendar"]
                                        ) ?>

                                        <?= date(
                                            "g:i A",
                                            $eventTimestamp
                                        ) ?>
                                    </p>

                                    <p>
                                        <span aria-hidden="true">📍</span>

                                        <?= e(
                                            $event["location"]
                                            ?: "To be announced"
                                        ) ?>
                                    </p>

                                </div>

                                <div class="events-card-footer">

                                    <?php if ($status === "attended"): ?>

                                        <p class="events-complete">
                                            Thank you for participating!
                                        </p>

                                    <?php elseif ($status === "registered"): ?>

                                        <?php if ($isUpcoming): ?>

                                            <form method="POST">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION["events_csrf"]) ?>">

                                                <input
                                                    type="hidden"
                                                    name="event_id"
                                                    value="<?= (int) $event["id"] ?>">

                                                <button
                                                    type="submit"
                                                    name="action"
                                                    value="cancel"
                                                    class="events-cancel-btn">
                                                    Cancel registration
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <p class="events-complete">
                                                Registration recorded
                                            </p>

                                        <?php endif; ?>

                                    <?php elseif ($isUpcoming): ?>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION["events_csrf"]) ?>">

                                            <input
                                                type="hidden"
                                                name="event_id"
                                                value="<?= (int) $event["id"] ?>">

                                            <button
                                                type="submit"
                                                name="action"
                                                value="register"
                                                class="events-register-btn">
                                                Register for event
                                                <span aria-hidden="true">→</span>
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <p class="events-ended-text">
                                            Registration closed
                                        </p>

                                    <?php endif; ?>

                                </div>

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
        <?= eventIcon($icons["home"]) ?>
        Home
    </a>

    <a href="events.php"
       class="active"
       aria-current="page">
        <?= eventIcon($icons["calendar"]) ?>
        Events
    </a>

    <a href="resources.php">
        <?= eventIcon($icons["book"]) ?>
        Learn
    </a>

    <a href="community.php">
        <?= eventIcon($icons["chat"]) ?>
        Forum
    </a>

    <a href="profile.php">
        <?= eventIcon($icons["user"]) ?>
        Profile
    </a>

</nav>

</body>
</html>
