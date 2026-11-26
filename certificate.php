
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* Get student's username and role */
$userStmt = $conn->prepare(
    "SELECT username, role FROM users WHERE id = ? LIMIT 1"
);
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$user) {
    header("Location: logout.php");
    exit;
}

$studentName = $user["username"];
$userRole = $user["role"] ?? "member";

/* Count all available lessons */
$totalResult = $conn->query(
    "SELECT COUNT(*) AS total FROM resources"
);
$totalLessons = (int) $totalResult->fetch_assoc()["total"];

/* Count lessons completed by this student */
$progressStmt = $conn->prepare(
    "SELECT COUNT(DISTINCT rp.resource_id) AS completed
     FROM resource_progress rp
     INNER JOIN resources r ON r.id = rp.resource_id
     WHERE rp.user_id = ?
       AND rp.status = 'completed'"
);
$progressStmt->bind_param("i", $userId);
$progressStmt->execute();
$completedLessons = (int) $progressStmt
    ->get_result()
    ->fetch_assoc()["completed"];
$progressStmt->close();

/* Certificate requires all 10 lessons */
$requiredLessons = 10;

$eligible = (
    $totalLessons === $requiredLessons &&
    $completedLessons === $requiredLessons
);

$percentage = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;

$certificateNumber = "WSL-" .
    str_pad((string)$userId, 6, "0", STR_PAD_LEFT);

/* Find the date the student finished the final quiz */
$completionDate = date("F j, Y");

if ($eligible) {
    $dateStmt = $conn->prepare(
        "SELECT MAX(qa.attempted_at) AS completion_date
         FROM quiz_attempts qa
         WHERE qa.user_id = ?
           AND qa.passed = 1
           AND qa.resource_id IN (
               SELECT id FROM resources
           )"
    );
    $dateStmt->bind_param("i", $userId);
    $dateStmt->execute();

    $dateRow = $dateStmt->get_result()->fetch_assoc();

    if (!empty($dateRow["completion_date"])) {
        $completionDate = date(
            "F j, Y",
            strtotime($dateRow["completion_date"])
        );
    }

    $dateStmt->close();
}

$initial = strtoupper(substr($studentName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Certificate | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="member-page certificate-modern">

<div class="app">

    <aside class="sidebar">

        <div class="brand">
            <img src="logo.png" alt="Wetlands Sierra Leone Logo">
            <span>Wetlands Sierra Leone</span>
        </div>

        <div class="nav-title">MAIN MENU</div>

        <nav class="nav">
            <a href="dashboard.php">Dashboard</a>
            <a href="profile.php">My Profile</a>
            <a href="events.php">Events</a>
            <a href="resources.php">Learning Resources</a>
            <a href="community.php">Community</a>
            <a href="certificate.php" class="active">
                My Certificate
            </a>

            <?php if ($userRole === "admin"): ?>
                <a href="admin/dashboard.php">
                    Admin Panel
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php">Logout</a>
        </div>

    </aside>

    <main class="main">

        <header class="topbar">
            <div class="topbar-title">
                Certificate of Completion
            </div>

            <div class="topbar-right">
                <span class="member-label">
                    <?php echo e($studentName); ?>
                </span>

                <div class="avatar">
                    <?php echo e($initial); ?>
                </div>
            </div>
        </header>

        <div class="content certificate-content">

            <p class="eyebrow">LEARNING ACHIEVEMENTS</p>

            <h1>My Certificate</h1>

            <p class="certificate-intro">
                Complete all ten environmental lessons
                and pass their quizzes to earn your
                official learning certificate.
            </p>

            <?php if (!$eligible): ?>

                <section class="certificate-progress-card">

                    <div class="certificate-lock-icon">
                        &#127891;
                    </div>

                    <h2>Your certificate is not ready yet</h2>

                    <p>
                        Continue learning and complete
                        all ten lessons to unlock your certificate.
                    </p>

                    <div class="certificate-stats">
                        <div>
                            <strong>
                                <?php echo $completedLessons; ?>
                                /
                                <?php echo $requiredLessons; ?>
                            </strong>
                            <span>Lessons Completed</span>
                        </div>

                        <div>
                            <strong>
                                <?php echo $percentage; ?>%
                            </strong>
                            <span>Learning Progress</span>
                        </div>
                    </div>

                    <div class="certificate-progress-track">
                        <div
                            class="certificate-progress-fill"
                            style="width: <?php echo min(100, $percentage); ?>%;">
                        </div>
                    </div>

                    <a href="resources.php"
                       class="certificate-button">
                        Continue Learning
                    </a>

                </section>

            <?php else: ?>

                <div class="certificate-success">
                    Congratulations!
                    You have completed all ten lessons.
                </div>

                <section class="certificate-paper"
                         id="printable-certificate">

                    <div class="certificate-inner">

                        <div class="certificate-decoration">
                            &#10048;
                        </div>

                        <img
                            src="logo.png"
                            alt="Wetlands Sierra Leone"
                            class="certificate-logo"
                        >

                        <p class="certificate-organization">
                            WETLANDS SIERRA LEONE
                        </p>

                        <h2>CERTIFICATE</h2>

                        <h3>OF COMPLETION</h3>

                        <p class="certificate-presented">
                            This certificate is proudly presented to
                        </p>

                        <div class="certificate-student">
                            <?php echo e($studentName); ?>
                        </div>

                        <p class="certificate-description">
                            For successfully completing the
                            <strong>
                                Wetlands and Environmental
                                Conservation Learning Programme
                            </strong>
                            and demonstrating knowledge of
                            wetland ecosystems, mangrove conservation,
                            biodiversity, climate change,
                            environmental protection and
                            community participation.
                        </p>

                        <div class="certificate-award">
                            &#9733; ACHIEVEMENT UNLOCKED &#9733;
                        </div>

                        <div class="certificate-bottom">

                            <div>
                                <strong>
                                    <?php echo e($completionDate); ?>
                                </strong>
                                <span>Date of Completion</span>
                            </div>

                            <div>
                                <strong>
                                    Wetlands Sierra Leone
                                </strong>
                                <span>Learning Programme</span>
                            </div>

                            <div>
                                <strong>
                                    <?php echo e($certificateNumber); ?>
                                </strong>
                                <span>Certificate Number</span>
                            </div>

                        </div>

                    </div>

                </section>

                <div class="certificate-actions">
                    <button
                        type="button"
                        class="certificate-button"
                        onclick="window.print()">
                        Print / Save as PDF
                    </button>

                    <a href="dashboard.php"
                       class="certificate-secondary-button">
                        Back to Dashboard
                    </a>
                </div>

                <p class="certificate-help">
                    Click "Print / Save as PDF" and choose
                    "Save as PDF" as your printer destination.
                </p>

            <?php endif; ?>

        </div>

        <footer class="footer">
            &copy; <?php echo date("Y"); ?>
            Wetlands Sierra Leone.
            All rights reserved.
        </footer>

    </main>

</div>

<div class="mobile-nav">
    <a href="dashboard.php">Dashboard</a>
    <a href="resources.php">Resources</a>
    <a href="certificate.php">Certificate</a>
    <a href="profile.php">Profile</a>
</div>

</body>
</html>
