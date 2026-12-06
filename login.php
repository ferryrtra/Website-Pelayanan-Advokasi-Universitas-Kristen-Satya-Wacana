<?php
require 'koneksi.php';

// Jika sudah login, langsung arahkan sesuai role
if (isset($_SESSION['id_user'])) {
    header("Location: " . ($_SESSION['role'] == 'admin' ? 'admin.php' : 'mahasiswa.php'));
    exit;
}

$error = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'] ?? '';

    if (empty($username) || $password === '') {
        $error = "Username/NIM dan Password wajib diisi!";
    } else {
        $stmt = $conn->prepare("SELECT id_user, username, nama_lengkap, role, password, status_akun FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $password_valid = password_verify($password, $user['password']);
            $legacy_password = false;
            if (!$password_valid && hash_equals($user['password'], md5(trim($password)))) {
                $password_valid = true;
                $legacy_password = true;
            }

            if (!$password_valid) {
                $error = "NIM/Username atau Password salah!";
            } elseif ($user['status_akun'] !== 'disetujui') {
                $error = $user['status_akun'] === 'ditolak'
                    ? "Pendaftaran akun ditolak. Silakan hubungi admin."
                    : "Akun masih menunggu persetujuan admin.";
            } else {
                if ($legacy_password) {
                    $password_hash = password_hash(trim($password), PASSWORD_DEFAULT);
                    $update = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
                    $update->bind_param("si", $password_hash, $user['id_user']);
                    $update->execute();
                    $update->close();
                }

                $_SESSION['id_user']      = $user['id_user'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['role']         = $user['role'];

                header("Location: " . ($user['role'] == 'admin' ? 'admin.php' : 'mahasiswa.php'));
                exit;
            }
        } else {
            $error = "NIM/Username atau Password salah!";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Advokasi FTI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            color-scheme: dark;
            --page-bg: #08080c;
            --panel-bg: #101015;
            --muted: #a4a0ad;
        }

        * { box-sizing: border-box; }

        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: 28px;
            overflow-x: hidden;
            background: #000;
            color: #f7f5fa;
            font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        .login-wrapper {
            width: min(100%, 440px);
            position: relative;
            z-index: 1;
        }

        .login-wrapper > .row { margin: 0; }
        .login-wrapper .col-md-5 { width: 100%; padding: 0; }

        .card-login {
            border: 1px solid #25252b;
            border-radius: 18px;
            background: #0b0b0d;
            color: #f7f5fa;
            box-shadow: 0 24px 70px rgba(0, 0, 0, .55);
        }

        .logo-container {
            width: 54px;
            height: 54px;
            background: #18181b;
        }

        .logo-container img {
            width: 44px;
            height: 44px;
            object-fit: contain;
        }

        .card-login .text-muted { color: #a1a1aa !important; }
        .card-login .bg-light { background: #151518 !important; }

        .card-login .input-group-text {
            border-color: #303036;
            background: #17171b;
            color: #a1a1aa;
        }

        .auth-layout {
            width: min(1120px, 100%);
            min-height: 660px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, .09);
            border-radius: 22px;
            background: var(--panel-bg);
            box-shadow: 0 30px 90px rgba(0, 0, 0, .48);
        }

        .hero-panel {
            min-height: 660px;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
            padding: 42px;
            background:
                radial-gradient(ellipse at 50% 0%, rgba(245, 196, 255, .9) 0%, rgba(199, 110, 255, .78) 23%, transparent 58%),
                linear-gradient(155deg, #7722b7 0%, #321047 47%, #14101c 100%);
        }

        .hero-panel::before,
        .hero-panel::after {
            content: "";
            position: absolute;
            pointer-events: none;
            border: 1px solid rgba(255, 255, 255, .11);
            border-radius: 50%;
        }

        .hero-panel::before {
            width: 420px;
            height: 420px;
            right: -210px;
            bottom: -180px;
        }

        .hero-panel::after {
            width: 300px;
            height: 300px;
            right: -150px;
            bottom: -120px;
        }

        .brand,
        .hero-copy,
        .hero-footer {
            position: relative;
            z-index: 1;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            color: #fff;
            font-size: .92rem;
            font-weight: 700;
            letter-spacing: .01em;
        }

        .brand img {
            width: 42px;
            height: 42px;
            padding: 4px;
            border-radius: 13px;
            background: rgba(255, 255, 255, .9);
            object-fit: contain;
        }

        .hero-copy { max-width: 430px; margin: auto 0; }

        .hero-eyebrow,
        .form-eyebrow {
            display: inline-block;
            margin-bottom: 16px;
            font-size: .7rem;
            font-weight: 700;
            letter-spacing: .16em;
        }

        .hero-eyebrow { color: rgba(255, 255, 255, .76); }

        .hero-copy h1 {
            max-width: 420px;
            margin: 0 0 16px;
            font-size: clamp(2.4rem, 5vw, 3.7rem);
            font-weight: 750;
            letter-spacing: -.055em;
            line-height: 1.04;
        }

        .hero-copy p {
            max-width: 370px;
            margin: 0;
            color: rgba(255, 255, 255, .76);
            font-size: 1rem;
            line-height: 1.7;
        }

        .hero-footer {
            display: flex;
            align-items: center;
            gap: 10px;
            color: rgba(255, 255, 255, .76);
            font-size: .78rem;
        }

        .hero-footer i { color: #d7ffb8; font-size: .65rem; }

        .form-panel {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 52px clamp(32px, 6vw, 76px);
            background:
                radial-gradient(ellipse at 100% 0%, rgba(132, 58, 181, .09), transparent 38%),
                #0d0d12;
        }

        .form-content { width: min(100%, 390px); }
        .form-eyebrow { color: #c084fc; }

        .form-content h2 {
            margin: 0 0 8px;
            font-size: clamp(1.8rem, 3vw, 2.25rem);
            font-weight: 700;
            letter-spacing: -.04em;
        }

        .form-intro {
            margin: 0 0 30px;
            color: var(--muted);
            font-size: .92rem;
        }

        .form-label {
            margin-bottom: 8px;
            color: #e8e5ed;
            font-size: .82rem;
            font-weight: 600;
        }

        .field-wrap { position: relative; }

        .field-wrap > i {
            position: absolute;
            top: 50%;
            left: 16px;
            z-index: 2;
            transform: translateY(-50%);
            color: #918a9c;
        }

        .form-control {
            min-height: 50px;
            padding: 12px 15px;
            border: 1px solid #2b2931;
            border-radius: 9px;
            background: #19181e;
            color: #fff;
            font-size: .9rem;
        }

        .form-control::placeholder { color: #77727f; }

        .form-control:focus {
            border-color: #a855f7;
            background: #19181e;
            color: #fff;
            box-shadow: 0 0 0 .2rem rgba(168, 85, 247, .16);
        }

        .btn-login {
            min-height: 50px;
            border: 0;
            border-radius: 9px;
            background: #f7f5fa;
            color: #17131b;
            font-weight: 700;
            transition: background .2s ease, transform .2s ease;
        }

        .btn-login:hover {
            transform: translateY(-1px);
            background: #e9d5ff;
            color: #17131b;
        }

        .register-link { color: #c084fc; text-decoration: none; }
        .register-link:hover { color: #d8b4fe; text-decoration: underline; }

        .demo-box {
            padding: 14px 16px;
            border: 1px solid #292730;
            border-radius: 10px;
            background: #15141a;
            color: #b7b2bf;
            font-size: .78rem;
            line-height: 1.8;
        }

        .demo-box strong { color: #f2eff6; }
        .demo-box code { color: #d8b4fe; }

        .alert-danger {
            border: 1px solid rgba(248, 113, 113, .3);
            background: rgba(127, 29, 29, .22);
            color: #fecaca;
        }

        @media (max-width: 760px) {
            body { padding: 14px; }
            .auth-layout {
                max-width: 520px;
                min-height: 0;
                grid-template-columns: 1fr;
                border-radius: 18px;
            }
            .hero-panel {
                min-height: 280px;
                padding: 26px;
            }
            .hero-copy { margin: 38px 0 28px; }
            .hero-copy h1 { font-size: 2.35rem; }
            .hero-copy p { font-size: .9rem; }
            .form-panel { padding: 34px 26px; }
        }

        @media (max-width: 380px) {
            body { padding: 8px; }
            .hero-panel, .form-panel { padding: 22px 18px; }
        }

        body {
            padding: 24px;
            background: #000;
        }

        .login-shell {
            width: min(1040px, 100%);
            min-height: 600px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            border: 1px solid rgba(96, 165, 250, .18);
            border-radius: 22px;
            background: #090a0d;
            box-shadow: 0 24px 80px rgba(37, 99, 235, .2), 0 0 32px rgba(37, 99, 235, .1);
        }

        .campus-panel {
            min-height: 600px;
            position: relative;
            overflow: hidden;
            background: #111827;
        }

        .campus-image {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: 40% center;
            filter: brightness(.78) saturate(.9);
        }

        .campus-panel::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, transparent 38%, rgba(0, 0, 0, .2) 58%, rgba(0, 0, 0, .88) 100%);
        }

        .campus-caption {
            position: absolute;
            z-index: 1;
            right: 32px;
            bottom: 30px;
            left: 32px;
            color: #fff;
        }

        .campus-caption p {
            margin: 0 0 8px;
            color: #bfdbfe;
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .campus-caption h2 {
            margin: 0;
            font-size: clamp(1.45rem, 3vw, 2rem);
            font-weight: 600;
            letter-spacing: -.04em;
        }

        .campus-caption span {
            display: block;
            margin-top: 6px;
            color: rgba(255, 255, 255, .76);
            font-size: .9rem;
        }

        .login-content {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 48px clamp(28px, 5vw, 64px);
        }

        .login-form-wrap { width: min(100%, 360px); }

        .login-brand {
            margin-bottom: 42px;
            color: #93c5fd;
            font-size: .74rem;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .login-heading {
            margin: 0 0 8px;
            color: #f9fafb;
            font-size: 2rem;
            font-weight: 600;
            letter-spacing: -.045em;
        }

        .login-description {
            margin: 0 0 32px;
            color: #9ca3af;
            font-size: .95rem;
        }

        .login-field { margin-bottom: 20px; }

        .login-field label {
            display: block;
            margin-bottom: 8px;
            color: #e5e7eb;
            font-size: .86rem;
            font-weight: 500;
        }

        .login-input-wrap { position: relative; }

        .login-input-wrap i {
            position: absolute;
            top: 50%;
            left: 15px;
            transform: translateY(-50%);
            color: #6b7280;
        }

        .login-input {
            width: 100%;
            min-height: 48px;
            padding: 12px 14px 12px 42px;
            border: 1px solid #272a31;
            border-radius: 9px;
            outline: none;
            background: #111318;
            color: #f9fafb;
            font: inherit;
            font-size: .9rem;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .login-input::placeholder { color: #6b7280; }

        .login-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .16);
        }

        .login-submit {
            width: 100%;
            min-height: 48px;
            margin-top: 4px;
            border: 0;
            border-radius: 9px;
            background: #2563eb;
            color: #fff;
            font: inherit;
            font-size: .9rem;
            font-weight: 600;
            transition: background .2s ease, box-shadow .2s ease;
        }

        .login-submit:hover {
            background: #1d4ed8;
            box-shadow: 0 8px 24px rgba(37, 99, 235, .24);
        }

        .login-register {
            margin: 24px 0 0;
            color: #9ca3af;
            font-size: .85rem;
            text-align: center;
        }

        .login-register a {
            color: #60a5fa;
            text-decoration: none;
        }

        .login-register a:hover { color: #93c5fd; }

        .login-demo {
            margin-top: 28px;
            padding: 14px 16px;
            border: 1px solid #252831;
            border-radius: 9px;
            background: #101217;
            color: #9ca3af;
            font-size: .78rem;
            line-height: 1.8;
        }

        .login-demo strong { color: #e5e7eb; }
        .login-demo code { color: #93c5fd; }

        .login-error {
            margin-bottom: 20px;
            padding: 11px 13px;
            border: 1px solid rgba(248, 113, 113, .28);
            border-radius: 8px;
            background: rgba(127, 29, 29, .2);
            color: #fecaca;
            font-size: .85rem;
        }

        @media (max-width: 760px) {
            body { padding: 16px; }
            .login-shell {
                max-width: 520px;
                min-height: 0;
                margin: auto;
                grid-template-columns: 1fr;
            }
            .campus-panel { min-height: 270px; }
            .campus-image { object-position: center 58%; }
            .campus-caption { right: 22px; bottom: 22px; left: 22px; }
            .login-content { padding: 34px 26px; }
            .login-brand { margin-bottom: 30px; }
        }

        @media (max-width: 380px) {
            body { padding: 8px; }
            .campus-panel { min-height: 220px; }
            .login-content { padding: 28px 18px; }
        }
    </style>
    <link href="auth.css" rel="stylesheet">
</head>
<body>
<main class="login-shell">
    <section class="campus-panel" aria-label="Gedung Fakultas Teknologi Informasi UKSW">
        <img class="campus-image" src="images.jpg" alt="Gedung Fakultas Teknologi Informasi Universitas Kristen Satya Wacana">
        <div class="campus-caption">
            <p>Komisi Advokasi BPMF FTI</p>
            <h2>Fakultas Teknologi Informasi</h2>
            <span>Universitas Kristen Satya Wacana</span>
        </div>
    </section>

    <section class="login-content" aria-labelledby="login-heading">
        <div class="login-form-wrap">
            <div class="login-brand">Komisi Advokasi BPMF FTI</div>
            <h1 class="login-heading" id="login-heading">Masuk ke akun</h1>
            <p class="login-description">Web Aspirasi &amp; Pengaduan Mahasiswa</p>

            <?php if ($error): ?>
                <div class="login-error" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="login-field">
                    <label for="username">NIM / Username</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-person"></i>
                        <input id="username" type="text" name="username" class="login-input" placeholder="Masukkan NIM / Username" required autofocus>
                    </div>
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-lock"></i>
                        <input id="password" type="password" name="password" class="login-input" placeholder="Masukkan Password" required>
                    </div>
                </div>
                <button type="submit" class="login-submit">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Login
                </button>
            </form>

            <p class="login-register">Belum punya akun? <a href="register.php">Daftar akun mahasiswa</a></p>
            <div class="login-demo">
                <strong>Akun Demo</strong><br>
                • Mahasiswa: <code>672025013/017</code> / <code>mhs123</code><br>
                • Advokasi: <code>advokasi1/2</code> / <code>admin123</code>
            </div>
        </div>
    </section>
</main>

</body>
</html>