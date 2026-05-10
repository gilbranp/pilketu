<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
if(!empty($_SESSION['student_id'])){
  if(student_session_valid()) redirect('login_loading.php');
  clear_student_session();
}
if(!empty($_SESSION['admin_id'])){
  if(admin_session_valid()) redirect('admin/dashboard.php');
  clear_admin_session();
}
$settings = ensure_settings($conn);
$err = isset($_GET['session_expired']) ? 'Sesi login berakhir karena password akun berubah. Silakan login ulang.' : '';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $t=strtoupper(trim($_POST['token'] ?? ''));
  $p=trim($_POST['password'] ?? '');
  $st=mysqli_prepare($conn,'SELECT s.*,c.name class_name FROM students s JOIN classes c ON c.id=s.class_id WHERE token=? LIMIT 1');
  mysqli_stmt_bind_param($st,'s',$t); mysqli_stmt_execute($st);
  $s=mysqli_fetch_assoc(mysqli_stmt_get_result($st));
  if($s && verify_password_compat($p,$s['password'])){
    if((int)$s['has_voted']){ $_SESSION['student_done_name']=$s['name']; redirect('thanks.php'); }
    session_regenerate_id(true);
    $_SESSION['student_id']=$s['id']; $_SESSION['student_name']=$s['name']; $_SESSION['student_class_id']=$s['class_id']; $_SESSION['student_class_name']=$s['class_name']; $_SESSION['student_password_hash']=$s['password'];
    $ip=mysqli_real_escape_string($conn,$_SERVER['REMOTE_ADDR']??'');
    mysqli_query($conn,"UPDATE students SET login_count=COALESCE(login_count,0)+1,last_login_at=NOW(),last_login_ip='$ip' WHERE id=".(int)$s['id']);
    redirect('login_loading.php');
  }
  $err='Token atau password salah.';
}
$page_title='Login Siswa'; include 'includes/header.php';
?>
<div class="card login-card">
  <div class="row g-0">
    <div class="col-md-6">
      <div class="login-left">
        <img src="<?= e(school_logo($settings,'')) ?>" class="logo mb-4">
        <div class="badge bg-light text-primary mb-3">Portal Siswa</div>
        <h1 class="fw-bold">Login Siswa</h1>
        <p class="opacity-75">Gunakan token dan password dari admin kelas untuk memberikan suara.</p>
      </div>
    </div>
    <div class="col-md-6">
      <div class="login-right">
        <a href="index.php" class="btn btn-outline-secondary btn-sm mb-3">← Beranda</a>
        <h3 class="fw-bold">Masuk Voting</h3>
        <?php if($err):?><div class="alert alert-danger rounded-4"><?=e($err)?></div><?php endif;?>
        <form method="post">
          <label class="form-label fw-semibold">Token</label>
          <input class="form-control mb-3 text-uppercase" name="token" placeholder="S-001" required autofocus>
          <label class="form-label fw-semibold">Password</label>
          <input class="form-control mb-4" type="password" name="password" required>
          <button class="btn btn-primary btn-lg w-100">Masuk</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
