<?php
declare(strict_types=1);

// ---------------------------------------------------------------------
// SQL Server (MS SQL) — تنظیمات اتصال دوم، همزمان با MySQL
// ---------------------------------------------------------------------
// این مقادیر رو با اطلاعات واقعی SQL Server خودتون پر کنید.
//
//   SQLSRV_HOST   آی‌پی یا نام سرور، مثال: 192.168.1.50  (یا 192.168.1.50\\INSTANCE)
//   SQLSRV_PORT   پورت، معمولاً 1433
//   SQLSRV_DB     نام دیتابیس روی SQL Server
//   SQLSRV_USER   یوزرنیم (SQL Authentication)
//   SQLSRV_PASS   پسورد

const SQLSRV_HOST = '192.168.90.160';
const SQLSRV_PORT = 1433;
const SQLSRV_DB   = 'Kara';
const SQLSRV_USER = 'meetingroom';
const SQLSRV_PASS = 'JtSePjk$35#';

// ---------------------------------------------------------------------
// دایرکتوری کارمندان (نام + شماره موبایل) — برای اتوکامپلیت فیلد
// «افراد دعوت‌شده به جلسه» در فرم رزرو. با تایپ چند حرف از اسم، این View
// جستجو می‌شه و با انتخاب فرد، شماره موبایلش خودکار برای پیامک ذخیره می‌شه.
//
//   EMPLOYEE_VIEW_NAME     نام View با اسکیما، مثال: dbo.EmployeeDirectory
//   EMPLOYEE_NAME_COLUMN   نام ستونی که نام‌ونام‌خانوادگی رو داره
//   EMPLOYEE_MOBILE_COLUMN نام ستونی که شماره موبایل رو داره

const EMPLOYEE_VIEW_NAME     = 'Abfa_Meetingroom_View';
const EMPLOYEE_NAME_COLUMN   = 'FullName';
const EMPLOYEE_MOBILE_COLUMN = 'Mobile';
