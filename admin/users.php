<?php
session_start();

require_once '../config/database.php';
require_once '../includes/functions.php';

superadmin_only();
ensure_runtime_schema($conn);

$msg = '';

function username_from_class($className) {
  $u = strtolower($className);
  $u = str_replace([' ', '-', '_'], '', $u);
  $u = preg_replace('/[^a-z0-9]/', '', $u);
  return $u ?: 'adminkelas';
}

function unique_admin_username($conn, $base) {
  $username = $base;
  $i = 2;

  while (true) {
    $stmt = mysqli_prepare($conn, 'SELECT id FROM admins WHERE username=? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$exists) return $username;

    $username = $base . $i;
    $i++;
  }
}

function random_admin_password($length = 8) {
  $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
  $out = '';
  for ($i = 0; $i < $length; $i++) {
    $out .= $chars[random_int(0, strlen($chars) - 1)];
  }
  return $out;
}

/* TAMBAH ADMIN MANUAL */
if (isset($_POST['add'])) {
  $name = trim($_POST['name'] ?? '');
  $username = trim($_POST['username'] ?? '');
  $password = trim($_POST['password'] ?? '');
  $role = $_POST['role'] ?? 'admin';
  $class_id = ($_POST['class_id'] ?? '') !== '' ? (int)$_POST['class_id'] : null;

  if ($name === '' || $username === '' || $password === '') {
    $msg = 'Nama, username, dan password wajib diisi.';
  } elseif (!in_array($role, ['superadmin','admin'], true)) {
    $msg = 'Role tidak valid.';
  } elseif ($role === 'admin' && !$class_id) {
    $msg = 'Admin kelas wajib memilih kelas.';
  } else {
    if ($role === 'superadmin') $class_id = null;

    $hash = md5($password);

    $stmt = mysqli_prepare($conn, '
      INSERT INTO admins (name, username, password, role, class_id, plain_password)
      VALUES (?, ?, ?, ?, ?, ?)
    ');

    mysqli_stmt_bind_param($stmt, 'ssssis', $name, $username, $hash, $role, $class_id, $password);

    $msg = mysqli_stmt_execute($stmt)
      ? 'Akun admin berhasil dibuat.'
      : 'Gagal membuat akun: ' . mysqli_error($conn);
  }
}

/* GENERATE ADMIN KELAS */
if (isset($_POST['generate_admins'])) {
  $created = 0;
  $skipped = 0;

  $classes = mysqli_query($conn, '
    SELECT c.*
    FROM classes c
    LEFT JOIN admins a ON a.class_id = c.id AND a.role = "admin"
    WHERE a.id IS NULL
    ORDER BY c.name ASC
  ');

  while ($c = mysqli_fetch_assoc($classes)) {
    $classId = (int)$c['id'];
    $className = $c['name'];

    $baseUsername = username_from_class($className);
    $username = unique_admin_username($conn, $baseUsername);
    $password = random_admin_password(8);
    $hash = md5($password);
    $name = 'Admin ' . $className;
    $role = 'admin';

    $stmt = mysqli_prepare($conn, '
      INSERT INTO admins (name, username, password, role, class_id, plain_password)
      VALUES (?, ?, ?, ?, ?, ?)
    ');

    mysqli_stmt_bind_param($stmt, 'ssssis', $name, $username, $hash, $role, $classId, $password);

    if (mysqli_stmt_execute($stmt)) {
      $created++;
    } else {
      $skipped++;
    }
  }

  $msg = "Generate selesai. Berhasil: $created admin. Gagal/skip: $skipped.";
}

/* EDIT ADMIN */
if (isset($_POST['edit_admin'])) {
  $id = (int)($_POST['admin_id'] ?? 0);
  $name = trim($_POST['edit_name'] ?? '');
  $username = trim($_POST['edit_username'] ?? '');
  $password = trim($_POST['edit_password'] ?? '');
  $role = $_POST['edit_role'] ?? 'admin';
  $class_id = ($_POST['edit_class_id'] ?? '') !== '' ? (int)$_POST['edit_class_id'] : null;

  if ($id <= 0 || $name === '' || $username === '') {
    $msg = 'Data edit tidak lengkap.';
  } elseif (!in_array($role, ['superadmin','admin'], true)) {
    $msg = 'Role tidak valid.';
  } elseif ($role === 'admin' && !$class_id) {
    $msg = 'Admin kelas wajib memilih kelas.';
  } else {
    if ($role === 'superadmin') $class_id = null;

    $check = mysqli_prepare($conn, 'SELECT id FROM admins WHERE username=? AND id!=? LIMIT 1');
    mysqli_stmt_bind_param($check, 'si', $username, $id);
    mysqli_stmt_execute($check);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

    if ($exists) {
      $msg = 'Username sudah dipakai admin lain.';
    } else {
      if ($password !== '') {
        $hash = md5($password);

        $stmt = mysqli_prepare($conn, '
          UPDATE admins
          SET name=?, username=?, password=?, role=?, class_id=?, plain_password=?
          WHERE id=?
        ');

        mysqli_stmt_bind_param($stmt, 'ssssisi', $name, $username, $hash, $role, $class_id, $password, $id);
      } else {
        $stmt = mysqli_prepare($conn, '
          UPDATE admins
          SET name=?, username=?, role=?, class_id=?
          WHERE id=?
        ');

        mysqli_stmt_bind_param($stmt, 'sssii', $name, $username, $role, $class_id, $id);
      }

      if (mysqli_stmt_execute($stmt)) {
        if ($password !== '' && $id === (int)$_SESSION['admin_id']) {
          clear_admin_session();
          redirect('login.php?session_expired=1');
        }
        $msg = 'Data admin berhasil diperbarui.';
      } else {
        $msg = 'Gagal edit admin: ' . mysqli_error($conn);
      }
    }
  }
}

/* RESET PASSWORD ADMIN KELAS */
if (isset($_POST['reset_admin_passwords'])) {
  $res = mysqli_query($conn, 'SELECT id FROM admins WHERE role="admin"');

  $total = 0;

  while ($a = mysqli_fetch_assoc($res)) {
    $password = random_admin_password(8);
    $hash = md5($password);
    $id = (int)$a['id'];

    $stmt = mysqli_prepare($conn, '
      UPDATE admins SET password=?, plain_password=? WHERE id=?
    ');

    mysqli_stmt_bind_param($stmt, 'ssi', $hash, $password, $id);

    if (mysqli_stmt_execute($stmt)) {
      $total++;
    }
  }

  $msg = "Berhasil reset password $total admin kelas.";
}

/* EXPORT LOGIN ADMIN */
if (isset($_GET['export_login'])) {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="login_admin_kelas.csv"');
  header('Pragma: no-cache');
  header('Expires: 0');

  $o = fopen('php://output', 'w');

  fprintf($o, chr(0xEF).chr(0xBB).chr(0xBF));
  fwrite($o, "sep=;\n");

  fputcsv($o, ['No','Nama Admin','Username','Password','Role','Kelas'], ';');

  $res = mysqli_query($conn, '
    SELECT a.*, c.name class_name
    FROM admins a
    LEFT JOIN classes c ON c.id=a.class_id
    ORDER BY a.role DESC, c.name ASC, a.name ASC
  ');

  $no = 1;

  while ($a = mysqli_fetch_assoc($res)) {
    fputcsv($o, [
      $no++,
      $a['name'],
      $a['username'],
      $a['plain_password'] ?? '-',
      $a['role'],
      $a['class_name'] ?: '-'
    ], ';');
  }

  fclose($o);
  exit;
}

/* DELETE */
if (isset($_GET['delete'])) {
  $id = (int)$_GET['delete'];

  if ($id !== (int)$_SESSION['admin_id']) {
    mysqli_query($conn, "DELETE FROM admins WHERE id=$id");
  }

  redirect('users.php');
}

$page_title = 'Kelola Admin';
$asset_prefix = '../';

include '../includes/header.php';
?>

<style>
.custom-modal {
  position: fixed;
  inset: 0;
  z-index: 999999;
  display: none;
  align-items: center;
  justify-content: center;
  padding: 22px;
}

.custom-modal.show {
  display: flex;
}

.custom-modal-backdrop {
  position: absolute;
  inset: 0;
  background: rgba(15, 23, 42, .58);
  backdrop-filter: blur(8px);
}

.custom-modal-box {
  position: relative;
  width: min(760px, 100%);
  max-height: 88vh;
  overflow-y: auto;
  background: #fff;
  border-radius: 32px;
  padding: 28px;
  z-index: 2;
  box-shadow: 0 30px 90px rgba(15,23,42,.25);
}

.custom-modal-close {
  border: 0;
  background: transparent;
  font-size: 34px;
  line-height: 1;
  cursor: pointer;
  color: #64748b;
}

body.custom-modal-open {
  overflow: hidden;
}

.role-card {
  border: 0;
  border-radius: 28px;
  padding: 24px;
  background: linear-gradient(135deg, #ffffff, #f8fbff);
  box-shadow: 0 18px 50px rgba(15,23,42,.08);
}

.role-icon {
  width: 54px;
  height: 54px;
  border-radius: 18px;
  display: grid;
  place-items: center;
  background: #eef4ff;
  font-size: 26px;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h2 class="fw-bold mb-1">Kelola Admin & Role</h2>
    <div class="text-muted">Buat admin kelas otomatis, edit akun, reset password, dan export login.</div>
  </div>

  <div class="d-flex gap-2 flex-wrap">
    <button class="btn btn-primary fw-bold" type="button" id="openAddModal">
      + Tambah Admin
    </button>

    <a class="btn btn-success fw-bold" href="?export_login=1">
      Export Login
    </a>

    <a href="dashboard.php" class="btn btn-secondary fw-bold">
      Dashboard
    </a>
  </div>
</div>

<?php if ($msg): ?>
  <div class="alert alert-info rounded-4"><?= e($msg) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="role-card h-100">
      <div class="d-flex align-items-start gap-3">
        <div class="role-icon">👑</div>
        <div>
          <h5 class="fw-bold mb-1">Superadmin</h5>
          <div class="text-muted">
            Bisa mengelola semua kelas, admin, siswa, kandidat, hasil, dan setting global.
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <div class="role-card h-100">
      <div class="d-flex align-items-start gap-3">
        <div class="role-icon">🏫</div>
        <div>
          <h5 class="fw-bold mb-1">Admin Kelas</h5>
          <div class="text-muted">
            Hanya bisa mengelola siswa, kandidat, hasil, dan setting pada kelas yang ditugaskan.
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm rounded-5 p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h5 class="fw-bold mb-1">Generate Admin Kelas Otomatis</h5>
      <div class="text-muted small">
        Sistem akan membuat akun admin untuk kelas yang belum punya admin.
      </div>
    </div>

    <div class="d-flex gap-2 flex-wrap">
      <form method="post" onsubmit="return confirm('Generate akun admin untuk semua kelas yang belum punya admin?')">
        <input type="hidden" name="generate_admins" value="1">
        <button class="btn btn-dark fw-bold">
          Generate Admin Kelas
        </button>
      </form>

      <form method="post" onsubmit="return confirm('Reset semua password admin kelas? Password lama tidak bisa dipakai lagi.')">
        <input type="hidden" name="reset_admin_passwords" value="1">
        <button class="btn btn-warning fw-bold">
          Reset Password Admin Kelas
        </button>
      </form>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm rounded-5 p-3">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <h5 class="fw-bold mb-1">Daftar Admin</h5>
      <div class="text-muted small">Klik edit untuk mengubah akun atau password.</div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Nama</th>
          <th>Username</th>
          <th>Password</th>
          <th>Role</th>
          <th>Kelas</th>
          <th>Aksi</th>
        </tr>
      </thead>

      <tbody>
        <?php
        $res=mysqli_query($conn,"
          SELECT a.*, c.name class_name
          FROM admins a
          LEFT JOIN classes c ON c.id=a.class_id
          ORDER BY a.role DESC, c.name ASC, a.name ASC
        ");

        while($a=mysqli_fetch_assoc($res)):
        ?>
          <tr>
            <td class="fw-semibold"><?= e($a['name']) ?></td>
            <td><code><?= e($a['username']) ?></code></td>
            <td><code><?= e($a['plain_password'] ?? '-') ?></code></td>
            <td>
              <span class="badge <?= $a['role']==='superadmin'?'bg-primary':'bg-success' ?>">
                <?= e($a['role']) ?>
              </span>
            </td>
            <td><?= e($a['class_name'] ?: '-') ?></td>
            <td>
              <button
                type="button"
                class="btn btn-sm btn-primary edit-admin-btn"
                data-id="<?= (int)$a['id'] ?>"
                data-name="<?= e($a['name']) ?>"
                data-username="<?= e($a['username']) ?>"
                data-password="<?= e($a['plain_password'] ?? '') ?>"
                data-role="<?= e($a['role']) ?>"
                data-class-id="<?= e($a['class_id'] ?? '') ?>"
              >
                Edit
              </button>

              <?php if ((int)$a['id'] !== (int)$_SESSION['admin_id']): ?>
                <a
                  class="btn btn-sm btn-danger"
                  onclick="return confirm('Hapus admin ini?')"
                  href="?delete=<?= (int)$a['id'] ?>"
                >
                  Hapus
                </a>
              <?php else: ?>
                <span class="text-muted small">Akun aktif</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="addModal" class="custom-modal">
  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h3 class="fw-bold mb-1">Tambah Admin</h3>
        <div class="text-muted">Buat akun superadmin atau admin kelas manual.</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeAddModal">×</button>
    </div>

    <form method="post">
      <input type="hidden" name="add" value="1">

      <div class="mb-3">
        <label class="form-label fw-semibold">Nama Admin</label>
        <input class="form-control" name="name" placeholder="Nama admin" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Username</label>
        <input class="form-control" name="username" placeholder="Username" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Password</label>
        <input class="form-control" name="password" placeholder="Password" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Role</label>
        <select class="form-select" name="role" id="roleSelect">
          <option value="admin">Admin Kelas</option>
          <option value="superadmin">Superadmin</option>
        </select>
      </div>

      <div class="mb-4" id="classField">
        <label class="form-label fw-semibold">Kelas</label>
        <select class="form-select" name="class_id" id="classSelect">
          <option value="">Pilih kelas</option>
          <?php $classes=get_classes($conn); while($c=mysqli_fetch_assoc($classes)): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-secondary rounded-pill px-4" id="cancelAddModal">
          Tutup
        </button>

        <button class="btn btn-primary rounded-pill px-4 fw-bold">
          Simpan Admin
        </button>
      </div>
    </form>
  </div>
</div>

<div id="editModal" class="custom-modal">
  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h3 class="fw-bold mb-1">Edit Admin</h3>
        <div class="text-muted">Ubah data admin dan password.</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeEditModal">×</button>
    </div>

    <form method="post">
      <input type="hidden" name="edit_admin" value="1">
      <input type="hidden" name="admin_id" id="editAdminId">

      <div class="mb-3">
        <label class="form-label fw-semibold">Nama Admin</label>
        <input class="form-control" name="edit_name" id="editName" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Username</label>
        <input class="form-control" name="edit_username" id="editUsername" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Password Baru</label>
        <input class="form-control" name="edit_password" id="editPassword" placeholder="Kosongkan jika tidak ingin mengganti">
        <div class="small text-muted mt-1">Kosongkan jika password tidak ingin diganti.</div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Role</label>
        <select class="form-select" name="edit_role" id="editRoleSelect">
          <option value="admin">Admin Kelas</option>
          <option value="superadmin">Superadmin</option>
        </select>
      </div>

      <div class="mb-4" id="editClassField">
        <label class="form-label fw-semibold">Kelas</label>
        <select class="form-select" name="edit_class_id" id="editClassSelect">
          <option value="">Pilih kelas</option>
          <?php $classes=get_classes($conn); while($c=mysqli_fetch_assoc($classes)): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-secondary rounded-pill px-4" id="cancelEditModal">
          Tutup
        </button>

        <button class="btn btn-primary rounded-pill px-4 fw-bold">
          Simpan Perubahan
        </button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
  const addModal = document.getElementById('addModal');
  const editModal = document.getElementById('editModal');

  const openAddModal = document.getElementById('openAddModal');
  const closeAddModal = document.getElementById('closeAddModal');
  const cancelAddModal = document.getElementById('cancelAddModal');

  const closeEditModal = document.getElementById('closeEditModal');
  const cancelEditModal = document.getElementById('cancelEditModal');

  const roleSelect = document.getElementById('roleSelect');
  const classField = document.getElementById('classField');
  const classSelect = document.getElementById('classSelect');

  const editRoleSelect = document.getElementById('editRoleSelect');
  const editClassField = document.getElementById('editClassField');
  const editClassSelect = document.getElementById('editClassSelect');

  function openModal(modal){
    modal.classList.add('show');
    document.body.classList.add('custom-modal-open');
  }

  function closeModal(modal){
    modal.classList.remove('show');

    if(!document.querySelector('.custom-modal.show')){
      document.body.classList.remove('custom-modal-open');
    }
  }

  function toggleClassField(roleEl, fieldEl, selectEl){
    if(roleEl.value === 'superadmin'){
      fieldEl.style.display = 'none';
      selectEl.value = '';
    } else {
      fieldEl.style.display = 'block';
    }
  }

  if(openAddModal) openAddModal.addEventListener('click', function(){ openModal(addModal); });
  if(closeAddModal) closeAddModal.addEventListener('click', function(){ closeModal(addModal); });
  if(cancelAddModal) cancelAddModal.addEventListener('click', function(){ closeModal(addModal); });

  if(closeEditModal) closeEditModal.addEventListener('click', function(){ closeModal(editModal); });
  if(cancelEditModal) cancelEditModal.addEventListener('click', function(){ closeModal(editModal); });

  document.querySelectorAll('.custom-modal').forEach(function(modal){
    modal.addEventListener('click', function(e){
      if(e.target.classList.contains('custom-modal-backdrop')){
        closeModal(modal);
      }
    });
  });

  document.addEventListener('keydown', function(e){
    if(e.key === 'Escape'){
      document.querySelectorAll('.custom-modal.show').forEach(function(modal){
        closeModal(modal);
      });
    }
  });

  if(roleSelect){
    roleSelect.addEventListener('change', function(){
      toggleClassField(roleSelect, classField, classSelect);
    });
    toggleClassField(roleSelect, classField, classSelect);
  }

  if(editRoleSelect){
    editRoleSelect.addEventListener('change', function(){
      toggleClassField(editRoleSelect, editClassField, editClassSelect);
    });
  }

  document.querySelectorAll('.edit-admin-btn').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.getElementById('editAdminId').value = btn.dataset.id;
      document.getElementById('editName').value = btn.dataset.name;
      document.getElementById('editUsername').value = btn.dataset.username;
      document.getElementById('editPassword').value = '';
      document.getElementById('editRoleSelect').value = btn.dataset.role;
      document.getElementById('editClassSelect').value = btn.dataset.classId || '';

      toggleClassField(editRoleSelect, editClassField, editClassSelect);
      openModal(editModal);
    });
  });
});
</script>

<?php include '../includes/footer.php'; ?>