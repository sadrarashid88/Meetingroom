<?php
declare(strict_types=1);

require_once __DIR__ . '/sqlserver_config.php';

// اتصال دوم و مستقل به SQL Server — کاملاً جدا از db() که به MySQL وصله.
// هر دو رو می‌شه توی همون request با هم صدا زد:
//
//   $mysql = db();             // اتصال قبلی (MySQL)
//   $mssql = db_sqlserver();   // اتصال جدید (SQL Server)
//
// نیازمندی: باید یکی از این دو اکستنشن PHP نصب باشه:
//   - pdo_sqlsrv  (درایور رسمی مایکروسافت — ترجیحاً همین)
//   - pdo_dblib   (FreeTDS — جایگزین روی لینوکس اگر sqlsrv نصب نشه)
// اگه هیچ‌کدوم نصب نباشن، این تابع یه Exception با پیغام واضح می‌ده.

function db_sqlserver(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $drivers = PDO::getAvailableDrivers();

    if (in_array('sqlsrv', $drivers, true)) {
        $dsn = sprintf(
            'sqlsrv:Server=%s,%d;Database=%s;TrustServerCertificate=true',
            SQLSRV_HOST,
            SQLSRV_PORT,
            SQLSRV_DB
        );
    } elseif (in_array('dblib', $drivers, true)) {
        $dsn = sprintf(
            'dblib:host=%s:%d;dbname=%s',
            SQLSRV_HOST,
            SQLSRV_PORT,
            SQLSRV_DB
        );
    } else {
        throw new RuntimeException(
            'هیچ‌کدوم از درایورهای pdo_sqlsrv یا pdo_dblib روی PHP نصب نیستن. ' .
            'باید یکی از این دو اکستنشن رو نصب کنید تا اتصال به SQL Server ممکن بشه.'
        );
    }

    $pdo = new PDO($dsn, SQLSRV_USER, SQLSRV_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}
