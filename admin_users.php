<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$connection = @new mysqli('localhost', 'root', '', 'osms');
if ($connection->connect_error) {
    die('Database connection failed. Please start MySQL.');
}
$connection->set_charset('utf8mb4');

if (!isset($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'], $_POST['decision'])) {
    $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    $userId = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
    $decision = $_POST['decision'];
    $allowedDecisions = ['approved', 'rejected'];

    if (!hash_equals($_SESSION['admin_csrf'], $token)) {
        $message = 'The request expired. Please try again.';
        $messageType = 'error';
    } elseif (!$userId || !in_array($decision, $allowedDecisions, true)) {
        $message = 'Invalid user action.';
        $messageType = 'error';
    } else {
        $update = $connection->prepare("UPDATE users SET status = ? WHERE id = ? AND role != 'admin'");
        $update->bind_param('si', $decision, $userId);
        $update->execute();

        if ($update->affected_rows > 0) {
            $message = $decision === 'approved' ? 'User approved successfully.' : 'User rejected successfully.';
            $messageType = 'success';
        } else {
            $message = 'No account was changed.';
            $messageType = 'error';
        }
        $update->close();
    }
}

$statusFilter = isset($_GET['status']) ? $_GET['status'] : 'all';
$allowedFilters = ['all', 'pending', 'approved', 'rejected'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$countResult = $connection->query("SELECT status, COUNT(*) AS total FROM users GROUP BY status");
while ($row = $countResult->fetch_assoc()) {
    $counts[$row['status']] = (int) $row['total'];
    $counts['all'] += (int) $row['total'];
}

if ($statusFilter === 'all') {
    $usersResult = $connection->query("SELECT id, first_name, last_name, email, role, status, created_at FROM users ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), created_at DESC");
} else {
    $usersStatement = $connection->prepare("SELECT id, first_name, last_name, email, role, status, created_at FROM users WHERE status = ? ORDER BY created_at DESC");
    $usersStatement->bind_param('s', $statusFilter);
    $usersStatement->execute();
    $usersResult = $usersStatement->get_result();
}

$adminName = htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Accounts | OSMS</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; background: #f4f7fa; color: #1d2940; }
        .shell { display: grid; grid-template-columns: 240px minmax(0, 1fr); min-height: 100vh; }
        .side { padding: 28px 20px; color: white; background: #1d2940; }
        .brand { font-size: 24px; font-weight: 800; }
        .brand small { display: block; margin-top: 5px; color: #7db8ff; font-size: 9px; letter-spacing: 2px; }
        .nav { margin-top: 42px; }
        .nav a { display: block; padding: 13px 14px; margin: 7px 0; border-radius: 10px; color: #bec9d9; text-decoration: none; }
        .nav a.active { color: white; background: #3977c6; }
        .main { min-width: 0; padding: 32px; }
        .top { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .top h1 { margin: 0; font-size: 28px; }
        .top p { margin: 7px 0 0; color: #71808e; }
        .logout { padding: 10px 15px; border: 1px solid #ced9e2; border-radius: 9px; color: #27364b; background: white; cursor: pointer; }
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin: 28px 0 20px; }
        .stat { padding: 18px; border: 1px solid #e0e6ed; border-radius: 14px; background: white; }
        .stat span { display: block; color: #768594; font-size: 12px; }
        .stat strong { display: block; margin-top: 8px; font-size: 25px; }
        .notice { margin: 16px 0; padding: 13px 15px; border-radius: 10px; font-size: 13px; }
        .notice.success { color: #136c4b; border: 1px solid #bfe7d6; background: #eaf8f2; }
        .notice.error { color: #a4313d; border: 1px solid #f0cbd0; background: #fff0f2; }
        .panel { overflow: hidden; border: 1px solid #e0e6ed; border-radius: 16px; background: white; }
        .panel-head { display: flex; align-items: center; justify-content: space-between; gap: 15px; padding: 18px 20px; border-bottom: 1px solid #e6ebef; }
        .panel-head h2 { margin: 0; font-size: 18px; }
        .filters { display: flex; flex-wrap: wrap; gap: 7px; }
        .filters a { padding: 8px 11px; border-radius: 8px; color: #667786; background: #edf2f5; font-size: 12px; text-decoration: none; }
        .filters a.active { color: white; background: #3977c6; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; min-width: 780px; border-collapse: collapse; }
        th, td { padding: 15px 18px; border-bottom: 1px solid #edf0f3; text-align: left; font-size: 13px; }
        th { color: #71808e; background: #fafbfc; font-size: 11px; letter-spacing: .5px; text-transform: uppercase; }
        .person { display: flex; align-items: center; gap: 11px; }
        .avatar { width: 37px; height: 37px; display: grid; place-items: center; border-radius: 50%; color: white; background: #3977c6; font-weight: 700; }
        .person strong, .person small { display: block; }
        .person small { margin-top: 3px; color: #81909d; }
        .role { text-transform: uppercase; font-size: 11px; font-weight: 700; }
        .status { display: inline-block; padding: 6px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; }
        .status.pending { color: #8b5c00; background: #fff1cb; }
        .status.approved { color: #11704d; background: #dff6ec; }
        .status.rejected { color: #a33340; background: #fde7ea; }
        .actions { display: flex; gap: 7px; }
        .action { padding: 8px 11px; border: 0; border-radius: 8px; color: white; font-size: 11px; font-weight: 700; cursor: pointer; }
        .approve { background: #16835c; }
        .reject { background: #bc3e4d; }
        .empty { padding: 55px 20px; color: #7c8b97; text-align: center; }
        @media (max-width: 900px) { .stats { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 720px) { .shell { grid-template-columns: 1fr; } .side { padding: 18px; } .nav { display: flex; margin-top: 18px; overflow-x: auto; } .nav a { flex: 0 0 auto; margin-right: 6px; } .main { padding: 20px; } .top h1 { font-size: 23px; } .panel-head { align-items: flex-start; flex-direction: column; } }
    </style>
</head>
<body>
<div class="shell">
    <aside class="side">
        <div class="brand">OSMS<small>ADMIN PORTAL</small></div>
        <nav class="nav">
            <a href="admin_dashboard.php">Dashboard</a>
            <a class="active" href="admin_users.php">User Accounts</a>
            <a href="#">School Settings</a>
            <a href="#">Reports</a>
        </nav>
    </aside>
    <main class="main">
        <header class="top">
            <div><h1>User Accounts</h1><p>Review and control who can access OSMS. Signed in as <?php echo $adminName; ?>.</p></div>
            <form method="post"><button class="logout" type="submit" name="logout">Log out</button></form>
        </header>

        <section class="stats">
            <div class="stat"><span>All users</span><strong><?php echo $counts['all']; ?></strong></div>
            <div class="stat"><span>Pending</span><strong><?php echo $counts['pending']; ?></strong></div>
            <div class="stat"><span>Approved</span><strong><?php echo $counts['approved']; ?></strong></div>
            <div class="stat"><span>Rejected</span><strong><?php echo $counts['rejected']; ?></strong></div>
        </section>

        <?php if ($message !== ''): ?><div class="notice <?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

        <section class="panel">
            <div class="panel-head">
                <h2>Registered users</h2>
                <div class="filters">
                    <?php foreach ($allowedFilters as $filter): ?>
                        <a class="<?php echo $statusFilter === $filter ? 'active' : ''; ?>" href="admin_users.php?status=<?php echo $filter; ?>"><?php echo ucfirst($filter); ?> (<?php echo $counts[$filter]; ?>)</a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="table-wrap">
                <?php if ($usersResult->num_rows > 0): ?>
                    <table>
                        <thead><tr><th>User</th><th>Role</th><th>Registered</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php while ($user = $usersResult->fetch_assoc()): ?>
                            <tr>
                                <td><div class="person"><span class="avatar"><?php echo htmlspecialchars(strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1))); ?></span><span><strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong><small><?php echo htmlspecialchars($user['email']); ?></small></span></div></td>
                                <td><span class="role"><?php echo $user['role'] === 'dos' ? 'DOS' : ucfirst($user['role']); ?></span></td>
                                <td><?php echo date('d M Y, H:i', strtotime($user['created_at'])); ?></td>
                                <td><span class="status <?php echo htmlspecialchars($user['status']); ?>"><?php echo htmlspecialchars($user['status']); ?></span></td>
                                <td>
                                    <?php if ($user['role'] === 'admin'): ?>
                                        <span style="color:#81909d;font-size:11px;font-weight:700">PROTECTED</span>
                                    <?php else: ?>
                                        <form class="actions" method="post">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf']); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo (int) $user['id']; ?>">
                                            <?php if ($user['status'] !== 'approved'): ?><button class="action approve" type="submit" name="decision" value="approved">Approve</button><?php endif; ?>
                                            <?php if ($user['status'] !== 'rejected'): ?><button class="action reject" type="submit" name="decision" value="rejected">Reject</button><?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty">No users found in this category.</div>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>
<script>
    document.querySelectorAll('.nav a[href="#"]').forEach((link) => link.addEventListener('click', (event) => event.preventDefault()));
    document.querySelectorAll('.reject').forEach((button) => button.addEventListener('click', (event) => {
        if (!window.confirm('Reject this user account? They will not be able to sign in.')) event.preventDefault();
    }));
</script>
</body>
</html>
