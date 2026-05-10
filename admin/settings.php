<?php
session_start();

require_once '../config/database.php';
require_once '../includes/functions.php';

admin_required();
ensure_runtime_schema($conn);

$msg = '';
$err = '';

$isSuperadmin = admin_role() === 'superadmin';

$selected = $isSuperadmin
  ? ($_GET['class_id'] ?? 'global')
  : (int)admin_class_id();

$class_id_for_setting = ($selected === 'global') ? null : (int)$selected;

$settings = ensure_settings($conn, $class_id_for_setting);

/*
|--------------------------------------------------------------------------
| Logo sekolah selalu ikut setting GLOBAL/UTAMA
|--------------------------------------------------------------------------
*/
$globalSettings = ensure_settings($conn, null);
$displaySettings = $settings;
$displaySettings['school_logo'] = $globalSettings['school_logo'] ?? ($globalSettings['logo'] ?? null);
$displaySettings['logo'] = $globalSettings['logo'] ?? ($globalSettings['school_logo'] ?? null);

function settings_redirect_url($selected, $isSuperadmin) {
  if ($isSuperadmin) {
    return 'settings.php?class_id=' . urlencode((string)$selected);
  }

  return 'settings.php';
}

/*
|--------------------------------------------------------------------------
| HAPUS LOGO SEKOLAH
| Hanya superadmin + target Global/Utama
|--------------------------------------------------------------------------
*/
if (isset($_POST['delete_school_logo'])) {
  if (!$isSuperadmin || ($_POST['class_id'] ?? 'global') !== 'global') {
    $err = 'Akses ditolak. Logo sekolah hanya dapat dihapus dari setting Global / Utama.';
  } else {
    $global = ensure_settings($conn, null);

    if (!empty($global['school_logo'])) {
      delete_public_file($global['school_logo']);
    }

    if (!empty($global['logo']) && $global['logo'] !== ($global['school_logo'] ?? '')) {
      delete_public_file($global['logo']);
    }

    $id = (int)$global['id'];

    mysqli_query($conn, "UPDATE settings SET school_logo = NULL, logo = NULL WHERE id = $id");

    redirect('settings.php?class_id=global');
  }
}

/*
|--------------------------------------------------------------------------
| HAPUS LOGO KELAS
|--------------------------------------------------------------------------
*/
if (isset($_POST['delete_class_logo'])) {
  if (!empty($settings['class_logo'])) {
    delete_public_file($settings['class_logo']);
  }

  $id = (int)$settings['id'];

  mysqli_query($conn, "UPDATE settings SET class_logo = NULL WHERE id = $id");

  redirect(settings_redirect_url($selected, $isSuperadmin));
}

/*
|--------------------------------------------------------------------------
| SIMPAN SETTING
|--------------------------------------------------------------------------
*/
if (isset($_POST['save'])) {
  try {
    $class_id = $isSuperadmin
      ? (($_POST['class_id'] ?? 'global') === 'global' ? null : (int)$_POST['class_id'])
      : (int)admin_class_id();

    $set = ensure_settings($conn, $class_id);
    $id = (int)$set['id'];

    $enabled = isset($_POST['voting_enabled']) ? 1 : 0;
    $pub = isset($_POST['result_published']) ? 1 : 0;
    $start = !empty($_POST['voting_start_at']) ? $_POST['voting_start_at'] : null;
    $end = !empty($_POST['voting_end_at']) ? $_POST['voting_end_at'] : null;
    $agree = trim($_POST['agreement_text'] ?? '');

    if ($isSuperadmin) {
      $school = trim($_POST['school_name'] ?? '');
      $title = trim($_POST['election_title'] ?? '');
    } else {
      $school = $set['school_name'] ?? '';
      $title = $set['election_title'] ?? '';
    }

    /*
    |--------------------------------------------------------------------------
    | Logo sekolah selalu disimpan di GLOBAL/UTAMA
    |--------------------------------------------------------------------------
    */
    $global = ensure_settings($conn, null);
    $globalId = (int)$global['id'];
    $schoolLogo = $global['school_logo'] ?? ($global['logo'] ?? null);

    /*
    |--------------------------------------------------------------------------
    | Logo kelas tetap mengikuti setting kelas masing-masing
    |--------------------------------------------------------------------------
    */
    $classLogo = $set['class_logo'] ?? null;

    /*
    |--------------------------------------------------------------------------
    | Upload logo sekolah hanya superadmin + target global
    |--------------------------------------------------------------------------
    */
    if ($isSuperadmin && ($_POST['class_id'] ?? 'global') === 'global') {
      $newSchoolLogo = upload_image_file('school_logo', 'uploads');

      if ($newSchoolLogo) {
        if (!empty($schoolLogo)) {
          delete_public_file($schoolLogo);
        }

        $schoolLogo = $newSchoolLogo;

        mysqli_query(
          $conn,
          "UPDATE settings SET school_logo='" . mysqli_real_escape_string($conn, $schoolLogo) . "', logo='" . mysqli_real_escape_string($conn, $schoolLogo) . "' WHERE id=$globalId"
        );
      }
    }

    /*
    |--------------------------------------------------------------------------
    | Upload logo kelas boleh superadmin/admin kelas sesuai scope
    |--------------------------------------------------------------------------
    */
    $newClassLogo = upload_image_file('class_logo', 'uploads');

    if ($newClassLogo) {
      if (!empty($classLogo)) {
        delete_public_file($classLogo);
      }

      $classLogo = $newClassLogo;
    }

    /*
    |--------------------------------------------------------------------------
    | Update setting target
    | NOTE:
    | - school_logo/logo di target kelas tetap diisi logo global agar kompatibel
    | - perubahan fisik logo sekolah cuma terjadi di global
    |--------------------------------------------------------------------------
    */
    $st = mysqli_prepare(
      $conn,
      'UPDATE settings
       SET voting_enabled=?,
           result_published=?,
           voting_start_at=?,
           voting_end_at=?,
           school_name=?,
           election_title=?,
           agreement_text=?,
           school_logo=?,
           class_logo=?,
           logo=?
       WHERE id=?'
    );

    mysqli_stmt_bind_param(
      $st,
      'iissssssssi',
      $enabled,
      $pub,
      $start,
      $end,
      $school,
      $title,
      $agree,
      $schoolLogo,
      $classLogo,
      $schoolLogo,
      $id
    );

    mysqli_stmt_execute($st);

    $msg = 'Setting berhasil disimpan.';

    $selected = $isSuperadmin
      ? ($_POST['class_id'] ?? 'global')
      : (int)admin_class_id();

    $settings = ensure_settings(
      $conn,
      $selected === 'global' ? null : (int)$selected
    );

    $globalSettings = ensure_settings($conn, null);
    $displaySettings = $settings;
    $displaySettings['school_logo'] = $globalSettings['school_logo'] ?? ($globalSettings['logo'] ?? null);
    $displaySettings['logo'] = $globalSettings['logo'] ?? ($globalSettings['school_logo'] ?? null);

  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

$page_title = 'Setting Voting';
$asset_prefix = '../';

include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <div class="admin-heading-kicker">Konfigurasi Sistem</div>
    <h3 class="admin-heading-title">Setting Voting</h3>

    <?php if ($isSuperadmin): ?>
      <p class="admin-heading-desc">
        Superadmin dapat mengatur semua konfigurasi. Logo sekolah hanya diubah dari target <strong>Global / Utama</strong>.
      </p>
    <?php else: ?>
      <p class="admin-heading-desc">
        Admin kelas hanya dapat mengatur jadwal voting, publish hasil, teks pernyataan, dan logo kelas.
      </p>
    <?php endif; ?>
  </div>

  <a href="dashboard.php" class="btn btn-secondary">Dashboard</a>
</div>

<?php if($msg): ?>
  <div class="alert alert-success rounded-4"><?= e($msg) ?></div>
<?php endif; ?>

<?php if($err): ?>
  <div class="alert alert-danger rounded-4"><?= e($err) ?></div>
<?php endif; ?>

<div class="card p-4">
  <form method="post" enctype="multipart/form-data">

    <div class="row g-4">

      <?php if($isSuperadmin): ?>
        <div class="col-md-4">
          <label class="form-label fw-bold">Target Setting</label>

          <select class="form-select" name="class_id" onchange="location='?class_id='+this.value">
            <option value="global" <?= $selected === 'global' ? 'selected' : '' ?>>
              Global / Utama
            </option>

            <?php
            $cs = get_classes($conn);
            while($c = mysqli_fetch_assoc($cs)):
            ?>
              <option
                value="<?= (int)$c['id'] ?>"
                <?= (string)$selected === (string)$c['id'] ? 'selected' : '' ?>
              >
                <?= e($c['name']) ?>
              </option>
            <?php endwhile; ?>
          </select>

          <div class="form-text">
            Global dipakai halaman utama. Kelas dipakai untuk voting kelas tersebut.
          </div>
        </div>
      <?php else: ?>
        <input type="hidden" name="class_id" value="<?= (int)admin_class_id() ?>">
      <?php endif; ?>

      <div class="col-md-4">
        <label class="form-label fw-bold">Nama Sekolah</label>

        <input
          class="form-control"
          name="school_name"
          value="<?= e($settings['school_name'] ?? '') ?>"
          placeholder="Nama sekolah"
          <?= !$isSuperadmin ? 'readonly disabled' : '' ?>
        >

        <?php if(!$isSuperadmin): ?>
          <div class="form-text text-muted">
            Hanya superadmin yang dapat mengubah nama sekolah.
          </div>
        <?php endif; ?>
      </div>

      <div class="col-md-4">
        <label class="form-label fw-bold">Judul Pemilihan</label>

        <input
          class="form-control"
          name="election_title"
          value="<?= e($settings['election_title'] ?? '') ?>"
          placeholder="Pemilihan Ketua Kelas"
          <?= !$isSuperadmin ? 'readonly disabled' : '' ?>
        >

        <?php if(!$isSuperadmin): ?>
          <div class="form-text text-muted">
            Hanya superadmin yang dapat mengubah judul utama sistem.
          </div>
        <?php endif; ?>
      </div>

      <div class="col-md-6">
        <label class="form-label fw-bold">Mulai Voting</label>

        <input
          class="form-control"
          type="datetime-local"
          name="voting_start_at"
          value="<?= !empty($settings['voting_start_at']) ? date('Y-m-d\TH:i', strtotime($settings['voting_start_at'])) : '' ?>"
        >
      </div>

      <div class="col-md-6">
        <label class="form-label fw-bold">Selesai Voting</label>

        <input
          class="form-control"
          type="datetime-local"
          name="voting_end_at"
          value="<?= !empty($settings['voting_end_at']) ? date('Y-m-d\TH:i', strtotime($settings['voting_end_at'])) : '' ?>"
        >
      </div>

      <div class="col-md-6">
        <div class="p-3 rounded-4 border bg-light h-100">
          <label class="form-label fw-bold">Logo Sekolah</label>

          <div class="d-flex align-items-center gap-3 mb-3">
            <img
              src="<?= e(school_logo($displaySettings, '../')) ?>"
              alt="Logo Sekolah"
              class="rounded-4 bg-white p-2 shadow-sm"
              style="width:86px;height:86px;object-fit:contain"
            >

            <div class="small text-muted">
              Logo sekolah selalu mengikuti setting <strong>Global / Utama</strong>.
              <?php if(!$isSuperadmin): ?>
                <br><strong>Admin kelas tidak dapat mengubah logo sekolah.</strong>
              <?php endif; ?>
            </div>
          </div>

          <?php if($isSuperadmin && $selected === 'global'): ?>
            <input
              class="form-control"
              type="file"
              name="school_logo"
              accept="image/png,image/jpeg,image/webp,image/svg+xml"
            >

            <?php if(!empty($globalSettings['school_logo']) || !empty($globalSettings['logo'])): ?>
              <button
                class="btn btn-sm btn-outline-danger mt-2"
                name="delete_school_logo"
                type="submit"
                onclick="return confirm('Hapus logo sekolah global?')"
              >
                Hapus Logo Sekolah
              </button>
            <?php endif; ?>

          <?php elseif($isSuperadmin && $selected !== 'global'): ?>
            <input class="form-control" type="file" disabled>

            <div class="alert alert-info rounded-4 mt-2 mb-0 small">
              Untuk mengubah logo sekolah, pilih target setting
              <strong>Global / Utama</strong>.
            </div>

          <?php else: ?>
            <input class="form-control" type="file" disabled>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-md-6">
        <div class="p-3 rounded-4 border bg-light h-100">
          <label class="form-label fw-bold">
            Logo Kelas
            <span class="text-muted fw-normal">(opsional)</span>
          </label>

          <div class="d-flex align-items-center gap-3 mb-3">
            <img
              src="<?= e(class_logo($settings, '../')) ?>"
              alt="Logo Kelas"
              class="rounded-4 bg-white p-2 shadow-sm"
              style="width:86px;height:86px;object-fit:contain"
            >

            <div class="small text-muted">
              Kalau kosong, sistem otomatis memakai logo sekolah global.
            </div>
          </div>

          <input
            class="form-control"
            type="file"
            name="class_logo"
            accept="image/png,image/jpeg,image/webp,image/svg+xml"
          >

          <?php if(!empty($settings['class_logo'])): ?>
            <button
              class="btn btn-sm btn-outline-danger mt-2"
              name="delete_class_logo"
              type="submit"
              onclick="return confirm('Hapus logo kelas?')"
            >
              Hapus Logo Kelas
            </button>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-12">
        <label class="form-label fw-bold">Teks Pernyataan</label>

        <textarea
          class="form-control"
          rows="4"
          name="agreement_text"
          placeholder="Teks pernyataan sebelum siswa submit vote"
        ><?= e($settings['agreement_text'] ?? '') ?></textarea>
      </div>

      <div class="col-12">
        <div class="d-flex flex-wrap gap-4">

          <div class="form-check form-switch">
            <input
              class="form-check-input"
              type="checkbox"
              name="voting_enabled"
              <?= (int)($settings['voting_enabled'] ?? 0) ? 'checked' : '' ?>
            >

            <label class="form-check-label fw-bold">
              Voting aktif
            </label>
          </div>

          <div class="form-check form-switch">
            <input
              class="form-check-input"
              type="checkbox"
              name="result_published"
              <?= (int)($settings['result_published'] ?? 0) ? 'checked' : '' ?>
            >

            <label class="form-check-label fw-bold">
              Publish hasil
            </label>
          </div>

        </div>
      </div>

      <div class="col-12">
        <button class="btn btn-primary btn-lg" name="save">
          Simpan Setting
        </button>
      </div>

    </div>

  </form>
</div>

<?php include '../includes/footer.php'; ?>