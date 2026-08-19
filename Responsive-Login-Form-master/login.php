<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../functions.php';
session_start();

$error = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
$flash = flash();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="light">
<head>
	<meta charset="utf-8">
	<script>
		(function () {
			try {
				var saved = localStorage.getItem('theme');
				var theme = (saved === 'dark' || saved === 'light')
					? saved
					: ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
				document.documentElement.setAttribute('data-theme', theme);
			} catch (e) {}
		})();
	</script>
	<title>فرم ورود</title>
	<link rel="icon" type="image/png" href="../assets/favicon.png">
	<link rel="stylesheet" type="text/css" href="css/style.css">
	<link rel="stylesheet" type="text/css" href="../assets/toast.css">
	<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@500;600;700&display=swap" rel="stylesheet">
	<script src="https://kit.fontawesome.com/a81368914c.js"></script>
	<meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
	<button type="button" id="theme_toggle" class="theme-toggle" title="تغییر تم روشن/تاریک" aria-label="تغییر تم روشن و تاریک">
		<svg class="icon-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
			<circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="2"/>
			<path d="M12 2.5V4.5M12 19.5V21.5M4.5 12H2.5M21.5 12H19.5M5.6 5.6L4.2 4.2M19.8 19.8L18.4 18.4M18.4 5.6L19.8 4.2M4.2 19.8L5.6 18.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
		</svg>
		<svg class="icon-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
			<path d="M20.5 14.2C19.3 14.8 17.9 15.1 16.5 15.1C11.8 15.1 8 11.3 8 6.6C8 5.1 8.4 3.7 9 2.5C5.3 3.6 2.6 7 2.6 11.1C2.6 16.1 6.7 20.2 11.7 20.2C15.7 20.2 19.1 17.6 20.3 14C20.4 14.1 20.4 14.2 20.5 14.2Z"
				stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
		</svg>
	</button>
	<img class="wave" src="img/wave.png">
	<div class="container">
		<div class="img">
			<div class="logo-wrap">
				<img src="img/logo.png" alt="لوگو">
			</div>
		</div>
		<div class="login-content">
			<form action="login_action.php" method="post" id="login_form">
				<img src="img/employ-pic.png">
				<h2 class="title">خوش آمدید</h2>
           		<div class="input-div one">
           		   <div class="i">
           		   		<i class="fas fa-user"></i>
           		   </div>
           		   <div class="div">
           		   		<h5>نام کاربری</h5>
           		   		<input type="text" name="username" class="input" required>
           		   </div>
           		</div>
           		<div class="input-div pass">
           		   <div class="i"> 
           		    	<i class="fas fa-lock"></i>
           		   </div>
           		   <div class="div">
           		    	<h5>رمز عبور</h5>
           		    	<input type="password" name="password" id="password" class="input" required>
            	   </div>
            	</div>
            	<label class="show-pass-row">
            		<input type="checkbox" id="toggle_password">
            		<span>نمایش رمز عبور</span>
            	</label>
            	<input type="submit" class="btn" value="ورود">
            	<a href="../SignUp-Form/SignUp.php">حساب کاربری ندارید؟ ثبت نام کنید</a>
            </form>
        </div>
    </div>

    <script type="text/javascript" src="js/main.js"></script>
    <script src="../assets/toast.js"></script>
    <script src="../assets/theme.js"></script>
    <script>
        document.getElementById('toggle_password').addEventListener('change', function () {
            document.getElementById('password').type = this.checked ? 'text' : 'password';
        });

        <?php if (!empty($error)): ?>
        showToast(<?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>, 'error');
        <?php endif; ?>
        <?php if ($flash): ?>
        showToast(<?= json_encode($flash['message'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($flash['type']) ?>);
        <?php endif; ?>
    </script>
</body>
</html>
