<?php
session_start();

require_once '../config/database.php';
require_once '../includes/functions.php';

admin_required();

$msg = '';
$errorRows = [];
$oldRows = [];
$modalShouldOpen = false;
$where = class_scope_sql();

function clean_filename($text) {
  return preg_replace('/[^A-Za-z0-9_-]+/', '_', $text);
}

/* DOWNLOAD TEMPLATE GLOBAL */
if (isset($_GET['download_template_global'])) {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="template_import_siswa_global.csv"');
  header('Pragma: no-cache');
  header('Expires: 0');

  $o = fopen('php://output', 'w');
  fprintf($o, chr(0xEF).chr(0xBB).chr(0xBF));
  fwrite($o, "sep=;\n");

  fputcsv($o, ['Nama','NIS','Kelas','Token','Password'], ';');
  fputcsv($o, ['Ahmad Fajar','22001','X RPL 1','',''], ';');
  fputcsv($o, ['Salsa Kirana','22002','X RPL 2','',''], ';');

  fclose($o);
  exit;
}

/* DOWNLOAD TEMPLATE PER KELAS */
if (isset($_GET['download_template'])) {
  $templateClassId = admin_role() === 'superadmin'
    ? (int)($_GET['class_id'] ?? 0)
    : (int)admin_class_id();

  $className = 'kelas';

  if ($templateClassId > 0) {
    $st = mysqli_prepare($conn, 'SELECT name FROM classes WHERE id=? LIMIT 1');
    mysqli_stmt_bind_param($st, 'i', $templateClassId);
    mysqli_stmt_execute($st);
    $classRow = mysqli_fetch_assoc(mysqli_stmt_get_result($st));

    if ($classRow) {
      $className = clean_filename($classRow['name']);
    }
  }

  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="template_import_siswa_'.$className.'.csv"');
  header('Pragma: no-cache');
  header('Expires: 0');

  $o = fopen('php://output', 'w');
  fprintf($o, chr(0xEF).chr(0xBB).chr(0xBF));
  fwrite($o, "sep=;\n");

  fputcsv($o, ['Nama','NIS','Token','Password'], ';');
  fputcsv($o, ['Ahmad Fajar','22001','',''], ';');
  fputcsv($o, ['Salsa Kirana','22002','',''], ';');

  fclose($o);
  exit;
}

/* EXPORT LOGIN */
if (isset($_GET['export_login'])) {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="login_siswa.csv"');
  header('Pragma: no-cache');
  header('Expires: 0');

  $o = fopen('php://output','w');
  fprintf($o, chr(0xEF).chr(0xBB).chr(0xBF));
  fwrite($o,"sep=;\n");

  fputcsv($o, ['No','Nama','Kelas','NIS','Token','Password'], ';');

  $res = mysqli_query($conn, "
    SELECT s.*, c.name class_name
    FROM students s
    JOIN classes c ON c.id=s.class_id
    WHERE $where
    ORDER BY c.name, s.token
  ");

  $no = 1;
  while ($r = mysqli_fetch_assoc($res)) {
    fputcsv($o, [
      $no++,
      $r['name'],
      $r['class_name'],
      $r['nis'],
      $r['token'],
      $r['plain_password']
    ], ';');
  }

  fclose($o);
  exit;
}

/* EDIT SISWA */
if (isset($_POST['edit_student'])) {
  $id = (int)($_POST['student_id'] ?? 0);

  $class_id = admin_role() === 'superadmin'
    ? (int)($_POST['edit_class_id'] ?? 0)
    : (int)admin_class_id();

  $name = trim($_POST['edit_name'] ?? '');
  $nis = trim($_POST['edit_nis'] ?? '');
  $token = strtoupper(trim($_POST['edit_token'] ?? ''));
  $plain = trim($_POST['edit_password'] ?? '');

  if ($id <= 0 || $name === '' || $token === '') {
    $msg = 'Data edit tidak lengkap.';
  } else {
    $scopeCheck = mysqli_prepare($conn, "SELECT s.id FROM students s WHERE s.id=? AND $where LIMIT 1");
    mysqli_stmt_bind_param($scopeCheck, 'i', $id);
    mysqli_stmt_execute($scopeCheck);
    $allowed = mysqli_fetch_assoc(mysqli_stmt_get_result($scopeCheck));

    if (!$allowed) {
      $msg = 'Data siswa tidak ditemukan atau tidak bisa diakses.';
    } else {
      $check = mysqli_prepare($conn, '
        SELECT id, name, token, nis
        FROM students
        WHERE id != ?
        AND (token = ? OR (nis = ? AND nis != ""))
        LIMIT 1
      ');
      mysqli_stmt_bind_param($check, 'iss', $id, $token, $nis);
      mysqli_stmt_execute($check);
      $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

      if ($exists) {
        if ($exists['token'] === $token) {
          $msg = 'Gagal edit. Token sudah dipakai oleh: '.$exists['name'];
        } else {
          $msg = 'Gagal edit. NIS sudah terdaftar atas nama: '.$exists['name'];
        }
      } else {
        if ($plain !== '') {
          $hash = md5($plain);

          $st = mysqli_prepare($conn, '
            UPDATE students
            SET class_id=?, name=?, nis=?, token=?, password=?, plain_password=?
            WHERE id=?
          ');
          mysqli_stmt_bind_param($st, 'isssssi', $class_id, $name, $nis, $token, $hash, $plain, $id);
        } else {
          $st = mysqli_prepare($conn, '
            UPDATE students
            SET class_id=?, name=?, nis=?, token=?
            WHERE id=?
          ');
          mysqli_stmt_bind_param($st, 'isssi', $class_id, $name, $nis, $token, $id);
        }

        $msg = mysqli_stmt_execute($st)
          ? 'Data siswa berhasil diperbarui.'
          : 'Gagal edit siswa: '.mysqli_error($conn);
      }
    }
  }
}

/* BULK DELETE */
if (isset($_POST['bulk_delete'])) {
  $ids = $_POST['selected_ids'] ?? [];
  $ids = array_map('intval', $ids);
  $ids = array_values(array_filter($ids, fn($id) => $id > 0));

  if (empty($ids)) {
    $msg = 'Pilih minimal 1 siswa terlebih dahulu.';
  } else {
    $idList = implode(',', $ids);

    $res = mysqli_query($conn, "
      SELECT s.id
      FROM students s
      WHERE s.id IN ($idList)
      AND s.has_voted = 0
      AND $where
    ");

    $allowedIds = [];
    while ($r = mysqli_fetch_assoc($res)) {
      $allowedIds[] = (int)$r['id'];
    }

    if (empty($allowedIds)) {
      $msg = 'Tidak ada siswa yang bisa dihapus. Siswa yang sudah voting tidak dapat dihapus.';
    } else {
      $allowedList = implode(',', $allowedIds);
      mysqli_query($conn, "DELETE FROM students WHERE id IN ($allowedList) AND has_voted=0");
      $msg = 'Berhasil menghapus '.count($allowedIds).' siswa.';
    }
  }
}

/* TAMBAH MULTIPLE MANUAL */
if (isset($_POST['bulk_add'])) {
  $modalShouldOpen = true;

  $names = $_POST['name'] ?? [];
  $nises = $_POST['nis'] ?? [];
  $tokens = $_POST['token'] ?? [];
  $passwords = $_POST['password'] ?? [];

  $class_id = admin_role() === 'superadmin'
    ? (int)($_POST['class_id'] ?? 0)
    : (int)admin_class_id();

  $success = 0;

  foreach ($names as $i => $nameRaw) {
    $name = trim($nameRaw);
    $nis = trim($nises[$i] ?? '');
    $tokenInput = strtoupper(trim($tokens[$i] ?? ''));
    $plainInput = trim($passwords[$i] ?? '');

    if ($name === '' && $nis === '' && $tokenInput === '' && $plainInput === '') {
      continue;
    }

    $rowData = [
      'name' => $name,
      'nis' => $nis,
      'token' => $tokenInput,
      'password' => $plainInput,
      'error' => ''
    ];

    if ($name === '') {
      $rowData['error'] = 'Nama siswa wajib diisi.';
      $oldRows[] = $rowData;
      continue;
    }

    $token = $tokenInput !== '' ? $tokenInput : next_student_token($conn);
    $plain = $plainInput !== '' ? $plainInput : random_password(8);

    $check = mysqli_prepare($conn, '
      SELECT id, name, token, nis
      FROM students
      WHERE token = ? OR (nis = ? AND nis != "")
      LIMIT 1
    ');
    mysqli_stmt_bind_param($check, 'ss', $token, $nis);
    mysqli_stmt_execute($check);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

    if ($exists) {
      if ($exists['token'] === $token) {
        $rowData['error'] = 'Token sudah dipakai oleh: '.$exists['name'];
      } else {
        $rowData['error'] = 'NIS sudah terdaftar atas nama: '.$exists['name'];
      }

      $rowData['token'] = $tokenInput;
      $rowData['password'] = $plainInput;
      $oldRows[] = $rowData;
      continue;
    }

    $hash = md5($plain);

    $st = mysqli_prepare($conn, '
      INSERT INTO students (class_id,name,nis,token,password,plain_password)
      VALUES (?,?,?,?,?,?)
    ');
    mysqli_stmt_bind_param($st, 'isssss', $class_id, $name, $nis, $token, $hash, $plain);

    if (mysqli_stmt_execute($st)) {
      $success++;
    } else {
      $rowData['error'] = 'Gagal simpan: '.mysqli_error($conn);
      $rowData['token'] = $tokenInput;
      $rowData['password'] = $plainInput;
      $oldRows[] = $rowData;
    }
  }

  if ($success > 0 && empty($oldRows)) {
    $modalShouldOpen = false;
    $msg = "Berhasil menambahkan $success siswa.";
  } elseif ($success > 0 && !empty($oldRows)) {
    $msg = "Berhasil menambahkan $success siswa. Beberapa data gagal, silakan cek baris yang merah.";
  } else {
    $msg = "Tidak ada data yang berhasil ditambahkan. Silakan cek baris yang merah.";
  }
}

/* IMPORT CSV */
if (isset($_POST['import_csv'])) {
  $isGlobalImport = admin_role() === 'superadmin' && isset($_POST['global_import']);

  if (!$isGlobalImport && admin_role() === 'superadmin') {
    $class_id = (int)($_POST['import_class_id'] ?? 0);
  } else {
    $class_id = (int)admin_class_id();
  }

  if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    $msg = 'File CSV gagal diupload.';
  } else {
    $file = $_FILES['csv_file']['tmp_name'];
    $handle = fopen($file, 'r');

    if (!$handle) {
      $msg = 'File CSV tidak bisa dibaca.';
    } else {
      $success = 0;
      $failed = 0;
      $rowNumber = 0;

      while (($data = fgetcsv($handle, 3000, ';')) !== false) {
        $rowNumber++;

        if ($rowNumber === 1) continue;

        if ($isGlobalImport) {
          $name = trim($data[0] ?? '');
          $nis = trim($data[1] ?? '');
          $kelas = trim($data[2] ?? '');
          $token = strtoupper(trim($data[3] ?? ''));
          $plain = trim($data[4] ?? '');

          $cls = mysqli_prepare($conn, 'SELECT id FROM classes WHERE name=? LIMIT 1');
          mysqli_stmt_bind_param($cls, 's', $kelas);
          mysqli_stmt_execute($cls);
          $classData = mysqli_fetch_assoc(mysqli_stmt_get_result($cls));

          if (!$classData) {
            $failed++;
            continue;
          }

          $class_id = (int)$classData['id'];
        } else {
          $name = trim($data[0] ?? '');
          $nis = trim($data[1] ?? '');
          $token = strtoupper(trim($data[2] ?? ''));
          $plain = trim($data[3] ?? '');
        }

        if ($name === '') {
          $failed++;
          continue;
        }

        if ($token === '') $token = next_student_token($conn);
        if ($plain === '') $plain = random_password(8);

        $check = mysqli_prepare($conn, 'SELECT id FROM students WHERE token=? OR (nis=? AND nis!="") LIMIT 1');
        mysqli_stmt_bind_param($check, 'ss', $token, $nis);
        mysqli_stmt_execute($check);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

        if ($exists) {
          $failed++;
          continue;
        }

        $hash = md5($plain);

        $st = mysqli_prepare($conn, '
          INSERT INTO students (class_id,name,nis,token,password,plain_password)
          VALUES (?,?,?,?,?,?)
        ');
        mysqli_stmt_bind_param($st, 'isssss', $class_id, $name, $nis, $token, $hash, $plain);

        if (mysqli_stmt_execute($st)) $success++;
        else $failed++;
      }

      fclose($handle);
      $msg = "Import selesai. Berhasil: $success siswa. Gagal: $failed.";
    }
  }
}

/* RESET PASSWORD */
if (isset($_POST['reset_passwords'])) {
  $res = mysqli_query($conn, "SELECT id FROM students WHERE has_voted=0 AND $where");

  $n = 0;
  while ($r = mysqli_fetch_assoc($res)) {
    $p = random_password(8);
    $h = md5($p);
    mysqli_query($conn, "UPDATE students SET password='$h', plain_password='$p' WHERE id=".(int)$r['id']);
    $n++;
  }

  $msg = "Berhasil reset $n password siswa.";
}

/* DELETE SINGLE */
if (isset($_GET['delete'])) {
  $id = (int)$_GET['delete'];

  $res = mysqli_query($conn, "
    SELECT s.id
    FROM students s
    WHERE s.id=$id
    AND s.has_voted=0
    AND $where
    LIMIT 1
  ");

  $allowed = mysqli_fetch_assoc($res);

  if ($allowed) {
    mysqli_query($conn, "DELETE FROM students WHERE id=$id AND has_voted=0");
  }

  redirect('students.php');
}

if (empty($oldRows)) {
  for ($i=0; $i<5; $i++) {
    $oldRows[] = [
      'name' => '',
      'nis' => '',
      'token' => '',
      'password' => '',
      'error' => ''
    ];
  }
}

$page_title='Kelola Siswa';
$asset_prefix='../';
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
  width: min(1150px, 100%);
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

.student-row {
  background: #f8fafc;
  border: 1px solid #e5e7eb;
  border-radius: 22px;
  padding: 18px;
  margin-bottom: 14px;
  position: relative;
}

.student-row.has-error {
  border-color: #dc3545;
  background: #fff5f5;
}

.row-error-text {
  color: #dc3545;
  font-size: 13px;
  font-weight: 700;
  margin-top: 10px;
}

.remove-row {
  position: absolute;
  top: 12px;
  right: 14px;
  border: 0;
  background: #fee2e2;
  color: #b91c1c;
  width: 30px;
  height: 30px;
  border-radius: 999px;
  font-weight: 900;
  line-height: 1;
}

.table-action-bar {
  display: none;
}

.table-action-bar.show {
  display: flex;
}

.action-menu-wrap {
  position: relative;
}

.action-menu {
  position: absolute;
  right: 0;
  top: 42px;
  min-width: 210px;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 18px;
  padding: 8px;
  box-shadow: 0 24px 60px rgba(15,23,42,.16);
  display: none;
  z-index: 50;
}

.action-menu.show {
  display: block;
}

.action-menu button {
  width: 100%;
  border: 0;
  background: transparent;
  padding: 10px 12px;
  text-align: left;
  border-radius: 12px;
  font-weight: 700;
}

.action-menu button:hover {
  background: #f1f5f9;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h2 class="fw-bold mb-1">Kelola Siswa</h2>
    <div class="text-muted">Management data siswa pemilih</div>
  </div>

  <div class="d-flex gap-2 flex-wrap">
    <button class="btn btn-primary fw-bold" type="button" id="openAddModal">
      + Tambah Siswa
    </button>

    <a class="btn btn-success fw-bold" href="?export_login=1">
      Export Login
    </a>

    <form method="post" onsubmit="return confirm('Reset password semua siswa yang belum memilih?')">
      <input type="hidden" name="reset_passwords" value="1">
      <button class="btn btn-warning fw-bold">
        Reset Password
      </button>
    </form>

    <a class="btn btn-secondary fw-bold" href="dashboard.php">
      Dashboard
    </a>
  </div>
</div>

<?php if($msg): ?>
  <div class="alert alert-info rounded-4"><?= e($msg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-5 p-4 mb-4">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
    <div>
      <h5 class="fw-bold mb-1">Import CSV</h5>
      <div class="small text-muted">Import data siswa sekaligus via CSV</div>
    </div>

    <div class="d-flex gap-2 flex-wrap">
      <?php if(admin_role()==='superadmin'): ?>
        <a class="btn btn-dark btn-sm" href="?download_template_global=1">
          Template Global
        </a>
      <?php endif; ?>

      <?php if(admin_role()==='superadmin'): ?>
        <form method="get" class="d-flex gap-2">
          <input type="hidden" name="download_template" value="1">
          <select class="form-select form-select-sm" name="class_id">
            <option value="0">Template Kelas</option>
            <?php $cs=get_classes($conn); while($c=mysqli_fetch_assoc($cs)): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endwhile; ?>
          </select>
          <button class="btn btn-success btn-sm">Download</button>
        </form>
      <?php else: ?>
        <a class="btn btn-success btn-sm" href="?download_template=1">
          Download Template
        </a>
      <?php endif; ?>
    </div>
  </div>

  <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
    <input type="hidden" name="import_csv" value="1">

    <?php if(admin_role()==='superadmin'): ?>
      <div class="col-md-3">
        <label class="form-label fw-semibold">Import ke Kelas</label>
        <select class="form-select" name="import_class_id">
          <?php $cs=get_classes($conn); while($c=mysqli_fetch_assoc($cs)): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="col-md-6">
      <label class="form-label fw-semibold">File CSV</label>
      <input type="file" name="csv_file" class="form-control" accept=".csv" required>
    </div>

    <div class="col-md-3 text-md-end">
      <button class="btn btn-dark fw-bold w-100">
        Import CSV
      </button>
    </div>

    <?php if(admin_role()==='superadmin'): ?>
      <div class="col-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="global_import" id="globalImport">
          <label class="form-check-label" for="globalImport">
            Import Global Multi Kelas
          </label>
        </div>
        <div class="small text-muted">
          Jika dicentang, format CSV: Nama;NIS;Kelas;Token;Password
        </div>
      </div>
    <?php endif; ?>
  </form>
</div>

<form method="post" id="bulkActionForm">
  <div class="card border-0 shadow-sm rounded-5 p-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div class="table-action-bar align-items-center gap-2" id="tableActionBar">
        <span class="fw-bold">
          <span id="selectedCount">0</span> data dipilih
        </span>

        <div class="action-menu-wrap">
          <button class="btn btn-light border fw-bold" type="button" id="openActionMenu">
            ⋯
          </button>

          <div class="action-menu" id="actionMenu">
            <button type="button" id="bulkEditBtn">✏️ Edit data dipilih</button>
            <button type="submit" name="bulk_delete" value="1" class="text-danger" onclick="return confirm('Hapus semua siswa yang dipilih? Siswa yang sudah voting tidak akan dihapus.')">🗑️ Hapus data dipilih</button>
          </div>
        </div>
      </div>

      <div class="small text-muted">
        Centang data untuk edit/hapus massal.
      </div>
    </div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th style="width:40px;">
              <input type="checkbox" class="form-check-input" id="selectAll">
            </th>
            <th>No</th>
            <th>Nama</th>
            <th>Kelas</th>
            <th>NIS</th>
            <th>Token</th>
            <th>Password</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>

        <tbody>
          <?php
          $res=mysqli_query($conn,"
            SELECT s.*,c.name class_name
            FROM students s
            JOIN classes c ON c.id=s.class_id
            WHERE $where
            ORDER BY c.name,s.token
          ");
          $no=1;
          while($r=mysqli_fetch_assoc($res)):
          ?>
            <tr>
              <td>
                <input
                  type="checkbox"
                  class="form-check-input row-check"
                  name="selected_ids[]"
                  value="<?= (int)$r['id'] ?>"
                  data-id="<?= (int)$r['id'] ?>"
                  data-class-id="<?= (int)$r['class_id'] ?>"
                  data-name="<?= e($r['name']) ?>"
                  data-nis="<?= e($r['nis']) ?>"
                  data-token="<?= e($r['token']) ?>"
                  data-password="<?= e($r['plain_password']) ?>"
                  data-voted="<?= (int)$r['has_voted'] ?>"
                >
              </td>
              <td><?= $no++ ?></td>
              <td class="fw-semibold"><?= e($r['name']) ?></td>
              <td><?= e($r['class_name']) ?></td>
              <td><?= e($r['nis']) ?></td>
              <td><code><?= e($r['token']) ?></code></td>
              <td><code><?= e($r['plain_password']) ?></code></td>
              <td>
                <?= ((int)$r['has_voted']
                  ? '<span class="badge bg-success">Sudah</span>'
                  : '<span class="badge bg-secondary">Belum</span>') ?>
              </td>
              <td>
                <button
                  type="button"
                  class="btn btn-sm btn-primary edit-row-btn"
                  data-id="<?= (int)$r['id'] ?>"
                  data-class-id="<?= (int)$r['class_id'] ?>"
                  data-name="<?= e($r['name']) ?>"
                  data-nis="<?= e($r['nis']) ?>"
                  data-token="<?= e($r['token']) ?>"
                  data-password="<?= e($r['plain_password']) ?>"
                >
                  Edit
                </button>

                <?php if(!(int)$r['has_voted']): ?>
                  <a class="btn btn-sm btn-danger" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Hapus siswa?')">
                    Hapus
                  </a>
                <?php else: ?>
                  <span class="small text-muted">Terkunci</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>
</form>

<div id="addModal" class="custom-modal">
  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h3 class="fw-bold mb-1">Tambah Siswa</h3>
        <div class="text-muted">Tambah banyak siswa sekaligus</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeAddModal">×</button>
    </div>

    <form method="post" id="bulkAddForm">
      <input type="hidden" name="bulk_add" value="1">

      <?php if(admin_role()==='superadmin'): ?>
        <div class="mb-4">
          <label class="form-label fw-semibold">Pilih Kelas</label>
          <select class="form-select" name="class_id" required>
            <?php $cs=get_classes($conn); while($c=mysqli_fetch_assoc($cs)): ?>
              <option value="<?= (int)$c['id'] ?>" <?= (isset($_POST['class_id']) && (int)$_POST['class_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                <?= e($c['name']) ?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>
      <?php endif; ?>

      <div id="studentRows">
        <?php foreach($oldRows as $row): ?>
          <div class="student-row <?= !empty($row['error']) ? 'has-error' : '' ?>">
            <button type="button" class="remove-row">×</button>

            <div class="row g-2">
              <div class="col-md-4">
                <label class="form-label">Nama</label>
                <input type="text" class="form-control" name="name[]" placeholder="Nama siswa" value="<?= e($row['name']) ?>">
              </div>

              <div class="col-md-2">
                <label class="form-label">NIS</label>
                <input type="text" class="form-control" name="nis[]" placeholder="NIS" value="<?= e($row['nis']) ?>">
              </div>

              <div class="col-md-3">
                <label class="form-label">Token</label>
                <input type="text" class="form-control" name="token[]" placeholder="Auto" value="<?= e($row['token']) ?>">
              </div>

              <div class="col-md-3">
                <label class="form-label">Password</label>
                <input type="text" class="form-control" name="password[]" placeholder="Auto" value="<?= e($row['password']) ?>">
              </div>
            </div>

            <?php if(!empty($row['error'])): ?>
              <div class="row-error-text">
                <?= e($row['error']) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-4">
        <button type="button" class="btn btn-outline-primary" id="addMoreRows">
          + Tambah Form Lagi
        </button>

        <div class="d-flex gap-2">
          <button type="button" class="btn btn-secondary rounded-pill px-4" id="cancelAddModal">
            Tutup
          </button>

          <button class="btn btn-primary rounded-pill px-4 fw-bold">
            Simpan Siswa
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<div id="editModal" class="custom-modal">
  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box" style="width:min(720px,100%);">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h3 class="fw-bold mb-1">Edit Siswa</h3>
        <div class="text-muted">Ubah data siswa yang dipilih</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeEditModal">×</button>
    </div>

    <form method="post">
      <input type="hidden" name="edit_student" value="1">
      <input type="hidden" name="student_id" id="editStudentId">

      <?php if(admin_role()==='superadmin'): ?>
        <div class="mb-3">
          <label class="form-label fw-semibold">Kelas</label>
          <select class="form-select" name="edit_class_id" id="editClassId" required>
            <?php $cs=get_classes($conn); while($c=mysqli_fetch_assoc($cs)): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="mb-3">
        <label class="form-label fw-semibold">Nama</label>
        <input type="text" class="form-control" name="edit_name" id="editName" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">NIS</label>
        <input type="text" class="form-control" name="edit_nis" id="editNis">
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold">Token</label>
        <input type="text" class="form-control" name="edit_token" id="editToken" required>
      </div>

      <div class="mb-4">
        <label class="form-label fw-semibold">Password Baru</label>
        <input type="text" class="form-control" name="edit_password" id="editPassword" placeholder="Kosongkan jika tidak ingin mengganti password">
        <div class="small text-muted mt-1">Kosongkan jika password tidak ingin diubah.</div>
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

<template id="studentRowTemplate">
  <div class="student-row">
    <button type="button" class="remove-row">×</button>

    <div class="row g-2">
      <div class="col-md-4">
        <label class="form-label">Nama</label>
        <input type="text" class="form-control" name="name[]" placeholder="Nama siswa">
      </div>

      <div class="col-md-2">
        <label class="form-label">NIS</label>
        <input type="text" class="form-control" name="nis[]" placeholder="NIS">
      </div>

      <div class="col-md-3">
        <label class="form-label">Token</label>
        <input type="text" class="form-control" name="token[]" placeholder="Auto">
      </div>

      <div class="col-md-3">
        <label class="form-label">Password</label>
        <input type="text" class="form-control" name="password[]" placeholder="Auto">
      </div>
    </div>
  </div>
</template>

<script>
document.addEventListener('DOMContentLoaded', function(){
  const addModal = document.getElementById('addModal');
  const editModal = document.getElementById('editModal');

  const openBtn = document.getElementById('openAddModal');
  const closeBtn = document.getElementById('closeAddModal');
  const cancelBtn = document.getElementById('cancelAddModal');

  const closeEditBtn = document.getElementById('closeEditModal');
  const cancelEditBtn = document.getElementById('cancelEditModal');

  const rows = document.getElementById('studentRows');
  const addMore = document.getElementById('addMoreRows');
  const template = document.getElementById('studentRowTemplate');

  const selectAll = document.getElementById('selectAll');
  const rowChecks = document.querySelectorAll('.row-check');
  const actionBar = document.getElementById('tableActionBar');
  const selectedCount = document.getElementById('selectedCount');
  const openActionMenu = document.getElementById('openActionMenu');
  const actionMenu = document.getElementById('actionMenu');
  const bulkEditBtn = document.getElementById('bulkEditBtn');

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

  function bindRemoveButtons(){
    document.querySelectorAll('.remove-row').forEach(function(btn){
      btn.onclick = function(){
        const allRows = document.querySelectorAll('.student-row');
        if(allRows.length <= 1){
          alert('Minimal harus ada 1 form siswa.');
          return;
        }

        btn.closest('.student-row').remove();
      };
    });
  }

  function fillEditModal(data){
    document.getElementById('editStudentId').value = data.id;
    document.getElementById('editName').value = data.name;
    document.getElementById('editNis').value = data.nis;
    document.getElementById('editToken').value = data.token;
    document.getElementById('editPassword').value = '';

    const classSelect = document.getElementById('editClassId');
    if(classSelect){
      classSelect.value = data.classId;
    }

    openModal(editModal);
  }

  function updateSelectionUI(){
    const checked = document.querySelectorAll('.row-check:checked');
    selectedCount.textContent = checked.length;

    if(checked.length > 0){
      actionBar.classList.add('show');
    }else{
      actionBar.classList.remove('show');
      actionMenu.classList.remove('show');
    }
  }

  if(openBtn) openBtn.addEventListener('click', function(){ openModal(addModal); });
  if(closeBtn) closeBtn.addEventListener('click', function(){ closeModal(addModal); });
  if(cancelBtn) cancelBtn.addEventListener('click', function(){ closeModal(addModal); });

  if(closeEditBtn) closeEditBtn.addEventListener('click', function(){ closeModal(editModal); });
  if(cancelEditBtn) cancelEditBtn.addEventListener('click', function(){ closeModal(editModal); });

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

  if(addMore){
    addMore.addEventListener('click', function(){
      const clone = template.content.cloneNode(true);
      rows.appendChild(clone);
      bindRemoveButtons();
    });
  }

  bindRemoveButtons();

  if(selectAll){
    selectAll.addEventListener('change', function(){
      rowChecks.forEach(function(ch){
        ch.checked = selectAll.checked;
      });

      updateSelectionUI();
    });
  }

  rowChecks.forEach(function(ch){
    ch.addEventListener('change', updateSelectionUI);
  });

  if(openActionMenu){
    openActionMenu.addEventListener('click', function(){
      actionMenu.classList.toggle('show');
    });
  }

  document.addEventListener('click', function(e){
    if(!e.target.closest('.action-menu-wrap')){
      actionMenu.classList.remove('show');
    }
  });

  document.querySelectorAll('.edit-row-btn').forEach(function(btn){
    btn.addEventListener('click', function(){
      fillEditModal({
        id: btn.dataset.id,
        classId: btn.dataset.classId,
        name: btn.dataset.name,
        nis: btn.dataset.nis,
        token: btn.dataset.token,
        password: btn.dataset.password
      });
    });
  });

  if(bulkEditBtn){
    bulkEditBtn.addEventListener('click', function(){
      const checked = document.querySelectorAll('.row-check:checked');

      if(checked.length === 0){
        alert('Pilih 1 data siswa dulu.');
        return;
      }

      if(checked.length > 1){
        alert('Edit hanya bisa dilakukan untuk 1 data. Kalau mau banyak, edit satu per satu.');
        return;
      }

      const ch = checked[0];

      fillEditModal({
        id: ch.dataset.id,
        classId: ch.dataset.classId,
        name: ch.dataset.name,
        nis: ch.dataset.nis,
        token: ch.dataset.token,
        password: ch.dataset.password
      });

      actionMenu.classList.remove('show');
    });
  }

  <?php if($modalShouldOpen): ?>
    openModal(addModal);
  <?php endif; ?>
});
</script>

<?php include '../includes/footer.php'; ?>