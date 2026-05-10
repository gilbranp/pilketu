<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

admin_required();
ensure_runtime_schema($conn);

$where = class_scope_sql();
$total_students = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM students WHERE $where"))['c'];
$voted = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM students WHERE has_voted=1 AND $where"))['c'];
$cands = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM candidates WHERE $where"))['c'];
$classes = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM classes"))['c'];

$page_title = 'Dashboard Admin';
$asset_prefix = '../';
include '../includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-3">
    <div class="card p-3 sidebar">
      <h5 class="fw-bold mb-3">Ketua Kelas</h5>
      <a class="nav-pill active" href="dashboard.php">Dashboard</a>
      <?php if (admin_role() === 'superadmin'): ?><a class="nav-pill" href="classes.php">Kelas</a><a class="nav-pill" href="users.php">Admin & Role</a><?php endif; ?>
      <a class="nav-pill" href="students.php">Siswa</a>
      <a class="nav-pill" href="candidates.php">Kandidat</a>
      <a class="nav-pill" href="settings.php">Setting Voting</a>
      <a class="nav-pill" href="results.php">Hasil</a>
      <a class="nav-pill" href="profile.php">Profil Akun</a>
      <a class="nav-pill text-danger" href="logout.php">Logout</a>
    </div>
  </div>

  <div class="col-lg-9">
    <div class="hero mb-4">
      <div class="badge bg-primary mb-3">Role: <?= e(admin_role()) ?></div>
      <h1 class="fw-bold">Halo, <?= e($_SESSION['admin_name']) ?></h1>
      <p class="text-muted mb-0">Pantau voting, kelola data siswa, kandidat, jadwal, dan publikasi hasil.</p>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-3"><div class="stat"><div class="num"><?= $classes ?></div><div>Kelas</div></div></div>
      <div class="col-md-3"><div class="stat"><div class="num"><?= $total_students ?></div><div>Siswa</div></div></div>
      <div class="col-md-3"><div class="stat"><div class="num"><?= $voted ?></div><div>Sudah Vote</div></div></div>
      <div class="col-md-3"><div class="stat"><div class="num"><?= $cands ?></div><div>Kandidat</div></div></div>
    </div>

    <div class="card p-4">
      <h5 class="fw-bold mb-3">Konsep Role & Akses</h5>
      <div class="row g-3">
        <div class="col-md-4">
          <div class="p-3 rounded-4 bg-light h-100">
            <div class="fw-bold text-primary mb-1">Superadmin</div>
            <div class="small text-muted">Mengelola semua kelas, admin kelas, siswa, kandidat, setting, hasil, dan publish seluruh kelas.</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded-4 bg-light h-100">
            <div class="fw-bold text-success mb-1">Admin Kelas</div>
            <div class="small text-muted">Hanya bisa mengelola siswa, kandidat, jadwal, dan hasil untuk kelas yang ditugaskan.</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded-4 bg-light h-100">
            <div class="fw-bold text-dark mb-1">Siswa</div>
            <div class="small text-muted">Login token dan password, memilih 1 kandidat di kelasnya, lalu akun terkunci setelah voting.</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
