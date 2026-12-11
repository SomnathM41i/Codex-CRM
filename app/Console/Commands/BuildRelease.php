<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * Builds an upload-ready zip for shared hosting, where Composer and Node are usually not
 * available: production vendor/ (no dev packages) and the compiled public/build are inside.
 *
 * Never packaged: .env, node_modules, tests, the frontend sources, logs, sessions, caches,
 * uploaded files and anything under .git. Run `npm run build` first.
 */
class BuildRelease extends Command
{
    protected $signature = 'crm:release
        {--output= : Folder for the zip (default storage/app/releases)}
        {--keep-staging : Keep the staging folder for inspection}
        {--push : Commit the build to a deploy branch on GitHub instead of writing a zip}
        {--branch=production : The deploy branch used with --push}';

    protected $description = 'Package the application for shared hosting: a zip, or (--push) a built deploy branch on GitHub';

    /** Top-level entries copied as they are (subject to the exclusions below). */
    private const INCLUDE = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'artisan', 'composer.json', 'composer.lock', 'DEPLOYMENT.md'];

    /** Relative paths (prefix match, forward slashes) never copied. */
    private const EXCLUDE = [
        'bootstrap/cache/', 'bootstrap/ssr', 'public/hot', 'public/storage',
        'resources/js', 'resources/css', 'database/database.sqlite',
    ];

    public function handle(): int
    {
        $manifest = public_path('build/manifest.json');

        if (! is_file($manifest)) {
            $this->error('public/build is missing. Run "npm run build" first.');

            return self::FAILURE;
        }

        if ($this->newestFileTime(resource_path('js')) > filemtime($manifest)) {
            $this->warn('resources/js changed after the last frontend build. Run "npm run build" if those changes should ship.');
        }

        $stamp = now()->format('Ymd-His');
        $staging = storage_path("app/releases/staging-{$stamp}");
        $outputDir = rtrim((string) ($this->option('output') ?: storage_path('app/releases')), '/\\');
        $zipPath = "{$outputDir}/codex-crm-{$stamp}.zip";

        File::ensureDirectoryExists($staging);
        File::ensureDirectoryExists($outputDir);

        try {
            $this->components->task('Copying application files', fn () => $this->copyApplication($staging));
            $this->components->task('Creating empty storage folders', fn () => $this->storageSkeleton($staging));
            $this->components->task('Adding hosting files', fn () => $this->hostingFiles($staging));

            $composer = null;
            $this->components->task('Installing production PHP packages (composer --no-dev)', function () use ($staging, &$composer) {
                $composer = Process::path($staging)->timeout(900)->env(['COMPOSER_NO_INTERACTION' => '1'])
                    ->run(['composer', 'install', '--no-dev', '--optimize-autoloader', '--classmap-authoritative', '--no-interaction', '--no-progress', '--prefer-dist']);

                return $composer->successful();
            });

            if ($composer === null || ! $composer->successful()) {
                $this->error('composer install failed:');
                $this->line((string) ($composer?->errorOutput() ?: $composer?->output()));

                return self::FAILURE;
            }

            $boot = Process::path($staging)->timeout(120)
                ->env(['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_ENV' => 'production', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'])
                ->run([PHP_BINARY, 'artisan', 'route:list', '--path=deploy']);

            if (! $boot->successful()) {
                $this->error('The packaged application does not boot without dev packages:');
                $this->line($boot->errorOutput() ?: $boot->output());

                return self::FAILURE;
            }

            $this->components->task('Removing build-time caches', fn () => $this->clearBootstrapCache($staging));

            if ($this->option('push')) {
                return $this->pushBranch($staging, (string) $this->option('branch'));
            }

            $count = 0;
            $this->components->task('Writing zip', function () use ($staging, $zipPath, &$count) {
                $count = $this->zip($staging, $zipPath);

                return true;
            });
        } finally {
            if (! $this->option('keep-staging')) {
                File::deleteDirectory($staging);
            }
        }

        $this->newLine();
        $this->components->info(sprintf('Release ready: %s (%s files, %s MB)', $zipPath, number_format($count), number_format(filesize($zipPath) / 1048576, 1)));
        $this->line('  Next: follow DEPLOYMENT.md — upload, unzip, create .env, then open /deploy.');
        $this->line('  A fresh APP_KEY for a NEW installation (keep the existing one when updating):');
        $this->line('  APP_KEY=base64:'.base64_encode(random_bytes(32)));
        $this->line('  A fresh CRM_DEPLOY_KEY: '.bin2hex(random_bytes(24)));

        return self::SUCCESS;
    }

    private function copyApplication(string $staging): bool
    {
        foreach (self::INCLUDE as $entry) {
            $source = base_path($entry);

            if (is_file($source)) {
                File::copy($source, "{$staging}/{$entry}");

                continue;
            }

            if (! is_dir($source)) {
                continue;
            }

            foreach ($this->files($source) as $file) {
                $relative = $entry.'/'.$this->relative($source, $file->getPathname());

                if ($this->excluded($relative)) {
                    continue;
                }

                File::ensureDirectoryExists(dirname("{$staging}/{$relative}"));
                File::copy($file->getPathname(), "{$staging}/{$relative}");
            }
        }

        File::copy(base_path('.env.production.example'), "{$staging}/.env.example");

        return true;
    }

    /**
     * Commits the staged build to the deploy branch and pushes it to the same remote as this
     * project (origin). The branch's git data lives in storage/app/releases/{branch}.git, apart
     * from the staging folder, so every release is one commit on top of the previous one and the
     * host only has to "pull". The source branch is never touched.
     */
    private function pushBranch(string $staging, string $branch): int
    {
        if (preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) !== 1 || in_array($branch, ['master', 'main'], true)) {
            $this->error("Refusing to push the build to branch [{$branch}].");

            return self::FAILURE;
        }

        $remote = trim(Process::path(base_path())->run(['git', 'remote', 'get-url', 'origin'])->output());

        if ($remote === '') {
            $this->error('This project has no "origin" remote to push to.');

            return self::FAILURE;
        }

        $source = trim(Process::path(base_path())->run(['git', 'rev-parse', '--short', 'HEAD'])->output()) ?: 'unknown';
        $dirty = trim(Process::path(base_path())->run(['git', 'status', '--porcelain'])->output()) !== '';

        if ($dirty) {
            $this->warn('The project has uncommitted changes; they are included in this build. Commit them to keep master and the deploy branch in step.');
        }

        $gitDir = storage_path('app/releases/'.str_replace('/', '-', $branch).'.git');
        $git = fn (array $args) => Process::path($staging)->timeout(600)
            ->run(array_merge(['git', '--git-dir='.$gitDir, '--work-tree='.$staging], $args));

        if (! is_dir($gitDir)) {
            $git(['init', '-q']);
        }

        $git(['config', 'core.bare', 'false']);
        $git(['config', 'core.autocrlf', 'false']);
        $git(['remote', 'remove', 'origin']);
        $git(['remote', 'add', 'origin', $remote]);
        $git(['symbolic-ref', 'HEAD', "refs/heads/{$branch}"]);

        // Continue the branch's history when it already exists on GitHub.
        if ($git(['fetch', '-q', '--depth=1', 'origin', $branch])->successful()) {
            $git(['reset', '-q', '--mixed', 'FETCH_HEAD']);
        }

        // --force: a package's own .gitignore must not drop files the server needs.
        $add = $git(['add', '-A', '--force', '.']);

        if (! $add->successful()) {
            $this->error('git add failed: '.$add->errorOutput());

            return self::FAILURE;
        }

        if ($git(['diff', '--cached', '--quiet'])->successful() && $git(['rev-parse', '-q', '--verify', 'HEAD'])->successful()) {
            $this->components->info("Nothing changed since the last build on [{$branch}].");

            return self::SUCCESS;
        }

        $message = sprintf("Release %s from %s%s\n\nBuilt by php artisan crm:release --push. Do not edit this branch by hand.", now()->format('Y-m-d H:i'), $source, $dirty ? ' (+ uncommitted changes)' : '');
        $commit = $git(['commit', '-q', '-m', $message]);

        if (! $commit->successful()) {
            $this->error('git commit failed: '.($commit->errorOutput() ?: $commit->output()));

            return self::FAILURE;
        }

        $push = null;
        $this->components->task("Pushing to origin/{$branch}", function () use ($git, $branch, &$push) {
            $push = $git(['push', '-q', 'origin', "HEAD:refs/heads/{$branch}"]);

            return $push->successful();
        });

        if ($push === null || ! $push->successful()) {
            $this->error('git push failed: '.($push?->errorOutput() ?: $push?->output()));

            return self::FAILURE;
        }

        $this->newLine();
        $this->components->info("Build pushed to [{$branch}] (from {$source}).");
        $this->line('  On the server: pull the branch (cPanel → Git Version Control → Update from Remote),');
        $this->line('  then open /deploy and click "Run full deployment". See DEPLOYMENT.md.');

        return self::SUCCESS;
    }

    private function storageSkeleton(string $staging): bool
    {
        $dirs = ['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];

        foreach ($dirs as $dir) {
            File::ensureDirectoryExists("{$staging}/{$dir}");
            File::put("{$staging}/{$dir}/.gitignore", "*\n!.gitignore\n");
        }

        return true;
    }

    /**
     * Used only when the hosting panel cannot point the domain at public/: everything is
     * routed into public/, and nothing outside it (.env, storage, vendor) can be fetched.
     */
    private function hostingFiles(string $staging): bool
    {
        File::put("{$staging}/.htaccess", <<<'HTACCESS'
            # Fallback for hosts where the domain points at this folder instead of public/.
            # Better: point the domain's document root at the public/ folder (see DEPLOYMENT.md).
            Options -Indexes

            <IfModule mod_rewrite.c>
                RewriteEngine On
                RewriteCond %{REQUEST_URI} !^/public/
                RewriteRule ^(.*)$ public/$1 [L]
            </IfModule>

            # If mod_rewrite is missing, refuse everything rather than expose .env or code.
            <IfModule !mod_rewrite.c>
                Require all denied
            </IfModule>

            <FilesMatch "^\.">
                Require all denied
            </FilesMatch>
            HTACCESS);

        // For servers that pull the deploy branch with git: what the server creates stays untracked.
        File::put("{$staging}/.gitignore", "/.env\n/.env.backup\n/public/storage\n/public/hot\n");

        return true;
    }

    private function clearBootstrapCache(string $staging): bool
    {
        foreach (glob("{$staging}/bootstrap/cache/*.php") ?: [] as $file) {
            // packages.php and services.php are rebuilt on the server on first request.
            unlink($file);
        }

        // Anything the boot check wrote under storage/ (logs, compiled views): only the
        // .gitignore placeholders ship.
        foreach ($this->files("{$staging}/storage") as $file) {
            if ($file->getFilename() !== '.gitignore') {
                unlink($file->getPathname());
            }
        }

        return true;
    }

    private function zip(string $staging, string $zipPath): int
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot write {$zipPath}");
        }

        $count = 0;

        foreach ($this->files($staging) as $file) {
            $zip->addFile($file->getPathname(), $this->relative($staging, $file->getPathname()));
            $count++;
        }

        $zip->close();

        return $count;
    }

    /** @return iterable<SplFileInfo> */
    private function files(string $dir): iterable
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                yield $file;
            }
        }
    }

    private function relative(string $base, string $path): string
    {
        return ltrim(str_replace('\\', '/', substr($path, strlen($base))), '/');
    }

    private function excluded(string $relative): bool
    {
        if (str_contains($relative, '/.git/') || str_ends_with($relative, '.DS_Store')) {
            return true;
        }

        foreach (self::EXCLUDE as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function newestFileTime(string $dir): int
    {
        $newest = 0;

        foreach ($this->files($dir) as $file) {
            $newest = max($newest, (int) $file->getMTime());
        }

        return $newest;
    }
}
