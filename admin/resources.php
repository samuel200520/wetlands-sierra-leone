<?php
require_once __DIR__ . '/auth.php';
if (empty($_SESSION['admin_csrf_token'])) $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
$error = '';
function resourceRedirect($status) { header('Location: resources.php?status=' . urlencode($status)); exit; }
function youtubeEmbedId($url) {
    if ($url === '') return '';
    $p = parse_url($url);
    if (!$p || !isset($p['host'])) return null;
    $host = strtolower($p['host']);
    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $id = trim($p['path'] ?? '', '/');
    } elseif (in_array($host, ['youtube.com','www.youtube.com','m.youtube.com','youtube-nocookie.com','www.youtube-nocookie.com'], true)) {
        parse_str($p['query'] ?? '', $q);
        $id = $q['v'] ?? '';
        if (!$id && preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})~', $p['path'] ?? '', $m)) $id = $m[1];
    } else return null;
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        $error = 'Security check failed. Refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $id = filter_input(INPUT_POST, 'resource_id', FILTER_VALIDATE_INT);
        if ($action === 'delete') {
            if (!$id) $error = 'Invalid resource ID.';
            else {
                try {
                    // Deletes dependent records first; avoids reliance on FK CASCADE settings.
                    mysqli_begin_transaction($conn);
                    foreach (['quiz_attempts', 'resource_progress', 'resource_questions'] as $table) {
                        $s = mysqli_prepare($conn, "DELETE FROM `$table` WHERE resource_id = ?");
                        mysqli_stmt_bind_param($s, 'i', $id);
                        mysqli_stmt_execute($s);
                        mysqli_stmt_close($s);
                    }
                    $s = mysqli_prepare($conn, 'DELETE FROM resources WHERE id = ?');
                    mysqli_stmt_bind_param($s, 'i', $id);
                    mysqli_stmt_execute($s);
                    mysqli_stmt_close($s);
                    mysqli_commit($conn);
                    resourceRedirect('deleted');
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    error_log($e->getMessage());
                    $error = 'Unable to delete the resource.';
                }
            }
        } elseif (in_array($action, ['create','update'], true)) {
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $type = $_POST['resource_type'] ?? '';
            $content = trim($_POST['content'] ?? '');
            $video = trim($_POST['video_url'] ?? '');
            $duration = filter_var($_POST['duration_minutes'] ?? '', FILTER_VALIDATE_INT);
            if ($title === '' || mb_strlen($title) > 150 || mb_strlen($description) > 5000 || !in_array($type, ['article','video'], true)) {
                $error = 'Enter a title (up to 150 characters), a short description, and a valid lesson type.';
            } elseif ($type === 'article' && $content === '') {
                $error = 'An article must contain text for members to read.';
            } elseif ($type === 'video' && ($video === '' || youtubeEmbedId($video) === null)) {
                $error = 'Enter a valid YouTube video link.';
            } elseif ($duration === false || $duration < 1 || $duration > 1440) {
                $error = 'Duration must be between 1 and 1440 minutes.';
            } elseif ($action === 'update' && !$id) {
                $error = 'Invalid resource ID.';
            } else {
                // Store a canonical YouTube URL; no user-provided HTML is embedded.
                if ($type === 'video') $video = 'https://www.youtube.com/watch?v=' . youtubeEmbedId($video);
                else $video = '';
                if ($action === 'create') {
                    $adminId = (int)$admin_user['id'];
                    $s = mysqli_prepare($conn, "INSERT INTO resources (title, description, resource_type, content, video_url, duration_minutes, created_by, file_path) VALUES (?, ?, ?, ?, ?, ?, ?, '')");
                    mysqli_stmt_bind_param($s, 'sssssii', $title, $description, $type, $content, $video, $duration, $adminId);
                } else {
                    $s = mysqli_prepare($conn, 'UPDATE resources SET title=?, description=?, resource_type=?, content=?, video_url=?, duration_minutes=? WHERE id=?');
                    mysqli_stmt_bind_param($s, 'sssssii', $title, $description, $type, $content, $video, $duration, $id);
                }
                try {
                    mysqli_stmt_execute($s);
                    mysqli_stmt_close($s);
                    resourceRedirect($action === 'create' ? 'created' : 'updated');
                } catch (Throwable $e) {
                    error_log($e->getMessage());
                    $error = 'Unable to save lesson. Check the resources table columns.';
                }
            }
        } else $error = 'Unknown action.';
    }
}
$edit = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId) {
    $s = mysqli_prepare($conn, 'SELECT * FROM resources WHERE id=?');
    mysqli_stmt_bind_param($s, 'i', $editId);
    mysqli_stmt_execute($s);
    $edit = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    mysqli_stmt_close($s);
}
$list = mysqli_query($conn, 'SELECT r.id, r.title, r.resource_type, r.duration_minutes, COUNT(DISTINCT q.id) AS questions, COUNT(DISTINCT p.id) AS completions FROM resources r LEFT JOIN resource_questions q ON q.resource_id=r.id LEFT JOIN resource_progress p ON p.resource_id=r.id GROUP BY r.id, r.title, r.resource_type, r.duration_minutes ORDER BY r.id DESC');
$resources = mysqli_fetch_all($list, MYSQLI_ASSOC);
$status = ['created'=>'Lesson created.', 'updated'=>'Lesson updated.', 'deleted'=>'Lesson and its quiz/progress records deleted.'][$_GET['status'] ?? ''] ?? '';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Manage Learning Resources</title><link rel="stylesheet" href="../style.css?v=39"></head>
<body class="admin-page"><header class="admin-header"><h1>Wetlands Sierra Leone</h1><p>Learning Resource Management</p><nav class="admin-nav"><a href="dashboard.php">Admin Dashboard</a><a href="members.php">Members</a><a href="events.php">Events</a><a href="resources.php">Resources</a><a href="../resources.php">Member Lessons</a><a href="../logout.php">Logout</a></nav></header>
<main class="admin-container"><section class="admin-welcome"><h2>Manage Learning Resources</h2><p>Create articles and YouTube lessons, then add quiz questions to each resource.</p></section>
<?php if ($error): ?><div class="admin-alert-error"><?=adminEscape($error)?></div><?php endif; ?>
<?php if ($status): ?><div class="admin-alert-success"><?=adminEscape($status)?></div><?php endif; ?>
<section class="admin-learning-panel"><h2><?= $edit ? 'Edit Resource' : 'Create New Resource' ?></h2>
<form method="post" action="resources.php" class="admin-learning-form"><input type="hidden" name="csrf_token" value="<?=adminEscape($_SESSION['admin_csrf_token'])?>"><input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
<?php if ($edit): ?><input type="hidden" name="resource_id" value="<?=(int)$edit['id']?>"><?php endif; ?>
<label>Lesson Title<input name="title" maxlength="150" required value="<?=adminEscape($edit['title'] ?? ($_POST['title'] ?? ''))?>"></label>
<label>Short Description<textarea name="description" rows="3" maxlength="5000"><?=adminEscape($edit['description'] ?? ($_POST['description'] ?? ''))?></textarea></label>
<label>Lesson Type<select name="resource_type"><option value="article" <?=($edit['resource_type'] ?? ($_POST['resource_type'] ?? 'article')) === 'article' ? 'selected' : ''?>>Article</option><option value="video" <?=($edit['resource_type'] ?? ($_POST['resource_type'] ?? '')) === 'video' ? 'selected' : ''?>>YouTube Video</option></select></label>
<label>Full Article / Lesson Notes<textarea name="content" rows="12" placeholder="Write the complete article or supporting lesson notes here..."><?=adminEscape($edit['content'] ?? ($_POST['content'] ?? ''))?></textarea></label>
<label>YouTube Video URL (for video lessons)<input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=..." value="<?=adminEscape($edit['video_url'] ?? ($_POST['video_url'] ?? ''))?>"></label>
<label>Estimated Duration (minutes)<input type="number" name="duration_minutes" min="1" max="1440" required value="<?=adminEscape($edit['duration_minutes'] ?? ($_POST['duration_minutes'] ?? 5))?>"></label>
<div class="admin-learning-actions"><button type="submit"><?= $edit ? 'Save Changes' : 'Publish Resource' ?></button><?php if ($edit): ?><a href="resources.php">Cancel Editing</a><?php endif; ?></div></form></section>
<section class="admin-learning-panel"><h2>Published Resources (<?=count($resources)?>)</h2><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Lesson</th><th>Type</th><th>Duration</th><th>Quiz Questions</th><th>Completions</th><th>Actions</th></tr></thead><tbody>
<?php if (!$resources): ?><tr><td colspan="6">No lessons yet.</td></tr><?php endif; ?>
<?php foreach ($resources as $r): ?><tr><td><?=adminEscape($r['title'])?></td><td><?=adminEscape($r['resource_type'])?></td><td><?=(int)$r['duration_minutes']?> min</td><td><?=(int)$r['questions']?></td><td><?=(int)$r['completions']?></td><td><div class="admin-learning-actions"><a href="resources.php?edit=<?=(int)$r['id']?>">Edit</a><a href="resource_quiz.php?resource_id=<?=(int)$r['id']?>">Manage Quiz</a><form method="post" action="resources.php" onsubmit="return confirm('Permanently delete this resource, its quiz questions, quiz attempts and lesson progress?');"><input type="hidden" name="csrf_token" value="<?=adminEscape($_SESSION['admin_csrf_token'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="resource_id" value="<?=(int)$r['id']?>"><button type="submit" class="admin-learning-delete">Delete</button></form></div></td></tr><?php endforeach; ?>
</tbody></table></div></section></main></body></html>
