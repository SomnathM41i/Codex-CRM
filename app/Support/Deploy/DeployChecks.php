<?php

namespace App\Support\Deploy;

use App\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only health checks for the deployment console. Every check is self-contained: one that
 * throws (no database yet, missing table) is reported as a failure, never as an error page.
 * No check prints a secret, only whether it is set.
 */
final class DeployChecks
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const HEARTBEAT_KEY = 'crm:scheduler:heartbeat';

    private const EXTENSIONS = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml', 'zip'];

    /**
     * @return array<string, list<array{label: string, status: string, detail: string}>>
     */
    public function all(): array
    {
        return [
            'Server' => [
                $this->check('PHP version', fn () => version_compare(PHP_VERSION, '8.2.0', '>=')
                    ? [self::OK, PHP_VERSION]
                    : [self::FAIL, PHP_VERSION.' — PHP 8.2 or newer is required']),
                $this->check('PHP extensions', function () {
                    $missing = array_values(array_filter(self::EXTENSIONS, fn (string $ext) => ! extension_loaded($ext)));

                    return $missing === [] ? [self::OK, 'All required extensions loaded'] : [self::FAIL, 'Missing: '.implode(', ', $missing)];
                }),
                $this->check('Background processes (proc_open)', fn () => $this->functionUsable('proc_open')
                    ? [self::OK, 'Available — the scheduler can start queued work']
                    : [self::FAIL, 'Disabled by the host. The cron scheduler needs it; ask the host to enable proc_open.']),
                $this->check('Upload limit', function () {
                    $upload = (string) ini_get('upload_max_filesize');
                    $post = (string) ini_get('post_max_size');
                    $ok = $this->bytes($upload) >= 10 * 1024 * 1024 && $this->bytes($post) >= 10 * 1024 * 1024;

                    return [$ok ? self::OK : self::WARN, "upload_max_filesize {$upload}, post_max_size {$post}".($ok ? '' : ' — lead imports need at least 10M')];
                }),
                $this->check('Writable folders', function () {
                    $paths = ['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];
                    $bad = array_values(array_filter($paths, fn (string $p) => ! is_writable(base_path($p))));

                    return $bad === [] ? [self::OK, 'storage/ and bootstrap/cache are writable'] : [self::FAIL, 'Not writable: '.implode(', ', $bad)];
                }),
                $this->check('Frontend build', fn () => is_file(public_path('build/manifest.json'))
                    ? [self::OK, 'public/build/manifest.json present']
                    : [self::FAIL, 'public/build is missing — upload the release zip, which includes it']),
                $this->check('Storage link', fn () => file_exists(public_path('storage'))
                    ? [self::OK, 'public/storage exists']
                    : [self::WARN, 'Missing — run "Create storage link"']),
            ],
            'Configuration' => [
                $this->check('Application key', fn () => filled(config('app.key'))
                    ? [self::OK, 'Set']
                    : [self::FAIL, 'APP_KEY is empty — sessions and encryption will not work']),
                $this->check('Environment', fn () => app()->environment('production')
                    ? [self::OK, 'production']
                    : [self::WARN, app()->environment().' — set APP_ENV=production on the live server']),
                $this->check('Debug mode', fn () => config('app.debug')
                    ? [self::FAIL, 'APP_DEBUG=true shows code and secrets on errors — set it to false']
                    : [self::OK, 'Off']),
                $this->check('Site address', function () {
                    $url = (string) config('app.url');

                    return str_starts_with($url, 'https://') ? [self::OK, $url] : [self::WARN, ($url ?: '(empty)').' — APP_URL should be the https:// address of the site'];
                }),
                $this->check('Secure cookies', fn () => config('session.secure')
                    ? [self::OK, 'SESSION_SECURE_COOKIE=true']
                    : [self::WARN, 'Set SESSION_SECURE_COOKIE=true once the site runs on https']),
                $this->check('Mail', function () {
                    $mailer = (string) config('mail.default');

                    return in_array($mailer, ['log', 'array'], true)
                        ? [self::WARN, "MAIL_MAILER={$mailer} — emails (verification, password reset, alerts) are not sent"]
                        : [self::OK, $mailer.' via '.(config("mail.mailers.{$mailer}.host") ?: 'default host')];
                }),
                $this->check('Config cache', fn () => app()->configurationIsCached()
                    ? [self::OK, 'Cached — after editing .env, run "Rebuild caches"']
                    : [self::WARN, 'Not cached — run "Rebuild caches" for speed']),
                $this->check('Maintenance mode', fn () => app()->isDownForMaintenance()
                    ? [self::WARN, 'ON — visitors see the maintenance page']
                    : [self::OK, 'Off — site is live']),
            ],
            'Database' => [
                $this->check('Connection', function () {
                    DB::connection()->getPdo();

                    return [self::OK, DB::connection()->getDriverName().' — '.DB::connection()->getDatabaseName()];
                }),
                $this->check('Migrations', function () {
                    $pending = $this->pendingMigrations();

                    return $pending === 0 ? [self::OK, 'Up to date'] : [self::WARN, "{$pending} pending — run migrations"];
                }),
                $this->check('Platform admin', function () {
                    $exists = User::query()->withoutGlobalScopes()->where('platform_role', PlatformRole::SuperAdmin)->exists();

                    if (! $exists) {
                        return [self::WARN, 'None yet — set CRM_PLATFORM_ADMIN_EMAIL and CRM_PLATFORM_ADMIN_PASSWORD, then seed reference data'];
                    }

                    return filled(config('crm.platform_admin.password'))
                        ? [self::WARN, 'Created — now remove CRM_PLATFORM_ADMIN_PASSWORD from .env and rebuild caches']
                        : [self::OK, 'Present'];
                }),
            ],
            'Queue & scheduler' => [
                $this->check('Scheduler (cron)', function () {
                    $beat = Cache::store('file')->get(self::HEARTBEAT_KEY);

                    if (! is_numeric($beat)) {
                        return [self::FAIL, 'Never ran — add the cron line shown below'];
                    }

                    $age = now()->getTimestamp() - (int) $beat;

                    return $age <= 180 ? [self::OK, "Last ran {$age}s ago"] : [self::FAIL, 'Last ran '.round($age / 60).' minutes ago — check the cron job'];
                }),
                $this->check('Waiting jobs', function () {
                    if (config('queue.default') !== 'database') {
                        return [self::OK, 'Queue driver: '.config('queue.default')];
                    }

                    $count = DB::table((string) config('queue.connections.database.table', 'jobs'))->count();

                    return [$count > 200 ? self::WARN : self::OK, "{$count} waiting"];
                }),
                $this->check('Failed jobs', function () {
                    $count = DB::table((string) config('queue.failed.table', 'failed_jobs'))->count();

                    return [$count === 0 ? self::OK : self::WARN, $count === 0 ? 'None' : "{$count} failed — see storage/logs, then retry"];
                }),
            ],
        ];
    }

    public function pendingMigrations(): int
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return count($migrator->getMigrationFiles([database_path('migrations')]));
        }

        $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));

        return count(array_diff($files, $migrator->getRepository()->getRan()));
    }

    /**
     * The cron lines to paste into the hosting panel. PHP_BINARY is the binary serving this
     * request; on some hosts the CLI binary has another path (often /usr/local/bin/php).
     *
     * @return list<string>
     */
    public function cronLines(): array
    {
        $php = preg_match('/(fpm|cgi)/i', basename(PHP_BINARY)) !== 1 ? PHP_BINARY : 'php';

        return [sprintf('* * * * * cd %s && %s artisan schedule:run >> /dev/null 2>&1', base_path(), $php)];
    }

    /**
     * @param  callable(): array{0: string, 1: string}  $check
     * @return array{label: string, status: string, detail: string}
     */
    private function check(string $label, callable $check): array
    {
        try {
            [$status, $detail] = $check();
        } catch (Throwable $e) {
            $status = self::FAIL;
            $detail = 'Could not check: '.str($e->getMessage())->limit(180);
        }

        return ['label' => $label, 'status' => $status, 'detail' => $detail];
    }

    private function functionUsable(string $name): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return function_exists($name) && ! in_array($name, $disabled, true);
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
