<?php
require 'koneksi.php';

// Proteksi Halaman Khusus Admin (Komisi Advokasi)
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

if (isset($_GET['lihat_ktm'])) {
    $id_user = filter_var($_GET['lihat_ktm'], FILTER_VALIDATE_INT);
    if (!$id_user) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }

    $stmt = $conn->prepare("SELECT foto_ktm FROM users WHERE id_user = ? AND role = 'mahasiswa' AND status_akun = 'menunggu'");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $akun_ktm = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$akun_ktm || empty($akun_ktm['foto_ktm']) || !preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $akun_ktm['foto_ktm'])) {
        http_response_code(404);
        exit('Foto KTM tidak ditemukan.');
    }

    $ktm_path = __DIR__ . '/uploads/ktm/' . $akun_ktm['foto_ktm'];
    if (!is_file($ktm_path)) {
        http_response_code(404);
        exit('Foto KTM tidak ditemukan.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($ktm_path);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(415);
        exit('Format foto tidak didukung.');
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($ktm_path));
    header('Content-Disposition: inline; filename="foto-ktm-' . $id_user . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    readfile($ktm_path);
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesan      = "";
$tipe       = "";
$upload_dir = __DIR__ . '/uploads/';

// PROSES TINDAK LANJUT (UPDATE) & HAPUS (DELETE) OLEH KOMISI ADVOKASI
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['aksi'])) {
    $aksi         = $_POST['aksi'];
    $id_pengaduan = intval($_POST['id_pengaduan'] ?? 0);

    if ($aksi === 'verifikasi_akun') {
        $csrf_token = $_POST['csrf_token'] ?? '';
        $id_user = filter_input(INPUT_POST, 'id_user', FILTER_VALIDATE_INT);
        $keputusan = $_POST['keputusan'] ?? '';

        if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
            $pesan = "Permintaan verifikasi tidak valid. Muat ulang halaman.";
            $tipe = "danger";
        } elseif (!$id_user || !in_array($keputusan, ['disetujui', 'ditolak'], true)) {
            $pesan = "Data verifikasi tidak valid.";
            $tipe = "danger";
        } else {
            $cek = $conn->prepare("SELECT foto_ktm FROM users WHERE id_user = ? AND role = 'mahasiswa' AND status_akun = 'menunggu'");
            $cek->bind_param("i", $id_user);
            $cek->execute();
            $akun = $cek->get_result()->fetch_assoc();
            $cek->close();

            if (!$akun) {
                $pesan = "Akun tidak ditemukan atau sudah diverifikasi.";
                $tipe = "warning";
            } else {
                $stmt = $conn->prepare("UPDATE users SET status_akun = ?, foto_ktm = NULL WHERE id_user = ? AND role = 'mahasiswa' AND status_akun = 'menunggu'");
                $stmt->bind_param("si", $keputusan, $id_user);
                if ($stmt->execute() && $stmt->affected_rows === 1) {
                    $ktm_path = __DIR__ . '/uploads/ktm/' . basename($akun['foto_ktm'] ?? '');
                    if (!empty($akun['foto_ktm']) && is_file($ktm_path) && !unlink($ktm_path)) {
                        error_log("Gagal menghapus foto KTM untuk user ID " . $id_user);
                    }
                    $pesan = $keputusan === 'disetujui'
                        ? "Akun mahasiswa berhasil disetujui."
                        : "Pendaftaran akun mahasiswa ditolak.";
                    $tipe = $keputusan === 'disetujui' ? "success" : "warning";
                } else {
                    $pesan = "Status akun gagal diperbarui.";
                    $tipe = "danger";
                }
                $stmt->close();
            }
        }
    }
    // UPDATE STATUS & TANGGAPAN ADVOKASI
    elseif ($aksi == 'tindak_lanjut') {
        $status          = $_POST['status'];
        $tanggapan_admin = trim($_POST['tanggapan_admin']);

        if (empty($tanggapan_admin)) {
            $pesan = "Catatan tindak lanjut / tanggapan wajib diisi saat memproses laporan!";
            $tipe  = "danger";
        } else {
            $stmt = $conn->prepare("UPDATE pengaduan SET status = ?, tanggapan_admin = ? WHERE id_pengaduan = ?");
            $stmt->bind_param("ssi", $status, $tanggapan_admin, $id_pengaduan);
            if ($stmt->execute()) {
                $pesan = "Status dan tanggapan untuk Laporan #$id_pengaduan berhasil diperbarui!";
                $tipe  = "success";
            }
            $stmt->close();
        }
    }

    // DELETE LAPORAN SPAM/INVALID BESERTA FILE FOTONYA
    elseif ($aksi == 'hapus') {
        $cek = $conn->prepare("SELECT foto_bukti FROM pengaduan WHERE id_pengaduan = ?");
        $cek->bind_param("i", $id_pengaduan);
        $cek->execute();
        $res_foto = $cek->get_result()->fetch_assoc();
        $cek->close();

        $stmt = $conn->prepare("DELETE FROM pengaduan WHERE id_pengaduan = ?");
        $stmt->bind_param("i", $id_pengaduan);
        if ($stmt->execute()) {
            if (!empty($res_foto['foto_bukti']) && file_exists($upload_dir . $res_foto['foto_bukti'])) {
                unlink($upload_dir . $res_foto['foto_bukti']);
            }
            $pesan = "Laporan #$id_pengaduan telah dihapus dari sistem.";
            $tipe  = "warning";
        }
        $stmt->close();
    }
}

// HITUNG STATISTIK DASHBOARD
$stat = $conn->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status='Menunggu' THEN 1 ELSE 0 END) as menunggu,
    SUM(CASE WHEN status='Diproses' THEN 1 ELSE 0 END) as diproses,
    SUM(CASE WHEN status='Selesai' THEN 1 ELSE 0 END) as selesai
FROM pengaduan")->fetch_assoc();

// READ SEMUA LAPORAN (JOIN DENGAN TABEL USERS)
$query_laporan = "SELECT p.*, u.username, u.nama_lengkap 
                  FROM pengaduan p 
                  JOIN users u ON p.id_user = u.id_user 
                  ORDER BY FIELD(p.status, 'Menunggu', 'Diproses', 'Selesai', 'Ditolak'), p.created_at DESC";
$semua_laporan = $conn->query($query_laporan);
$akun_menunggu = $conn->query("SELECT id_user, username, nama_lengkap FROM users WHERE role = 'mahasiswa' AND status_akun = 'menunggu' ORDER BY id_user ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Komisi Advokasi BPMF FTI - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">
    <link href="dashboard.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="#"><img src="advologo.jpg" alt="logo advo" style="width: 70px; border-radius: 50%;">  Komisi Advokasi BPMF FTI</a>
        <div class="d-flex align-items-center text-white">
            <span class="me-3 small"><i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($_SESSION['nama_lengkap']) ?></span>
            <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right me-1"></i>Logout</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($pesan): ?>
        <div class="alert alert-<?= $tipe ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= htmlspecialchars($pesan) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KARTU STATISTIK -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-4 border-primary">
                <div class="card-body">
                    <div class="text-muted small">Total Laporan Masuk</div>
                    <h3 class="fw-bold mb-0"><?= $stat['total'] ?? 0 ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-4 border-warning">
                <div class="card-body">
                    <div class="text-muted small">Menunggu Tindakan</div>
                    <h3 class="fw-bold text-warning mb-0"><?= $stat['menunggu'] ?? 0 ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-4 border-info">
                <div class="card-body">
                    <div class="text-muted small">Sedang Diproses</div>
                    <h3 class="fw-bold text-info mb-0"><?= $stat['diproses'] ?? 0 ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-4 border-success">
                <div class="card-body">
                    <div class="text-muted small">Selesai Ditangani</div>
                    <h3 class="fw-bold text-success mb-0"><?= $stat['selesai'] ?? 0 ?></h3>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-person-check-fill text-primary me-2"></i>Pendaftaran Menunggu Verifikasi</h6>
            <span class="badge bg-warning text-"><?= $akun_menunggu->num_rows ?> menunggu</span>
        </div>
        <div class="card-body">
            <?php if ($akun_menunggu->num_rows === 0): ?>
                <p class="text-muted small mb-0">Tidak ada pendaftaran akun yang menunggu verifikasi.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Nama</th><th>NIM / Username</th><th>Bukti KTM</th><th class="text-end">Keputusan</th></tr>
                        </thead>
                        <tbody>
                            <?php while ($akun = $akun_menunggu->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($akun['nama_lengkap']) ?></td>
                                <td><?= htmlspecialchars($akun['username']) ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalKtm<?= (int)$akun['id_user'] ?>">
                                        <i class="bi bi-card-image me-1"></i>Lihat KTM
                                    </button>
                                    <div class="modal fade" id="modalKtm<?= (int)$akun['id_user'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Foto KTM - <?= htmlspecialchars($akun['nama_lengkap']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                                </div>
                                                <div class="modal-body text-center">
                                                    <img src="admin.php?lihat_ktm=<?= (int)$akun['id_user'] ?>" alt="Foto KTM <?= htmlspecialchars($akun['nama_lengkap']) ?>" class="img-fluid rounded" style="max-height: 70vh;">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex justify-content-end gap-2">
                                        <form method="POST">
                                            <input type="hidden" name="aksi" value="verifikasi_akun">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="id_user" value="<?= (int)$akun['id_user'] ?>">
                                            <input type="hidden" name="keputusan" value="disetujui">
                                            <button class="btn btn-sm btn-success" type="submit" onclick="return confirm('Setujui akun ini?')">Setujui</button>
                                        </form>
                                        <form method="POST">
                                            <input type="hidden" name="aksi" value="verifikasi_akun">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="id_user" value="<?= (int)$akun['id_user'] ?>">
                                            <input type="hidden" name="keputusan" value="ditolak">
                                            <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Tolak pendaftaran akun ini?')">Tolak</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TABEL MANAJEMEN ADVOKASI -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-inbox-fill text-primary me-2"></i>Daftar Pengaduan & Aspirasi Mahasiswa FTI</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table id="tabelAdmin" class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID / Waktu</th>
                            <th>Pelapor</th>
                            <th>Kategori & Detail Masalah</th>
                            <th>Bukti</th>
                            <th>Status</th>
                            <th>Tindak Lanjut Advokasi</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $semua_laporan->fetch_assoc()): ?>
                        <tr>
                            <td class="small">
                                <strong>#<?= $row['id_pengaduan'] ?></strong><br>
                                <span class="text-muted"><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></span>
                            </td>
                            <td>
                                <?php if ($row['is_anonim']): ?>
                                    <span class="badge bg-dark"><i class="bi bi-incognito me-1"></i>Mahasiswa Anonim</span>
                                    <div class="small text-muted">Identitas Dirahasiakan</div>
                                <?php else: ?>
                                    <div class="fw-semibold"><?= htmlspecialchars($row['nama_lengkap']) ?></div>
                                    <div class="small text-muted">NIM: <?= htmlspecialchars($row['username']) ?></div>
                                <?php endif; ?>
                            </td>
                            <!-- KOMPONEN PENGADUAN (Disertakan Nomor Telepon) -->
                            <td style="max-width: 300px;">
                                <span class="badge bg-danger mb-1 "><?= htmlspecialchars($row['kategori']) ?></span>
                                <div class="fw-bold"><?= htmlspecialchars($row['judul']) ?></div>
                                <div class="small text-muted mb-2"><?= nl2br(htmlspecialchars($row['deskripsi'])) ?></div>
                                <div class="small text-dark pt-1 border-top">
                                    <i class="bi bi-telephone text-primary me-1"></i><strong>No. Telp/WA:</strong> <?= htmlspecialchars($row['no_hp'] ?? '-') ?>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($row['foto_bukti'])): ?>
                                    <a href="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" target="_blank" title="Klik untuk perbesar">
                                        <img src="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" alt="Bukti" class="img-thumbnail" style="width: 60px; height: 60px; object-fit: cover;">
                                    </a>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">Tanpa Foto</span>
                                <?php endif; ?>
                            </td>
                            <td><?= function_exists('getStatusBadge') ? getStatusBadge($row['status']) : htmlspecialchars($row['status']) ?></td>
                            <td class="small" style="max-width: 250px;">
                                <?php if ($row['tanggapan_admin']): ?>
                                    <div class="p-2 bg-light border-start border-3 border-info rounded">
                                        <?= nl2br(htmlspecialchars($row['tanggapan_admin'])) ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-danger fst-italic">Belum ditanggapi</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalTindak<?= $row['id_pengaduan'] ?>">
                                        <i class="bi bi-reply-fill me-1"></i>Tindak Lanjut
                                    </button>
                                    <form method="POST" action="" onsubmit="return confirm('Hapus permanen laporan #<?= $row['id_pengaduan'] ?> ini?');">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_pengaduan" value="<?= $row['id_pengaduan'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Laporan"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>

                                <!-- MODAL TINDAK LANJUT KOMISI ADVOKASI -->
                                <div class="modal fade text-start" id="modalTindak<?= $row['id_pengaduan'] ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form method="POST" action="" class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title fw-bold">Tindak Lanjut Laporan #<?= $row['id_pengaduan'] ?></h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <input type="hidden" name="aksi" value="tindak_lanjut">
                                                <input type="hidden" name="id_pengaduan" value="<?= $row['id_pengaduan'] ?>">

                                                <!-- Komponen Detail Laporan Pengaduan & No HP -->
                                                <div class="p-3 bg-light rounded mb-3 small">
                                                    <strong>Judul:</strong> <?= htmlspecialchars($row['judul']) ?><br>
                                                    <strong>No. Telp / WA:</strong> <?= htmlspecialchars($row['no_hp'] ?? '-') ?><br>
                                                    <strong>Isi Laporan:</strong><br><?= nl2br(htmlspecialchars($row['deskripsi'])) ?>
                                                    <?php if (!empty($row['foto_bukti'])): ?>
                                                        <hr class="my-2">
                                                        <strong>Lampiran Bukti:</strong><br>
                                                        <a href="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" target="_blank">
                                                            <img src="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" class="img-fluid rounded mt-1 border" style="max-height: 200px;">
                                                        </a>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Ubah Status Penanganan</label>
                                                    <select name="status" class="form-select" required>
                                                        <?php
                                                        $status_list = ['Menunggu', 'Diproses', 'Selesai', 'Ditolak'];
                                                        foreach ($status_list as $st) {
                                                            $sel = ($row['status'] == $st) ? 'selected' : '';
                                                            echo "<option value='$st' $sel>$st</option>";
                                                        }
                                                        ?>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label small fw-semibold">Catatan Tindak Lanjut / Respon Resmi BPMF</label>
                                                    <textarea name="tanggapan_admin" rows="4" class="form-control" placeholder="Tuliskan hasil advokasi atau progres koordinasi dengan pihak fakultas..." required><?= htmlspecialchars($row['tanggapan_admin'] ?? '') ?></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                                                <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Simpan Tindak Lanjut</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        $('#tabelAdmin').DataTable({
            order: [],
            language: { url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/id.json' }
        });
    });
</script>
</body>
</html>