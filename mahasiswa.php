<?php
require 'koneksi.php';

// Proteksi Halaman Khusus Mahasiswa
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'mahasiswa') {
    header("Location: login.php");
    exit;
}

$id_user    = $_SESSION['id_user'];
$pesan      = "";
$tipe       = "";
$upload_dir = __DIR__ . '/uploads/';

if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

function uploadBukti($file_input, $upload_dir, &$error_msg) {
    if (!isset($file_input) || $file_input['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file_input['error'] !== UPLOAD_ERR_OK) {
        $error_msg = "Terjadi kesalahan saat mengunggah file.";
        return false;
    }

    $ext_valid = ['jpg', 'jpeg', 'png', 'webp'];
    $ext_file  = strtolower(pathinfo($file_input['name'], PATHINFO_EXTENSION));

    if (!in_array($ext_file, $ext_valid)) {
        $error_msg = "Format gambar harus JPG, JPEG, PNG, atau WEBP!";
        return false;
    }
    if ($file_input['size'] > 2 * 1024 * 1024) {
        $error_msg = "Ukuran gambar maksimal 2MB!";
        return false;
    }

    $nama_baru = 'bukti_' . time() . '_' . rand(100, 999) . '.' . $ext_file;
    if (move_uploaded_file($file_input['tmp_name'], $upload_dir . $nama_baru)) {
        return $nama_baru;
    }

    $error_msg = "Gagal menyimpan file gambar.";
    return false;
}

// PROSES CRUD MAHASISWA
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['aksi'])) {
    $aksi = $_POST['aksi'];

    // 1. CREATE PENGADUAN
    if ($aksi == 'tambah') {
        $kategori  = $_POST['kategori'];
        $judul     = trim($_POST['judul']);
        $no_hp     = trim($_POST['no_hp']); // Ambil No HP
        $deskripsi = trim($_POST['deskripsi']);
        $is_anonim = isset($_POST['is_anonim']) ? 1 : 0;
        $err_up    = "";

        if (empty($judul) || empty($no_hp) || strlen($deskripsi) < 10) {
            $pesan = "Judul dan No. HP wajib diisi, serta deskripsi minimal 10 karakter!";
            $tipe  = "danger";
        } else {
            $nama_foto = uploadBukti($_FILES['foto_bukti'] ?? null, $upload_dir, $err_up);
            if ($nama_foto === false) {
                $pesan = $err_up;
                $tipe  = "danger";
            } else {
                $stmt = $conn->prepare("INSERT INTO pengaduan (id_user, kategori, judul, deskripsi, no_hp, foto_bukti, is_anonim) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssi", $id_user, $kategori, $judul, $deskripsi, $no_hp, $nama_foto, $is_anonim);
                if ($stmt->execute()) {
                    $pesan = "Laporan advokasi berhasil dikirim!";
                    $tipe  = "success";
                }
                $stmt->close();
            }
        }
    }

    // 2. UPDATE PENGADUAN
    elseif ($aksi == 'edit') {
        $id_pengaduan = intval($_POST['id_pengaduan']);
        $kategori     = $_POST['kategori'];
        $judul        = trim($_POST['judul']);
        $no_hp        = trim($_POST['no_hp']);
        $deskripsi    = trim($_POST['deskripsi']);
        $is_anonim    = isset($_POST['is_anonim']) ? 1 : 0;
        $err_up       = "";

        if (empty($judul) || empty($no_hp) || strlen($deskripsi) < 10) {
            $pesan = "Gagal update: Judul dan No. HP wajib diisi, serta deskripsi minimal 10 karakter!";
            $tipe  = "danger";
        } else {
            $cek = $conn->prepare("SELECT foto_bukti FROM pengaduan WHERE id_pengaduan=? AND id_user=? AND status='Menunggu'");
            $cek->bind_param("ii", $id_pengaduan, $id_user);
            $cek->execute();
            $res_lama = $cek->get_result();

            if ($res_lama->num_rows === 1) {
                $data_lama  = $res_lama->fetch_assoc();
                $foto_final = $data_lama['foto_bukti'];

                $foto_baru = uploadBukti($_FILES['foto_bukti'] ?? null, $upload_dir, $err_up);
                if ($foto_baru === false) {
                    $pesan = $err_up;
                    $tipe  = "danger";
                } else {
                    if ($foto_baru !== null) {
                        if (!empty($foto_final) && file_exists($upload_dir . $foto_final)) {
                            unlink($upload_dir . $foto_final);
                        }
                        $foto_final = $foto_baru;
                    }

                    $stmt = $conn->prepare("UPDATE pengaduan SET kategori=?, judul=?, deskripsi=?, no_hp=?, foto_bukti=?, is_anonim=? WHERE id_pengaduan=? AND id_user=? AND status='Menunggu'");
                    $stmt->bind_param("sssssiii", $kategori, $judul, $deskripsi, $no_hp, $foto_final, $is_anonim, $id_pengaduan, $id_user);
                    if ($stmt->execute()) {
                        $pesan = "Data laporan berhasil diperbarui!";
                        $tipe  = "success";
                    }
                    $stmt->close();
                }
            }
            $cek->close();
        }
    }

    // 3. DELETE PENGADUAN
    elseif ($aksi == 'hapus') {
        $id_pengaduan = intval($_POST['id_pengaduan']);

        $cek = $conn->prepare("SELECT foto_bukti FROM pengaduan WHERE id_pengaduan=? AND id_user=? AND status='Menunggu'");
        $cek->bind_param("ii", $id_pengaduan, $id_user);
        $cek->execute();
        $res_foto = $cek->get_result()->fetch_assoc();
        $cek->close();

        $stmt = $conn->prepare("DELETE FROM pengaduan WHERE id_pengaduan=? AND id_user=? AND status='Menunggu'");
        $stmt->bind_param("ii", $id_pengaduan, $id_user);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            if (!empty($res_foto['foto_bukti']) && file_exists($upload_dir . $res_foto['foto_bukti'])) {
                unlink($upload_dir . $res_foto['foto_bukti']);
            }
            $pesan = "Laporan berhasil dibatalkan dan dihapus.";
            $tipe  = "warning";
        } else {
            $pesan = "Laporan tidak dapat dihapus karena sedang diproses/selesai.";
            $tipe  = "danger";
        }
        $stmt->close();
    }
}

// READ DATA PENGADUAN
$stmt = $conn->prepare("SELECT * FROM pengaduan WHERE id_user = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $id_user);
$stmt->execute();
$daftar_laporan = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advokasi BPMF FTI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">
    <link href="dashboard.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="#"><img src="advologo.jpg" alt="logo advo" style="width: 70px; border-radius: 50%;">  Advokasi BPMF FTI</a>
        <div class="d-flex align-items-center text-white">
            <span class="me-3 small"><i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($_SESSION['nama_lengkap']) ?> (<?= htmlspecialchars($_SESSION['username']) ?>)</span>
            <a href="logout.php" class="btn btn-sm btn-light text-primary fw-semibold"><i class="bi bi-box-arrow-right me-1"></i>Logout</a>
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

    <div class="row g-4">
        <!-- FORM BUAT LAPORAN -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-pencil-square text-primary me-1"></i> Buat Laporan Advokasi Baru
                </div>
                <div class="card-body">
                    <form method="POST" action="" enctype="multipart/form-data">
                        <input type="hidden" name="aksi" value="tambah">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Kategori Masalah</label>
                            <select name="kategori" class="form-select" required>
                                <option value="">--Persoalan--</option>
                                <option value="Akademik">Akademik & Perkuliahan</option>
                                <option value="Fasilitas">Fasilitas & Sarana Kampus</option>
                                <option value="UKT/Keuangan">Keuangan</option>
                                <option value="Kemahasiswaan">Lembaga/Kemahasiswaan</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Judul Keluhan / Aspirasi</label>
                            <input type="text" name="judul" class="form-control" placeholder="Contoh: Proyektor R.304 Buram" maxlength="150" required>
                        </div>
                        
                        <!-- Input No. HP / WhatsApp Pelapor -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">No. HP / WhatsApp <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                                <input type="tel" name="no_hp" class="form-control" placeholder="Contoh: 08123456789" required>
                            </div>
                            <div class="form-text small">Nomor ini digunakan komisi advokasi untuk menindaklanjuti laporan Anda.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Kronologi / Deskripsi Lengkap</label>
                            <textarea name="deskripsi" rows="4" class="form-control" placeholder="Jelaskan detail masalah (minimal 10 karakter)..." minlength="10" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Lampiran Foto Bukti <span class="text-muted fw-normal">(Opsional)</span></label>
                            <input type="file" name="foto_bukti" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp">
                            <div class="form-text small">Maksimal 2MB (JPG, PNG, WEBP).</div>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_anonim" id="anonimCheck">
                            <label class="form-check-label small text-muted" for="anonimCheck">
                                Kirim sebagai <strong>Anonim</strong> (Nama disensor di tabel Admin)
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold"><i class="bi bi-send-fill me-1"></i>Kirim Laporan</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TABEL RIWAYAT LAPORAN -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-clock-history text-primary me-1"></i> Riwayat & Status Laporan Saya
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="tabelMahasiswa" class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Kategori & Detail</th>
                                    <th>Bukti</th>
                                    <th>Status</th>
                                    <th>Tanggapan Advokasi</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $daftar_laporan->fetch_assoc()): ?>
                                <tr>
                                    <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></td>
                                    <td>
                                        <span class="badge bg-secondary mb-1"><?= htmlspecialchars($row['kategori']) ?></span>
                                        <?php if ($row['is_anonim']): ?>
                                            <span class="badge bg-dark mb-1"><i class="bi bi-incognito"></i> Anonim</span>
                                        <?php endif; ?>
                                        <div class="fw-bold"><?= htmlspecialchars($row['judul']) ?></div>
                                        <div class="small text-muted mb-1"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($row['no_hp'] ?? '-') ?></div>
                                        <div class="small text-muted"><?= nl2br(htmlspecialchars($row['deskripsi'])) ?></div>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['foto_bukti'])): ?>
                                            <a href="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" target="_blank">
                                                <img src="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" alt="Bukti" class="img-thumbnail" style="width: 60px; height: 60px; object-fit: cover;">
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border">Tidak ada</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= function_exists('getStatusBadge') ? getStatusBadge($row['status']) : htmlspecialchars($row['status']) ?></td>
                                    <td class="small">
                                        <?php if ($row['tanggapan_admin']): ?>
                                            <div class="p-2 bg-light border-start border-4 border-primary rounded">
                                                <?= nl2br(htmlspecialchars($row['tanggapan_admin'])) ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Belum ada tanggapan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($row['status'] == 'Menunggu'): ?>
                                            <div class="d-flex justify-content-center gap-1">
                                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEdit<?= $row['id_pengaduan'] ?>" title="Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="POST" action="" onsubmit="return confirm('Yakin ingin menarik/menghapus laporan ini?');">
                                                    <input type="hidden" name="aksi" value="hapus">
                                                    <input type="hidden" name="id_pengaduan" value="<?= $row['id_pengaduan'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </div>

                                            <!-- MODAL EDIT LAPORAN -->
                                            <div class="modal fade text-start" id="modalEdit<?= $row['id_pengaduan'] ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <form method="POST" action="" enctype="multipart/form-data" class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title fw-bold">Edit Laporan #<?= $row['id_pengaduan'] ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <input type="hidden" name="aksi" value="edit">
                                                            <input type="hidden" name="id_pengaduan" value="<?= $row['id_pengaduan'] ?>">
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-semibold">Kategori</label>
                                                                <select name="kategori" class="form-select" required>
                                                                    <?php
                                                                    $kat_list = ['Akademik', 'Fasilitas', 'UKT/Keuangan', 'Kemahasiswaan', 'Lainnya'];
                                                                    foreach ($kat_list as $k) {
                                                                        $sel = ($row['kategori'] == $k) ? 'selected' : '';
                                                                        echo "<option value='$k' $sel>$k</option>";
                                                                    }
                                                                    ?>
                                                                </select>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-semibold">Judul</label>
                                                                <input type="text" name="judul" class="form-control" value="<?= htmlspecialchars($row['judul']) ?>" required>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-semibold">No. HP / WhatsApp <span class="text-danger">*</span></label>
                                                                <div class="input-group">
                                                                    <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                                                                    <input type="tel" name="no_hp" class="form-control" value="<?= htmlspecialchars($row['no_hp'] ?? '') ?>" required>
                                                                </div>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-semibold">Deskripsi</label>
                                                                <textarea name="deskripsi" rows="4" class="form-control" minlength="10" required><?= htmlspecialchars($row['deskripsi']) ?></textarea>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-semibold">Ganti Foto Bukti <span class="text-muted fw-normal">(Opsional)</span></label>
                                                                <?php if (!empty($row['foto_bukti'])): ?>
                                                                    <div class="mb-2">
                                                                        <img src="uploads/<?= htmlspecialchars($row['foto_bukti']) ?>" class="rounded border" style="height: 55px;">
                                                                        <span class="small text-muted ms-1">Foto saat ini</span>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <input type="file" name="foto_bukti" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp">
                                                                <div class="form-text small">Biarkan kosong jika tidak ingin mengubah foto.</div>
                                                            </div>
                                                            <div class="form-check">
                                                                <input class="form-check-input" type="checkbox" name="is_anonim" id="editAnon<?= $row['id_pengaduan'] ?>" <?= $row['is_anonim'] ? 'checked' : '' ?>>
                                                                <label class="form-check-label small" for="editAnon<?= $row['id_pengaduan'] ?>">Kirim sebagai Anonim</label>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border"><i class="bi bi-lock-fill"></i> Terkunci</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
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
        $('#tabelMahasiswa').DataTable({
            order: [[0, 'desc']],
            language: { url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/id.json' }
        });
    });
</script>
</body>
</html>