
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$user_id = (int)$_SESSION["user_id"];
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: resources.php");
    exit();
}

// Get logged-in member
$navStmt = mysqli_prepare(
    $conn,
    "SELECT username, role FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($navStmt, "i", $user_id);
mysqli_stmt_execute($navStmt);
$navUser = mysqli_fetch_assoc(mysqli_stmt_get_result($navStmt));
mysqli_stmt_close($navStmt);

if (!$navUser) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

$navName = $navUser["username"] ?? "Member";
$navRole = $navUser["role"] ?? "member";
$navInitial = mb_strtoupper(mb_substr($navName, 0, 1));

// Require member to open lesson first
if (empty($_SESSION["opened_lessons"][$id])) {
    header("Location: lesson.php?id=" . $id);
    exit();
}

// Fetch lesson
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, title FROM resources WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$lesson = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$lesson) {
    http_response_code(404);
    exit("Lesson not found.");
}

// Fetch questions
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, question, option_a, option_b,
            option_c, option_d, correct_option
     FROM resource_questions
     WHERE resource_id = ?
     ORDER BY id"
);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$questions = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);
mysqli_stmt_close($stmt);

$total = count($questions);
$score = null;
$percentage = null;
$passed = false;
$error = "";

// CSRF protection
if (empty($_SESSION["quiz_token"])) {
    $_SESSION["quiz_token"] = bin2hex(random_bytes(32));
}

// Handle quiz submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST["quiz_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION["quiz_token"], $submittedToken)
    ) {
        $error = "Invalid form submission. Please try again.";

    } elseif ($total === 0) {
        $error = "This lesson has no quiz questions yet.";

    } else {
        $answers = $_POST["answers"] ?? [];

        if (!is_array($answers)) {
            $answers = [];
        }

        $score = 0;

        foreach ($questions as $question) {
            $questionId = (int)$question["id"];
            $answer = $answers[$questionId] ?? "";

            if (
                is_string($answer) &&
                $answer === $question["correct_option"]
            ) {
                $score++;
            }
        }

        $percentage = round(($score / $total) * 100);
        $passed = $percentage >= 70;

        mysqli_begin_transaction($conn);

        try {
            // Save quiz attempt
            $attempt = mysqli_prepare(
                $conn,
                "INSERT INTO quiz_attempts
                 (user_id, resource_id, score,
                  total_questions, passed)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $passValue = $passed ? 1 : 0;

            mysqli_stmt_bind_param(
                $attempt,
                "iiiii",
                $user_id,
                $id,
                $score,
                $total,
                $passValue
            );

            if (!mysqli_stmt_execute($attempt)) {
                throw new Exception("Quiz attempt save failed");
            }

            mysqli_stmt_close($attempt);

            // Mark lesson as completed if passed
            if ($passed) {
                $progress = mysqli_prepare(
                    $conn,
                    "INSERT INTO resource_progress
                     (user_id, resource_id, status)
                     VALUES (?, ?, 'completed')
                     ON DUPLICATE KEY UPDATE
                     status = 'completed'"
                );

                mysqli_stmt_bind_param(
                    $progress,
                    "ii",
                    $user_id,
                    $id
                );

                if (!mysqli_stmt_execute($progress)) {
                    throw new Exception("Progress save failed");
                }

                mysqli_stmt_close($progress);
            }

            mysqli_commit($conn);

            $_SESSION["quiz_result"][$id] = [
                "score" => $score,
                "total" => $total,
                "percentage" => $percentage,
                "passed" => $passed
            ];

            $_SESSION["quiz_token"] = bin2hex(random_bytes(32));

            header("Location: quiz.php?id=" . $id . "&result=1");
            exit();

        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log($exception->getMessage());
            $error = "Unable to save your quiz result.";
        }
    }
}

// Display saved result
$showResult = isset($_GET["result"])
    && isset($_SESSION["quiz_result"][$id]);

if ($showResult) {
    $saved = $_SESSION["quiz_result"][$id];
    $score = $saved["score"];
    $total = $saved["total"];
    $percentage = $saved["percentage"];
    $passed = $saved["passed"];
}

// Sidebar icons
$icons = [
    "home" => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-8h6v8"/>',
    "user" => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
    "calendar" => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    "book" => '<path d="M12 7v14M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4-3 4 4 0 0 0-4-3z"/>',
    "chat" => '<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 0 1 12.5 3a8.5 8.5 0 0 1 8.5 8.5z"/>',
    "shield" => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    "logout" => '<path d="M9 21H5a2 2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
];

function quizIcon($paths) {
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
    <title>Lesson Quiz | Wetlands Sierra Leone</title>
    <link rel="stylesheet" href="style.css?v=25">
</head>

<body class="member-page quiz-modern">

<div class="app">

    <aside class="sidebar">

        <a href="dashboard.php" class="brand">
            <img src="logo.png" alt="Wetlands Sierra Leone logo">
            <span>
                <strong>Wetlands<br>Sierra Leone</strong>
                <small>Member Portal</small>
            </span>
        </a>

        <p class="nav-title">Workspace</p>

        <nav class="nav" aria-label="Main navigation">

            <a href="dashboard.php">
                <?= quizIcon($icons["home"]) ?>
                Overview
            </a>

            <a href="profile.php">
                <?= quizIcon($icons["user"]) ?>
                My Profile
            </a>

            <a href="events.php">
                <?= quizIcon($icons["calendar"]) ?>
                Events &amp; Workshops
            </a>

            <a href="resources.php"
               class="active"
               aria-current="page">
                <?= quizIcon($icons["book"]) ?>
                Learning Centre
            </a>

            <a href="community.php">
                <?= quizIcon($icons["chat"]) ?>
                Community Forum
            </a>

            <?php if ($navRole === "admin"): ?>
                <a href="admin/dashboard.php">
                    <?= quizIcon($icons["shield"]) ?>
                    Admin Panel
                </a>
            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom nav">
            <a href="logout.php">
                <?= quizIcon($icons["logout"]) ?>
                Sign out
            </a>
        </div>

    </aside>

    <div class="main">

        <header class="topbar">

            <span class="topbar-title">
                Learning Centre / Quiz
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

            <a href="lesson.php?id=<?= $id ?>"
               class="lesson-back-link">
                ← Return to Lesson
            </a>

            <section class="quiz-modern-heading">

                <p class="eyebrow">
                    Knowledge assessment
                </p>

                <h1><?= e($lesson["title"]) ?></h1>

                <p>
                    Test your understanding of this lesson.
                    A score of at least 70% is required to pass.
                </p>

            </section>

            <section class="quiz-modern-panel">

                <?php if ($error !== ""): ?>

                    <div class="quiz-modern-error">
                        <?= e($error) ?>
                    </div>

                <?php endif; ?>

                <?php if ($showResult): ?>

                    <div class="quiz-modern-result">

                        <div class="quiz-modern-result-icon">
                            <?= $passed ? "✓" : "↻" ?>
                        </div>

                        <h2>
                            <?= $passed
                                ? "Congratulations! You Passed!"
                                : "Keep Learning!" ?>
                        </h2>

                        <div class="quiz-modern-score">
                            <?= (int)$percentage ?>%
                        </div>

                        <p>
                            You answered
                            <strong><?= (int)$score ?></strong>
                            out of
                            <strong><?= (int)$total ?></strong>
                            questions correctly.
                        </p>

                        <?php if ($passed): ?>

                            <p>
                                Excellent work! Your lesson has
                                been marked as completed.
                            </p>

                        <?php else: ?>

                            <p>
                                You need at least 70% to pass.
                                Review the lesson and try again.
                            </p>

                        <?php endif; ?>

                        <div class="quiz-modern-actions">

                            <a href="resources.php"
                               class="quiz-modern-primary-btn">
                                Back to Learning Centre
                            </a>

                            <a href="lesson.php?id=<?= $id ?>"
                               class="quiz-modern-secondary-btn">
                                Review Lesson
                            </a>

                            <?php if (!$passed): ?>

                                <a href="quiz.php?id=<?= $id ?>"
                                   class="quiz-modern-secondary-btn">
                                    Retry Quiz
                                </a>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php elseif ($total === 0): ?>

                    <div class="quiz-modern-empty">

                        <h2>No Questions Available</h2>

                        <p>
                            The administrator has not added
                            quiz questions for this lesson yet.
                        </p>

                        <a href="resources.php"
                           class="quiz-modern-primary-btn">
                            Back to Learning Centre
                        </a>

                    </div>

                <?php else: ?>

                    <div class="quiz-modern-instructions">

                        <div>
                            <strong><?= $total ?> Questions</strong>
                            <p>Select one answer for each question.</p>
                        </div>

                        <span>Pass mark: 70%</span>

                    </div>

                    <form method="POST"
                          action="quiz.php?id=<?= $id ?>">

                        <input type="hidden"
                               name="quiz_token"
                               value="<?= e($_SESSION["quiz_token"]) ?>">

                        <?php foreach ($questions as $index => $question): ?>

                            <div class="quiz-modern-question">

                                <span class="quiz-modern-question-number">
                                    Question <?= $index + 1 ?>
                                </span>

                                <h2>
                                    <?= e($question["question"]) ?>
                                </h2>

                                <div class="quiz-modern-options">

                                    <?php foreach (["A", "B", "C", "D"] as $letter): ?>

                                        <?php
                                        $field = "option_" . strtolower($letter);
                                        ?>

                                        <label class="quiz-modern-option">

                                            <input
                                                type="radio"
                                                name="answers[<?= (int)$question["id"] ?>]"
                                                value="<?= $letter ?>"
                                                required>

                                            <span class="quiz-modern-option-letter">
                                                <?= $letter ?>
                                            </span>

                                            <span class="quiz-modern-option-text">
                                                <?= e($question[$field]) ?>
                                            </span>

                                        </label>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                        <div class="quiz-modern-submit-area">

                            <p>
                                Make sure you've answered all
                                questions before submitting.
                            </p>

                            <button type="submit"
                                    class="quiz-modern-primary-btn">
                                Submit My Answers →
                            </button>

                        </div>

                    </form>

                <?php endif; ?>

            </section>

            <footer class="footer">
                &copy; <?= date("Y") ?>
                Wetlands Sierra Leone ·
                Protecting wetlands, supporting communities.
            </footer>

        </main>

    </div>

</div>

<nav class="mobile-nav" aria-label="Mobile navigation">

    <a href="dashboard.php">
        <?= quizIcon($icons["home"]) ?>
        Home
    </a>

    <a href="events.php">
        <?= quizIcon($icons["calendar"]) ?>
        Events
    </a>

    <a href="resources.php"
       class="active"
       aria-current="page">
        <?= quizIcon($icons["book"]) ?>
        Learn
    </a>

    <a href="community.php">
        <?= quizIcon($icons["chat"]) ?>
        Forum
    </a>

    <a href="profile.php">
        <?= quizIcon($icons["user"]) ?>
        Profile
    </a>

</nav>

</body>
</html>
