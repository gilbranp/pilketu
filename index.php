<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$settings = ensure_settings($conn);
$page_title = 'Pemilihan Ketua Kelas';
include 'includes/header.php';
?>
<div class="hero mb-4">
  <div class="row align-items-center g-4">
    <div class="col-lg-8">
      <div class="modern-badge mb-3">⚡ E-Voting Ketua Kelas</div>
      <h1 class="display-4 fw-bold">Sistem <span class="gradient">Pemilihan Ketua Kelas</span> Modern</h1>
      <p class="lead text-muted">Multi kelas, token siswa, kandidat dengan visi misi, jadwal voting, audit login, chart hasil, publish hasil, logo sekolah, dan logo kelas opsional.</p>
      <div class="d-flex flex-wrap gap-2 mt-4">
        <a href="login.php" class="btn btn-primary btn-lg">Masuk Siswa →</a>
        <a href="results.php" class="btn btn-outline-primary btn-lg bg-white">Lihat Hasil</a>
        <a href="admin/login.php" class="btn btn-dark btn-lg">Admin</a>
      </div>
    </div>
    <div class="col-lg-4 text-center">
      <div class="logo-glow d-inline-block">
        <img src="<?= e(school_logo($settings,'')) ?>" style="width:190px;height:190px;object-fit:contain" class="logo hero-logo" alt="Logo">
      </div>
    </div>
  </div>
</div>
<div class="row g-3">
  <div class="col-md-4"><div class="card p-4 h-100"><h5 class="fw-bold">Multi Role</h5><p class="text-muted mb-0">Superadmin, admin kelas, dan siswa punya akses berbeda.</p></div></div>
  <div class="col-md-4"><div class="card p-4 h-100"><h5 class="fw-bold">Branding Fleksibel</h5><p class="text-muted mb-0">Logo sekolah dan logo kelas dapat diatur dari dashboard admin.</p></div></div>
  <div class="col-md-4"><div class="card p-4 h-100"><h5 class="fw-bold">Stabil</h5><p class="text-muted mb-0">UI modern tanpa Tailwind agar tidak bentrok dengan Bootstrap dan modal.</p></div></div>
</div>
<?php include 'includes/footer.php'; ?>
