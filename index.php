<?php
session_start();

$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'osms';
$message = '';
$messageType = '';
$activeForm = 'login';

function dashboardForRole($role)
{
    $dashboards = [
        'teacher' => 'teacher_dashboard.php',
        'dos' => 'dos_dashboard.php',
        'admin' => 'admin_dashboard.php',
        'student' => 'student_dashboard.php'
    ];

    return isset($dashboards[$role]) ? $dashboards[$role] : 'index.php';
}

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    header('Location: ' . dashboardForRole($_SESSION['role']));
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);

try {
    $connection = @new mysqli($dbHost, $dbUser, $dbPass);
    if ($connection->connect_error) {
        throw new Exception('Could not connect to MySQL. Please start MySQL in XAMPP.');
    }

    $connection->set_charset('utf8mb4');
    if (!$connection->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new Exception('Could not create the OSMS database.');
    }
    $connection->select_db($dbName);

    $createUsersTable = "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(80) NOT NULL,
        last_name VARCHAR(80) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE,
        role ENUM('teacher', 'dos', 'admin') NOT NULL,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB";

    if (!$connection->query($createUsersTable)) {
        throw new Exception('Could not prepare the users table.');
    }

    $statusColumn = $connection->query("SHOW COLUMNS FROM users LIKE 'status'");
    if ($statusColumn && $statusColumn->num_rows === 0) {
        if (!$connection->query("ALTER TABLE users ADD COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' AFTER password")) {
            throw new Exception('Could not prepare account approval settings.');
        }
        $connection->query("UPDATE users SET status = 'approved' WHERE role = 'admin'");
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = isset($_POST['action']) ? $_POST['action'] : '';
        $loginTimezone = new DateTimeZone('Africa/Cairo');
        $loginCutoff = new DateTimeImmutable('2027-01-01 00:00:00', $loginTimezone);
        $loginNow = new DateTimeImmutable('now', $loginTimezone);

        if (in_array($action, ['login', 'student_login'], true) && $loginNow >= $loginCutoff) {
            $activeForm = $action === 'student_login' ? 'student' : 'login';
            $message = 'Login is no longer available.';
            $messageType = 'error';
            $action = 'login_expired';
        }

        if ($action === 'register') {
            $activeForm = 'register';
            $firstName = trim(isset($_POST['first_name']) ? $_POST['first_name'] : '');
            $lastName = trim(isset($_POST['last_name']) ? $_POST['last_name'] : '');
            $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ''));
            $role = isset($_POST['role']) ? $_POST['role'] : '';
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $allowedRoles = ['teacher', 'dos'];

            if ($firstName === '' || $lastName === '' || $email === '' || $role === '' || $password === '') {
                $message = 'Please complete every field.';
                $messageType = 'error';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Please enter a valid email address.';
                $messageType = 'error';
            } elseif (!in_array($role, $allowedRoles, true)) {
                $message = 'Please choose a valid account role.';
                $messageType = 'error';
            } elseif (strlen($password) < 6) {
                $message = 'Password must contain at least 6 characters.';
                $messageType = 'error';
            } else {
                $check = $connection->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $check->bind_param('s', $email);
                $check->execute();
                $check->store_result();

                if ($check->num_rows > 0) {
                    $message = 'An account with this email already exists.';
                    $messageType = 'error';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $insert = $connection->prepare('INSERT INTO users (first_name, last_name, email, role, password) VALUES (?, ?, ?, ?, ?)');
                    $insert->bind_param('sssss', $firstName, $lastName, $email, $role, $passwordHash);

                    if ($insert->execute()) {
                        $message = 'Account created. An administrator must approve it before you can sign in.';
                        $messageType = 'success';
                        $activeForm = 'login';
                    } else {
                        $message = 'Account creation failed. Please try again.';
                        $messageType = 'error';
                    }
                    $insert->close();
                }
                $check->close();
            }
        }

        if ($action === 'login') {
            $activeForm = 'login';
            $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ''));
            $password = isset($_POST['password']) ? $_POST['password'] : '';

            if ($email === '' || $password === '') {
                $message = 'Enter your email and password.';
                $messageType = 'error';
            } else {
                $login = $connection->prepare('SELECT id, first_name, last_name, email, role, password, status FROM users WHERE email = ? LIMIT 1');
                $login->bind_param('s', $email);
                $login->execute();
                $result = $login->get_result();
                $user = $result->fetch_assoc();

                if ($user && password_verify($password, $user['password']) && $user['status'] === 'approved') {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['first_name'] = $user['first_name'];
                    $_SESSION['last_name'] = $user['last_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    header('Location: ' . dashboardForRole($user['role']));
                    exit;
                }

                if ($user && password_verify($password, $user['password']) && $user['status'] === 'pending') {
                    $message = 'Your account is waiting for administrator approval.';
                } elseif ($user && password_verify($password, $user['password']) && $user['status'] === 'rejected') {
                    $message = 'Your account request was rejected. Please contact the administrator.';
                } else {
                    $message = 'Incorrect email or password.';
                }
                $messageType = 'error';
                $login->close();
            }
        }

        if ($action === 'student_login') {
            $activeForm = 'student';
            $studentCode = strtoupper(trim(isset($_POST['student_code']) ? $_POST['student_code'] : ''));
            if ($studentCode === '') {
                $message = 'Enter your generated student ID.';
                $messageType = 'error';
            } else {
                $studentsTable = $connection->query("SHOW TABLES LIKE 'students'");
                if (!$studentsTable || $studentsTable->num_rows === 0) {
                    $message = 'Student ID not found.';
                    $messageType = 'error';
                } else {
                    $studentLogin = $connection->prepare('SELECT s.id, s.student_code, s.first_name, s.last_name, s.class_id FROM students s WHERE UPPER(s.student_code) = ?');
                    $studentLogin->bind_param('s', $studentCode);
                    $studentLogin->execute();
                    $studentResult = $studentLogin->get_result();
                    if ($studentResult->num_rows === 1) {
                        $student = $studentResult->fetch_assoc();
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $student['id'];
                        $_SESSION['student_id'] = $student['id'];
                        $_SESSION['first_name'] = $student['first_name'];
                        $_SESSION['last_name'] = $student['last_name'];
                        $_SESSION['student_code'] = $student['student_code'];
                        $_SESSION['class_id'] = $student['class_id'];
                        $_SESSION['role'] = 'student';
                        header('Location: student_dashboard.php');
                        exit;
                    }
                    $message = $studentResult->num_rows > 1 ? 'This student ID is not unique. Please contact your teacher.' : 'Student ID not found.';
                    $messageType = 'error';
                    $studentLogin->close();
                }
            }
        }
    }
} catch (Exception $exception) {
    $message = $exception->getMessage();
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Online School Management System for teachers, directors of studies, and administrators.">
    <title>OSMS | Online School Management System</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap');

        :root {
            --navy: #0d233f;
            --blue: #176b87;
            --teal: #1aa6a6;
            --gold: #f5b942;
            --cream: #f7faf9;
            --ink: #172a3a;
            --muted: #6c7b88;
            --white: #ffffff;
            --danger: #b93845;
            --success: #147a55;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
            min-height: 100vh;
            font-family: 'DM Sans', sans-serif;
            color: var(--ink);
            background: var(--cream);
            overflow-x: hidden;
        }

        .page-shell {
            min-height: 100vh;
            background:
                radial-gradient(circle at 8% 8%, rgba(26, 166, 166, .16), transparent 26%),
                radial-gradient(circle at 96% 88%, rgba(245, 185, 66, .13), transparent 23%),
                var(--cream);
        }

        .navbar {
            width: min(1180px, calc(100% - 40px));
            height: 84px;
            margin: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; color: var(--navy); }
        .brand-mark {
            width: 44px; height: 44px; border-radius: 14px;
            display: grid; place-items: center; color: white;
            background: linear-gradient(145deg, var(--teal), var(--blue));
            box-shadow: 0 10px 24px rgba(23, 107, 135, .22);
        }
        .brand-mark svg { width: 25px; }
        .brand-name { font: 800 22px 'Manrope', sans-serif; letter-spacing: -.7px; }
        .brand-name small { display: block; font: 600 9px 'DM Sans', sans-serif; letter-spacing: 2px; color: var(--teal); text-transform: uppercase; }
        .nav-note { font-size: 13px; color: var(--muted); }

        .main {
            width: min(1180px, calc(100% - 40px));
            min-height: calc(100vh - 126px);
            margin: auto;
            padding: 36px 0 58px;
            display: grid;
            grid-template-columns: 1.08fr .92fr;
            gap: clamp(50px, 8vw, 105px);
            align-items: center;
        }

        .eyebrow {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 8px 13px; border-radius: 999px;
            background: #e7f5f3; color: #11736f;
            font-size: 12px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase;
        }
        .eyebrow span { width: 7px; height: 7px; border-radius: 50%; background: var(--teal); box-shadow: 0 0 0 4px rgba(26,166,166,.13); }
        h1 { max-width: 660px; margin: 22px 0 18px; font: 800 clamp(42px, 5.4vw, 72px)/1.03 'Manrope', sans-serif; letter-spacing: -3.7px; color: var(--navy); }
        h1 em { color: var(--teal); font-style: normal; position: relative; }
        .hero-copy { max-width: 570px; color: var(--muted); font-size: 17px; line-height: 1.75; }

        .features { display: grid; grid-template-columns: repeat(3, 1fr); gap: 13px; margin-top: 34px; }
        .feature { padding: 16px 14px; border: 1px solid #dfe9e8; border-radius: 16px; background: rgba(255,255,255,.65); backdrop-filter: blur(8px); }
        .feature-icon { width: 32px; height: 32px; display: grid; place-items: center; border-radius: 10px; margin-bottom: 10px; background: #e6f4f2; color: var(--teal); }
        .feature-icon svg { width: 17px; }
        .feature strong { display: block; color: var(--navy); font-size: 13px; margin-bottom: 3px; }
        .feature span { color: var(--muted); font-size: 11px; }

        .auth-wrap { position: relative; }
        .auth-wrap::before { content: ''; position: absolute; inset: -22px; border: 1px solid rgba(23,107,135,.11); border-radius: 34px; transform: rotate(2.2deg); pointer-events: none; }
        .auth-card { position: relative; padding: 30px; border: 1px solid rgba(255,255,255,.8); border-radius: 26px; background: rgba(255,255,255,.92); box-shadow: 0 28px 70px rgba(13,35,63,.13); backdrop-filter: blur(15px); }
        .auth-header h2 { font: 800 25px 'Manrope', sans-serif; color: var(--navy); letter-spacing: -.8px; }
        .auth-header p { margin: 6px 0 22px; font-size: 13px; color: var(--muted); }

        .tabs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 5px; padding: 5px; margin-bottom: 22px; border-radius: 13px; background: #eef3f3; }
        .tab { border: 0; padding: 11px; border-radius: 10px; color: var(--muted); font: 700 13px 'DM Sans', sans-serif; background: transparent; cursor: pointer; transition: .22s ease; }
        .tab.active { color: var(--navy); background: white; box-shadow: 0 4px 12px rgba(13,35,63,.08); }

        .notice { margin-bottom: 17px; padding: 11px 13px; border-radius: 10px; font-size: 12px; line-height: 1.45; }
        .notice.error { color: var(--danger); background: #fff0f1; border: 1px solid #ffd6da; }
        .notice.success { color: var(--success); background: #ebfaf4; border: 1px solid #c6eddf; }

        .form-panel { display: none; }
        .form-panel.active { display: block; animation: panelIn .3s ease; }
        @keyframes panelIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; margin-bottom: 7px; color: #33495a; font-size: 12px; font-weight: 700; }
        .input-shell { position: relative; }
        .input-shell svg { position: absolute; left: 13px; top: 50%; width: 17px; color: #8b9ba6; transform: translateY(-50%); pointer-events: none; }
        input, select { width: 100%; height: 45px; padding: 0 13px 0 41px; border: 1px solid #d9e3e5; border-radius: 11px; outline: none; background: #fbfdfd; color: var(--ink); font: 500 13px 'DM Sans', sans-serif; transition: .2s ease; }
        select { appearance: none; cursor: pointer; }
        input:focus, select:focus { border-color: var(--teal); background: white; box-shadow: 0 0 0 3px rgba(26,166,166,.11); }
        .password-toggle { position: absolute; right: 10px; top: 50%; padding: 6px; border: 0; color: #778894; background: transparent; transform: translateY(-50%); cursor: pointer; }
        .password-toggle svg { position: static; width: 17px; transform: none; }
        .submit-btn { width: 100%; height: 47px; border: 0; border-radius: 12px; display: flex; align-items: center; justify-content: center; gap: 9px; color: white; background: linear-gradient(135deg, var(--blue), var(--teal)); font: 700 13px 'DM Sans', sans-serif; cursor: pointer; box-shadow: 0 12px 22px rgba(23,107,135,.2); transition: .2s ease; }
        .submit-btn:hover { transform: translateY(-2px); box-shadow: 0 15px 28px rgba(23,107,135,.26); }
        .submit-btn svg { width: 17px; }
        .terms { margin-top: 14px; color: #8a98a2; font-size: 10px; line-height: 1.5; text-align: center; }
        footer { height: 42px; display: grid; place-items: center; color: #84919a; font-size: 11px; }

        @media (max-width: 900px) {
            .main { grid-template-columns: 1fr; padding-top: 25px; }
            .hero { text-align: center; }
            .hero-copy { margin-inline: auto; }
            h1 { margin-inline: auto; }
            .features { max-width: 600px; margin-inline: auto; margin-top: 30px; text-align: left; }
            .auth-wrap { width: min(500px, 100%); margin: auto; }
        }
        @media (max-width: 560px) {
            .navbar, .main { width: min(100% - 26px, 1180px); }
            .nav-note { display: none; }
            .main { gap: 48px; padding-top: 18px; }
            h1 { font-size: 39px; letter-spacing: -2.5px; }
            .hero-copy { font-size: 15px; }
            .features { grid-template-columns: 1fr; }
            .feature { display: grid; grid-template-columns: 32px 1fr; column-gap: 10px; }
            .feature-icon { grid-row: span 2; margin: 0; }
            .auth-card { padding: 22px 18px; }
            .form-row { grid-template-columns: 1fr; gap: 0; }
        }

        /* Simple OSMS authentication layout */
        .page-shell { min-height: 100vh; background: #f3f7f8; }
        .navbar, footer { display: none; }
        .main {
            width: 100%;
            min-height: 100vh;
            margin: 0;
            padding: 0;
            display: grid;
            grid-template-columns: minmax(320px, 44%) 1fr;
            gap: 0;
            align-items: stretch;
        }
        .hero {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px;
            text-align: left;
            color: white;
            background:
                radial-gradient(circle at 20% 20%, rgba(31, 190, 180, .2), transparent 30%),
                linear-gradient(145deg, #0b213c 0%, #123f54 100%);
        }
        .project-brand { display: flex; align-items: center; gap: 22px; }
        .project-logo {
            width: 82px;
            height: 82px;
            flex: 0 0 82px;
            display: grid;
            place-items: center;
            border-radius: 23px;
            color: white;
            background: linear-gradient(145deg, #20b8ae, #1780a0);
            box-shadow: 0 20px 45px rgba(0, 0, 0, .22);
        }
        .project-logo svg { width: 47px; }
        .project-name {
            margin: 0;
            color: white;
            font: 800 clamp(48px, 6vw, 78px)/.95 'Manrope', sans-serif;
            letter-spacing: -4px;
        }
        .project-name span {
            display: block;
            margin-top: 15px;
            color: #83ddd6;
            font: 700 12px/1.5 'DM Sans', sans-serif;
            letter-spacing: 3px;
            text-transform: uppercase;
        }
        .auth-wrap {
            width: 100%;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 45px;
        }
        .auth-wrap::before { display: none; }
        .auth-card {
            width: min(100%, 510px);
            padding: 38px;
            border: 1px solid #dce5e8;
            border-radius: 22px;
            background: #ffffff;
            box-shadow: 0 22px 55px rgba(13, 35, 63, .12);
            backdrop-filter: none;
        }
        .auth-header h2 { font-size: 29px; }
        .auth-header p { margin: 8px 0 25px; font-size: 14px; }
        .tabs { margin-bottom: 25px; background: #eaf0f2; }
        .tab { min-height: 44px; font-size: 14px; }
        .field { margin-bottom: 17px; }
        .field label { margin-bottom: 8px; color: #1d3445; font-size: 13px; }
        input, select {
            height: 52px;
            padding-left: 44px;
            border: 1.5px solid #b9c8ce;
            border-radius: 10px;
            background: #ffffff;
            color: #11283a;
            font-size: 14px;
        }
        input::placeholder { color: #87959e; opacity: 1; }
        input:hover, select:hover { border-color: #78949f; }
        input:focus, select:focus {
            border-color: #148f91;
            box-shadow: 0 0 0 4px rgba(20, 143, 145, .13);
        }
        .submit-btn { height: 52px; font-size: 14px; }

        @media (max-width: 850px) {
            .main { grid-template-columns: 1fr; }
            .hero {
                min-height: auto;
                padding: 31px 24px;
                justify-content: flex-start;
            }
            .project-brand { gap: 14px; }
            .project-logo { width: 55px; height: 55px; flex-basis: 55px; border-radius: 16px; }
            .project-logo svg { width: 31px; }
            .project-name { font-size: 37px; letter-spacing: -2px; }
            .project-name span { margin-top: 7px; font-size: 9px; letter-spacing: 2px; }
            .auth-wrap { min-height: auto; padding: 35px 20px; }
        }
        @media (max-width: 520px) {
            .auth-card { padding: 27px 20px; }
            .auth-header h2 { font-size: 25px; }
            .form-row { grid-template-columns: 1fr; gap: 0; }
        }
    </style>
</head>
<body>
<div class="page-shell">
    <nav class="navbar">
        <a class="brand" href="index.php" aria-label="OSMS home">
            <span class="brand-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 10.4 12 5l9 5.4-9 5.4-9-5.4Z"/><path d="M7 13v4.2c2.9 2.2 7.1 2.2 10 0V13M21 10.5V16"/></svg>
            </span>
            <span class="brand-name">OSMS<small>Learn. Lead. Grow.</small></span>
        </a>
        <span class="nav-note">One school. One connected platform.</span>
    </nav>

    <main class="main">
        <section class="hero" aria-label="OSMS project name">
            <div class="project-brand">
                <span class="project-logo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 10.4 12 5l9 5.4-9 5.4-9-5.4Z"/><path d="M7 13v4.2c2.9 2.2 7.1 2.2 10 0V13M21 10.5V16"/></svg>
                </span>
                <h1 class="project-name">OSMS<span>Online School Management System</span></h1>
            </div>
        </section>

        <section class="auth-wrap" aria-label="Account access">
            <div class="auth-card">
                <div class="auth-header">
                    <h2 id="formTitle"><?php echo $activeForm === 'register' ? 'Create your account' : 'Welcome back'; ?></h2>
                    <p id="formSubtitle"><?php echo $activeForm === 'register' ? 'Join your school workspace in a few steps.' : 'Sign in to continue to your dashboard.'; ?></p>
                </div>

                <div class="tabs">
                    <button type="button" class="tab <?php echo $activeForm === 'login' ? 'active' : ''; ?>" data-form="login">Sign in</button>
                    <button type="button" class="tab <?php echo $activeForm === 'student' ? 'active' : ''; ?>" data-form="student">Student</button>
                    <button type="button" class="tab <?php echo $activeForm === 'register' ? 'active' : ''; ?>" data-form="register">Create account</button>
                </div>

                <?php if ($message !== ''): ?>
                    <div class="notice <?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <form id="loginForm" class="form-panel <?php echo $activeForm === 'login' ? 'active' : ''; ?>" method="POST" action="index.php">
                    <input type="hidden" name="action" value="login">
                    <div class="field">
                        <label for="login_email">Email address</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            <input id="login_email" name="email" type="email" placeholder="name@school.com" autocomplete="email" required>
                        </div>
                    </div>
                    <div class="field">
                        <label for="login_password">Password</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <input id="login_password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
                            <button type="button" class="password-toggle" aria-label="Show password"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <button class="submit-btn" type="submit">Sign in to dashboard <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
                    <p class="terms">Your account access is protected with encrypted password storage.</p>
                </form>

                <form id="studentForm" class="form-panel <?php echo $activeForm === 'student' ? 'active' : ''; ?>" method="POST" action="index.php">
                    <input type="hidden" name="action" value="student_login">
                    <div class="field">
                        <label for="student_code">Generated student ID</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h4M7 13h7M16 9h1"/></svg>
                            <input id="student_code" name="student_code" type="text" placeholder="Example: S1B001" maxlength="140" autocomplete="username" required style="text-transform:uppercase">
                        </div>
                    </div>
                    <button class="submit-btn" type="submit">Open student dashboard <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
                    <p class="terms">Use the student ID generated by your teacher.</p>
                </form>

                <form id="registerForm" class="form-panel <?php echo $activeForm === 'register' ? 'active' : ''; ?>" method="POST" action="index.php">
                    <input type="hidden" name="action" value="register">
                    <div class="form-row">
                        <div class="field">
                            <label for="first_name">First name</label>
                            <div class="input-shell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                <input id="first_name" name="first_name" type="text" placeholder="First name" maxlength="80" required>
                            </div>
                        </div>
                        <div class="field">
                            <label for="last_name">Last name</label>
                            <div class="input-shell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                <input id="last_name" name="last_name" type="text" placeholder="Last name" maxlength="80" required>
                            </div>
                        </div>
                    </div>
                    <div class="field">
                        <label for="register_email">Email address</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            <input id="register_email" name="email" type="email" placeholder="name@school.com" maxlength="190" required>
                        </div>
                    </div>
                    <div class="field">
                        <label for="role">Your role</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M6 21V7l6-4 6 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01"/></svg>
                            <select id="role" name="role" required>
                                <option value="" disabled selected>Select a role</option>
                                <option value="teacher">Teacher</option>
                                <option value="dos">Director of Studies (DOS)</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label for="register_password">Password</label>
                        <div class="input-shell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <input id="register_password" name="password" type="password" placeholder="At least 6 characters" minlength="6" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" aria-label="Show password"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <button class="submit-btn" type="submit">Create my account <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
                    <p class="terms">By creating an account, you agree to use OSMS responsibly.</p>
                </form>
            </div>
        </section>
    </main>
    <footer>&copy; <?php echo date('Y'); ?> OSMS &mdash; Online School Management System</footer>
</div>

<script>
    const tabs = document.querySelectorAll('.tab');
    const panels = { login: document.getElementById('loginForm'), student: document.getElementById('studentForm'), register: document.getElementById('registerForm') };
    const headings = {
        login: ['Welcome back', 'Sign in to continue to your dashboard.'],
        student: ['Student access', 'Enter your generated student ID to see your results.'],
        register: ['Create your account', 'Join your school workspace in a few steps.']
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const selected = tab.dataset.form;
            tabs.forEach((item) => item.classList.toggle('active', item === tab));
            Object.keys(panels).forEach((key) => panels[key].classList.toggle('active', key === selected));
            document.getElementById('formTitle').textContent = headings[selected][0];
            document.getElementById('formSubtitle').textContent = headings[selected][1];
            const notice = document.querySelector('.notice');
            if (notice) notice.style.display = 'none';
        });
    });

    document.querySelectorAll('.password-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const input = button.parentElement.querySelector('input');
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            button.style.color = showing ? '#778894' : '#1aa6a6';
        });
    });
</script>
</body>
</html>
