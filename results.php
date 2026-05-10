<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$global = ensure_settings($conn);
$page_title = 'Hasil Voting';
include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h3 class="fw-bold mb-1">Hasil Voting Ketua Kelas</h3>
    <div class="text-muted small">Hasil hanya tampil jika sudah dipublikasikan oleh admin kelas atau superadmin.</div>
  </div>
  <a class="btn btn-outline-primary" href="index.php">Beranda</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php
$classes = get_classes($conn);
$publishedCount = 0;
while ($cl = mysqli_fetch_assoc($classes)):
  $set = ensure_settings($conn, (int)$cl['id']);
?>
  <?php if ((int)$set['result_published'] !== 1): ?>
    <div class="card p-4 mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <div class="badge bg-warning-subtle text-warning mb-2">Belum Dipublish</div>
          <h4 class="fw-bold mb-1"><?= e($cl['name']) ?></h4>
          <p class="text-muted mb-0">Hasil voting kelas ini belum dipublikasikan oleh admin.</p>
        </div>
        <div style="font-size:42px">🔒</div>
      </div>
    </div>
    <?php continue; ?>
  <?php endif; ?>

  <?php
  $publishedCount++;
  $labels = [];
  $data = [];
  $rows = [];
  $winner = null;
  $res = mysqli_query($conn, 'SELECT ca.name, ca.number_order, COUNT(v.id) total FROM candidates ca LEFT JOIN votes v ON v.candidate_id = ca.id WHERE ca.class_id=' . (int)$cl['id'] . ' GROUP BY ca.id ORDER BY ca.number_order ASC');
  while ($r = mysqli_fetch_assoc($res)) {
    $r['total'] = (int)$r['total'];
    $rows[] = $r;
    $labels[] = $r['number_order'] . '. ' . $r['name'];
    $data[] = $r['total'];
    if (!$winner || $r['total'] > $winner['total']) $winner = $r;
  }
  $total = array_sum($data);
  ?>

  <div class="card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <div>
        <div class="badge bg-success-subtle text-success mb-2">Sudah Dipublish</div>
        <h4 class="fw-bold mb-1"><?= e($cl['name']) ?></h4>
        <p class="text-muted mb-0">Total suara: <strong><?= $total ?></strong></p>
      </div>
      <?php if ($winner && $winner['total'] > 0): ?>
        <span class="winner">🏆 <?= e($winner['name']) ?> · <?= $winner['total'] ?> suara</span>
      <?php else: ?>
        <span class="winner">Belum ada suara</span>
      <?php endif; ?>
    </div>

    <div class="chart-box mb-3"><canvas id="chart<?= (int)$cl['id'] ?>"></canvas></div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>No</th><th>Kandidat</th><th class="text-end">Suara</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><span class="num-badge" style="width:36px;height:36px;border-radius:12px"><?= e($r['number_order']) ?></span></td>
              <td class="fw-semibold"><?= e($r['name']) ?></td>
              <td class="text-end"><strong><?= (int)$r['total'] ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function(){
    const ctx = document.getElementById('chart<?= (int)$cl['id'] ?>');
    if (ctx && typeof Chart !== 'undefined') {
      new Chart(ctx, {
        type: 'bar',
        data: { labels: <?= json_encode($labels) ?>, datasets: [{ data: <?= json_encode($data) ?>, label: 'Suara', borderRadius: 12 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
      });
    }
  });
  </script>
<?php endwhile; ?>

<?php if ($publishedCount === 0): ?>
  <div class="card p-4 text-center">
    <div style="font-size:52px">📢</div>
    <h4 class="fw-bold mt-2">Belum ada hasil yang dipublikasikan</h4>
    <p class="text-muted mb-0">Silakan cek kembali setelah admin mempublish hasil voting.</p>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
