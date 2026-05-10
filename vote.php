<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

student_required();

$sid = (int)$_SESSION['student_id'];

$st = mysqli_prepare($conn, '
  SELECT s.*, c.name class_name
  FROM students s
  JOIN classes c ON c.id = s.class_id
  WHERE s.id = ?
  LIMIT 1
');

mysqli_stmt_bind_param($st, 'i', $sid);
mysqli_stmt_execute($st);

$student = mysqli_fetch_assoc(mysqli_stmt_get_result($st));

if (!$student || (int)$student['has_voted']) {
  redirect('thanks.php');
}

$settings = ensure_settings($conn, (int)$student['class_id']);
$status = voting_status($settings);

$page_title = 'Form Voting';
include 'includes/header.php';
?>

<style>
.candidate{
  background:#fff;
  border:2px solid #e5e7eb;
  border-radius:28px;
  padding:28px;
  transition:.25s ease;
  cursor:pointer;
  position:relative;
  overflow:hidden;
  height:100%;
}

.candidate:hover{
  transform:translateY(-4px);
  border-color:#2563eb;
  box-shadow:0 20px 40px rgba(37,99,235,.15);
}

.candidate.selected{
  border-color:#2563eb;
  background:linear-gradient(135deg,#eff6ff,#ffffff);
  box-shadow:0 25px 50px rgba(37,99,235,.18);
}

.vote-radio{
  position:absolute;
  opacity:0;
}

.num-badge{
  width:56px;
  height:56px;
  border-radius:18px;
  background:#eff6ff;
  color:#1d4ed8;
  font-weight:800;
  display:flex;
  align-items:center;
  justify-content:center;
  font-size:24px;
}

.custom-modal{
  position:fixed;
  inset:0;
  z-index:999999;
  display:none;
  align-items:center;
  justify-content:center;
  padding:20px;
}

.custom-modal.show{
  display:flex;
}

.custom-modal-backdrop{
  position:absolute;
  inset:0;
  background:rgba(15,23,42,.6);
  backdrop-filter:blur(8px);
}

.custom-modal-box{
  position:relative;
  width:100%;
  max-width:560px;
  background:#fff;
  border-radius:32px;
  padding:32px;
  z-index:2;
  box-shadow:0 30px 80px rgba(15,23,42,.25);
  animation:modalShow .2s ease-out;
}

@keyframes modalShow{
  from{
    opacity:0;
    transform:translateY(20px) scale(.96);
  }
  to{
    opacity:1;
    transform:translateY(0) scale(1);
  }
}

.custom-modal-close{
  position:absolute;
  top:18px;
  right:22px;
  border:0;
  background:transparent;
  font-size:34px;
  color:#64748b;
  cursor:pointer;
}

.custom-modal-close:hover{
  color:#111827;
}

body.modal-custom-open{
  overflow:hidden;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="fw-bold mb-1">Form Voting Ketua Kelas</h1>

    <div class="text-muted fs-5">
      <?= e($student['name']) ?>
      ·
      <?= e($student['class_name']) ?>
      ·
      <code><?= e($student['token']) ?></code>
    </div>
  </div>

  <a class="btn btn-outline-danger rounded-pill px-4 py-2 fw-bold" href="logout.php">
    Logout
  </a>
</div>

<?php if (!$status['open']): ?>

  <div class="alert alert-warning rounded-4 p-4">
    <?= e($status['message']) ?>
  </div>

<?php else: ?>

<form method="post" action="submit_vote.php" id="voteForm">

  <div class="row g-4">

    <?php
    $res = mysqli_query(
      $conn,
      'SELECT * FROM candidates
       WHERE class_id='.(int)$student['class_id'].'
       ORDER BY number_order ASC, id ASC'
    );

    $candidateCount = mysqli_num_rows($res);

    while($c = mysqli_fetch_assoc($res)):
    ?>

    <div class="col-md-6 col-xl-4">

      <div class="form-check p-0 h-100 position-relative">

        <input
          class="vote-radio"
          type="radio"
          name="candidate_id"
          id="cand<?= (int)$c['id'] ?>"
          value="<?= (int)$c['id'] ?>"
          data-candidate="<?= e($c['number_order'].' · '.$c['name']) ?>"
        >

        <label class="w-100 h-100" for="cand<?= (int)$c['id'] ?>">

          <div class="candidate">

            <div class="d-flex justify-content-between align-items-start mb-4">

              <div class="num-badge">
                <?= e($c['number_order']) ?>
              </div>

              <!-- <div class="text-primary fs-3 fw-bold">
                ✓
              </div> -->

            </div>

            <h2 class="fw-bold mb-3">
              <?= e($c['name']) ?>
            </h2>

            <?php if (!empty($c['slogan'])): ?>
              <div class="text-primary fw-bold fs-5 mb-4">
                <?= e($c['slogan']) ?>
              </div>
            <?php endif; ?>

            <div class="small text-muted">

              <strong class="text-dark">Visi:</strong>
              <br>

              <?= nl2br(e($c['vision'] ?: '-')) ?>

            </div>

            <hr>

            <div class="small text-muted">

              <strong class="text-dark">Misi:</strong>
              <br>

              <?= nl2br(e($c['mission'] ?: '-')) ?>

            </div>

          </div>

        </label>

      </div>

    </div>

    <?php endwhile; ?>

  </div>

  <?php if ($candidateCount === 0): ?>

    <div class="alert alert-warning rounded-4 mt-4">
      Belum ada kandidat untuk kelas kamu.
    </div>

  <?php else: ?>

    <div class="card border-0 shadow-sm rounded-5 p-4 mt-4">

      <div class="form-check">

        <input
          class="form-check-input"
          type="checkbox"
          name="agreement"
          id="agree"
        >

        <label class="form-check-label" for="agree">

          <?= e(
            $settings['agreement_text']
            ?: 'Saya menyatakan memilih secara sadar tanpa paksaan.'
          ) ?>

        </label>

      </div>

    </div>

    <button
      type="button"
      id="openConfirm"
      class="btn btn-primary btn-lg w-100 rounded-4 py-3 fw-bold mt-4"
    >
      Kirim Suara
    </button>

  <?php endif; ?>

</form>

<div id="confirmModal" class="custom-modal">

  <div class="custom-modal-backdrop"></div>

  <div class="custom-modal-box">

    <button
      type="button"
      class="custom-modal-close"
      id="closeModal"
    >
      ×
    </button>

    <div class="small text-primary fw-bold text-uppercase mb-2">
      Konfirmasi Pilihan
    </div>

    <h2 class="fw-bold mb-3">
      Yakin ingin mengirim suara?
    </h2>

    <p class="text-muted mb-4">
      Pastikan pilihan kamu sudah benar.
      Setelah dikirim, suara tidak bisa diubah.
    </p>

    <div
      class="alert alert-primary rounded-4 mb-4 fw-bold"
      id="choiceText"
    ></div>

    <div class="d-flex justify-content-end gap-2">

      <button
        type="button"
        class="btn btn-outline-secondary rounded-pill px-4"
        id="cancelModal"
      >
        Cek Lagi
      </button>

      <button
        type="button"
        class="btn btn-primary rounded-pill px-4 fw-bold"
        id="submitFinal"
      >
        Ya, Kirim
      </button>

    </div>

  </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function(){

  const voteForm = document.getElementById('voteForm');
  const openConfirm = document.getElementById('openConfirm');
  const submitFinal = document.getElementById('submitFinal');

  const confirmModal = document.getElementById('confirmModal');
  const closeModal = document.getElementById('closeModal');
  const cancelModal = document.getElementById('cancelModal');

  const choiceText = document.getElementById('choiceText');
  const agree = document.getElementById('agree');

  function showModal(){
    confirmModal.classList.add('show');
    document.body.classList.add('modal-custom-open');
  }

  function hideModal(){
    confirmModal.classList.remove('show');
    document.body.classList.remove('modal-custom-open');
  }

  document.querySelectorAll('.vote-radio').forEach(function(radio){

    radio.addEventListener('change', function(){

      document.querySelectorAll('.candidate').forEach(function(card){
        card.classList.remove('selected');
      });

      const card = radio.closest('.form-check').querySelector('.candidate');

      if(card){
        card.classList.add('selected');
      }

    });

  });

  openConfirm.addEventListener('click', function(){

    const checked = document.querySelector('.vote-radio:checked');

    if(!checked){
      alert('Kamu belum memilih kandidat.');
      return;
    }

    if(!agree.checked){
      alert('Kamu wajib mencentang pernyataan persetujuan.');
      return;
    }

    choiceText.innerHTML =
      '<strong>' + checked.dataset.candidate + '</strong>';

    showModal();

  });

  closeModal.addEventListener('click', hideModal);
  cancelModal.addEventListener('click', hideModal);

  confirmModal.addEventListener('click', function(e){

    if(e.target.classList.contains('custom-modal-backdrop')){
      hideModal();
    }

  });

  document.addEventListener('keydown', function(e){

    if(e.key === 'Escape'){
      hideModal();
    }

  });

  submitFinal.addEventListener('click', function(){

    submitFinal.disabled = true;
    submitFinal.innerText = 'Menyimpan...';

    openConfirm.disabled = true;

    voteForm.submit();

  });

});
</script>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>