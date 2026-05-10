<?php
session_start();

require_once '../config/database.php';
require_once '../includes/functions.php';

admin_required();
ensure_runtime_schema($conn);

$msg = '';
$where = class_scope_sql();

$oldRows = [];
$modalShouldOpen = false;

if (isset($_POST['bulk_add'])) {
  $modalShouldOpen = true;

  $class_id = admin_role() === 'superadmin'
    ? (int)($_POST['class_id'] ?? 0)
    : (int)admin_class_id();

  $numbers = $_POST['number_order'] ?? [];
  $names = $_POST['name'] ?? [];
  $nisList = $_POST['nis'] ?? [];
  $slogans = $_POST['slogan'] ?? [];
  $visions = $_POST['vision'] ?? [];
  $missions = $_POST['mission'] ?? [];

  $inserted = 0;

  if ($class_id <= 0) {
    $msg = 'Kelas wajib dipilih.';
  } else {
    mysqli_begin_transaction($conn);

    try {
      for ($i = 0; $i < count($names); $i++) {
        $name = trim($names[$i] ?? '');
        $nis = trim($nisList[$i] ?? '');
        $slogan = trim($slogans[$i] ?? '');
        $vision = trim($visions[$i] ?? '');
        $mission = trim($missions[$i] ?? '');
        $number_order = (int)($numbers[$i] ?? 0);

        if ($name === '' && $nis === '' && $slogan === '' && $vision === '' && $mission === '') {
          continue;
        }

        $row = [
          'number_order' => $number_order > 0 ? $number_order : $i + 1,
          'name' => $name,
          'nis' => $nis,
          'slogan' => $slogan,
          'vision' => $vision,
          'mission' => $mission,
          'error' => ''
        ];

        if ($name === '') {
          $row['error'] = 'Nama kandidat wajib diisi.';
          $oldRows[] = $row;
          continue;
        }

        if ($number_order <= 0) {
          $number_order = $i + 1;
        }

        $check = mysqli_prepare(
          $conn,
          'SELECT id, name FROM candidates WHERE class_id=? AND (number_order=? OR (nis=? AND nis!="")) LIMIT 1'
        );
        mysqli_stmt_bind_param($check, 'iis', $class_id, $number_order, $nis);
        mysqli_stmt_execute($check);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

        if ($exists) {
          $row['error'] = 'No urut atau NIS sudah dipakai oleh kandidat: '.$exists['name'];
          $oldRows[] = $row;
          continue;
        }

        $stmt = mysqli_prepare(
          $conn,
          'INSERT INTO candidates (class_id, number_order, name, nis, slogan, vision, mission)
           VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        mysqli_stmt_bind_param($stmt, 'iisssss', $class_id, $number_order, $name, $nis, $slogan, $vision, $mission);

        if (!mysqli_stmt_execute($stmt)) {
          $row['error'] = 'Gagal simpan: '.mysqli_error($conn);
          $oldRows[] = $row;
          continue;
        }

        $inserted++;
      }

      mysqli_commit($conn);

      if ($inserted > 0 && empty($oldRows)) {
        $modalShouldOpen = false;
        $msg = "Berhasil menambahkan $inserted kandidat.";
      } elseif ($inserted > 0 && !empty($oldRows)) {
        $msg = "Berhasil menambahkan $inserted kandidat. Beberapa data gagal, cek baris merah.";
      } else {
        $msg = 'Tidak ada kandidat yang berhasil ditambahkan. Cek baris merah.';
      }
    } catch (Exception $e) {
      mysqli_rollback($conn);
      $msg = 'Gagal menambahkan kandidat: ' . $e->getMessage();
    }
  }
}

if (isset($_POST['edit_candidate'])) {
  $id = (int)($_POST['candidate_id'] ?? 0);

  $class_id = admin_role() === 'superadmin'
    ? (int)($_POST['edit_class_id'] ?? 0)
    : (int)admin_class_id();

  $number_order = (int)($_POST['edit_number_order'] ?? 0);
  $name = trim($_POST['edit_name'] ?? '');
  $nis = trim($_POST['edit_nis'] ?? '');
  $slogan = trim($_POST['edit_slogan'] ?? '');
  $vision = trim($_POST['edit_vision'] ?? '');
  $mission = trim($_POST['edit_mission'] ?? '');

  if ($id <= 0 || $class_id <= 0 || $number_order <= 0 || $name === '') {
    $msg = 'Data edit kandidat tidak lengkap.';
  } else {
    $scope = mysqli_prepare($conn, "SELECT id FROM candidates WHERE id=? AND $where LIMIT 1");
    mysqli_stmt_bind_param($scope, 'i', $id);
    mysqli_stmt_execute($scope);
    $allowed = mysqli_fetch_assoc(mysqli_stmt_get_result($scope));

    if (!$allowed) {
      $msg = 'Kandidat tidak ditemukan atau tidak bisa diakses.';
    } else {
      $check = mysqli_prepare(
        $conn,
        'SELECT id, name FROM candidates WHERE id != ? AND class_id=? AND (number_order=? OR (nis=? AND nis!="")) LIMIT 1'
      );
      mysqli_stmt_bind_param($check, 'iiis', $id, $class_id, $number_order, $nis);
      mysqli_stmt_execute($check);
      $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

      if ($exists) {
        $msg = 'Gagal edit. No urut atau NIS sudah dipakai oleh kandidat: '.$exists['name'];
      } else {
        $stmt = mysqli_prepare(
          $conn,
          'UPDATE candidates
           SET class_id=?, number_order=?, name=?, nis=?, slogan=?, vision=?, mission=?
           WHERE id=?'
        );

        mysqli_stmt_bind_param($stmt, 'iisssssi', $class_id, $number_order, $name, $nis, $slogan, $vision, $mission, $id);

        $msg = mysqli_stmt_execute($stmt)
          ? 'Data kandidat berhasil diperbarui.'
          : 'Gagal edit kandidat: '.mysqli_error($conn);
      }
    }
  }
}

if (isset($_POST['bulk_delete'])) {
  $ids = $_POST['selected_ids'] ?? [];
  $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));

  if (empty($ids)) {
    $msg = 'Pilih minimal 1 kandidat terlebih dahulu.';
  } else {
    $idList = implode(',', $ids);

    $res = mysqli_query($conn, "
      SELECT ca.id
      FROM candidates ca
      WHERE ca.id IN ($idList)
      AND $where
    ");

    $allowedIds = [];

    while ($r = mysqli_fetch_assoc($res)) {
      $allowedIds[] = (int)$r['id'];
    }

    if (empty($allowedIds)) {
      $msg = 'Tidak ada kandidat yang bisa dihapus.';
    } else {
      $allowedList = implode(',', $allowedIds);
      mysqli_query($conn, "DELETE FROM candidates WHERE id IN ($allowedList)");
      $msg = 'Berhasil menghapus '.count($allowedIds).' kandidat.';
    }
  }
}

if (isset($_GET['delete'])) {
  $id = (int)$_GET['delete'];

  $res = mysqli_query($conn, "
    SELECT ca.id
    FROM candidates ca
    WHERE ca.id=$id
    AND $where
    LIMIT 1
  ");

  $allowed = mysqli_fetch_assoc($res);

  if ($allowed) {
    mysqli_query($conn, "DELETE FROM candidates WHERE id=$id");
  }

  redirect('candidates.php');
}

if (empty($oldRows)) {
  for ($i = 1; $i <= 4; $i++) {
    $oldRows[] = [
      'number_order' => $i,
      'name' => '',
      'nis' => '',
      'slogan' => '',
      'vision' => '',
      'mission' => '',
      'error' => ''
    ];
  }
}

$page_title = 'Kelola Kandidat';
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
  width: min(1200px, 100%);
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

.candidate-row {
  background: #f8fafc;
  border: 1px solid #e5e7eb;
  border-radius: 22px;
  padding: 18px;
  margin-bottom: 14px;
  position: relative;
}

.candidate-row.has-error {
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
  min-width: 220px;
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

.num-pill {
  width: 38px;
  height: 38px;
  border-radius: 14px;
  display: inline-flex;
  justify-content: center;
  align-items: center;
  background: #eef4ff;
  color: #0d6efd;
  font-weight: 900;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h2 class="fw-bold mb-1">Kelola Kandidat</h2>
    <div class="text-muted">Tambah, edit, dan hapus kandidat ketua kelas.</div>
  </div>

  <div class="d-flex gap-2 flex-wrap">
    <button class="btn btn-primary fw-bold" type="button" id="openAddModal">
      + Tambah Kandidat
    </button>

    <a href="dashboard.php" class="btn btn-secondary fw-bold">
      Dashboard
    </a>
  </div>
</div>

<?php if ($msg): ?>
  <div class="alert alert-info rounded-4"><?= e($msg) ?></div>
<?php endif; ?>

<form method="post" id="bulkActionForm">
  <div class="card border-0 shadow-sm rounded-5 p-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div>
        <h5 class="fw-bold mb-1">Daftar Kandidat</h5>
        <div class="text-muted small">Mode tabel ringkas dengan edit dan hapus massal.</div>
      </div>

      <div class="table-action-bar align-items-center gap-2" id="tableActionBar">
        <span class="fw-bold">
          <span id="selectedCount">0</span> kandidat dipilih
        </span>

        <div class="action-menu-wrap">
          <button class="btn btn-light border fw-bold" type="button" id="openActionMenu">
            ⋯
          </button>

          <div class="action-menu" id="actionMenu">
            <button type="button" id="bulkEditBtn">✏️ Edit kandidat dipilih</button>
            <button
              type="submit"
              name="bulk_delete"
              value="1"
              class="text-danger"
              onclick="return confirm('Hapus semua kandidat yang dipilih?')"
            >
              🗑️ Hapus kandidat dipilih
            </button>
          </div>
        </div>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th style="width:40px;">
              <input type="checkbox" class="form-check-input" id="selectAll">
            </th>
            <th>No</th>
            <th>Kelas</th>
            <th>Nama Kandidat</th>
            <th>NIS</th>
            <th>Slogan</th>
            <th>Visi</th>
            <th>Misi</th>
            <th>Aksi</th>
          </tr>
        </thead>

        <tbody>
          <?php
          $res = mysqli_query($conn, "
            SELECT ca.*, cl.name class_name
            FROM candidates ca
            JOIN classes cl ON cl.id = ca.class_id
            WHERE $where
            ORDER BY cl.name, ca.number_order ASC, ca.id ASC
          ");

          while ($r = mysqli_fetch_assoc($res)):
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
                  data-number-order="<?= e($r['number_order']) ?>"
                  data-name="<?= e($r['name']) ?>"
                  data-nis="<?= e($r['nis']) ?>"
                  data-slogan="<?= e($r['slogan']) ?>"
                  data-vision="<?= e($r['vision']) ?>"
                  data-mission="<?= e($r['mission']) ?>"
                >
              </td>

              <td>
                <span class="num-pill"><?= e($r['number_order']) ?></span>
              </td>

              <td><?= e($r['class_name']) ?></td>

              <td class="fw-bold"><?= e($r['name']) ?></td>

              <td><?= e($r['nis'] ?: '-') ?></td>

              <td><?= e($r['slogan'] ?: '-') ?></td>

              <td class="small text-muted" style="max-width:220px">
                <?= nl2br(e($r['vision'] ?: '-')) ?>
              </td>

              <td class="small text-muted" style="max-width:240px">
                <?= nl2br(e($r['mission'] ?: '-')) ?>
              </td>

              <td>
                <button
                  type="button"
                  class="btn btn-sm btn-primary edit-row-btn"
                  data-id="<?= (int)$r['id'] ?>"
                  data-class-id="<?= (int)$r['class_id'] ?>"
                  data-number-order="<?= e($r['number_order']) ?>"
                  data-name="<?= e($r['name']) ?>"
                  data-nis="<?= e($r['nis']) ?>"
                  data-slogan="<?= e($r['slogan']) ?>"
                  data-vision="<?= e($r['vision']) ?>"
                  data-mission="<?= e($r['mission']) ?>"
                >
                  Edit
                </button>

                <a
                  class="btn btn-sm btn-danger"
                  onclick="return confirm('Hapus kandidat ini?')"
                  href="?delete=<?= (int)$r['id'] ?>"
                >
                  Hapus
                </a>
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
        <h3 class="fw-bold mb-1">Tambah Kandidat</h3>
        <div class="text-muted">Tambah banyak kandidat sekaligus. Slogan opsional.</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeAddModal">×</button>
    </div>

    <form method="post">
      <input type="hidden" name="bulk_add" value="1">

      <?php if (admin_role() === 'superadmin'): ?>
        <div class="mb-4">
          <label class="form-label fw-semibold">Kelas</label>
          <select class="form-select" name="class_id" required>
            <?php $cs = get_classes($conn); while ($c = mysqli_fetch_assoc($cs)): ?>
              <option value="<?= (int)$c['id'] ?>" <?= (isset($_POST['class_id']) && (int)$_POST['class_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                <?= e($c['name']) ?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>
      <?php endif; ?>

      <div id="candidateRows">
        <?php foreach ($oldRows as $row): ?>
          <div class="candidate-row <?= !empty($row['error']) ? 'has-error' : '' ?>">
            <button type="button" class="remove-row">×</button>

            <div class="row g-3">
              <div class="col-md-2">
                <label class="form-label">No Urut</label>
                <input class="form-control" type="number" name="number_order[]" value="<?= e($row['number_order']) ?>" min="1">
              </div>

              <div class="col-md-4">
                <label class="form-label">Nama Kandidat</label>
                <input class="form-control" name="name[]" placeholder="Nama kandidat" value="<?= e($row['name']) ?>">
              </div>

              <div class="col-md-3">
                <label class="form-label">NIS</label>
                <input class="form-control" name="nis[]" placeholder="NIS" value="<?= e($row['nis']) ?>">
              </div>

              <div class="col-md-3">
                <label class="form-label">Slogan <span class="text-muted">(opsional)</span></label>
                <input class="form-control" name="slogan[]" placeholder="Slogan opsional" value="<?= e($row['slogan']) ?>">
              </div>

              <div class="col-md-6">
                <label class="form-label">Visi</label>
                <textarea class="form-control" name="vision[]" rows="3" placeholder="Visi kandidat"><?= e($row['vision']) ?></textarea>
              </div>

              <div class="col-md-6">
                <label class="form-label">Misi / Program</label>
                <textarea class="form-control" name="mission[]" rows="3" placeholder="Misi atau program kerja"><?= e($row['mission']) ?></textarea>
              </div>
            </div>

            <?php if (!empty($row['error'])): ?>
              <div class="row-error-text"><?= e($row['error']) ?></div>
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

          <button class="btn btn-primary rounded-pill px-4 fw-bold" onclick="return confirm('Simpan kandidat yang sudah diisi?')">
            Simpan Kandidat
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<div id="editModal" class="custom-modal">
  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box" style="width:min(820px,100%);">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h3 class="fw-bold mb-1">Edit Kandidat</h3>
        <div class="text-muted">Ubah data kandidat yang dipilih</div>
      </div>

      <button type="button" class="custom-modal-close" id="closeEditModal">×</button>
    </div>

    <form method="post">
      <input type="hidden" name="edit_candidate" value="1">
      <input type="hidden" name="candidate_id" id="editCandidateId">

      <?php if (admin_role() === 'superadmin'): ?>
        <div class="mb-3">
          <label class="form-label fw-semibold">Kelas</label>
          <select class="form-select" name="edit_class_id" id="editClassId" required>
            <?php $cs = get_classes($conn); while ($c = mysqli_fetch_assoc($cs)): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label fw-semibold">No Urut</label>
          <input type="number" class="form-control" name="edit_number_order" id="editNumberOrder" min="1" required>
        </div>

        <div class="col-md-9">
          <label class="form-label fw-semibold">Nama Kandidat</label>
          <input type="text" class="form-control" name="edit_name" id="editName" required>
        </div>

        <div class="col-md-4">
          <label class="form-label fw-semibold">NIS</label>
          <input type="text" class="form-control" name="edit_nis" id="editNis">
        </div>

        <div class="col-md-8">
          <label class="form-label fw-semibold">Slogan <span class="text-muted">(opsional)</span></label>
          <input type="text" class="form-control" name="edit_slogan" id="editSlogan">
        </div>

        <div class="col-md-6">
          <label class="form-label fw-semibold">Visi</label>
          <textarea class="form-control" name="edit_vision" id="editVision" rows="4"></textarea>
        </div>

        <div class="col-md-6">
          <label class="form-label fw-semibold">Misi / Program</label>
          <textarea class="form-control" name="edit_mission" id="editMission" rows="4"></textarea>
        </div>
      </div>

      <div class="d-flex justify-content-end gap-2 mt-4">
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

<template id="candidateRowTemplate">
  <div class="candidate-row">
    <button type="button" class="remove-row">×</button>

    <div class="row g-3">
      <div class="col-md-2">
        <label class="form-label">No Urut</label>
        <input class="form-control number-input" type="number" name="number_order[]" value="" min="1">
      </div>

      <div class="col-md-4">
        <label class="form-label">Nama Kandidat</label>
        <input class="form-control" name="name[]" placeholder="Nama kandidat">
      </div>

      <div class="col-md-3">
        <label class="form-label">NIS</label>
        <input class="form-control" name="nis[]" placeholder="NIS">
      </div>

      <div class="col-md-3">
        <label class="form-label">Slogan <span class="text-muted">(opsional)</span></label>
        <input class="form-control" name="slogan[]" placeholder="Slogan opsional">
      </div>

      <div class="col-md-6">
        <label class="form-label">Visi</label>
        <textarea class="form-control" name="vision[]" rows="3" placeholder="Visi kandidat"></textarea>
      </div>

      <div class="col-md-6">
        <label class="form-label">Misi / Program</label>
        <textarea class="form-control" name="mission[]" rows="3" placeholder="Misi atau program kerja"></textarea>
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

  const rows = document.getElementById('candidateRows');
  const addMore = document.getElementById('addMoreRows');
  const template = document.getElementById('candidateRowTemplate');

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
        const allRows = document.querySelectorAll('.candidate-row');
        if(allRows.length <= 1){
          alert('Minimal harus ada 1 form kandidat.');
          return;
        }

        btn.closest('.candidate-row').remove();
      };
    });
  }

  function fillEditModal(data){
    document.getElementById('editCandidateId').value = data.id;
    document.getElementById('editNumberOrder').value = data.numberOrder;
    document.getElementById('editName').value = data.name;
    document.getElementById('editNis').value = data.nis;
    document.getElementById('editSlogan').value = data.slogan;
    document.getElementById('editVision').value = data.vision;
    document.getElementById('editMission').value = data.mission;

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
      const currentCount = document.querySelectorAll('.candidate-row').length;
      const numInput = clone.querySelector('.number-input');

      if(numInput){
        numInput.value = currentCount + 1;
      }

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
        numberOrder: btn.dataset.numberOrder,
        name: btn.dataset.name,
        nis: btn.dataset.nis,
        slogan: btn.dataset.slogan,
        vision: btn.dataset.vision,
        mission: btn.dataset.mission
      });
    });
  });

  if(bulkEditBtn){
    bulkEditBtn.addEventListener('click', function(){
      const checked = document.querySelectorAll('.row-check:checked');

      if(checked.length === 0){
        alert('Pilih 1 kandidat dulu.');
        return;
      }

      if(checked.length > 1){
        alert('Edit hanya bisa dilakukan untuk 1 kandidat. Kalau banyak, edit satu per satu.');
        return;
      }

      const ch = checked[0];

      fillEditModal({
        id: ch.dataset.id,
        classId: ch.dataset.classId,
        numberOrder: ch.dataset.numberOrder,
        name: ch.dataset.name,
        nis: ch.dataset.nis,
        slogan: ch.dataset.slogan,
        vision: ch.dataset.vision,
        mission: ch.dataset.mission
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