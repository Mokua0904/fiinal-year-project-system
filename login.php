<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (isset($_SESSION['user_id'])) {
    header("Location: pages/dashboard.php");
    exit();
}

$error = $_GET['error'] ?? null;
// Preserve username on error (optional, helps UX)
$saved_username = $_GET['username'] ?? '';

// Map every error code auth_process.php can send
$error_map = [
    'emptyfields'   => 'Please fill in both fields.',
    'wrongpassword' => 'Wrong password. Try again.',
    'nouser'        => 'No account found with that username.',
    'suspended'     => 'Your account is suspended. Contact an administrator.',
    'system'        => 'Something went wrong on our side. Try again.',
];
$error_message = $error_map[$error] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Staff Login — Eckose POS</title>
<link rel="stylesheet" href="assets/css/square.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500&family=Inter:wght@400;500;600&family=DM+Sans:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
  :root {
    --blue: #006aff; --blue-press: #0057d1;
    --carbon: #1a1a1a; --slate: #737373;
    --platinum: #d9d9d9; --ash: #b3b3b3;
    --cloud: #f2f2f2; --paper: #ffffff; --obsidian: #030303;
    --error: #d92d20;
    --radius-md: 4px; --radius-2xl: 20px; --radius-3xl: 24px; --radius-3xl-2: 32px;
    --shadow-sm: rgba(0,0,0,.16) 0 1px 4px;
    --touch-target: 48px;
  }
  *, *::before, *::after { box-sizing: border-box; }
  html, body { height: 100%; margin: 0; }
  body {
    display: flex;
    font-family: 'Inter', ui-sans-serif, system-ui, sans-serif;
    font-size: 14px; line-height: 1.5;
    color: var(--carbon); background: var(--paper);
    -webkit-font-smoothing: antialiased;
    -webkit-tap-highlight-color: transparent;
  }
  
  /* Brand Panel */
  .brand {
    width: 50%; background: var(--obsidian); color: #fff;
    display: flex; flex-direction: column; justify-content: space-between;
    padding: 56px; position: relative; overflow: hidden;
  }
  .brand__logo { display: flex; flex-direction: column; gap: 18px; }
  .brand__name { font-family: 'Inter Tight', sans-serif; font-weight: 500; font-size: 16px; letter-spacing: -.012em; color: #fff; }
  .brand__name span { color: var(--ash); margin-left: 8px; font-weight: 400; }
  .brand__middle { max-width: 440px; }
  .brand__headline { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 50px; line-height: 1.1; letter-spacing: -0.6px; color: #fff; margin: 0 0 20px; }
  .brand__sub { font-size: 16px; line-height: 1.5; color: var(--ash); margin: 0 0 32px; }
  .brand__back { display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; border-radius: var(--radius-md); border: 1px solid var(--blue); color: var(--blue); font-family: 'DM Sans', 'Inter', sans-serif; font-weight: 500; font-size: 15px; text-decoration: none; transition: background-color .12s; min-height: var(--touch-target); }
  .brand__back:hover { background: rgba(0, 106, 255, .14); }
  .brand__footer { font-size: 12px; color: #6b6b6b; }

  /* Form Panel */
  .form-panel { width: 50%; display: flex; align-items: center; justify-content: center; padding: 56px; background: var(--paper); position: relative; }
  .form-wrap { width: 100%; max-width: 400px; }

  /* Terminal Info */
  .terminal-info {
    position: absolute; top: 24px; right: 32px;
    font-size: 12px; color: var(--slate); text-align: right; line-height: 1.6;
  }
  .terminal-info strong { color: var(--carbon); font-weight: 600; }

  .form__title { font-family: 'Inter Tight', sans-serif; font-weight: 400; font-size: 32px; line-height: 1.19; letter-spacing: -0.38px; color: var(--carbon); margin: 0 0 6px; }
  .form__sub { font-size: 14px; color: var(--slate); margin: 0 0 32px; }

  /* Error Alert */
  .alert { display: flex; align-items: center; gap: 8px; background: rgba(217, 45, 32, .06); border: 1px solid rgba(217, 45, 32, .2); color: var(--error); padding: 10px 14px; border-radius: var(--radius-md); font-size: 13px; margin-bottom: 24px; animation: shake 0.3s ease-in-out; }
  @keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
  }

  /* Form Fields */
  .field { margin-bottom: 18px; position: relative; }
  .field__label { display: block; font-size: 13px; font-weight: 500; color: var(--carbon); margin-bottom: 6px; }
  .field__input { width: 100%; padding: 12px 15px; border: 1px solid var(--platinum); border-radius: var(--radius-md); background: var(--paper); color: var(--carbon); font-family: inherit; font-size: 16px; outline: none; transition: border-color .12s, box-shadow .12s; min-height: var(--touch-target); }
  .field__input::placeholder { color: var(--slate); }
  .field__input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(0, 106, 255, 0.15); }

  /* Keypad Toggle */
  .keypad-toggle {
    position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
    background: var(--cloud); border: 1px solid var(--platinum); border-radius: var(--radius-md);
    width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;
    cursor: pointer; color: var(--slate); font-size: 14px;
  }
  .keypad-toggle:hover { background: var(--platinum); }

  /* Meta Row */
  .meta-row { display: flex; align-items: center; justify-content: space-between; margin: 20px 0 24px; font-size: 13px; }
  .check { display: flex; align-items: center; gap: 8px; color: var(--slate); cursor: pointer; user-select: none; min-height: var(--touch-target); }
  .check input { width: 18px; height: 18px; accent-color: var(--blue); cursor: pointer; }
  .meta-row a { color: var(--blue); font-weight: 500; text-decoration: none; min-height: var(--touch-target); display: flex; align-items: center; }
  .meta-row a:hover { text-decoration: underline; }

  /* Submit Button */
  .btn-submit { width: 100%; padding: 13px 20px; background: var(--blue); color: #fff; border: 1px solid var(--blue); border-radius: var(--radius-md); font-family: 'DM Sans', 'Inter', sans-serif; font-weight: 500; font-size: 16px; cursor: pointer; box-shadow: var(--shadow-sm); transition: background-color .12s, border-color .12s, opacity .12s; display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: var(--touch-target); }
  .btn-submit:hover { background: var(--blue-press); border-color: var(--blue-press); }

  /* Loading Spinner */
  .spinner { display: none; width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.3); border-radius: 50%; border-top-color: #fff; animation: spin 0.8s linear infinite; }
  @keyframes spin { to { transform: rotate(360deg); } }

  .register { margin-top: 24px; text-align: center; font-size: 13px; color: var(--slate); }
  .register a { color: var(--blue); font-weight: 500; text-decoration: none; min-height: var(--touch-target); display: inline-flex; align-items: center; }
  .register a:hover { text-decoration: underline; }

  /* Virtual Keypad */
  .virtual-keypad {
    display: none; position: absolute; bottom: -260px; left: 50%; transform: translateX(-50%);
    background: var(--paper); border: 1px solid var(--platinum); border-radius: var(--radius-2xl);
    padding: 12px; box-shadow: 0 8px 24px rgba(49, 66, 122, 0.15); z-index: 100; width: 280px;
  }
  .virtual-keypad.active { display: block; }
  .keypad-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
  .keypad-btn {
    background: var(--cloud); border: 1px solid var(--platinum); border-radius: var(--radius-md);
    padding: 16px; font-size: 18px; font-weight: 600; color: var(--carbon); cursor: pointer;
    transition: background .1s; min-height: var(--touch-target);
  }
  .keypad-btn:hover { background: var(--platinum); }
  .keypad-btn.action { font-size: 14px; font-weight: 500; color: var(--blue); }
  .keypad-btn.clear { color: var(--error); }

  /* Responsive */
  @media (max-width: 1023px) {
    .brand { display: none; }
    .form-panel { width: 100%; padding: 32px 24px; }
    .terminal-info { top: 16px; right: 16px; font-size: 11px; }
  }
</style>
</head>
<body>

<aside class="brand">
  <div class="brand__logo">
    <svg width="56" height="56" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
      <circle cx="35" cy="35" r="15" fill="#006aff" />
      <circle cx="65" cy="35" r="15" fill="#ffffff" fill-opacity="0.7" />
      <circle cx="35" cy="65" r="15" fill="#ffffff" fill-opacity="0.7" />
      <circle cx="65" cy="65" r="15" fill="#0909ff" />
    </svg>
    <div class="brand__name">ECKOSE<span>POINT OF SALE SYSTEM</span></div>
  </div>

  <div class="brand__middle">
    <h1 class="brand__headline">Manage your store with confidence.</h1>
    <p class="brand__sub">The Point of Sale built for growing businesses. Manage sales and inventory with speed, accuracy, and confidence</p>
    
  </div>

  <div class="brand__footer">&copy; <?= date('Y') ?> Eckose Techs. All rights reserved.</div>
</aside>

<main class="form-panel">
  <!-- Terminal Date/Time -->
  <div class="terminal-info">
    <div>Terminal: <strong>POS-01</strong></div>
    <div id="datetime"><?= date('D, M j, Y — H:i') ?></div>
  </div>

  <div class="form-wrap">
    <h2 class="form__title">Log in</h2>
    <p class="form__sub">Please enter your details to access the terminal.</p>

    <?php if ($error_message): ?>
      <div class="alert" role="alert">
        <i class="fas fa-exclamation-circle"></i>
        <?= htmlspecialchars($error_message) ?>
      </div>
    <?php endif; ?>

    <form action="actions/auth_process.php" method="POST" novalidate id="loginForm">
      
      <div class="field">
        <label class="field__label" for="username">Staff ID / Username</label>
        <input class="field__input" id="username" name="username" type="text" required autofocus autocomplete="username" placeholder="Enter your username" value="<?= htmlspecialchars($saved_username) ?>">
        <button type="button" class="keypad-toggle" id="toggleKeypad" aria-label="Toggle on-screen keypad" title="On-screen keypad">
          <i class="fas fa-keyboard"></i>
        </button>
      </div>

      <div class="field">
        <label class="field__label" for="password">Password</label>
        <input class="field__input" id="password" name="password" type="password" required autocomplete="current-password" placeholder="••••••••">
      </div>

      <div class="meta-row">
        <label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>
        <a href="#">Forgot password?</a>
      </div>

      <button type="submit" name="login_btn" class="btn-submit" id="loginBtn">
        <span class="spinner" id="loginSpinner"></span>
        <span id="loginText">Login</span>
      </button>
    </form>

  

  <!-- Virtual Keypad Container -->
  <div class="virtual-keypad" id="virtualKeypad">
    <div class="keypad-grid">
      <button type="button" class="keypad-btn" onclick="pressKey('1')">1</button>
      <button type="button" class="keypad-btn" onclick="pressKey('2')">2</button>
      <button type="button" class="keypad-btn" onclick="pressKey('3')">3</button>
      <button type="button" class="keypad-btn" onclick="pressKey('4')">4</button>
      <button type="button" class="keypad-btn" onclick="pressKey('5')">5</button>
      <button type="button" class="keypad-btn" onclick="pressKey('6')">6</button>
      <button type="button" class="keypad-btn" onclick="pressKey('7')">7</button>
      <button type="button" class="keypad-btn" onclick="pressKey('8')">8</button>
      <button type="button" class="keypad-btn" onclick="pressKey('9')">9</button>
      <button type="button" class="keypad-btn action" onclick="pressKey('backspace')">⌫</button>
      <button type="button" class="keypad-btn" onclick="pressKey('0')">0</button>
      <button type="button" class="keypad-btn clear" onclick="pressKey('clear')">C</button>
    </div>
  </div>
</main>

<script>
  // --- Terminal Clock ---
  function updateClock() {
    const now = new Date();
    const options = { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' };
    document.getElementById('datetime').textContent = now.toLocaleDateString('en-US', options);
  }
  setInterval(updateClock, 60000);
  updateClock();

  // --- Virtual Keypad Logic ---
  const keypad = document.getElementById('virtualKeypad');
  const toggleBtn = document.getElementById('toggleKeypad');
  let activeInput = null;

  toggleBtn.addEventListener('click', () => {
    keypad.classList.toggle('active');
    if (keypad.classList.contains('active')) {
      activeInput = document.getElementById('username');
      activeInput.focus();
    }
  });

  document.getElementById('username').addEventListener('focus', () => { activeInput = document.getElementById('username'); });
  document.getElementById('password').addEventListener('focus', () => { activeInput = document.getElementById('password'); });

  function pressKey(key) {
    if (!activeInput) activeInput = document.getElementById('username'); 

    if (key === 'backspace') {
      activeInput.value = activeInput.value.slice(0, -1);
    } else if (key === 'clear') {
      activeInput.value = '';
    } else {
      activeInput.value += key;
    }
    activeInput.focus();
    activeInput.dispatchEvent(new Event('input'));
  }

  // Close keypad when clicking outside
  document.addEventListener('click', (e) => {
    if (!keypad.contains(e.target) && !toggleBtn.contains(e.target)) {
      keypad.classList.remove('active');
    }
  });

  // --- FIXED Form Submission Loading State ---
  // Note: We use a setTimeout here so we don't disable the button *synchronously*,
  // which would prevent the browser from sending the 'login_btn' POST data to PHP.
  const loginForm = document.getElementById('loginForm');
  const loginBtn = document.getElementById('loginBtn');
  const loginSpinner = document.getElementById('loginSpinner');
  const loginText = document.getElementById('loginText');

  loginForm.addEventListener('submit', (e) => {
    // Let the form submit naturally
    setTimeout(() => {
      loginSpinner.style.display = 'inline-block';
      loginText.textContent = 'Logging in...';
      loginBtn.style.pointerEvents = 'none'; // Prevent double clicks without breaking form submission
      loginBtn.style.opacity = '0.8';
    }, 10);
  });
</script>

</body>
</html>