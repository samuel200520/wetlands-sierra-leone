<?php
session_start();
require_once __DIR__ . '/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit(); }
$userId = (int) $_SESSION['user_id'];
function profileEscape($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['profile_csrf'])) $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
function getProfile($conn, $userId) {
    $s = mysqli_prepare($conn, 'SELECT u.username, u.email, u.role, u.created_at, p.bio, p.interests, p.profile_picture FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id=? LIMIT 1');
    mysqli_stmt_bind_param($s, 'i', $userId); mysqli_stmt_execute($s);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($s)); mysqli_stmt_close($s); return $row;
}
$user = getProfile($conn, $userId);
if (!$user) { session_unset(); session_destroy(); header('Location: login.php'); exit(); }
$error = '';
// Detect the existing password column without assuming a new database schema.
$passwordColumn = null;
foreach (['password', 'password_hash'] as $candidate) {
    $columnResult = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE '" . $candidate . "'");
    if ($columnResult && mysqli_num_rows($columnResult) > 0) {
        $passwordColumn = $candidate;
        break;
    }
}
$successMessage = isset($_GET['password_changed']) ? 'Your password has been changed successfully.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'change_password') {
    if (!hash_equals($_SESSION['profile_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session has changed. Refresh and try again.';
    } elseif (!$passwordColumn) {
        $error = 'Password changes are unavailable because the password field was not found.';
    } else {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        $query = "SELECT `$passwordColumn` AS stored_hash FROM users WHERE id = ? LIMIT 1";
        $passStmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($passStmt, 'i', $userId);
        mysqli_stmt_execute($passStmt);
        $passRow = mysqli_fetch_assoc(mysqli_stmt_get_result($passStmt));
        mysqli_stmt_close($passStmt);
        if (!$passRow || !password_verify($currentPassword, (string)$passRow['stored_hash'])) {
            $error = 'Your current password is incorrect.';
        } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            $error = 'Your new password must be between 8 and 72 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'The new passwords do not match.';
        } elseif (password_verify($newPassword, (string)$passRow['stored_hash'])) {
            $error = 'Choose a new password different from your current password.';
        } else {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updateSql = "UPDATE users SET `$passwordColumn` = ? WHERE id = ?";
            $passStmt = mysqli_prepare($conn, $updateSql);
            mysqli_stmt_bind_param($passStmt, 'si', $hash, $userId);
            if (mysqli_stmt_execute($passStmt)) {
                mysqli_stmt_close($passStmt);
                header('Location: profile.php?password_changed=1');
                exit();
            }
            mysqli_stmt_close($passStmt);
            $error = 'Unable to change your password. Please try again.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['profile_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session has changed. Refresh and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $bio = trim((string)($_POST['bio'] ?? ''));
        $interests = trim((string)($_POST['interests'] ?? ''));
        $picturePath = $user['profile_picture'];
        $newAbsolutePath = null;
        if ($username === '' || mb_strlen($username) > 100) $error = 'Your name must be between 1 and 100 characters.';
        elseif (mb_strlen($bio) > 2000) $error = 'Your bio must be 2000 characters or fewer.';
        elseif (mb_strlen($interests) > 255) $error = 'Interests must be 255 characters or fewer.';
        elseif (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['profile_picture'];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
                $error = 'Please upload an image smaller than 2 MB.';
            } else {
                $info = @getimagesize($file['tmp_name']);
                $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
                if (!$info || !isset($allowed[$info[2]])) $error = 'Only JPG, PNG and WebP images are allowed.';
                else {
                    $folder = __DIR__ . '/uploads/profiles';
                    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) $error = 'Unable to create the image folder.';
                    else {
                        $filename = 'profile_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $allowed[$info[2]];
                        $newAbsolutePath = $folder . '/' . $filename;
                        if (!move_uploaded_file($file['tmp_name'], $newAbsolutePath)) $error = 'Unable to save the image.';
                        else $picturePath = 'uploads/profiles/' . $filename;
                    }
                }
            }
        }
        if ($error === '') {
            try {
                mysqli_begin_transaction($conn);
                $s = mysqli_prepare($conn, 'UPDATE users SET username=? WHERE id=?');
                mysqli_stmt_bind_param($s, 'si', $username, $userId);
                mysqli_stmt_execute($s); mysqli_stmt_close($s);
                $s = mysqli_prepare($conn, 'INSERT INTO profiles (user_id, bio, interests, profile_picture) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE bio=VALUES(bio), interests=VALUES(interests), profile_picture=VALUES(profile_picture)');
                mysqli_stmt_bind_param($s, 'isss', $userId, $bio, $interests, $picturePath);
                mysqli_stmt_execute($s); mysqli_stmt_close($s);
                mysqli_commit($conn);
                $_SESSION['username'] = $username;
                header('Location: profile.php?saved=1'); exit();
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                if ($newAbsolutePath && is_file($newAbsolutePath)) unlink($newAbsolutePath);
                error_log($e->getMessage()); $error = 'We could not save your changes. Please try again.';
            }
        }
    }
}
$user = getProfile($conn, $userId);
// Dashboard summary for the current signed-in member.
$statsStmt = mysqli_prepare($conn, "SELECT COUNT(DISTINCT rp.resource_id) AS completed FROM resource_progress rp INNER JOIN resources r ON r.id = rp.resource_id WHERE rp.user_id = ? AND rp.status = 'completed'");
mysqli_stmt_bind_param($statsStmt, 'i', $userId);
mysqli_stmt_execute($statsStmt);
$completedLessons = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($statsStmt))['completed'];
mysqli_stmt_close($statsStmt);
$resourceResult = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM resources');
$totalLessons = (int)mysqli_fetch_assoc($resourceResult)['total'];
$learningPercent = $totalLessons > 0 ? min(100, (int)round($completedLessons * 100 / $totalLessons)) : 0;
$eventStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM event_registrations WHERE user_id = ? AND status IN ('registered', 'attended')");
mysqli_stmt_bind_param($eventStmt, 'i', $userId);
mysqli_stmt_execute($eventStmt);
$registeredEvents = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($eventStmt))['total'];
mysqli_stmt_close($eventStmt);
$firstName = trim(explode(' ', trim($user['username']))[0] ?? 'Member');
$initial = mb_strtoupper(mb_substr($firstName, 0, 1));
$photo = $user['profile_picture'] ?? '';
// Only display locally uploaded pictures in the expected folder.
$validPhoto = is_string($photo) && preg_match('~^uploads/profiles/[a-zA-Z0-9_.-]+$~', $photo) && is_file(__DIR__ . '/' . $photo);
$icons = [
 'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-8h6v8"/>',
 'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
 'book'=>'<path d="M12 7v14M3 18V5a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v13h-5a4 4 0 0 0-4 3 4 4 0 0 0-4-3z"/>',
 'chat'=>'<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 0 1 12.5 3a8.5 8.5 0 0 1 8.5 8.5z"/>',
 'shield'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
 'award'=>'<circle cx="12" cy="8" r="6"/><path d="m8.2 13-1 9 4.8-3 4.8 3-1-9"/>',
 'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
];
function profileIcon($paths) { return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>'; }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#123f31"><title>My Profile | Wetlands Sierra Leone</title>
<link rel="stylesheet" href="style.css?v=22">
</head>
<body class="member-page profile-modern">
<div class="app"><aside class="sidebar"><a href="dashboard.php" class="brand"><img src="logo.png" alt="Wetlands Sierra Leone logo"><span><strong>Wetlands<br>Sierra Leone</strong><small>Member Portal</small></span></a><p class="nav-title">Workspace</p><nav class="nav" aria-label="Main navigation"><a href="dashboard.php"><?= profileIcon($icons['home']) ?> Overview</a><a href="profile.php" class="active" aria-current="page"><?= profileIcon($icons['user']) ?> My Profile</a><a href="events.php"><?= profileIcon($icons['calendar']) ?> Events &amp; Workshops</a><a href="resources.php"><?= profileIcon($icons['book']) ?> Learning Centre</a><a href="community.php"><?= profileIcon($icons['chat']) ?> Community Forum</a><a href="certificate.php"><?= profileIcon($icons['award']) ?> My Certificate</a><?php if ($user['role'] === 'admin'): ?><a href="admin/dashboard.php"><?= profileIcon($icons['shield']) ?> Admin Panel</a><?php endif; ?></nav><div class="sidebar-bottom nav"><a href="logout.php"><?= profileIcon($icons['logout']) ?> Sign out</a></div></aside>
<div class="main"><header class="topbar"><span class="topbar-title">My profile</span><div class="topbar-right"><span class="member-label"><?= profileEscape($user['username']) ?></span><span class="avatar"><?php if ($validPhoto): ?><img src="<?= profileEscape($photo) ?>" alt="Your profile picture"><?php else: ?><?= profileEscape($initial) ?><?php endif; ?></span></div></header>
<main class="content"><div class="heading"><p class="eyebrow">Your account</p><h1>My profile</h1><p>Keep your personal information and conservation interests up to date.</p></div>
<?php if (isset($_GET['saved'])): ?><div class="alert success" role="status">Your profile has been updated successfully.</div><?php endif; ?>
<?php if ($successMessage): ?><div class="alert success" role="status"><?= profileEscape($successMessage) ?></div><?php endif; ?>
 <?php if ($error): ?><div class="alert error" role="alert"><?= profileEscape($error) ?></div><?php endif; ?>
<section class="profile-upgrade-stats" aria-label="My achievements">
 <div class="profile-upgrade-stat"><strong><?= $completedLessons ?> / <?= $totalLessons ?></strong><span>Lessons completed</span></div>
 <div class="profile-upgrade-stat"><strong><?= $learningPercent ?>%</strong><span>Learning progress</span></div>
 <div class="profile-upgrade-stat"><strong><?= $registeredEvents ?></strong><span>Event registrations</span></div>
 <a class="profile-upgrade-stat profile-upgrade-certificate" href="certificate.php"><strong>🏆</strong><span>My Certificate →</span></a>
 </section>
 <section class="profile-panel"><div class="profile-banner"></div><div class="profile-inner"><div class="identity"><div class="portrait"><?php if ($validPhoto): ?><img src="<?= profileEscape($photo) ?>" alt="Your profile picture"><?php else: ?><?= profileEscape($initial) ?><?php endif; ?></div><div class="identity-text"><h2><?= profileEscape($user['username']) ?></h2><p><?= $user['role'] === 'admin' ? 'Administrator' : 'Community member' ?> · Joined <?= profileEscape(date('F Y', strtotime($user['created_at']))) ?></p></div></div>
<div class="divider"></div><form action="profile.php" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= profileEscape($_SESSION['profile_csrf']) ?>"><input type="hidden" name="form_action" value="save_profile"><h3 class="section-title">Personal information</h3><p class="section-subtitle">These details help personalize your experience.</p><div class="fields"><div class="field"><label for="username">Full name / username</label><input id="username" name="username" type="text" maxlength="100" value="<?= profileEscape($user['username']) ?>" required></div><div class="field"><label for="email">Email address</label><input id="email" type="email" value="<?= profileEscape($user['email']) ?>" readonly><span class="hint">Email changes are not available on this page.</span></div><div class="field full"><label for="bio">About me</label><textarea id="bio" name="bio" maxlength="2000" placeholder="Tell the community a little about yourself and your interest in protecting wetlands..."><?= profileEscape($user['bio']) ?></textarea></div><div class="field full"><label for="interests">Conservation interests</label><input id="interests" name="interests" type="text" maxlength="255" value="<?= profileEscape($user['interests']) ?>" placeholder="e.g. Mangroves, coastal cleanup, wildlife, environmental education"><span class="hint">Separate interests with commas.</span></div></div>
<div class="divider"></div><h3 class="section-title">Profile photo</h3><p class="section-subtitle">Choose a clear picture to represent you in the community.</p><div class="upload"><input id="profile_picture" name="profile_picture" type="file" accept="image/jpeg,image/png,image/webp"><span class="hint">JPG, PNG or WebP · Maximum 2 MB</span></div><div class="actions"><button class="save" type="submit">Save changes</button><a class="cancel" href="dashboard.php">Back to dashboard</a></div></form></div></section>
 <section class="profile-upgrade-password" aria-labelledby="password-heading">
 <h2 id="password-heading">Account security</h2>
 <p>Change your password to keep your Wetlands Sierra Leone account secure.</p>
 <?php if ($passwordColumn): ?>
 <form method="post" action="profile.php" autocomplete="on">
 <input type="hidden" name="csrf_token" value="<?= profileEscape($_SESSION['profile_csrf']) ?>">
 <input type="hidden" name="form_action" value="change_password">
 <div class="profile-upgrade-password-fields">
 <div><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
 <div><label for="new_password">New password</label><input id="new_password" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
 <div><label for="confirm_password">Confirm new password</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
 </div>
 <button class="save" type="submit">Update password</button>
 </form>
 <?php else: ?><p>Password changes are unavailable until the password column in the users table is confirmed.</p><?php endif; ?>
 </section>
 <footer class="footer">© <?= date('Y') ?> Wetlands Sierra Leone · Protecting wetlands, supporting communities.</footer></main></div></div>
<nav class="mobile-nav" aria-label="Mobile navigation"><a href="dashboard.php"><?= profileIcon($icons['home']) ?> Home</a><a href="events.php"><?= profileIcon($icons['calendar']) ?> Events</a><a href="resources.php"><?= profileIcon($icons['book']) ?> Learn</a><a href="community.php"><?= profileIcon($icons['chat']) ?> Community</a><a href="profile.php" class="active" aria-current="page"><?= profileIcon($icons['user']) ?> Profile</a></nav></body></html>
