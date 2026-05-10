<?php
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect($url){ header('Location: '.$url); exit; }
function verify_password_compat($plain,$hash){ return md5($plain)===$hash || password_verify($plain,$hash); }
function random_password($len=8){ $c='ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'; $o=''; for($i=0;$i<$len;$i++) $o.=$c[random_int(0,strlen($c)-1)]; return $o; }

function table_exists($conn, $table){
  $table = mysqli_real_escape_string($conn, $table);
  $res = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
  return $res && mysqli_num_rows($res) > 0;
}
function column_exists($conn, $table, $column){
  $table = mysqli_real_escape_string($conn, $table);
  $column = mysqli_real_escape_string($conn, $column);
  $res = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
  return $res && mysqli_num_rows($res) > 0;
}
function add_column_if_missing($conn, $table, $column, $definition){
  if (table_exists($conn, $table) && !column_exists($conn, $table, $column)) {
    @mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$column` $definition");
  }
}

function next_student_token($conn,$prefix='S'){
  $prefixSafe = mysqli_real_escape_string($conn, $prefix);
  $res=mysqli_query($conn,"SELECT token FROM students WHERE token LIKE '$prefixSafe-%' ORDER BY id DESC LIMIT 1");
  $n=1; if($res && ($r=mysqli_fetch_assoc($res))){ $parts=explode('-',$r['token']); $n=((int)end($parts))+1; }
  return $prefix.'-'.str_pad($n,3,'0',STR_PAD_LEFT);
}

function ensure_runtime_schema($conn){
  add_column_if_missing($conn, 'settings', 'school_name', "VARCHAR(150) DEFAULT 'SMK Negeri 1 Bawang'");
  add_column_if_missing($conn, 'settings', 'election_title', "VARCHAR(150) DEFAULT 'Pemilihan Ketua Kelas'");
  add_column_if_missing($conn, 'settings', 'logo', "VARCHAR(255) NULL");
  add_column_if_missing($conn, 'settings', 'school_logo', "VARCHAR(255) NULL");
  add_column_if_missing($conn, 'settings', 'class_logo', "VARCHAR(255) NULL");
  add_column_if_missing($conn, 'settings', 'agreement_text', "TEXT NULL");
  add_column_if_missing($conn, 'admins', 'role', "VARCHAR(20) DEFAULT 'admin'");
  add_column_if_missing($conn, 'admins', 'class_id', "INT NULL");
  add_column_if_missing($conn, 'admins', 'plain_password', "VARCHAR(50) NULL");
  add_column_if_missing($conn, 'students', 'login_count', "INT DEFAULT 0");
  add_column_if_missing($conn, 'students', 'last_login_at', "DATETIME NULL");
  add_column_if_missing($conn, 'students', 'last_login_ip', "VARCHAR(45) NULL");
}

function ensure_settings($conn,$class_id=null){
  if(!table_exists($conn, 'settings')){
    http_response_code(500);
    die('Tabel settings belum ada. Import database.sql ke database pilketu terlebih dahulu.');
  }
  ensure_runtime_schema($conn);
  if($class_id){
    $st=mysqli_prepare($conn,'SELECT * FROM settings WHERE class_id=? LIMIT 1');
    mysqli_stmt_bind_param($st,'i',$class_id); mysqli_stmt_execute($st);
    $r=mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    if($r) return $r;
    mysqli_query($conn,"INSERT INTO settings (class_id) VALUES (".(int)$class_id.")");
  }
  $res=mysqli_query($conn,'SELECT * FROM settings ORDER BY id ASC LIMIT 1');
  $r=$res ? mysqli_fetch_assoc($res) : null;
  if(!$r){
    mysqli_query($conn,'INSERT INTO settings (class_id,voting_enabled,result_published) VALUES (NULL,0,0)');
    $res=mysqli_query($conn,'SELECT * FROM settings ORDER BY id ASC LIMIT 1');
    $r=mysqli_fetch_assoc($res);
  }
  return $r;
}

function public_path_exists($relative){
  if(empty($relative)) return false;
  return file_exists(__DIR__ . '/../' . ltrim($relative, '/'));
}
function school_logo($settings,$prefix=''){
  if(!empty($settings['school_logo'])) return $prefix.$settings['school_logo'];
  if(!empty($settings['logo'])) return $prefix.$settings['logo'];
  return $prefix.'assets/images/logo.svg';
}
function class_logo($settings,$prefix=''){
  if(!empty($settings['class_logo'])) return $prefix.$settings['class_logo'];
  return school_logo($settings,$prefix);
}
function current_logo($settings,$prefix=''){
  return school_logo($settings,$prefix);
}
function upload_image_file($field, $folder='uploads'){
  if(empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
  if($_FILES[$field]['error'] !== UPLOAD_ERR_OK) throw new Exception('Upload gagal untuk '.$field);
  $allowed = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/svg+xml'=>'svg'];
  $tmp = $_FILES[$field]['tmp_name'];
  $type = mime_content_type($tmp);
  if(!isset($allowed[$type])) throw new Exception('Format logo harus PNG, JPG, WEBP, atau SVG.');
  $dir = __DIR__ . '/../' . $folder;
  if(!is_dir($dir)) mkdir($dir, 0755, true);
  $name = $field . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$type];
  $dest = $dir . '/' . $name;
  if(!move_uploaded_file($tmp, $dest)) throw new Exception('Gagal menyimpan file logo.');
  return $folder . '/' . $name;
}
function delete_public_file($relative){
  if(!$relative) return;
  $full = __DIR__ . '/../' . ltrim($relative, '/');
  if(is_file($full) && strpos(realpath($full), realpath(__DIR__.'/..')) === 0) @unlink($full);
}

function clear_admin_session(){
  unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role'], $_SESSION['admin_class_id'], $_SESSION['admin_password_hash']);
}
function clear_student_session(){
  unset($_SESSION['student_id'], $_SESSION['student_name'], $_SESSION['student_class_id'], $_SESSION['student_class_name'], $_SESSION['student_password_hash']);
}
function admin_session_valid(){
  if(empty($_SESSION['admin_id'])) return false;
  global $conn;
  if(empty($conn)) return false;
  $id = (int)$_SESSION['admin_id'];
  $res = mysqli_query($conn, "SELECT id, name, role, class_id, password FROM admins WHERE id=$id LIMIT 1");
  $admin = $res ? mysqli_fetch_assoc($res) : null;
  if(!$admin) return false;
  if(!isset($_SESSION['admin_password_hash']) || !hash_equals((string)$admin['password'], (string)$_SESSION['admin_password_hash'])) return false;
  $_SESSION['admin_name'] = $admin['name'];
  $_SESSION['admin_role'] = $admin['role'];
  $_SESSION['admin_class_id'] = $admin['class_id'];
  return true;
}
function student_session_valid(){
  if(empty($_SESSION['student_id'])) return false;
  global $conn;
  if(empty($conn)) return false;
  $id = (int)$_SESSION['student_id'];
  $res = mysqli_query($conn, "SELECT s.*, c.name class_name FROM students s JOIN classes c ON c.id=s.class_id WHERE s.id=$id LIMIT 1");
  $student = $res ? mysqli_fetch_assoc($res) : null;
  if(!$student) return false;
  if(!isset($_SESSION['student_password_hash']) || !hash_equals((string)$student['password'], (string)$_SESSION['student_password_hash'])) return false;
  $_SESSION['student_name'] = $student['name'];
  $_SESSION['student_class_id'] = $student['class_id'];
  $_SESSION['student_class_name'] = $student['class_name'];
  return true;
}
function admin_required(){
  if(!admin_session_valid()){
    clear_admin_session();
    redirect('login.php?session_expired=1');
  }
}
function student_required(){
  if(!student_session_valid()){
    clear_student_session();
    redirect('login.php?session_expired=1');
  }
}
function admin_role(){ return $_SESSION['admin_role'] ?? ''; }
function admin_class_id(){ return isset($_SESSION['admin_class_id']) ? (int)$_SESSION['admin_class_id'] : null; }
function superadmin_only(){ admin_required(); if(admin_role()!=='superadmin') die('Akses ditolak. Halaman ini khusus Super Admin.'); }
function class_scope_sql(){ if(admin_role()==='superadmin') return '1=1'; return 'class_id='.(int)admin_class_id(); }
function get_classes($conn){ return mysqli_query($conn,'SELECT * FROM classes ORDER BY name ASC'); }
function voting_status($settings){
  if(!$settings) return ['open'=>false,'message'=>'Setting voting belum dibuat.'];
  if((int)$settings['voting_enabled']!==1) return ['open'=>false,'message'=>'Voting sedang dinonaktifkan.'];
  $now=date('Y-m-d H:i:s');
  if(!empty($settings['voting_start_at']) && $now < $settings['voting_start_at']) return ['open'=>false,'message'=>'Voting belum dibuka. Dibuka pada '.$settings['voting_start_at']];
  if(!empty($settings['voting_end_at']) && $now > $settings['voting_end_at']) return ['open'=>false,'message'=>'Voting sudah ditutup pada '.$settings['voting_end_at']];
  return ['open'=>true,'message'=>'Voting aktif.'];
}
?>
