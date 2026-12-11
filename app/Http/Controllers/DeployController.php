<?php

namespace App\Http\Controllers;

use App\Support\Audit\AuditLogger;
use App\Support\Deploy\DeployAccess;
use App\Support\Deploy\DeployActions;
use App\Support\Deploy\DeployChecks;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The key-protected deployment console at /deploy (see DeployAccess for the gate).
 *
 * The routes sit outside the web middleware group on purpose: no session, no database and no
 * Inertia are needed to open the page, so it still works on a fresh server with no tables, with
 * a broken session driver, or in maintenance mode.
 */
class DeployController extends Controller
{
    public function __construct(
        private readonly DeployAccess $access,
        private readonly DeployActions $actions,
        private readonly DeployChecks $checks,
    ) {}

    public function show(Request $request): Response
    {
        $this->ensureEnabled();

        $session = $this->access->session($request);

        if ($session === null) {
            return $this->page('deploy.unlock', [
                'lockedOut' => $this->access->lockedOut($request),
                'attemptsLeft' => $this->access->attemptsLeft($request),
                'error' => $request->query('error') === '1',
            ]);
        }

        return $this->page('deploy.console', [
            'token' => $session['token'],
            'expires' => $session['expires'],
            'checks' => $this->checks->all(),
            'actions' => $this->actions->all(),
            'cronLines' => $this->checks->cronLines(),
            'result' => Cache::store('file')->pull($this->resultKey($session['token'])),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $this->ensureEnabled();

        $given = $request->input('key');

        if (! is_string($given) || ! $this->access->attempt($request, $given)) {
            $this->log('unlock_failed', $request, ['locked_out' => $this->access->lockedOut($request)]);

            return redirect()->route('deploy.show', ['error' => 1]);
        }

        $this->log('unlocked', $request);

        return redirect()->route('deploy.show')->withCookie($this->access->unlockCookie($request));
    }

    public function lock(Request $request): RedirectResponse
    {
        $this->ensureEnabled();

        return redirect()->route('deploy.show')->withCookie($this->access->lockCookie());
    }

    public function run(Request $request, string $action): RedirectResponse
    {
        $this->ensureEnabled();

        $session = $this->access->session($request);

        abort_if($session === null || ! $this->access->validToken($request), 403);
        abort_unless($this->actions->exists($action), 404);

        $store = Cache::store('file')->getStore();
        abort_unless($store instanceof LockProvider, 500, 'The file cache cannot hold locks.');
        $lock = $store->lock('crm:deploy:running', 600);

        if (! $lock->get()) {
            $result = ['ok' => false, 'steps' => [[
                'command' => $action, 'exit' => 1, 'seconds' => 0.0,
                'output' => 'Another deployment action is still running. Wait for it to finish, then reload this page.',
            ]]];
        } else {
            try {
                @set_time_limit(600);
                @ignore_user_abort(true);
                $result = $this->actions->run($action);
            } finally {
                $lock->release();
            }
        }

        $this->log('ran', $request, [
            'action' => $action,
            'ok' => $result['ok'],
            'steps' => array_map(fn (array $s) => ['command' => $s['command'], 'exit' => $s['exit']], $result['steps']),
        ]);

        Cache::store('file')->put($this->resultKey($session['token']), [
            'action' => $action,
            'label' => $this->actions->all()[$action]['label'],
            'at' => now()->toDateTimeString(),
        ] + $result, now()->addMinutes(10));

        return redirect()->route('deploy.show');
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->access->enabled(), 404);
    }

    /** @param  array<string, mixed>  $data */
    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function resultKey(string $token): string
    {
        return 'crm:deploy:result:'.sha1($token);
    }

    /**
     * Writes to storage/logs/deploy.log always, and to the platform audit log when the
     * database is reachable (it may not be yet on a first install).
     *
     * @param  array<string, mixed>  $context
     */
    private function log(string $event, Request $request, array $context = []): void
    {
        $context += ['ip' => $request->ip(), 'user_agent' => (string) $request->userAgent()];

        try {
            $this->deployLog()->info("deploy.{$event}", $context);
        } catch (Throwable) {
            // Logging must never stop a deployment.
        }

        try {
            app(AuditLogger::class)->record("deploy.{$event}", null, [], $context);
        } catch (Throwable) {
            // No database or no audit table yet: deploy.log has the entry.
        }
    }

    private function deployLog(): LoggerInterface
    {
        return Log::build(['driver' => 'single', 'path' => storage_path('logs/deploy.log')]);
    }
}
