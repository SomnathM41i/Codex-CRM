<?php

namespace App\Support\Deploy;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Who may use the deployment console.
 *
 *  - Off (404) unless CRM_DEPLOY_KEY is set and at least crm.deploy.min_key_length long.
 *  - The key is typed into a form (never in a URL, so it never reaches access logs) and compared
 *    in constant time. Wrong attempts are counted per IP in the FILE cache (works before the
 *    database exists); after max_attempts the IP is locked out for lockout_minutes.
 *  - A correct key sets an encrypted, HttpOnly, SameSite=Strict cookie that holds an expiry, a
 *    fingerprint of the key (changing the key in .env ends every unlock) and a random form token
 *    that each action must send back (CSRF protection without a session).
 */
final class DeployAccess
{
    public const COOKIE = 'crm_deploy';

    public function enabled(): bool
    {
        return strlen($this->key()) >= (int) config('crm.deploy.min_key_length', 32);
    }

    public function lockedOut(Request $request): bool
    {
        return (int) $this->cache()->get($this->attemptsKey($request), 0) >= (int) config('crm.deploy.max_attempts', 5);
    }

    public function attempt(Request $request, string $given): bool
    {
        if ($this->lockedOut($request)) {
            return false;
        }

        if (hash_equals($this->key(), $given)) {
            $this->cache()->forget($this->attemptsKey($request));

            return true;
        }

        $key = $this->attemptsKey($request);
        $this->cache()->put($key, (int) $this->cache()->get($key, 0) + 1, now()->addMinutes((int) config('crm.deploy.lockout_minutes', 15)));

        return false;
    }

    public function attemptsLeft(Request $request): int
    {
        return max(0, (int) config('crm.deploy.max_attempts', 5) - (int) $this->cache()->get($this->attemptsKey($request), 0));
    }

    /** @return array{expires: int, token: string}|null */
    public function session(Request $request): ?array
    {
        $raw = $request->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($data) || ! isset($data['expires'], $data['token'], $data['key'])) {
            return null;
        }

        if ((int) $data['expires'] < now()->getTimestamp() || ! hash_equals($this->fingerprint(), (string) $data['key'])) {
            return null;
        }

        return ['expires' => (int) $data['expires'], 'token' => (string) $data['token']];
    }

    public function validToken(Request $request): bool
    {
        $session = $this->session($request);

        return $session !== null && hash_equals($session['token'], (string) $request->input('_deploy_token'));
    }

    public function unlockCookie(Request $request): Cookie
    {
        $minutes = max(1, (int) config('crm.deploy.unlock_minutes', 30));
        $value = json_encode([
            'expires' => now()->addMinutes($minutes)->getTimestamp(),
            'token' => Str::random(40),
            'key' => $this->fingerprint(),
        ], JSON_THROW_ON_ERROR);

        return cookie(self::COOKIE, $value, $minutes, '/deploy', null, $request->isSecure(), true, false, 'strict');
    }

    public function lockCookie(): Cookie
    {
        return cookie()->forget(self::COOKIE, '/deploy');
    }

    private function key(): string
    {
        return (string) config('crm.deploy.key');
    }

    private function fingerprint(): string
    {
        return hash_hmac('sha256', $this->key(), (string) config('app.key'));
    }

    private function attemptsKey(Request $request): string
    {
        return 'crm:deploy:attempts:'.sha1((string) $request->ip());
    }

    private function cache(): Repository
    {
        return Cache::store('file');
    }
}
