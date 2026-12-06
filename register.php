<?php
require 'koneksi.php';

if (isset($_SESSION['id_user'])) {
    header("Location: " . ($_SESSION['role'] === 'admin' ? 'admin.php' : 'mahasiswa.php'));
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';
    $foto = $_FILES['foto_ktm'] ?? null;

    if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        $error = "Permintaan tidak valid. Muat ulang halaman lalu coba kembali.";
    } elseif ($nama_lengkap === '' || $username === '' || $password === '') {
        $error = "Semua kolom wajib diisi.";
    } elseif (strlen($nama_lengkap) > 150 || strlen($username) > 100) {
        $error = "Nama maksimal 150 karakter dan NIM maksimal 100 karakter.";
    } elseif (strlen($password) < 8) {
        $error = "Password minimal 8 karakter.";
    } elseif (!$foto || $foto['error'] !== UPLOAD_ERR_OK) {
        $error = "Foto KTM wajib diunggah. Pastikan ukuran file tidak melebihi batas.";
    } elseif ($foto['size'] > 5 * 1024 * 1024) {
        $error = "Ukuran foto KTM maksimal 5 MB.";
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($foto['tmp_name']);
        $mime_ext = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($mime_ext[$mime]) || @getimagesize($foto['tmp_name']) === false) {
            $error = "Foto KTM harus berupa gambar JPG, PNG, atau WEBP yang valid.";
        } else {
            $cek = $conn->prepare("SELECT id_user FROM users WHERE username = ?");
            $cek->bind_param("s", $username);
            $cek->execute();
            $sudah_terdaftar = $cek->get_result()->num_rows > 0;
            $cek->close();

            if ($sudah_terdaftar) {
                $error = "NIM/username tersebut sudah terdaftar.";
            } else {
                $upload_dir = __DIR__ . '/uploads/ktm/';
                if (!is_dir($upload_dir) && !mkdir($upload_dir, 0750, true) && !is_dir($upload_dir)) {
                    $error = "Folder penyimpanan foto tidak dapat dibuat.";
                } else {
                    $nama_file = bin2hex(random_bytes(16)) . '.' . $mime_ext[$mime];
                    if (!move_uploaded_file($foto['tmp_name'], $upload_dir . $nama_file)) {
                        $error = "Foto KTM gagal disimpan. Silakan coba kembali.";
                    } else {
                        $password_hash = password_hash($password, PASSWORD_DEFAULT);
                        $role = 'mahasiswa';
                        $status = 'menunggu';
                        $stmt = $conn->prepare("INSERT INTO users (username, password, nama_lengkap, role, status_akun, foto_ktm) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("ssssss", $username, $password_hash, $nama_lengkap, $role, $status, $nama_file);

                        if ($stmt->execute()) {
                            $success = "Pendaftaran berhasil dikirim. Silakan login setelah akun disetujui admin.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        } else {
                            if (is_file($upload_dir . $nama_file)) {
                                unlink($upload_dir . $nama_file);
                            }
                            $error = "Pendaftaran gagal disimpan. Silakan coba kembali.";
                        }
                        $stmt->close();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - Advokasi FTI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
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

    <section class="login-content" aria-labelledby="register-heading">
        <div class="login-form-wrap">
            <div class="login-brand">Komisi Advokasi BPMF FTI</div>
            <h1 class="login-heading" id="register-heading">Daftar akun mahasiswa</h1>
            <p class="login-description">Akun aktif setelah diverifikasi admin.</p>

            <?php if ($error): ?>
                <div class="login-error" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="login-success" role="status">
                    <i class="bi bi-check-circle-fill me-1"></i><?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>

            <?php if (!$success): ?>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <div class="login-field">
                    <label for="nama_lengkap">Nama lengkap</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-person"></i>
                        <input id="nama_lengkap" name="nama_lengkap" type="text" class="login-input" maxlength="150" autocomplete="name" placeholder="Masukkan nama lengkap" required value="<?= htmlspecialchars($_POST['nama_lengkap'] ?? '') ?>">
                    </div>
                </div>
                <div class="login-field">
                    <label for="username">NIM / Username</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-card-text"></i>
                        <input id="username" name="username" type="text" class="login-input" maxlength="100" autocomplete="username" placeholder="Masukkan NIM / Username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                    </div>
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-lock"></i>
                        <input id="password" name="password" type="password" class="login-input" minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" required>
                    </div>
                </div>
                <div class="login-field">
                    <label for="foto_ktm">Foto KTM</label>
                    <input id="foto_ktm" name="foto_ktm" type="file" class="login-input login-input-file" accept="image/jpeg,image/png,image/webp" required>
                    <p class="login-help">JPG, PNG, atau WEBP; maksimal 5 MB. Foto hanya dapat dilihat admin.</p>
                </div>
                <button type="submit" class="login-submit">
                    <i class="bi bi-send me-1"></i>Kirim pendaftaran
                </button>
            </form>
            <?php endif; ?>

            <p class="login-register">Sudah punya akun? <a href="login.php">Masuk</a></p>
        </div>
    </section>
</main>
</body>
</html>
