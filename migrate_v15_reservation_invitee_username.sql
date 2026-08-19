-- Run this ONCE against an EXISTING meeting_room_reservation database that
-- already has the reservation_invitees table (migrate_v10) to link invitees
-- picked from the Active Directory autocomplete to their AD account.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v15_reservation_invitee_username.sql

USE meeting_room_reservation;

-- sAMAccountName of the invitee, filled in only when they were picked from
-- the AD directory search on the reservation form (NULL for a plain typed
-- name that didn't match anyone in AD, e.g. an outside guest). This is the
-- same identifier `users.username` gets filled with on login
-- (see sync_ldap_user() in ldap_auth.php), so joining on it is how "which
-- meetings is this logged-in person invited to" is answered later, even for
-- invitees added before they ever logged in themselves.
ALTER TABLE reservation_invitees
  ADD COLUMN username VARCHAR(25) NULL AFTER full_name,
  ADD KEY idx_reservation_invitees_username (username);
