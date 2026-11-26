<?php
session_start();
require_once __DIR__ . '/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$userId = (int)$_SESSION['user_id'];
function ch($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['community_csrf'])) $_SESSION['community_csrf'] = bin2hex(random_bytes(32));
$stmt = mysqli_prepare($conn, 'SELECT username,role FROM users WHERE id=? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $userId); mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)); mysqli_stmt_close($stmt);
if (!$user) { header('Location: logout.php'); exit; }
$isAdmin = $user['role'] === 'admin';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!hash_equals($_SESSION['community_csrf'], (string)($_POST['csrf_token'] ?? ''))) $error = 'Invalid request. Refresh the page.';
 else {
  $title = trim((string)($_POST['title'] ?? ''));
  $message = trim((string)($_POST['message'] ?? ''));
  if ($title === '' || $message === '') $error = 'Please complete all fields.';
  elseif (mb_strlen($title) > 150 || mb_strlen($message) > 5000) $error = 'Discussion exceeds the character limit.';
  else {
   $stmt = mysqli_prepare($conn, 'INSERT INTO discussions (user_id,title,message) VALUES (?,?,?)');
   mysqli_stmt_bind_param($stmt, 'iss', $userId, $title, $message);
   if (mysqli_stmt_execute($stmt)) { $id = mysqli_insert_id($conn); mysqli_stmt_close($stmt); header('Location: discussion.php?id='.$id); exit; }
   $error = 'Unable to publish discussion.'; mysqli_stmt_close($stmt);
  }
 }
}
$search = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) $search = mb_substr($search, 0, 100);
if ($search !== '') {
 $like = '%'.$search.'%';
 $stmt = mysqli_prepare($conn, 'SELECT d.id,d.title,d.message,d.created_at,u.username,COUNT(dr.id) reply_count FROM discussions d JOIN users u ON d.user_id=u.id LEFT JOIN discussion_replies dr ON dr.discussion_id=d.id WHERE d.title LIKE ? OR d.message LIKE ? GROUP BY d.id,d.title,d.message,d.created_at,u.username ORDER BY d.created_at DESC,d.id DESC LIMIT 100');
 mysqli_stmt_bind_param($stmt,'ss',$like,$like);
} else $stmt = mysqli_prepare($conn, 'SELECT d.id,d.title,d.message,d.created_at,u.username,COUNT(dr.id) reply_count FROM discussions d JOIN users u ON d.user_id=u.id LEFT JOIN discussion_replies dr ON dr.discussion_id=d.id GROUP BY d.id,d.title,d.message,d.created_at,u.username ORDER BY d.created_at DESC,d.id DESC LIMIT 100');
mysqli_stmt_execute($stmt); $discussions = mysqli_fetch_all(mysqli_stmt_get_result($stmt),MYSQLI_ASSOC); mysqli_stmt_close($stmt);
$meetings = mysqli_fetch_all(mysqli_query($conn, 'SELECT id,title,description,starts_at,meeting_url FROM community_meetings WHERE starts_at >= DATE_SUB(NOW(), INTERVAL 3 HOUR) ORDER BY starts_at ASC LIMIT 8'),MYSQLI_ASSOC);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Community Hub | Wetlands Sierra Leone</title><link rel="stylesheet" href="style.css?v=35"></head><body class="community-page community-hub"><header class="community-header"><img src="logo.png" alt="Wetlands Sierra Leone logo" width="85"><h1>Wetlands Sierra Leone</h1><p>Connect · Learn · Protect</p><nav class="community-nav"><a href="dashboard.php">Dashboard</a><a href="profile.php">My Profile</a><a href="events.php">Events</a><a href="resources.php">Resources</a><a href="community.php" aria-current="page">Community</a><a href="certificate.php">My Certificate</a><?php if ($isAdmin): ?><a href="admin/meetings.php">Manage Meetings</a><?php endif; ?><a href="logout.php">Logout</a></nav></header><main class="community-container"><section class="community-intro"><h2>Community Hub</h2><p>Share ideas about wetland conservation and join educational meetings hosted by our administrators.</p></section><section class="hub-meetings"><div class="hub-section-heading"><h2>🎥 Community Video Meetings</h2><?php if ($isAdmin): ?><a class="community-btn" href="admin/meetings.php">+ Schedule meeting</a><?php endif; ?></div><div class="hub-meeting-grid"><?php if (!$meetings): ?><div class="discussion-card"><h3>No meetings scheduled</h3><p>Upcoming community video sessions will appear here.</p></div><?php endif; ?><?php foreach ($meetings as $m): ?><article class="discussion-card hub-meeting-card"><span class="hub-tag">Admin-hosted session</span><h3><?=ch($m['title'])?></h3><p><?=ch($m['description'])?></p><p class="discussion-meta">📅 <?=ch(date('l, d M Y · g:i A',strtotime($m['starts_at'])))?></p><a class="community-btn" href="meeting_room.php?id=<?=(int)$m['id']?>">Join Meeting →</a></article><?php endforeach; ?></div></section><section class="hub-live"><h2>🔴 Live Broadcasts</h2><p>TikTok-style broadcasts are planned for a later phase. Only administrators will be allowed to start broadcasts.</p></section><section class="community-create"><h3>Start a New Discussion</h3><?php if ($error): ?><div class="community-error" role="alert"><?=ch($error)?></div><?php endif; ?><form method="post" action="community.php"><input type="hidden" name="csrf_token" value="<?=ch($_SESSION['community_csrf'])?>"><label for="title">Discussion Title</label><input id="title" name="title" maxlength="150" value="<?=ch($_POST['title'] ?? '')?>" required><label for="message">Your Message</label><textarea id="message" name="message" rows="5" maxlength="5000" required><?=ch($_POST['message'] ?? '')?></textarea><button type="submit">Publish Discussion</button></form></section><section class="community-discussions"><div class="hub-section-heading"><h2>Recent Discussions</h2><form method="get" class="hub-search"><input type="search" name="q" maxlength="100" placeholder="Search discussions" value="<?=ch($search)?>"><button type="submit">Search</button></form></div><?php if (!$discussions): ?><div class="discussion-card"><h3>No discussions found</h3><p>Try a different search or start a conversation.</p></div><?php endif; ?><?php foreach ($discussions as $d): ?><article class="discussion-card"><h3><a href="discussion.php?id=<?=(int)$d['id']?>"><?=ch($d['title'])?></a></h3><p class="discussion-meta">Posted by <strong><?=ch($d['username'])?></strong> · <?=ch(date('d M Y, h:i A',strtotime($d['created_at'])))?></p><p class="discussion-preview"><?=ch(mb_substr($d['message'],0,180))?><?=mb_strlen($d['message'])>180?'…':''?></p><div class="discussion-bottom"><span><?=(int)$d['reply_count']?> Replies</span><a href="discussion.php?id=<?=(int)$d['id']?>" class="community-btn">View Discussion →</a></div></article><?php endforeach; ?></section></main><footer class="wetland-footer"><p class="footer-copy">&copy; <?=date('Y')?> Wetlands Sierra Leone · Protecting wetlands, supporting communities.</p></footer></body></html>
