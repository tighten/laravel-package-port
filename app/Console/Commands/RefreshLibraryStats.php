<?php

namespace App\Console\Commands;

use App\Catalog\Library;
use App\Catalog\PortCatalog;
use App\Catalog\PortManifest;
use App\Catalog\Ref;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

#[Signature('ports:refresh-library-stats')]
#[Description('Pull release, star, download, framework version and parity details for Rust and Go libraries into data/library-stats.json')]
class RefreshLibraryStats extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PortCatalog $catalog): int
    {
        $statsPath = $catalog->path('library-stats.json');
        $previousFile = is_file($statsPath) ? json_decode(file_get_contents($statsPath), true) : [];
        $previous = $previousFile['libraries'] ?? [];
        $stats = [];
        $failures = 0;

        $libraries = $catalog->libraries()->filter(fn (Library $library): bool => $this->repository($library) !== null);

        $this->withProgressBar($libraries->chunk(10), function ($chunk) use (&$stats, &$failures, $previous): void {
            foreach ($chunk as $ref => $library) {
                $found = $this->fetch($library);

                if ($found === null) {
                    $failures++;
                    $found = $previous[$ref] ?? null;
                }

                if ($found !== null) {
                    $stats[$ref] = $found;
                }
            }
        });

        ksort($stats);

        file_put_contents($statsPath, json_encode([
            'generated_at' => now()->toIso8601String(),
            'frameworks' => array_filter([
                'go' => $this->latestGoFramework() ?? ($previousFile['frameworks']['go'] ?? null),
                'rust' => $this->latestRustFramework() ?? ($previousFile['frameworks']['rust'] ?? null),
            ]),
            'framework_releases' => array_filter([
                'go' => $this->goVersions('go.laravel.com') ?: ($previousFile['framework_releases']['go'] ?? null),
                'rust' => $this->rustFrameworkReleases() ?: ($previousFile['framework_releases']['rust'] ?? null),
            ]),
            'libraries' => $stats,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $this->newLine(2);

        if ($failures > 0) {
            $this->components->warn("Could not fetch {$failures} libraries; kept their previous stats.");
        }

        $this->components->info('Refreshed stats for '.count($stats).' libraries.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetch(Library $library): ?array
    {
        [$owner, $repo, $path] = $this->repository($library);
        $api = Http::baseUrl('https://api.github.com')
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'laravel-package-port'])
            ->when(config('services.github.token'), fn ($request, string $token) => $request->withToken($token))
            ->timeout(15);

        $repository = $api->get("repos/{$owner}/{$repo}");

        if (! $repository->successful()) {
            return null;
        }

        $branch = $repository->json('default_branch', 'main');
        $raw = fn (string $file): string => "https://raw.githubusercontent.com/{$owner}/{$repo}/{$branch}/".ltrim(($path === '' ? '' : "{$path}/").$file, '/');
        $manifestFile = $library->language === 'go' ? 'go.mod' : 'Cargo.toml';

        $responses = Http::pool(fn (Pool $pool) => [
            $pool->as('release')->baseUrl('https://api.github.com')
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'laravel-package-port'])
                ->when(config('services.github.token'), fn ($request, string $token) => $request->withToken($token))
                ->timeout(15)->get("repos/{$owner}/{$repo}/releases/latest"),
            $pool->as('manifest')->timeout(15)->get($raw($manifestFile)),
            $pool->as('parity')->timeout(15)->get($raw('parity.toml')),
        ]);

        $text = fn (string $key): ?string => ($responses[$key] ?? null) instanceof Response && $responses[$key]->successful() ? $responses[$key]->body() : null;
        $manifest = $text('manifest');
        $parity = $text('parity') !== null ? PortManifest::parse($text('parity')) : null;
        $crate = $library->language === 'rust' && $manifest !== null ? PortManifest::crateName($manifest) : null;
        $release = $text('release') !== null ? json_decode($text('release'), true) : null;

        return array_filter([
            'stars' => (int) $repository->json('stargazers_count', 0),
            'archived' => (bool) $repository->json('archived', false),
            'created_at' => $repository->json('created_at'),
            'pushed_at' => $repository->json('pushed_at'),
            'latest_release' => is_array($release) && isset($release['tag_name']) ? ['tag' => $release['tag_name'], 'published_at' => $release['published_at'] ?? null] : null,
            'framework_version' => $manifest !== null ? PortManifest::frameworkVersion($library->language, $manifest) : null,
            'crate' => $crate,
            'latest_tag' => $library->language === 'go' ? (collect($this->goVersions($library->name))->last() ?? null) : null,
            'downloads' => $crate !== null ? $this->crateDownloads($crate) : null,
            'original_monthly_downloads' => $library->original !== null ? $this->monthlyDownloads($library->original) : null,
            'parity' => $parity === null ? null : [...$parity, 'url' => 'https://github.com/'.implode('/', array_filter([$owner, $repo, 'blob', $branch, $path, 'parity.toml']))],
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The newest tagged go.laravel.com release from the Go module proxy.
     */
    protected function latestGoFramework(): ?string
    {
        $response = Http::timeout(15)->get('https://proxy.golang.org/go.laravel.com/@latest');

        return $response->successful() ? $response->json('Version') : null;
    }

    /**
     * Tagged versions of a Go module from the module proxy, oldest first.
     *
     * @return list<string>
     */
    protected function goVersions(string $module): array
    {
        // The proxy wants uppercase letters written as "!" and the lowercase letter.
        $escaped = preg_replace_callback('/[A-Z]/', fn (array $match): string => '!'.strtolower($match[0]), $module);
        $response = Http::timeout(15)->get("https://proxy.golang.org/{$escaped}/@v/list");

        if (! $response->successful()) {
            return [];
        }

        $versions = array_values(array_filter(preg_split('/\R/', trim($response->body())), fn (string $version): bool => preg_match('/^v\d+\.\d+\.\d+$/', $version) === 1));
        usort($versions, 'version_compare');

        return $versions;
    }

    /**
     * Stable, unyanked laravel-rust releases on crates.io, oldest first.
     *
     * @return list<string>
     */
    protected function rustFrameworkReleases(): array
    {
        $response = Http::withHeaders(['User-Agent' => 'laravel-package-port (https://github.com/tighten/laravel-package-port)'])
            ->timeout(15)
            ->get('https://crates.io/api/v1/crates/laravel-rust/versions');

        $versions = collect($response->successful() ? $response->json('versions', []) : [])
            ->reject(fn (array $version): bool => ($version['yanked'] ?? false) || str_contains($version['num'], '-'))
            ->pluck('num')
            ->all();
        usort($versions, 'version_compare');

        return $versions;
    }

    /**
     * The newest stable laravel-rust release on crates.io.
     */
    protected function latestRustFramework(): ?string
    {
        $response = Http::withHeaders(['User-Agent' => 'laravel-package-port (https://github.com/tighten/laravel-package-port)'])
            ->timeout(15)
            ->get('https://crates.io/api/v1/crates/laravel-rust');

        return $response->successful() ? $response->json('crate.max_stable_version') : null;
    }

    /**
     * Recent and total downloads from crates.io.
     *
     * @return array{recent: int, total: int}|null
     */
    protected function crateDownloads(string $crate): ?array
    {
        $response = Http::withHeaders(['User-Agent' => 'laravel-package-port (https://github.com/tighten/laravel-package-port)'])
            ->timeout(15)
            ->get("https://crates.io/api/v1/crates/{$crate}");

        if (! $response->successful()) {
            return null;
        }

        return [
            'recent' => (int) $response->json('crate.recent_downloads', 0),
            'total' => (int) $response->json('crate.downloads', 0),
        ];
    }

    /**
     * Monthly Packagist downloads of the PHP package a library ports.
     */
    protected function monthlyDownloads(string $package): ?int
    {
        $response = Http::timeout(15)->get("https://packagist.org/packages/{$package}.json");

        return $response->successful() ? (int) $response->json('package.downloads.monthly', 0) : null;
    }

    /**
     * The GitHub owner, repository and subdirectory a library lives in.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    protected function repository(Library $library): ?array
    {
        $path = Ref::path($library->ref);

        if (! str_starts_with($path, 'github.com/')) {
            return null;
        }

        $segments = explode('/', Str::after($path, 'github.com/'));

        if (count($segments) < 2) {
            return null;
        }

        // Keep the original casing of the subdirectory, which raw.githubusercontent.com needs.
        $original = Str::of($library->url)->after('github.com/')->explode('/')->values()->all();
        $subdirectory = in_array($original[2] ?? null, ['tree', 'blob'], true) ? implode('/', array_slice($original, 4)) : '';

        return [$segments[0], $segments[1], trim($subdirectory, '/')];
    }
}
