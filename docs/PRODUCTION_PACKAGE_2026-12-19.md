# Production package 2026-12-19: Workspace guard + Inventory + Rooms (CMS, 9 files, no migration)

Package: `cms_prod_workspace_20261219.tar.gz` (18,830 bytes), sha256 `43ee05ca63c5f658ed5e3a1df06a46f163c41137f89cdd601aa86f09d768062e`.
Upload to `/tmp` (MobaXterm). Nothing here changes data; no migration; no app release needed for the server part.

| File | on production NOW | after |
|---|---|---|
| app/Http/Kernel.php | e1188479 | 1f7e3a7f |
| app/Http/Middleware/ConnectPullGuard.php | not there | 78360fe2 |
| app/ConnectStaffAccess.php | 3c2a949f | b5717036 |
| app/Support/ConnectStaffSync.php | 940d6736 | eac92b23 |
| app/Support/ConnectInventory.php | not there | 19c04926 |
| app/Support/ConnectRooms.php | not there | 804a7de9 |
| app/Http/Controllers/Api/V2/ConnectInventoryController.php | not there | e6365f59 |
| app/Http/Controllers/Api/V2/ConnectRoomsController.php | not there | 02f8e9f9 |
| routes/api.php | b3058849 | 59ef2f60 |

Order: 1 check, 2 apply, 3 .env timeout, 4 staff refresh, 5 route count.
Backup: /root/workspace_before_20261219.tar.gz (the 4 existing files) and /root/env_before_fpmconnect_timeout_20261219 (.env). Both stay until the owner says.
Rollback: `cd /home/fpm/public_html && tar -xzf /root/workspace_before_20261219.tar.gz --no-same-owner && php8.2 artisan route:clear && systemctl reload php8.2-fpm` (the 5 new files may stay; nothing calls them without the new routes).
