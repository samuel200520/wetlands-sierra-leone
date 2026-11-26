<?php
require_once __DIR__ . '/auth.php';
// auth.php must authenticate the administrator and provide $conn and $admin_user.
if (empty($_SESSION['meetings_csrf'])) $_SESSION['meetings_csrf'] = bin2hex(random_bytes(32));
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['meetings_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Security check failed.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {
            $title = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $date = trim((string)($_POST['starts_at'] ?? ''));
            $url = trim((string)($_POST['meeting_url'] ?? ''));
            $parsed = parse_url($url);
            $host = strtolower((string)($parsed['host'] ?? ''));
            $allowed = ['meet.jit.si'];
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $date);
            if ($title === '' || mb_strlen($title) > 150 || mb_strlen($description) > 5000 || !$dt || $dt->format('Y-m-d\\TH:i') !== $date || ($parsed['scheme'] ?? '') !== 'https' || !in_array($host, $allowed, true) || strlen($url) > 2048) {
                $error = 'Enter a valid title, date and HTTPS Jitsi meeting link (https://meet.jit.si/RoomName).';
            } else {
                $starts = $dt->format('Y-m-d H:i:s');
                $adminId = (int)$admin_user['id'];
                $stmt = mysqli_prepare($conn, 'INSERT INTO community_meetings (title,description,starts_at,meeting_url,created_by) VALUES (?,?,?,?,?)');
                mysqli_stmt_bind_param($stmt, 'ssssi', $title, $description, $starts, $url, $adminId);
                if (mysqli_stmt_execute($stmt)) { header('Location: meetings.php?saved=1'); exit; }
                $error = 'Unable to create meeting.';
                mysqli_stmt_close($stmt);
            }
        } elseif ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) $error = 'Invalid meeting.';
            else {
                $stmt = mysqli_prepare($conn, 'DELETE FROM community_meetings WHERE id=?');
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) { header('Location: meetings.php?deleted=1'); exit; }
                $error = 'Unable to delete meeting.';
                mysqli_stmt_close($stmt);
            }
        }
    }
}
$meetings = mysqli_fetch_all(mysqli_query($conn, 'SELECT id,title,starts_at,meeting_url FROM community_meetings ORDER BY starts_at DESC'), MYSQLI_ASSOC);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manage Community Meetings</title><link rel="stylesheet" href="../style.css?v=35"></head><body class="admin-page"><header class="admin-header"><h1>Community Meetings</h1><nav class="admin-nav"><a href="dashboard.php">Admin Dashboard</a><a href="events.php">Events</a><a href="../community.php">Community Hub</a></nav></header><main class="admin-container"><section class="admin-event-form"><h2>Schedule a video meeting</h2><p>Use a Jitsi meeting room URL, such as https://meet.jit.si/WetlandsSL-UniqueRoomName. Meetings open inside the Wetlands website. For guaranteed admin-only moderation, use a Jitsi deployment with authenticated hosts.</p><?php if ($error): ?><p role="alert"><?=h($error)?></p><?php endif; ?><?php if (isset($_GET['saved'])): ?><p role="status">Meeting scheduled.</p><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['meetings_csrf'])?>"><input type="hidden" name="action" value="create"><label for="title">Title</label><input id="title" name="title" maxlength="150" required><label for="description">Description</label><textarea id="description" name="description" maxlength="5000"></textarea><label for="starts_at">Date and time</label><input id="starts_at" type="datetime-local" name="starts_at" required><label for="meeting_url">Meeting link (HTTPS)</label><input id="meeting_url" type="url" name="meeting_url" placeholder="https://meet.jit.si/WetlandsSL-UniqueRoomName" required><button type="submit">Schedule meeting</button></form></section><section class="admin-recent"><h2>Scheduled meetings</h2><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Meeting</th><th>Date</th><th>Actions</th></tr></thead><tbody><?php foreach ($meetings as $m): ?><tr><td><?=h($m['title'])?></td><td><?=h(date('d M Y, g:i A',strtotime($m['starts_at'])))?></td><td><a href="../meeting_room.php?id=<?=(int)$m['id']?>">Open inside site</a><form method="post" onsubmit="return confirm('Delete this meeting listing?')"><input type="hidden" name="csrf" value="<?=h($_SESSION['meetings_csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button type="submit">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></main></body></html>
