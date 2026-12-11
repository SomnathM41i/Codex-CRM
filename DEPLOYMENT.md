# Deploying Codex CRM to shared hosting

This guide is for a Linux shared hosting account with a control panel such as cPanel. You need a
file manager, a MySQL database, and cron jobs. SSH, Composer and Node are **not** needed on the
server: the built `production` branch on GitHub already contains everything, and the deployment console at `/deploy` does
the rest from the browser.

## What you need

| Item | Notes |
|---|---|
| PHP 8.2 or newer | With bcmath, ctype, curl, dom, fileinfo, mbstring, openssl, pdo_mysql, tokenizer, xml and zip. The console checks all of them. |
| `proc_open` enabled | The cron scheduler needs it. The console checks it. |
| MySQL 8 (or MariaDB 10.6+) | One empty database and one user with all privileges on it. |
| An SMTP mailbox | For verification emails, password resets and alerts. |
| HTTPS on the domain | Turn on the free certificate (AutoSSL / Let's Encrypt) in the panel. |

## How a release travels

```
your computer                          GitHub                          server
npm run build          ──push──▶  master      (source only)
php artisan crm:release --push ─▶ production  (built app)  ──pull──▶  app folder
                                                                       then /deploy → Run full deployment
```

- **`master`** holds the source code only, as before.
- **`production`** is built by `crm:release --push`. It contains everything the server needs to
  run: production PHP packages in `vendor/` and the compiled frontend in `public/build/`. It
  contains no tests, no `node_modules`, no frontend sources and never a `.env`. Never edit it by
  hand; each release adds one commit to it.

## 1. Build and push a release (on your computer)

```bash
git add -A && git commit -m "..."   # commit your work first
git push origin master
npm run build
php artisan crm:release --push
```

`crm:release --push` warns when there are uncommitted changes, because they would be in the build
but not on `master`.

## 2. First installation

1. **Create the database.** In the panel, create a MySQL database and a user, and give the user
   all privileges on it. Write down the database name, user name and password.
2. **Get the code onto the server.** In cPanel, open **Git™ Version Control → Create**:
   - Clone URL: `https://github.com/<owner>/<repo>.git`.
     - For a **private** repository, use the SSH URL (`git@github.com:<owner>/<repo>.git`).
     - Before that, create an SSH key in cPanel (**SSH Access → Manage SSH Keys**).
     - Add its public key to the GitHub repository (**Settings → Deploy keys**, read-only).
   - Repository path: a folder **outside** `public_html`, for example `/home/<account>/codex-crm`.
   - After the clone, set **Checked-Out Branch** to `production`.
3. **Point the domain at `public/`.** In the panel (Domains, or the subdomain's settings), set
   the document root to `/home/<account>/codex-crm/public`.
   *If your host cannot change the document root:* clone into the domain's folder instead. The
   `.htaccess` file on the `production` branch sends every request to `public/` and refuses
   everything else, so `.env` and the code cannot be downloaded.
4. **Create `.env`.** In the application folder, copy `.env.example` to `.env` and fill in every
   value marked REQUIRED:
   - `APP_KEY`: generate it on your computer with `php artisan key:generate --show`.
   - `APP_URL`: the https address.
   - `DB_*`: the database details from step 1.
   - `MAIL_*`: the mailbox's SMTP details.
   - `CRM_PLATFORM_ADMIN_EMAIL` and `CRM_PLATFORM_ADMIN_PASSWORD`: your platform login.
   - `CRM_DEPLOY_KEY`: generate it with `php -r "echo bin2hex(random_bytes(24));"`.

   `.env` is never on GitHub, and a pull never touches it.
5. **Open `https://<your-domain>/deploy`**, enter the deployment key, and click
   **Run full deployment**. It runs the migrations, seeds the reference data (roles, permissions,
   business types and the platform admin), builds the caches and restarts the queue. It never
   creates demo data.
6. **Create the storage link.** Click **Create storage link**.
7. **Add the cron job.** Copy the line shown on the console into the panel (Cron Jobs → Once per
   minute). If the host's PHP command differs from the one shown, use the host's.
   About two minutes later, the **Scheduler (cron)** check turns green.
8. **Remove the admin password.** Delete the value of `CRM_PLATFORM_ADMIN_PASSWORD` from `.env`,
   then click **Rebuild caches**.
9. **Work through the health checks** until nothing is red. Yellow items are advice; read each one.
10. Sign in at `/login` as the platform admin. You'll be asked to set up two-factor authentication.

## 3. Updating to a new version

1. On your computer: commit and push `master`, run `npm run build`, then
   `php artisan crm:release --push`.
2. **Back up the database** (panel → phpMyAdmin → Export, or the host's backup tool).
3. Open `/deploy` and click **Turn maintenance on**.
4. In cPanel → **Git™ Version Control → Manage → Pull or Deploy → Update from Remote**.
   Your `.env`, uploaded files and logs are not in git, so they stay as they are.
5. On `/deploy`, click **Run full deployment**. It turns maintenance off at the end.

If a step fails, the site **stays in maintenance mode** and the console shows that step's output.
Fix the cause, then run it again, or click **Turn maintenance off** if the old version is fine.

**Without git on the host:**
1. Run `php artisan crm:release` without `--push`. It writes the same build as a zip to
   `storage/app/releases/`.
2. Upload the zip with the file manager and extract it over the application folder.
3. Follow the same steps as above.

## The deployment console (`/deploy`)

- It exists only while `CRM_DEPLOY_KEY` is set to at least 32 characters. Otherwise the page
  returns 404.
- After 5 wrong keys, the network is locked out for 15 minutes.
- An unlock lasts 30 minutes (`CRM_DEPLOY_UNLOCK_MINUTES`). Changing the key ends every unlock.
- Only a fixed list of commands can run. None of them deletes data: there is no fresh, reset,
  rollback or wipe.
- Every unlock, failed key and action is written to `storage/logs/deploy.log` and to the
  platform audit log.
- It keeps working in maintenance mode and before the database exists.
- To switch it off between deployments, empty `CRM_DEPLOY_KEY` and click **Rebuild caches**
  first. While the configuration is cached, changes to `.env` take effect only after a rebuild.
  If you are locked out because of a cached configuration, delete
  `bootstrap/cache/config.php` in the file manager.

## Troubleshooting

| Symptom | Fix |
|---|---|
| "500 Server Error" everywhere | Check `storage/logs/laravel-<date>.log`. Usually `APP_KEY` is missing or the database details are wrong. Never turn on `APP_DEBUG` on a live site. |
| `.env` change has no effect | Click **Rebuild caches**, or delete `bootstrap/cache/config.php`. |
| Imports or exports stay "queued" | The cron job is not running: check the **Scheduler (cron)** health check and the cron line. |
| Emails are not arriving | Check `MAIL_*`, then the **Mail** health check. Ask the host whether outgoing SMTP is allowed. |
| Images or files 404 | Click **Create storage link**. If the host blocks symlinks, ask them to allow it. |
| Locked out of `/deploy` | Wait 15 minutes. If you have forgotten the key, set a new one in `.env`. |
