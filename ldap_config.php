<?php
declare(strict_types=1);

// ---------------------------------------------------------------------
// LDAP / Active Directory configuration
// ---------------------------------------------------------------------
// این مقادیر را از تیم IT / ادمین Active Directory شرکت بگیرید و پر کنید.
//
//   LDAP_HOST            آدرس یا IP دامین‌کنترلر، مثال: dc01.company.local
//   LDAP_PORT             389 برای LDAP ساده، 636 برای LDAPS
//   LDAP_DOMAIN           نام دامین AD، مثال: company.local
//                         (برای ساخت user@company.local هنگام bind)
//   LDAP_BASE_DN          Base DN جستجو، مثال: DC=company,DC=local
//   LDAP_ADMIN_GROUP_DN   (غیرفعال) قبلاً برای این استفاده می‌شد که عضویت
//                         در یک گروه AD به‌طور خودکار نقش admin بدهد.
//                         این مسیر دیگر استفاده نمی‌شود: نقش‌ها فقط از
//                         داخل خود برنامه، توسط ادمین‌های اصلی (بخش
//                         «مدیریت کاربران»)، تعیین می‌شوند — نه از AD.
//
// اگر AD شما فقط روی LDAPS (پورت 636) پاسخ می‌دهد LDAP_USE_LDAPS را true
// کنید. اگر روی همان پورت 389 اما با STARTTLS کار می‌کنید،
// LDAP_USE_STARTTLS را true کنید. معمولاً فقط یکی از این دو لازم است.

const LDAP_HOST           = "192.168.90.5";
const LDAP_PORT           = 389;
const LDAP_DOMAIN         = "@abfakhorasan.net";
const LDAP_BASE_DN        = "DC=abfakhorasan,DC=net";
// const LDAP_ADMIN_GROUP_DN = 'CN=IT-Admins,OU=Groups,DC=abfakhorasan,DC=net';

const LDAP_USE_LDAPS    = false; // true => ldaps://HOST:636
const LDAP_USE_STARTTLS = false; // true => ارتقای اتصال ساده به TLS

// یک اکانت سرویس (read-only) که فقط برای جستجوی اطلاعات کاربر در AD
// استفاده می‌شود — بعد از اینکه خودِ رمز کاربر با bind شدن به‌عنوان خودش
// تایید شد. این اکانت فقط به دسترسی خواندنِ معمولی روی دایرکتوری نیاز دارد؛
// نیازی به هیچ دسترسی ادمین ندارد.
