<?php
session_start();
require_once __DIR__ . '/db.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
function mrh($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(404); exit('Meeting not found.'); }
$stmt = mysqli_prepare($conn, 'SELECT id,title,description,starts_at,meeting_url FROM community_meetings WHERE id=? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$meeting = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$meeting) { http_response_code(404); exit('Meeting not found.'); }
$url = parse_url($meeting['meeting_url']);
$host = strtolower((string)($url['host'] ?? ''));
$path = trim(rawurldecode((string)($url['path'] ?? '')), '/');
// Only embed Jitsi rooms, never arbitrary URLs or JavaScript.
if (($url['scheme'] ?? '') !== 'https' || $host !== 'meet.jit.si' || !preg_match('/^[A-Za-z0-9_-]{8,120}$/D', $path)) {
 http_response_code(400); exit('This meeting requires a valid Jitsi room URL. Ask an administrator to update the meeting.');
}
$room = $path;
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=mrh($meeting['title'])?> | Wetlands Meeting</title><link rel="stylesheet" href="style.css?v=35">
<style>
.meeting-page{min-height:100vh;background:#f1f7f3}.meeting-wrap{max-width:1400px;margin:0 auto;padding:18px}.meeting-top{display:flex;gap:15px;align-items:center;justify-content:space-between;flex-wrap:wrap}.meeting-top a{color:#17663b;font-weight:700}.meeting-stage{margin-top:16px;min-height:70vh;height:calc(100vh - 210px);background:#142720;border-radius:14px;overflow:hidden;position:relative}.meeting-stage>div{height:100%;width:100%}.meeting-notice{padding:10px 0;color:#42574b}.meeting-error{padding:24px;color:white}
@media(max-width:650px){.meeting-stage{height:75vh;min-height:520px}.meeting-wrap{padding:10px}}
</style></head><body class="meeting-page"><main class="meeting-wrap"><div class="meeting-top"><div><h1><?=mrh($meeting['title'])?></h1><p><?=mrh($meeting['description'])?></p><p>Scheduled: <?=mrh(date('d M Y, g:i A', strtotime($meeting['starts_at'])))?></p></div><a href="community.php">← Back to Community</a></div><p class="meeting-notice">Allow microphone and camera access when prompted. The meeting runs inside this page using Jitsi. Meeting host permissions are controlled by your Jitsi provider.</p><section class="meeting-stage" aria-label="Embedded video meeting"><div id="jitsi-room"><p class="meeting-error">Loading secure meeting room…</p></div></section></main>
<script src="https://meet.jit.si/external_api.js"></script>
<script>
(function () {
 const roomName = <?=json_encode($room, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?>;
 const target = document.getElementById('jitsi-room');
 if (typeof JitsiMeetExternalAPI === 'undefined') { target.innerHTML = '<p class="meeting-error">The meeting service could not load. Check your internet connection or contact the administrator.</p>'; return; }
 try {
   new JitsiMeetExternalAPI('meet.jit.si', {
     roomName: roomName,
     parentNode: target,
     width: '100%', height: '100%',
     configOverwrite: { prejoinConfig: { enabled: true } },
     interfaceConfigOverwrite: { SHOW_JITSI_WATERMARK: false }
   });
 } catch (err) { target.innerHTML = '<p class="meeting-error">Unable to start the embedded meeting. Please try again.</p>'; }
})();
</script></body></html>

