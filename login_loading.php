<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

student_required();

$sid = (int)$_SESSION['student_id'];

$stmt = mysqli_prepare($conn, '
  SELECT s.*, c.name class_name
  FROM students s
  JOIN classes c ON c.id = s.class_id
  WHERE s.id = ?
  LIMIT 1
');
mysqli_stmt_bind_param($stmt, 'i', $sid);
mysqli_stmt_execute($stmt);
$student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$student) {
  clear_student_session();
  redirect('login.php?session_expired=1');
}

if ((int)$student['has_voted'] === 1) {
  $_SESSION['student_done_name'] = $student['name'];
  redirect('thanks.php');
}

$classSettings = ensure_settings($conn, (int)$student['class_id']);
$globalSettings = ensure_settings($conn, null);

$displaySettings = $classSettings;
$displaySettings['school_logo'] = $globalSettings['school_logo'] ?? ($globalSettings['logo'] ?? null);
$displaySettings['logo'] = $globalSettings['logo'] ?? ($globalSettings['school_logo'] ?? null);

$logo = class_logo($displaySettings, '');
$schoolName = $classSettings['school_name'] ?? ($globalSettings['school_name'] ?? 'Sekolah');
$electionTitle = $classSettings['election_title'] ?? ($globalSettings['election_title'] ?? 'Pemilihan Ketua Kelas');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Memuat Voting...</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    body {
      min-height: 100vh;
      margin: 0;
      overflow: hidden;
      font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      background:
        radial-gradient(circle at 15% 15%, rgba(13,110,253,.26), transparent 30%),
        radial-gradient(circle at 85% 20%, rgba(25,135,84,.18), transparent 28%),
        radial-gradient(circle at 50% 100%, rgba(111,66,193,.16), transparent 34%),
        linear-gradient(135deg, #eef4ff 0%, #f8fbff 45%, #eefdf5 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      color: #111827;
    }

    .blob {
      position: fixed;
      border-radius: 999px;
      filter: blur(12px);
      opacity: .65;
      animation: floatBlob 7s ease-in-out infinite alternate;
      z-index: 0;
    }

    .blob-1 { width: 220px; height: 220px; background: rgba(13,110,253,.22); top: 8%; left: -70px; }
    .blob-2 { width: 280px; height: 280px; background: rgba(25,135,84,.16); bottom: 6%; right: -90px; animation-delay: 1s; }
    .blob-3 { width: 180px; height: 180px; background: rgba(111,66,193,.15); top: 42%; right: 14%; animation-delay: 1.6s; }

    @keyframes floatBlob {
      from { transform: translate3d(0,0,0) scale(1); }
      to { transform: translate3d(28px,-28px,0) scale(1.08); }
    }

    .loading-card {
      position: relative;
      z-index: 2;
      width: min(720px, calc(100% - 36px));
      border: 1px solid rgba(255,255,255,.72);
      background: rgba(255,255,255,.84);
      backdrop-filter: blur(18px);
      border-radius: 38px;
      padding: 48px;
      text-align: center;
      box-shadow: 0 34px 90px rgba(15,23,42,.16);
      animation: cardIn .7s ease both;
      overflow: hidden;
    }

    .loading-card::before {
      content: "";
      position: absolute;
      width: 360px;
      height: 360px;
      border-radius: 999px;
      background: linear-gradient(135deg, rgba(13,110,253,.16), rgba(32,201,151,.12));
      top: -190px;
      right: -120px;
      z-index: 0;
    }

    .content { position: relative; z-index: 2; }

    .logo-ring {
      width: 150px;
      height: 150px;
      border-radius: 42px;
      display: grid;
      place-items: center;
      margin: 0 auto 26px;
      background: linear-gradient(135deg, #0d6efd, #20c997);
      box-shadow: 0 24px 70px rgba(13,110,253,.30);
      position: relative;
      animation: logoFloat 2.5s ease-in-out infinite;
    }

    .logo-ring::before {
      content: "";
      position: absolute;
      inset: -18px;
      border-radius: 50px;
      border: 2px dashed rgba(13,110,253,.32);
      animation: spin 14s linear infinite;
    }

    .logo-ring::after {
      content: "";
      position: absolute;
      inset: -36px;
      border-radius: 60px;
      background: rgba(13,110,253,.10);
      animation: pulse 2.2s ease-in-out infinite;
      z-index: -1;
    }

    .logo-ring img {
      width: 118px;
      height: 118px;
      object-fit: contain;
      background: rgba(255,255,255,.94);
      border-radius: 34px;
      padding: 12px;
      box-shadow: 0 14px 32px rgba(15,23,42,.18);
    }

    .welcome-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      border-radius: 999px;
      padding: 9px 15px;
      background: #eef4ff;
      color: #0d6efd;
      font-weight: 800;
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: .04em;
      margin-bottom: 16px;
    }

    h1 {
      font-size: clamp(32px, 5vw, 50px);
      line-height: 1.05;
      font-weight: 950;
      letter-spacing: -.05em;
      margin-bottom: 12px;
    }

    .gradient-text {
      background: linear-gradient(135deg, #0d6efd, #198754, #6f42c1);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    .desc {
      color: #64748b;
      font-size: 18px;
      line-height: 1.7;
      margin-bottom: 30px;
    }

    .progress-wrap {
      height: 12px;
      border-radius: 999px;
      background: #e8eef8;
      overflow: hidden;
      box-shadow: inset 0 0 0 1px rgba(255,255,255,.8);
    }

    .progress-bar-custom {
      height: 100%;
      width: 0%;
      border-radius: 999px;
      background: linear-gradient(135deg, #0d6efd, #20c997);
      animation: loadBar 2.2s ease forwards;
    }

    .dots span {
      display: inline-block;
      animation: dotBlink 1.2s infinite;
      font-weight: 900;
    }
    .dots span:nth-child(2) { animation-delay: .18s; }
    .dots span:nth-child(3) { animation-delay: .36s; }

    @keyframes cardIn { from { opacity: 0; transform: translateY(26px) scale(.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
    @keyframes logoFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-10px); } }
    @keyframes spin { to { transform: rotate(360deg); } }
    @keyframes pulse { 0%, 100% { transform: scale(.92); opacity: .45; } 50% { transform: scale(1.12); opacity: .85; } }
    @keyframes loadBar { from { width: 0%; } to { width: 100%; } }
    @keyframes dotBlink { 0%, 80%, 100% { opacity: .25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-2px); } }

    @media (max-width: 576px) {
      body { overflow-y: auto; }
      .loading-card { padding: 34px 24px; border-radius: 30px; }
      .logo-ring { width: 124px; height: 124px; border-radius: 34px; }
      .logo-ring img { width: 96px; height: 96px; border-radius: 26px; }
    }
  </style>
</head>
<body>
  <div class="blob blob-1"></div>
  <div class="blob blob-2"></div>
  <div class="blob blob-3"></div>

  <main class="loading-card">
    <div class="content">
      <div class="logo-ring">
        <img src="<?= e($logo) ?>" alt="Logo Kelas">
      </div>

      <div class="welcome-badge">✨ Login berhasil</div>

      <h1>
        Selamat datang,<br>
        <span class="gradient-text"><?= e($student['name']) ?></span>
      </h1>

      <p class="desc">
        <?= e($student['class_name']) ?> · <?= e($electionTitle) ?><br>
        Memuat halaman voting<span class="dots"><span>.</span><span>.</span><span>.</span></span>
      </p>

      <div class="progress-wrap mb-3">
        <div class="progress-bar-custom"></div>
      </div>

      <div class="small text-muted">
        Sistem sedang menyiapkan kandidat sesuai kelas kamu.
      </div>
    </div>
  </main>

  <script>
    setTimeout(function(){
      window.location.href = 'vote.php';
    }, 2300);
  </script>
</body>
</html>
