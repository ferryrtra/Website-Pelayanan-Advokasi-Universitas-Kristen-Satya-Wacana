<?php
session_start();

$host = "localhost";
$user = "root";
$pass = ""; // Sesuaikan jika MySQL kamu memakai password
$db   = "db_advokasi_fti";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// Fungsi warna badge status Bootstrap
function getStatusBadge($status) {
    switch ($status) {
        case 'Menunggu': return '<span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Menunggu</span>';
        case 'Diproses': return '<span class="badge bg-info text-dark"><i class="bi bi-gear-wide-connected me-1"></i>Diproses</span>';
        case 'Selesai':  return '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Selesai</span>';
        case 'Ditolak':  return '<span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Ditolak</span>';
        default:         return '<span class="badge bg-secondary">Unknown</span>';
    }
}
?>