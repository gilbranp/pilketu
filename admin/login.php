<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
ensure_runtime_schema($conn);
$settings = ensure_settings($conn);
if(!empty($_SESSION['admin_id'])){
  if(admin_session_valid()) redirect('dashboard.php');
  clear_admin_session();
}
if(!empty($_SESSION['student_id'])){
  if(student_session_valid()) redirect('../vote.php');
  clear_student_session();
}
$error = isset($_GET['session_expired']) ? 'Sesi login berakhir karena password akun berubah. Silakan login ulang.' : '';
if (isset($_GET['password_changed'])) { $error = 'Password berhasil diganti. Silakan login ulang dengan password baru.'; }
if($_SERVER['REQUEST_METHOD']==='POST'){
  $u=trim($_POST['username']??''); $p=trim($_POST['password']??'');
  $st=mysqli_prepare($conn,'SELECT * FROM admins WHERE username=? LIMIT 1'); mysqli_stmt_bind_param($st,'s',$u); mysqli_stmt_execute($st);
  $a=mysqli_fetch_assoc(mysqli_stmt_get_result($st));
  if($a && verify_password_compat($p,$a['password'])){
    session_regenerate_id(true);
    $_SESSION['admin_id']=$a['id']; $_SESSION['admin_name']=$a['name']; $_SESSION['admin_role']=$a['role']; $_SESSION['admin_class_id']=$a['class_id']; $_SESSION['admin_password_hash']=$a['password'];
    redirect('dashboard.php');
  }
  $error='Username atau password salah.';
}
$page_title='Login Admin'; $asset_prefix='../'; include '../includes/header.php';
?>
<div class="card login-card">
  <div class="row g-0">
    <div class="col-md-6">
      <div class="login-left">
        <img src="<?= e(school_logo($settings,'../')) ?>" class="logo mb-4">
        <div class="badge bg-light text-primary mb-3">Admin Panel</div>
        <h1 class="fw-bold">Kelola Pemilihan Ketua Kelas</h1>
        <p class="opacity-75">Superadmin mengatur semua kelas, admin kelas mengelola kelas masing-masing.</p>
      </div>
    </div>
    <div class="col-md-6">
      <div class="login-right">
        <a href="../index.php" class="btn btn-outline-secondary btn-sm mb-3">← Beranda</a>
        <h3 class="fw-bold">Login Admin</h3>
        <p class="text-muted">Masuk menggunakan akun admin.</p>
        <?php if($error):?><div class="alert alert-danger rounded-4"><?=e($error)?></div><?php endif;?>
        <form method="post">
          <div class="mb-3"><label class="form-label fw-semibold">Username</label><input class="form-control" name="username" required autofocus></div>
          <div class="mb-4 position-relative"><label class="form-label fw-semibold">Password</label><input class="form-control" type="password" id="pw" name="password" required><button class="btn btn-sm btn-light position-absolute end-0 top-50 mt-2 me-2" type="button" onclick="pw.type=pw.type==='password'?'text':'password'">👁</button></div>
          <button class="btn btn-primary w-100 btn-lg">Masuk Dashboard</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include '../includes/footer.php'; ?>
