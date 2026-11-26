<?php
require_once "auth.php";

function getTotal($conn, $table) {
    $allowedTables = ["users", "events", "resources", "discussions", "event_registrations", "resource_progress"];
    if (!in_array($table, $allowedTables, true)) return 0;
    $result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM `$table`");
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return (int)($row["total"] ?? 0);
}

$totalMembers = getTotal($conn, "users");
$totalEvents = getTotal($conn, "events");
$totalResources = getTotal($conn, "resources");
$totalDiscussions = getTotal($conn, "discussions");
$totalRegistrations = getTotal($conn, "event_registrations");
$totalCompletedLessons = getTotal($conn, "resource_progress");

$recentResult = mysqli_query($conn, "SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC, id DESC LIMIT 5");
$recentMembers = $recentResult ? mysqli_fetch_all($recentResult, MYSQLI_ASSOC) : [];
$adminName = $admin_user["username"] ?? "Administrator";
$adminInitial = strtoupper(substr($adminName, 0, 1));

$stats = [
    ["Registered Users", $totalMembers, "All member and admin accounts", "👥"],
    ["Community Events", $totalEvents, "Events created in the system", "📅"],
    ["Learning Resources", $totalResources, "Articles and video tutorials", "📚"],
    ["Discussions", $totalDiscussions, "Community forum topics", "💬"],
    ["Event Registrations", $totalRegistrations, "All event registration records", "🎟️"],
    ["Completed Lessons", $totalCompletedLessons, "Recorded learning completions", "🎓"]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Wetlands Sierra Leone</title>
    <link rel="stylesheet" href="../style.css?v=37">
    <link rel="stylesheet" href="admin_dashboard.css?v=1">
</head>
<body class="admin-page admin-dashboard-modern">
<div class="admin-layout">
    <aside class="admin-sidebar" aria-label="Admin navigation">
        <a class="admin-brand" href="dashboard.php">
            <img src="../logo.png" alt="Wetlands Sierra Leone logo">
            <span><strong>Wetlands Sierra Leone</strong><small>Admin Control Centre</small></span>
        </a>
        <p class="admin-nav-label">Main Menu</p>
        <nav class="admin-side-nav">
            <a class="active" href="dashboard.php" aria-current="page"><span class="nav-symbol">▦</span> Overview</a>
            <a href="members.php"><span class="nav-symbol">♙</span> Manage Members</a>
            <a href="events.php"><span class="nav-symbol">▣</span> Manage Events</a>
            <a href="resources.php"><span class="nav-symbol">▤</span> Manage Resources</a>
        </nav>
        <p class="admin-nav-label">Account</p>
        <nav class="admin-side-nav">
            <a href="../dashboard.php"><span class="nav-symbol">⌂</span> Member Dashboard</a>
        </nav>
        <div class="admin-sidebar-bottom admin-side-nav">
            <a href="../logout.php"><span class="nav-symbol">↪</span> Logout</a>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <span class="admin-topbar-title">Administration / Overview</span>
            <div class="admin-topbar-right"><span class="admin-greeting">Signed in as <?php echo adminEscape($adminName); ?></span><span class="admin-avatar" aria-hidden="true"><?php echo adminEscape($adminInitial); ?></span></div>
        </header>
        <main class="admin-container">
            <section class="admin-welcome">
                <p class="admin-eyebrow">Administration Dashboard</p>
                <h1>Welcome back, <?php echo adminEscape($adminName); ?>!</h1>
                <p>Monitor Wetlands Sierra Leone activities, member participation and learning progress from one central dashboard.</p>
            </section>

            <section class="admin-section" aria-labelledby="stats-heading">
                <div class="admin-section-heading"><h2 id="stats-heading">Platform Overview</h2><span class="admin-section-note">Current database totals</span></div>
                <div class="admin-stats">
                    <?php foreach ($stats as $stat): ?>
                    <article class="admin-stat-card">
                        <div class="admin-stat-top"><span class="admin-stat-label"><?php echo adminEscape($stat[0]); ?></span><span class="admin-stat-icon" aria-hidden="true"><?php echo $stat[3]; ?></span></div>
                        <h3><?php echo number_format($stat[1]); ?></h3>
                        <p><?php echo adminEscape($stat[2]); ?></p>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="admin-section admin-management" aria-labelledby="management-heading">
                <div class="admin-section-heading"><h2 id="management-heading">Management Centre</h2><span class="admin-section-note">Quick access</span></div>
                <div class="admin-management-grid">
                    <article class="admin-management-card"><span class="admin-management-icon" aria-hidden="true">👥</span><h3>Manage Members</h3><p>View registered users and manage organization membership.</p><a href="members.php" class="admin-action">Manage Members →</a></article>
                    <article class="admin-management-card"><span class="admin-management-icon" aria-hidden="true">📅</span><h3>Manage Events</h3><p>Create, edit and delete community events and workshops.</p><a href="events.php" class="admin-action">Manage Events →</a></article>
                    <article class="admin-management-card"><span class="admin-management-icon" aria-hidden="true">📚</span><h3>Manage Resources</h3><p>Publish learning articles, video tutorials and educational materials.</p><a href="resources.php" class="admin-action">Manage Resources →</a></article>
                    <article class="admin-management-card"><span class="admin-management-icon" aria-hidden="true">💬</span><h3>Community Moderation</h3><p>Review discussions and manage community content when moderation tools are added.</p><span class="admin-coming-soon">Coming soon</span></article>
                </div>
            </section>

            <section class="admin-section admin-recent" aria-labelledby="recent-heading">
                <div class="admin-section-heading"><h2 id="recent-heading">Recently Registered Users</h2><span class="admin-section-note">Latest 5 accounts</span></div>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead><tr><th scope="col">ID</th><th scope="col">Username</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Joined</th></tr></thead>
                        <tbody>
                        <?php if (!$recentMembers): ?>
                            <tr><td colspan="5" class="admin-empty-table">No registered users found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentMembers as $member): ?>
                            <tr>
                                <td><?php echo (int)$member["id"]; ?></td>
                                <td class="admin-user-name"><?php echo adminEscape($member["username"]); ?></td>
                                <td><?php echo adminEscape($member["email"]); ?></td>
                                <td><span class="admin-role <?php echo $member["role"] === "admin" ? "is-admin" : ""; ?>"><?php echo adminEscape(ucfirst($member["role"])); ?></span></td>
                                <td><?php echo adminEscape(date("d M Y", strtotime($member["created_at"]))); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <footer class="admin-footer">&copy; 2026 Wetlands Sierra Leone · Administration and Management System</footer>
        </main>
    </div>
</div>
<nav class="admin-mobile-nav" aria-label="Mobile admin navigation">
    <a href="dashboard.php" class="active" aria-current="page"><span>▦</span>Overview</a>
    <a href="members.php"><span>👥</span>Members</a>
    <a href="events.php"><span>📅</span>Events</a>
    <a href="resources.php"><span>📚</span>Resources</a>
    <a href="../logout.php"><span>↪</span>Logout</a>
</nav>
</body>
</html>
