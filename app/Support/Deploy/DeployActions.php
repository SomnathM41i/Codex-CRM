<?php

namespace App\Support\Deploy;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * The fixed list of things the deployment console may run. Nothing outside this list can be
 * run: the action name in the URL is only a lookup key. Every command runs in-process through
 * Artisan::call, so no shell, exec or proc_open is needed (shared hosting often disables them).
 *
 * Deliberately absent: migrate:fresh, migrate:reset, migrate:rollback, db:wipe, and any demo
 * seeding. DatabaseSeeder only seeds reference data (permissions, business types, the first
 * platform admin) outside the local environment, and every seeder is safe to run again.
 */
final class DeployActions
{
    /**
     * @return array<string, array{label: string, group: string, help: string, confirm: string|null, steps: list<array{0: string, 1: array<string, mixed>}>}>
     */
    public function all(): array
    {
        return [
            'deploy' => [
                'label' => 'Run full deployment',
                'group' => 'Deploy',
                'help' => 'Maintenance on → migrate → seed reference data → rebuild caches → restart queue workers → maintenance off. Stops at the first failure and leaves the site in maintenance so you can fix it.',
                'confirm' => 'Run the full deployment now? The site shows a maintenance page while it runs.',
                'steps' => [
                    ['down', ['--retry' => 60]],
                    ['migrate', ['--force' => true]],
                    ['db:seed', ['--force' => true]],
                    ['optimize:clear', []],
                    ['optimize', []],
                    ['queue:restart', []],
                    ['up', []],
                ],
            ],
            'migrate-status' => [
                'label' => 'Show migration status',
                'group' => 'Database',
                'help' => 'Read-only list of migrations and whether each has run.',
                'confirm' => null,
                'steps' => [['migrate:status', []]],
            ],
            'migrate' => [
                'label' => 'Run pending migrations',
                'group' => 'Database',
                'help' => 'php artisan migrate --force. Only runs migrations that have not run yet; never drops tables.',
                'confirm' => 'Run pending database migrations? Take a database backup first.',
                'steps' => [['migrate', ['--force' => true]]],
            ],
            'seed' => [
                'label' => 'Seed reference data',
                'group' => 'Database',
                'help' => 'Permissions and roles, business types, and the first platform admin from CRM_PLATFORM_ADMIN_*. Safe to run again; never creates demo data in production.',
                'confirm' => 'Seed reference data now?',
                'steps' => [['db:seed', ['--force' => true]]],
            ],
            'optimize' => [
                'label' => 'Rebuild caches',
                'group' => 'Caches',
                'help' => 'Clears, then caches config, routes, views and events. Run after every upload or .env change.',
                'confirm' => null,
                'steps' => [['optimize:clear', []], ['optimize', []]],
            ],
            'optimize-clear' => [
                'label' => 'Clear all caches',
                'group' => 'Caches',
                'help' => 'Removes cached config, routes, views and events. Use when a change in .env does not show up.',
                'confirm' => null,
                'steps' => [['optimize:clear', []]],
            ],
            'storage-link' => [
                'label' => 'Create storage link',
                'group' => 'Files',
                'help' => 'Links public/storage to storage/app/public. Some hosts block symlinks: the output says so.',
                'confirm' => null,
                'steps' => [['storage:link', []]],
            ],
            'queue-work' => [
                'label' => 'Process queued jobs now',
                'group' => 'Queue',
                'help' => 'Works through waiting jobs (imports, exports, notifications) for up to 50 seconds. The cron job does this every minute on its own.',
                'confirm' => null,
                'steps' => [['queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]]],
            ],
            'queue-restart' => [
                'label' => 'Restart queue workers',
                'group' => 'Queue',
                'help' => 'Tells running workers to stop after their current job so they load the new code.',
                'confirm' => null,
                'steps' => [['queue:restart', []]],
            ],
            'queue-retry' => [
                'label' => 'Retry failed jobs',
                'group' => 'Queue',
                'help' => 'Puts every failed job back on the queue.',
                'confirm' => 'Retry every failed job?',
                'steps' => [['queue:retry', ['id' => ['all']]]],
            ],
            'schedule-run' => [
                'label' => 'Run scheduler once',
                'group' => 'Queue',
                'help' => 'Runs whatever the scheduler has due right now, as the cron job would.',
                'confirm' => null,
                'steps' => [['schedule:run', []]],
            ],
            'down' => [
                'label' => 'Turn maintenance on',
                'group' => 'Maintenance',
                'help' => 'Visitors see a maintenance page. This console keeps working.',
                'confirm' => 'Take the site offline for visitors?',
                'steps' => [['down', ['--retry' => 60]]],
            ],
            'up' => [
                'label' => 'Turn maintenance off',
                'group' => 'Maintenance',
                'help' => 'Brings the site back for visitors.',
                'confirm' => null,
                'steps' => [['up', []]],
            ],
        ];
    }

    public function exists(string $action): bool
    {
        return array_key_exists($action, $this->all());
    }

    /**
     * Runs each step in order and stops at the first one that fails.
     *
     * @return array{ok: bool, steps: list<array{command: string, exit: int, output: string, seconds: float}>}
     */
    public function run(string $action): array
    {
        $definition = $this->all()[$action];
        $results = [];

        foreach ($definition['steps'] as [$command, $arguments]) {
            $started = microtime(true);
            $output = new BufferedOutput;

            try {
                $exit = Artisan::call($command, $arguments, $output);
                $text = $output->fetch();
            } catch (Throwable $e) {
                $exit = 1;
                $text = $output->fetch().get_class($e).': '.$e->getMessage();
            }

            $results[] = [
                'command' => $this->describe($command, $arguments),
                'exit' => $exit,
                'output' => trim($text) === '' ? '(no output)' : trim($text),
                'seconds' => round(microtime(true) - $started, 2),
            ];

            if ($exit !== 0) {
                return ['ok' => false, 'steps' => $results];
            }
        }

        return ['ok' => true, 'steps' => $results];
    }

    /** @param  array<string, mixed>  $arguments */
    private function describe(string $command, array $arguments): string
    {
        $parts = ['php artisan', $command];

        foreach ($arguments as $name => $value) {
            $parts[] = match (true) {
                $value === true => $name,
                is_array($value) => implode(' ', $value),
                default => $name.'='.$value,
            };
        }

        return implode(' ', $parts);
    }
}
