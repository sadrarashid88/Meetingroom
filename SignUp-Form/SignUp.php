<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
session_start();

$error = $_SESSION['signup_error'] ?? null;
unset($_SESSION['signup_error']);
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
	<title>فرم ثبت نام</title>
	<link rel="icon" type="image/png" href="../assets/favicon.png">
	<link rel="stylesheet" type="text/css" href="../Responsive-Login-Form-master/css/style.css">
	<link rel="stylesheet" type="text/css" href="../assets/toast.css">
	<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@500;600;700&display=swap" rel="stylesheet">
	<script src="https://kit.fontawesome.com/a81368914c.js"></script>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<style>
		.staff-popup-backdrop {
			position: fixed;
			inset: 0;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 16px;
			background: rgba(10, 16, 22, 0.55);
			z-index: 3000;
			opacity: 0;
			pointer-events: none;
			transition: opacity .25s ease;
		}

		.staff-popup-backdrop.is-open {
			opacity: 1;
			pointer-events: auto;
		}

		.staff-popup {
			position: relative;
			width: 100%;
			max-width: 360px;
			background: var(--panel);
			color: var(--text);
			border: 1px solid var(--border);
			border-radius: 16px;
			padding: 28px 22px 22px;
			text-align: center;
			box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
			transform: translateY(10px) scale(.97);
			transition: transform .25s ease;
		}

		.staff-popup-backdrop.is-open .staff-popup {
			transform: translateY(0) scale(1);
		}

		.staff-popup p {
			margin: 0 0 18px;
			font-size: 14.5px;
			font-weight: 600;
			line-height: 1.9;
		}

		.staff-popup-btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 100%;
			background: linear-gradient(135deg, var(--accent), var(--accent-dark));
			color: #fff;
			border: none;
			border-radius: 999px;
			padding: 11px 18px;
			font-family: inherit;
			font-size: 14.5px;
			font-weight: 700;
			cursor: pointer;
			transition: transform .2s ease, box-shadow .2s ease;
			box-shadow: 0 8px 18px rgba(51, 149, 214, 0.35);
		}

		.staff-popup-btn:hover {
			transform: translateY(-1px);
			box-shadow: 0 10px 22px rgba(51, 149, 214, 0.45);
		}

		.staff-popup-close {
			position: absolute;
			top: 8px;
			left: 12px;
			background: none;
			border: none;
			color: var(--muted);
			font-size: 22px;
			line-height: 1;
			cursor: pointer;
			padding: 4px;
		}

		.staff-popup-close:hover {
			color: var(--text);
		}
	</style>
</head>
<body>
	<div class="staff-popup-backdrop" id="staff_popup_backdrop">
		<div class="staff-popup" role="dialog" aria-modal="true" aria-labelledby="staff_popup_title">
			<button type="button" class="staff-popup-close" id="staff_popup_close" aria-label="بستن">&times;</button>
			<p id="staff_popup_title">اگر کارمند ستادی هستید در اینجا کلیک کنید و با نام کاربری و رمز عبور ویندوز خود وارد شوید در غیر این صورت پس از فعال سازی حساب 
				کاربری شما توسط راهبر سامانه امکان استفاده از سامانه برای شما فراهم خواهد بود

			</p>
			<button type="button" class="staff-popup-btn" id="staff_popup_go">ورود همکاران ستادی</button>
		</div>
	</div>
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
	<img class="wave" src="../Responsive-Login-Form-master/img/wave.png">
	<div class="container">
		<div class="img">
			<div class="logo-wrap">
				<img src="../Responsive-Login-Form-master/img/logo.png" alt="لوگو">
			</div>

		</div>
		<div class="login-content">
			<form action="signup_action.php" method="post">
				<img src="../Responsive-Login-Form-master/img/employ-pic.png">
				<h2 class="title">ثبت نام</h2>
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
            	<div class="input-div pass">
            	   <div class="i"> 
            	    	<i class="fas fa-lock"></i>
            	   </div>
            	   <div class="div">
            	    	<h5>تکرار رمز عبور</h5>
            	    	<input type="password" name="repeat_password" id="repeat_password" class="input" required>
             	   </div>
             	</div>
             	<label class="show-pass-row">
             		<input type="checkbox" id="toggle_password">
             		<span>نمایش رمز عبور</span>
             	</label>
            	<input type="submit" class="btn" value="ثبت نام">
            	<a href="../Responsive-Login-Form-master/login.php">حساب کاربری دارید؟ وارد شوید</a>
            </form>
        </div>
    </div>
    <script type="text/javascript" src="../Responsive-Login-Form-master/js/main.js"></script>
    <script src="../assets/toast.js"></script>
    <script src="../assets/theme.js"></script>
    <script>
        document.getElementById('toggle_password').addEventListener('change', function () {
            const type = this.checked ? 'text' : 'password';
            document.getElementById('password').type = type;
            document.getElementById('repeat_password').type = type;
        });

        (function () {
            var backdrop = document.getElementById('staff_popup_backdrop');
            var closeBtn = document.getElementById('staff_popup_close');
            var goBtn = document.getElementById('staff_popup_go');
            if (!backdrop) { return; }

            function openPopup() {
                backdrop.classList.add('is-open');
            }

            function closePopup() {
                backdrop.classList.remove('is-open');
            }

            openPopup();

            if (closeBtn) {
                closeBtn.addEventListener('click', closePopup);
            }
            backdrop.addEventListener('click', function (event) {
                if (event.target === backdrop) { closePopup(); }
            });
            if (goBtn) {
                goBtn.addEventListener('click', function () {
                    window.location.href = '../Responsive-Login-Form-master/login.php';
                });
            }
        })();

        <?php if (!empty($error)): ?>
        showToast(<?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>, 'error');
        <?php endif; ?>
    </script>
</body>
</html>
