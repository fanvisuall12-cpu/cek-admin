<?php
session_start();

// Proses login sederhana
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $user = $_POST['username'] ?? '';
  $pass = $_POST['password'] ?? '';

  // autentikasi dummy
  if ($user === 'admin' && $pass === '12345') {
    $_SESSION['logged'] = true;
    $_SESSION['username'] = $user;
    header('Location: dashboard.php');
    exit;
  } else {
    $error = "Username atau password salah!";
  }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Login - Buana Corp</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
body{font-family:'Poppins',sans-serif;background:linear-gradient(180deg,#0d47a1,#1976d2,#e3f2fd);height:100vh;display:flex;justify-content:center;align-items:center;color:#fff}
form{background:rgba(255,255,255,0.1);padding:30px;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,0.3);width:320px;text-align:center;}
input{width:100%;padding:10px;margin:8px 0;border:none;border-radius:6px;}
button{padding:10px 20px;border:none;border-radius:8px;background:#1976d2;color:#fff;cursor:pointer;}
.error{color:#ffb3b3;}
</style>
</head>
<body>
<form method="post">
  <h2>Login Buana Corp</h2>
  <?php if(!empty($error)) echo "<p class='error'>$error</p>"; ?>
  <input type="text" name="username" placeholder="Username" required>
  <input type="password" name="password" placeholder="Password" required>
  <button type="submit">Masuk</button>
</form>
</body>
</html>
