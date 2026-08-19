# Meeting Room Reservation

A small English web application for reserving one company meeting room.

## Stack

- Vanilla PHP
- MySQL
- HTML
- CSS
- Plain JavaScript for the modal and live date/time field

## Setup

1. Create the database tables:

   ```bash
   mysql -u root -p < schema.sql
   ```

   If your MySQL root user has no password, use:

   ```bash
   mysql -u root < schema.sql
   ```

2. Update database settings in `config.php` if needed:

   ```php
   const DB_HOST = '127.0.0.1';
   const DB_NAME = 'meeting_room_reservation';
   const DB_USER = 'root';
   const DB_PASS = '';
   ```

3. Run the app from this directory:

   ```bash
   php -S 127.0.0.1:8000
   ```

4. Open:

   ```text
   http://127.0.0.1:8000/login.php
   ```

## Active Directory / LDAP Login

Login first tries to bind against Active Directory (see `ldap_config.php` —
fill in `LDAP_HOST`, `LDAP_DOMAIN`, `LDAP_BASE_DN`, `LDAP_ADMIN_GROUP_DN`,
and a read-only `LDAP_SERVICE_USER` / `LDAP_SERVICE_PASS`). A successful AD
bind creates/updates a matching row in the local `users` table (role synced
from AD group membership) so reservations, comments, and logs keep working
unchanged. If AD itself is unreachable, login falls back to the local
`users` table so the app doesn't lock everyone out during an AD outage; if
AD is reachable and simply rejects the password, there is no local
fallback for that attempt.

## User Roles

- `Manager`: can reserve, cancel, and replace an existing reservation.
- `Employee`: can reserve only available time slots and cannot cancel existing reservations.

## Calendar

The weekly table starts on Saturday for Iran usage and includes these time slots:

- 7 AM to 9 AM
- 9 AM to 11 AM
- 11 AM to 1 PM


 To finish testing:

  1. Start MySQL from XAMPP.
  2. Import the schema:

  mysql -u root < schema.sql

  3. Run:

  php -S 127.0.0.1:8000

  4. Open:

  http://127.0.0.1:8000/login.php