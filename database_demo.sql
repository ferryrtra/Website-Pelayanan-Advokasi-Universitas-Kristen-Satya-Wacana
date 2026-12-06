CREATE DATABASE IF NOT EXISTS db_advokasi_fti
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE db_advokasi_fti;

CREATE TABLE IF NOT EXISTS users (
    id_user INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(100) NOT NULL,
    nama_lengkap VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'mahasiswa') NOT NULL DEFAULT 'mahasiswa',
    status_akun ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'disetujui',
    foto_ktm VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (id_user),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pengaduan (
    id_pengaduan INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_user INT UNSIGNED NOT NULL,
    kategori VARCHAR(100) NOT NULL,
    judul VARCHAR(255) NOT NULL,
    deskripsi TEXT NOT NULL,
    no_hp VARCHAR(30) NOT NULL,
    foto_bukti VARCHAR(255) DEFAULT NULL,
    is_anonim TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('Menunggu', 'Diproses', 'Selesai', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
    tanggapan_admin TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_pengaduan),
    KEY idx_pengaduan_id_user (id_user),
    CONSTRAINT fk_pengaduan_users
        FOREIGN KEY (id_user) REFERENCES users (id_user)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Password demo: mahasiswa mhs123, admin admin123.
-- Hash MD5 ini akan di-upgrade ke password_hash saat akun berhasil login.
INSERT IGNORE INTO users
    (id_user, username, nama_lengkap, password, role, status_akun, foto_ktm)
VALUES
    (1, '672025013', 'Ferry Nindyatama Putra', '39f55dd65ead9c938fa93a765983bff0', 'mahasiswa', 'disetujui', NULL),
    (2, '672025017', 'Alvina Febrianti', '39f55dd65ead9c938fa93a765983bff0', 'mahasiswa', 'disetujui', NULL),
    (3, 'advokasi1', 'Komisi Advokasi BPMF - Ketua', '0192023a7bbd73250516f069df18b500', 'admin', 'disetujui', NULL),
    (4, 'advokasi2', 'Komisi Advokasi BPMF - Staff', '0192023a7bbd73250516f069df18b500', 'admin', 'disetujui', NULL),
    (5, '672025014', 'Tita Brata Prasetya', '39f55dd65ead9c938fa93a765983bff0', 'mahasiswa', 'ditolak', NULL),
    (6, '1234567890', 'Mahasiswa Dummy', '39f55dd65ead9c938fa93a765983bff0', 'mahasiswa', 'disetujui', NULL);

INSERT IGNORE INTO pengaduan
    (id_pengaduan, id_user, kategori, judul, deskripsi, no_hp, foto_bukti, is_anonim, status, tanggapan_admin, created_at)
VALUES
    (7, 1, 'UKT/Keuangan', 'MAHAL', 'YA GITULAH', '081329576592', NULL, 0, 'Selesai', 'URUSIN SENDIRI', '2026-11-02 06:33:00'),
    (9, 2, 'Lainnya', 'MOTOR KU HILANG', 'SATPAMNYA POKE', '0813222222222', 'bukti_1793581200_487.jpg', 0, 'Ditolak', 'SOKOR', '2026-11-02 08:00:00'),
    (10, 1, 'Fasilitas', 'KANOPI MANA', 'YA GITAHHGHGFHGHJK', '0821433220', 'bukti_1793581431_689.jpeg', 0, 'Diproses', 'SABAR GUE GATAU', '2026-11-02 08:03:51');
