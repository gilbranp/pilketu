<?php
session_start();

require_once '../config/database.php';
require_once '../includes/functions.php';

admin_required();
ensure_runtime_schema($conn);

$msg = '';
$err = '';
$adminId = (int)$_SESSION['admin_id'];

$stmt = mysqli_prepare($conn, '
  SELECT a.*, c.name class_name
  FROM admins a
  LEFT JOIN classes c ON c.id = a.class_id
  WHERE a.id = ?
  LIMIT 1
');
mysqli_stmt_bind_param($stmt, 'i', $adminId);
mysqli_stmt_execute($stmt);
$admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$admin) {
  clear_admin_session();
  redirect('login.php?session_expired=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name = trim($_POST['name'] ?? '');
  $username = trim($_POST['username'] ?? '');
  $currentPassword = trim($_POST['current_password'] ?? '');
  $newPassword = trim($_POST['new_password'] ?? '');
  $confirmPassword = trim($_POST['confirm_password'] ?? '');

  if ($name === '' || $username === '') {
    $err = 'Nama dan username wajib diisi.';
  } elseif (!verify_password_compat($currentPassword, $admin['password'])) {
    $err = 'Password lama salah.';
  } else {
    $check = mysqli_prepare($conn, 'SELECT id FROM admins WHERE username = ? AND id != ? LIMIT 1');
    mysqli_stmt_bind_param($check, 'si', $username, $adminId);
    mysqli_stmt_execute($check);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

    if ($exists) {
      $err = 'Username sudah dipakai akun admin lain.';
    } elseif ($newPassword !== '' && strlen($newPassword) < 6) {
      $err = 'Password baru minimal 6 karakter.';
    } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
      $err = 'Konfirmasi password baru tidak sama.';
    } else {
      if ($newPassword !== '') {
        $hash = md5($newPassword);

        $up = mysqli_prepare($conn, '
          UPDATE admins
          SET name = ?, username = ?, password = ?, plain_password = ?
          WHERE id = ?
        ');
        mysqli_stmt_bind_param($up, 'ssssi', $name, $username, $hash, $newPassword, $adminId);

        if (mysqli_stmt_execute($up)) {
          clear_admin_session();
          session_regenerate_id(true);
          redirect('login.php?password_changed=1');
        }

        $err = 'Gagal menyimpan profil: ' . mysqli_error($conn);
      } else {
        $up = mysqli_prepare($conn, '
          UPDATE admins
          SET name = ?, username = ?
          WHERE id = ?
        ');
        mysqli_stmt_bind_param($up, 'ssi', $name, $username, $adminId);

        if (mysqli_stmt_execute($up)) {
          $_SESSION['admin_name'] = $name;
          $msg = 'Profil berhasil diperbarui.';

          $stmt = mysqli_prepare($conn, '
            SELECT a.*, c.name class_name
            FROM admins a
            LEFT JOIN classes c ON c.id = a.class_id
            WHERE a.id = ?
            LIMIT 1
          ');
          mysqli_stmt_bind_param($stmt, 'i', $adminId);
          mysqli_stmt_execute($stmt);
          $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        } else {
          $err = 'Gagal menyimpan profil: ' . mysqli_error($conn);
        }
      }
    }
  }
}

$page_title = 'Profil Akun';
$asset_prefix = '../';
include '../includes/header.php';
?>

<style>
.profile-hero {
  border: 0;
  border-radius: 32px;
  padding: 30px;
  background:
    radial-gradient(circle at top right, rgba(13,110,253,.15), transparent 32%),
    linear-gradient(135deg, #ffffff, #f8fbff);
  box-shadow: 0 22px 70px rgba(15,23,42,.10);
}
.profile-avatar {
  width: 82px;
  height: 82px;
  border-radius: 26px;
  display: grid;
  place-items: center;
  background: linear-gradient(135deg, #0d6efd, #20c997);
  color: white;
  font-size: 36px;
  font-weight: 900;
  box-shadow: 0 20px 44px rgba(13,110,253,.25);
}
.info-card {
  border: 0;
  border-radius: 26px;
  background: #fff;
  box-shadow: 0 18px 50px rgba(15,23,42,.08);
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h2 class="fw-bold mb-1">Profil Akun</h2>
    <div class="text-muted">Kelola data akun dan ganti password login admin.</div>
  </div>

  <a href="dashboard.php" class="btn btn-secondary fw-bold">Dashboard</a>
</div>

<?php if($msg): ?>
  <div class="alert alert-success rounded-4"><?= e($msg) ?></div>
<?php endif; ?>

<?php if($err): ?>
  <div class="alert alert-danger rounded-4"><?= e($err) ?></div>
<?php endif; ?>

<div class="profile-hero mb-4">
  <div class="d-flex flex-wrap align-items-center gap-4">
    <div class="profile-avatar">
      <?= e(strtoupper(substr($admin['name'] ?? 'A', 0, 1))) ?>
    </div>

    <div>
      <div class="badge <?= ($admin['role'] ?? '') === 'superadmin' ? 'bg-primary' : 'bg-success' ?> mb-2">
        <?= e($admin['role'] ?? '-') ?>
      </div>
      <h3 class="fw-bold mb-1"><?= e($admin['name'] ?? '-') ?></h3>
      <div class="text-muted">
        Username: <code><?= e($admin['username'] ?? '-') ?></code>
        · Kelas: <strong><?= e($admin['class_name'] ?: '-') ?></strong>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="info-card p-4 h-100">
      <h5 class="fw-bold mb-3">Informasi Akses</h5>
      <div class="mb-3">
        <div class="small text-muted">Nama Admin</div>
        <div class="fw-bold"><?= e($admin['name'] ?? '-') ?></div>
      </div>
      <div class="mb-3">
        <div class="small text-muted">Username</div>
        <code><?= e($admin['username'] ?? '-') ?></code>
      </div>
      <div class="mb-3">
        <div class="small text-muted">Role</div>
        <span class="badge <?= ($admin['role'] ?? '') === 'superadmin' ? 'bg-primary' : 'bg-success' ?>">
          <?= e($admin['role'] ?? '-') ?>
        </span>
      </div>
      <div>
        <div class="small text-muted">Kelas</div>
        <div class="fw-bold"><?= e($admin['class_name'] ?: '-') ?></div>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="info-card p-4">
      <h5 class="fw-bold mb-1">Edit Profil & Password</h5>
      <p class="text-muted small mb-4">
        Isi password lama untuk menyimpan perubahan. Kalau password baru diisi, kamu akan otomatis logout dan wajib login ulang.
      </p>

      <form method="post" autocomplete="off">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama Admin</label>
          <input class="form-control" name="name" value="<?= e($admin['name'] ?? '') ?>" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Username</label>
          <input class="form-control" name="username" value="<?= e($admin['username'] ?? '') ?>" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Password Lama <span class="text-danger">*</span></label>
          <input class="form-control" type="password" name="current_password" required>
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Password Baru</label>
            <input class="form-control" type="password" name="new_password" placeholder="Kosongkan jika tidak diganti">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Konfirmasi Password Baru</label>
            <input class="form-control" type="password" name="confirm_password" placeholder="Ulangi password baru">
          </div>
        </div>

        <div class="alert alert-warning rounded-4 mt-4 mb-4 small">
          Jika password diganti, semua sesi akun ini akan invalid. Kamu akan diarahkan ke halaman login.
        </div>

        <button class="btn btn-primary btn-lg fw-bold rounded-4">
          Simpan Profil
        </button>
      </form>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
