<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->directory = storage_path('framework/testing/catalog-stats');
    File::copyDirectory(base_path('tests/Fixtures/catalog'), $this->directory);
    config(['ports.data_path' => $this->directory]);
});

afterEach(fn () => File::deleteDirectory(storage_path('framework/testing')));

test('it writes packagist stats and keeps old values when a fetch fails', function () {
    Http::preventStrayRequests();
    Http::fake([
        'packagist.org/packages/acme/popular.json' => Http::response(['package' => [
            'downloads' => ['total' => 123456, 'monthly' => 7890],
            'github_stars' => 42,
        ]]),
        'packagist.org/packages/acme/quiet.json' => Http::response(status: 500),
    ]);

    $this->artisan('ports:refresh-stats')
        ->expectsOutputToContain('Could not fetch 1 package(s)')
        ->assertSuccessful();

    $stats = json_decode(File::get("{$this->directory}/stats.json"), true);

    expect($stats['packages']['acme/popular'])->toBe([
        'total_downloads' => 123456,
        'monthly_downloads' => 7890,
        'stars' => 42,
    ])->and($stats['packages']['acme/quiet'])->toBe([
        'total_downloads' => 9000,
        'monthly_downloads' => 10,
        'stars' => 5,
    ])->and($stats['generated_at'])->not->toBe('2026-11-01T00:00:00+00:00');
});

test('library stats read releases, the framework version and a monorepo subdirectory parity manifest', function () {
    $file = "{$this->directory}/libraries/go/someone/native-auth.json";
    File::put($file, json_encode([...json_decode(File::get($file), true), 'original' => 'someone/laravel-auth']));

    Http::preventStrayRequests();
    Http::fake([
        'packagist.org/packages/someone/laravel-auth.json' => Http::response(['package' => ['downloads' => ['total' => 9000, 'monthly' => 2500]]]),
        'api.github.com/repos/someone/go-kit/releases/latest' => Http::response(['tag_name' => 'v0.4.0', 'published_at' => '2026-12-01T00:00:00Z']),
        'api.github.com/repos/someone/go-kit' => Http::response(['stargazers_count' => 31, 'archived' => false, 'default_branch' => 'dev', 'created_at' => '2026-11-01T00:00:00Z', 'pushed_at' => '2026-12-01T00:00:00Z']),
        'raw.githubusercontent.com/someone/go-kit/dev/auth/go.mod' => Http::response("module github.com/someone/go-kit/auth\n\nrequire go.laravel.com v0.2.0\n"),
        'raw.githubusercontent.com/someone/go-kit/dev/auth/parity.toml' => Http::response("[upstream]\npackage = \"acme/popular\"\n\n[[ability]]\nstatus = \"covered\"\n\n[[ability]]\nstatus = \"planned\"\n"),
        'proxy.golang.org/go.laravel.com/@latest' => Http::response(['Version' => 'v0.3.0']),
        'proxy.golang.org/go.laravel.com/@v/list' => Http::response("v0.2.0\nv0.3.0\nv0.1.0\n"),
        'proxy.golang.org/github.com/someone/go-kit/auth/@v/list' => Http::response("v0.4.0\nv0.3.2\n"),
        'crates.io/api/v1/crates/laravel-rust/versions' => Http::response(['versions' => [['num' => '0.3.1', 'yanked' => false], ['num' => '0.3.0', 'yanked' => true], ['num' => '0.2.0', 'yanked' => false]]]),
        'crates.io/api/v1/crates/laravel-rust' => Http::response(['crate' => ['max_stable_version' => '0.3.1']]),
        'api.github.com/*' => Http::response(status: 404),
        'raw.githubusercontent.com/*' => Http::response(status: 404),
    ]);

    $this->artisan('ports:refresh-library-stats')->assertSuccessful();

    $file = json_decode(File::get("{$this->directory}/library-stats.json"), true);
    $stats = $file['libraries'];

    expect($file['frameworks'])->toBe(['go' => 'v0.3.0', 'rust' => '0.3.1'])
        ->and($file['framework_releases'])->toBe(['go' => ['v0.1.0', 'v0.2.0', 'v0.3.0'], 'rust' => ['0.2.0', '0.3.1']])
        ->and($file['libraries']['go:github.com/someone/go-kit/auth']['latest_tag'])->toBe('v0.4.0');

    expect($stats['go:github.com/someone/go-kit/auth'])->toMatchArray([
        'stars' => 31,
        'latest_release' => ['tag' => 'v0.4.0', 'published_at' => '2026-12-01T00:00:00Z'],
        'framework_version' => 'v0.2.0',
        'original_monthly_downloads' => 2500,
    ])
        ->and($stats['go:github.com/someone/go-kit/auth']['parity'])->toMatchArray(['upstream' => 'acme/popular', 'abilities' => 2, 'covered' => 1, 'planned' => 1])
        ->and($stats)->not->toHaveKey('rust:github.com/acme/popular-rs');
});
