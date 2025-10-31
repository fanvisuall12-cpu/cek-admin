<?php
// dashboard-fixed.php
// Buana Corp - Single file dashboard (bug-fixed version)
// Improvements:
// - Initialize session arrays to avoid warnings
// - CSRF tokens for forms
// - Safer file upload checks (MIME, size, extension)
// - News fetch with curl fallback and API key check
// - Use filter_input() for inputs and stricter escaping
// - Basic hardening and user-friendly error messages

session_start();

// ----------------------------
// Helpers
// ----------------------------
function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

function generate_csrf(){
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
  }
  return $_SESSION['csrf_token'];
}

function validate_csrf($token){
  return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

function safe_post($name){
  return trim((string)filter_input(INPUT_POST, $name, FILTER_SANITIZE_FULL_SPECIAL_CHARS));
}

function fetchNews(){
  $apiKey = trim(getenv('NEWSAPI_KEY') ?: ''); // prefer environment var
  if (empty($apiKey) || $apiKey === 'YOUR_API_KEY') return [];

  $url = "https://newsapi.org/v2/top-headlines?country=id&pageSize=8&apiKey=" . urlencode($apiKey);

  // Prefer curl, fallback to file_get_contents
  if (function_exists('curl_version')) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_USERAGENT, 'BuanaCorp-Dashboard/1.0');
    $json = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if (!$json) return [];
    $data = json_decode($json, true);
    return $data['articles'] ?? [];
  } else {
    $json = @file_get_contents($url);
    if (!$json) return [];
    $data = json_decode($json, true);
    return $data['articles'] ?? [];
  }
}

// ----------------------------
// Initialize session containers
// ----------------------------
if (!isset($_SESSION['absen']) || !is_array($_SESSION['absen'])) {
  $_SESSION['absen'] = [];
}

if (!isset($_SESSION['profile']) || !is_array($_SESSION['profile'])) {
  $_SESSION['profile'] = [
    'name' => 'Administrator',
    'email' => '',
    'phone' => '',
    'position' => 'Staff',
    'address' => '',
    'birthdate' => '',
    'photo' => ''
  ];
}

// ----------------------------
// LOGIN / LOGOUT HANDLER
// ----------------------------
if (isset($_GET['logout'])) {
  session_destroy();
  header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
  exit;
}

// Simple rate-limit / brute-force mitigation (very basic)
if (!isset($_SESSION['login_attempts'])) $_SESSION['login_attempts'] = 0;

if (!isset($_SESSION['logged'])) {
  $error = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username']) && isset($_POST['login_csrf'])) {
    if (!validate_csrf($_POST['login_csrf'])) {
      $error = 'Token CSRF tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
      $user = safe_post('username');
      $pass = (string)($_POST['password'] ?? '');

      // demo credentials (do NOT use in production)
      if ($_SESSION['login_attempts'] > 6) {
        $error = 'Terlalu banyak percobaan login. Coba lagi nanti.';
      } elseif ($user === 'admin' && $pass === '12345') {
        // mark logged in
        session_regenerate_id(true);
        $_SESSION['logged'] = true;
        $_SESSION['username'] = 'Administrator';
        // ensure profile exists
        if (empty($_SESSION['profile'])) {
          $_SESSION['profile'] = [
            'name' => 'Administrator','email' => '','phone' => '','position' => 'Staff','address' => '','birthdate' => '','photo' => ''
          ];
        }
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
      } else {
        $_SESSION['login_attempts']++;
        $error = 'Username atau password salah.';
      }
    }
  }

  // LOGIN PAGE
  $csrf = generate_csrf();
  echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
  echo '<title>Login - Buana Corp</title>';
  echo '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">';
  echo '<style>/* minimal inline styles copied from original for demo */ body{font-family:Poppins,system-ui;margin:0;background:#eef6ff;display:flex;align-items:center;justify-content:center;height:100vh;color:#07203a} .wrap{width:420px;padding:32px;border-radius:16px;background:#fff;box-shadow:0 10px 40px rgba(10,30,60,0.06)} input{width:100%;padding:12px;border-radius:10px;border:1px solid #e6f0ff;margin-bottom:10px} button{width:100%;padding:12px;border-radius:10px;background:#1976d2;color:#fff;border:none;font-weight:600} .error{background:#ffecec;padding:10px;border-radius:8px;color:#b00020;margin-bottom:10px}</style>';
  echo '</head><body><div class="wrap">';
  echo '<h2>Buana Corp — Login</h2>';
  if (!empty($error)) echo '<div class="error">'.esc($error).'</div>';
  echo '<form method="post" autocomplete="off">';
  echo '<input name="username" placeholder="Username" type="text" required>';
  echo '<input name="password" placeholder="Password" type="password" required>';
  echo '<input type="hidden" name="login_csrf" value="'.esc($csrf).'">';
  echo '<button type="submit">Masuk</button>';
  echo '</form>';
  echo '<p> dibuat oleh Irfan Maulana </p>';
  echo '</div></body></html>';
  exit;
}

// ----------------------------
// AUTHENTICATED AREA
// ----------------------------
$profile = &$_SESSION['profile'];
$csrf = generate_csrf();

// update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
  // CSRF
  if (!validate_csrf($_POST['csrf'] ?? '')) {
    // fail silently but notify user (could enhance with flash messages)
  } else {
    foreach (['name','email','phone','position','address','birthdate'] as $f) {
      $val = isset($_POST[$f]) ? trim((string)$_POST[$f]) : $profile[$f];
      $profile[$f] = $val;
    }

    // handle photo upload
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
      $file = $_FILES['photo'];
      // limit size to 3MB
      if ($file['size'] > 3 * 1024 * 1024) {
        // ignore oversized file in this demo
      } else {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $allowed_mimes = ['image/jpeg' => 'jpg','image/png' => 'png','image/gif' => 'gif'];
        if (isset($allowed_mimes[$mime])) {
          $ext = $allowed_mimes[$mime];
          $dir = __DIR__ . '/uploads/';
          if (!file_exists($dir)) mkdir($dir, 0755, true);
          $fname = 'profile_' . preg_replace('/[^a-z0-9]/i','',session_id()) . '.' . $ext;
          $target = $dir . $fname;
          if (move_uploaded_file($file['tmp_name'], $target)) {
            // store relative path
            $profile['photo'] = 'uploads/' . $fname;
          }
        }
      }
    }
  }
  header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#profile');
  exit;
}

// absen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['absen_submit'])) {
  if (validate_csrf($_POST['csrf'] ?? '')) {
    $type = in_array($_POST['absen_type'] ?? 'masuk', ['masuk','keluar']) ? $_POST['absen_type'] : 'masuk';
    $_SESSION['absen'][] = [
      'time' => date('Y-m-d H:i:s'),
      'type' => $type
    ];
  }
  header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#absen');
  exit;
}

// Fetch news (will return empty if no key or error)
$news = fetchNews();

// ----------------------------
// OUTPUT DASHBOARD HTML
// ----------------------------
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard - Buana Corp</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@9/swiper-bundle.min.css" />
<style>
/* (omitted long CSS for brevity in this demo) */
body{font-family:Poppins,system-ui;margin:0;background:#f0f6ff;color:#07203a}
.container{max-width:1100px;margin:24px auto;padding:18px}
.card{background:#fff;padding:16px;border-radius:12px;box-shadow:0 6px 20px rgba(10,30,60,0.06);}
button{padding:8px 12px;border-radius:8px;border:none;background:#1976d2;color:#fff}
</style>
</head>
<body>
<div class="container">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
    <h2>Dashboard — Buana Corp</h2>
    <div><strong><?=esc($_SESSION['username'] ?? 'User')?></strong> — <a href="?logout=1">Logout</a></div>
  </div>

  <div class="card" style="margin-bottom:12px">
    <h3>Profil Singkat</h3>
    <div style="display:flex;gap:12px;align-items:center">
      <?php if (!empty($profile['photo'])): ?>
        <img src="<?=esc($profile['photo'])?>" alt="Foto" style="width:96px;height:96px;object-fit:cover;border-radius:10px">
      <?php else: ?>
        <img src="https://via.placeholder.com/96?text=User" alt="Foto" style="width:96px;height:96px;object-fit:cover;border-radius:10px">
      <?php endif; ?>
      <div>
        <div style="font-weight:600"><?=esc($profile['name'])?></div>
        <div style="color:#6b7280;"><?=esc($profile['position'])?></div>
        <div style="margin-top:8px"><button onclick="document.getElementById('profilePanel').style.display='block'">Edit Profil</button></div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:12px">
    <h3>Absen</h3>
    <form method="post" style="display:flex;gap:8px;align-items:center">
      <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
      <label><input type="radio" name="absen_type" value="masuk" checked> Masuk</label>
      <label><input type="radio" name="absen_type" value="keluar"> Keluar</label>
      <button name="absen_submit" type="submit">Kirim</button>
    </form>
    <div style="margin-top:10px">
      <?php if (!empty($_SESSION['absen'])): ?>
        <ul>
          <?php foreach (array_reverse($_SESSION['absen']) as $a): ?>
            <li><?=esc($a['time'])?> — <?=esc($a['type'])?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div style="color:#6b7280">Belum ada riwayat absen.</div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card" style="margin-bottom:12px">
    <h3>Berita Terkini</h3>
    <?php if (empty($news)): ?>
      <div style="color:#6b7280">Tidak dapat memuat berita. Pastikan NEWSAPI_KEY di environment diatur, atau gunakan koneksi internet.</div>
    <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-top:8px">
        <?php foreach ($news as $a): ?>
          <?php $img = $a['urlToImage'] ?: 'https://via.placeholder.com/400x200?text=No+Image'; ?>
          <div style="border-radius:8px;overflow:hidden;border:1px solid #eef6ff;background:#fff">
            <img src="<?=esc($img)?>" alt="" style="width:100%;height:120px;object-fit:cover;display:block">
            <div style="padding:10px">
              <div style="font-weight:600"><?=esc($a['title'] ?? '')?></div>
              <div style="color:#6b7280;font-size:13px;margin-top:6px"><?=esc($a['description'] ?? '')?></div>
              <div style="text-align:right;margin-top:8px"><a href="<?=esc($a['url'] ?? '#')?>" target="_blank">Baca ⇾</a></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- simple profile modal -->
  <div id="profilePanel" style="display:none;position:fixed;right:20px;top:20px;width:360px;background:#fff;padding:16px;border-radius:12px;box-shadow:0 10px 30px rgba(10,30,60,0.12)">
    <h3>Edit Profil</h3>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?=esc($csrf)?>">
      <div style="margin-bottom:8px"><label>Nama</label><input type="text" name="name" value="<?=esc($profile['name'])?>"></div>
      <div style="margin-bottom:8px"><label>Email</label><input type="email" name="email" value="<?=esc($profile['email'])?>"></div>
      <div style="margin-bottom:8px"><label>HP</label><input type="text" name="phone" value="<?=esc($profile['phone'])?>"></div>
      <div style="margin-bottom:8px"><label>Photo</label><input type="file" name="photo" accept="image/*"></div>
      <div style="display:flex;gap:8px;justify-content:flex-end"><button type="submit" name="update_profile">Simpan</button><button type="button" onclick="document.getElementById('profilePanel').style.display='none'">Tutup</button></div>
    </form>
  </div>

</div>

</body>
</html>
