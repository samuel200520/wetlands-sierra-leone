<?php
require_once __DIR__ . '/auth.php';
if (empty($_SESSION['admin_csrf_token'])) $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
$id = filter_input(INPUT_GET, 'resource_id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(400); exit('Invalid resource ID.'); }
$s = mysqli_prepare($conn, 'SELECT id, title FROM resources WHERE id=?');
mysqli_stmt_bind_param($s, 'i', $id);
mysqli_stmt_execute($s);
$resource = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
mysqli_stmt_close($s);
if (!$resource) { http_response_code(404); exit('Resource not found.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['admin_csrf_token'], $token)) $error = 'Security check failed.';
    else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add') {
            $question = trim($_POST['question'] ?? '');
            $a = trim($_POST['option_a'] ?? ''); $b = trim($_POST['option_b'] ?? '');
            $c = trim($_POST['option_c'] ?? ''); $d = trim($_POST['option_d'] ?? '');
            $correct = $_POST['correct_option'] ?? '';
            if ($question === '' || $a === '' || $b === '' || $c === '' || $d === '' || !in_array($correct, ['A','B','C','D'], true) || max(mb_strlen($a), mb_strlen($b), mb_strlen($c), mb_strlen($d)) > 255) {
                $error = 'Complete the question, all four options (maximum 255 characters each), and select the correct answer.';
            } else {
                $s = mysqli_prepare($conn, 'INSERT INTO resource_questions (resource_id, question, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($s, 'issssss', $id, $question, $a, $b, $c, $d, $correct);
                mysqli_stmt_execute($s);
                mysqli_stmt_close($s);
                header('Location: resource_quiz.php?resource_id=' . $id . '&status=added'); exit;
            }
        } elseif ($action === 'delete') {
            $qid = filter_input(INPUT_POST, 'question_id', FILTER_VALIDATE_INT);
            if (!$qid) $error = 'Invalid question ID.';
            else {
                $s = mysqli_prepare($conn, 'DELETE FROM resource_questions WHERE id=? AND resource_id=?');
                mysqli_stmt_bind_param($s, 'ii', $qid, $id);
                mysqli_stmt_execute($s);
                mysqli_stmt_close($s);
                header('Location: resource_quiz.php?resource_id=' . $id . '&status=deleted'); exit;
            }
        } else $error = 'Unknown action.';
    }
}
$s = mysqli_prepare($conn, 'SELECT * FROM resource_questions WHERE resource_id=? ORDER BY id');
mysqli_stmt_bind_param($s, 'i', $id);
mysqli_stmt_execute($s);
$questions = mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC);
mysqli_stmt_close($s);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Manage Quiz</title><link rel="stylesheet" href="../style.css?v=13"><link rel="stylesheet" href="resources_admin.css"></head><body class="admin-page"><header class="admin-header"><h1>Wetlands Sierra Leone</h1><p>Quiz Question Management</p><nav class="admin-nav"><a href="dashboard.php">Admin Dashboard</a><a href="resources.php">All Resources</a><a href="../logout.php">Logout</a></nav></header><main class="admin-container"><h2>Quiz: <?=adminEscape($resource['title'])?></h2><p>Questions are graded automatically on the member quiz page. A score of at least 70% is required to pass.</p>
<?php if ($error): ?><div class="admin-alert-error"><?=adminEscape($error)?></div><?php endif; ?>
<?php if (isset($_GET['status'])): ?><div class="admin-alert-success">Question <?= $_GET['status'] === 'deleted' ? 'deleted' : 'added' ?> successfully.</div><?php endif; ?>
<section class="admin-learning-panel"><h2>Add a Quiz Question</h2><form class="admin-learning-form" method="post" action="resource_quiz.php?resource_id=<?=$id?>"><input type="hidden" name="csrf_token" value="<?=adminEscape($_SESSION['admin_csrf_token'])?>"><input type="hidden" name="action" value="add"><label>Question<textarea name="question" rows="3" required></textarea></label>
<?php foreach (['a','b','c','d'] as $option): ?><label>Option <?=strtoupper($option)?><input type="text" name="option_<?=$option?>" maxlength="255" required></label><?php endforeach; ?>
<label>Correct Answer<select name="correct_option" required><option value="">Choose the correct answer</option><option value="A">A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option></select></label><div class="admin-learning-actions"><button type="submit">Add Question</button></div></form></section>
<section class="admin-learning-panel"><h2>Existing Questions (<?=count($questions)?>)</h2><?php if (!$questions): ?><p>No quiz questions yet. Add at least one question before members attempt the quiz.</p><?php endif; ?>
<?php foreach ($questions as $n => $q): ?><div class="admin-quiz-question"><h3><?=($n+1)?>. <?=adminEscape($q['question'])?></h3><ol type="A"><li><?=adminEscape($q['option_a'])?></li><li><?=adminEscape($q['option_b'])?></li><li><?=adminEscape($q['option_c'])?></li><li><?=adminEscape($q['option_d'])?></li></ol><p><strong>Correct answer: <?=adminEscape($q['correct_option'])?></strong></p><form method="post" action="resource_quiz.php?resource_id=<?=$id?>" onsubmit="return confirm('Delete this quiz question?');"><input type="hidden" name="csrf_token" value="<?=adminEscape($_SESSION['admin_csrf_token'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="question_id" value="<?=(int)$q['id']?>"><button class="admin-learning-delete" type="submit">Delete Question</button></form></div><?php endforeach; ?></section></main></body></html>
