<?php

use App\Catalog\EquivalentFinder;
use App\Catalog\Library;
use App\Catalog\Port;
use App\Catalog\PortCatalog;
use App\Catalog\Ref;
use App\Enums\PortStatus;
use App\Enums\RelationType;
use App\Exceptions\Catalog\InvalidCatalogData;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

function fixtureCatalog(): PortCatalog
{
    return new PortCatalog(base_path('tests/Fixtures/catalog'));
}

/**
 * Copy the fixture catalog somewhere writable and let the test break it.
 *
 * @param  array<string, mixed>  $package
 */
function catalogWithPackage(string $path, array $package): PortCatalog
{
    $directory = storage_path('framework/testing/catalog-'.Str::random(8));
    File::copyDirectory(base_path('tests/Fixtures/catalog'), $directory);
    File::ensureDirectoryExists(dirname("{$directory}/packages/{$path}"));
    File::put("{$directory}/packages/{$path}", json_encode($package));

    return new PortCatalog($directory);
}

afterEach(fn () => File::deleteDirectory(storage_path('framework/testing')));

test('packages are sorted by monthly downloads and merged with stats', function () {
    $packages = fixtureCatalog()->packages();

    expect($packages->pluck('name')->all())->toBe(['acme/popular', 'acme/quiet'])
        ->and($packages->first()->monthlyDownloads)->toBe(900)
        ->and($packages->first()->stars)->toBe(120)
        ->and($packages->first()->firstParty)->toBeTrue()
        ->and($packages->last()->firstParty)->toBeFalse();
});

test('languages missing from a package default to needing a port', function () {
    $catalog = fixtureCatalog();
    [$rust, $go] = $catalog->languages()->all();
    $quiet = $catalog->packages()->firstWhere('name', 'acme/quiet');

    expect($quiet->portFor($rust)->status)->toBe(PortStatus::BuiltIn)
        ->and($quiet->portFor($rust)->notes)->toBe('Rustavel ships with queues.')
        ->and($quiet->portFor($go)->status)->toBe(PortStatus::NeedsPort);
});

test('ports and alternatives are community unless marked official', function () {
    $catalog = fixtureCatalog();
    [$rust, $go] = $catalog->languages()->all();
    $popular = $catalog->packages()->firstWhere('name', 'acme/popular');

    expect($popular->portFor($rust)->official)->toBeTrue()
        ->and($popular->portFor($rust)->label())->toBe('Ported · Official')
        ->and($popular->portFor($rust)->alternatives[0]['official'])->toBeFalse()
        ->and($popular->portFor($go)->official)->toBeFalse()
        ->and($popular->portFor($go)->label())->toBe('In progress · Community')
        ->and($popular->portFor($go)->alternatives[0]['official'])->toBeTrue();
});

test('only ports say who made them', function () {
    $quiet = fixtureCatalog()->packages()->firstWhere('name', 'acme/quiet');
    [$rust, $go] = fixtureCatalog()->languages()->all();

    expect($quiet->portFor($rust)->label())->toBe('Built in')
        ->and($quiet->portFor($go)->label())->toBe('Needs port');
});

test('go module paths are shown without their github.com owner', function () {
    expect(new Port(PortStatus::Ported, name: 'github.com/spatie/laravel-tags-go')->shortName())->toBe('laravel-tags-go')
        ->and(new Port(PortStatus::Ported, name: 'github.com/ozkanozcan/ozsuite-go/laravelgo/slug')->shortName())->toBe('ozsuite-go/laravelgo/slug')
        ->and(new Port(PortStatus::Ported, name: 'spatie/laravel-tags')->shortName())->toBe('spatie/laravel-tags');
});

test('summaries count each status per language', function () {
    [$rust, $go] = fixtureCatalog()->summaries()->all();

    expect($rust['counts'])->toMatchArray(['ported' => 1, 'built-in' => 1, 'needs-port' => 0])
        ->and($rust['percent'])->toBe(100)
        ->and($go['counts'])->toMatchArray(['in-progress' => 1, 'needs-port' => 1])
        ->and($go['covered'])->toBe(0)
        ->and($go['percent'])->toBe(0);
});

test('summaries only count the top packages by monthly downloads', function () {
    $catalog = new PortCatalog(base_path('tests/Fixtures/catalog'), topPackageCount: 1);
    [$rust, $go] = $catalog->summaries()->all();

    expect($catalog->packages())->toHaveCount(2)
        ->and($catalog->topPackages()->pluck('name')->all())->toBe(['acme/popular'])
        ->and($rust['total'])->toBe(1)
        ->and($rust['counts'])->toMatchArray(['ported' => 1, 'built-in' => 0])
        ->and($go['counts'])->toMatchArray(['in-progress' => 1, 'needs-port' => 0]);
});

test('it rejects invalid package files with a helpful message', function (string $path, array $package, string $message) {
    expect(fn () => catalogWithPackage($path, $package)->validate())
        ->toThrow(InvalidCatalogData::class, $message);
})->with([
    'name does not match path' => [
        'acme/wrong.json',
        ['name' => 'acme/other', 'description' => '', 'repository' => 'https://x.test', 'ports' => []],
        'should live at data/packages/acme/other.json',
    ],
    'unknown language' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['cobol' => ['status' => 'ported']]],
        'Unknown language [cobol]',
    ],
    'invalid status' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['go' => ['status' => 'done']]],
        'needs a "status" of',
    ],
    'ported without a url' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['go' => ['status' => 'ported']]],
        'needs a valid "url"',
    ],
    'alternative without a url' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['go' => ['status' => 'ported', 'url' => 'https://x.test', 'alternatives' => [['name' => 'other']]]]],
        'alternative #0 needs a "name" and a valid "url"',
    ],
    'official is not a boolean' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['go' => ['status' => 'ported', 'url' => 'https://x.test', 'official' => 'yes']]],
        'The go port\'s "official" must be true or false',
    ],
    'alternative official is not a boolean' => [
        'acme/new.json',
        ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', 'ports' => ['go' => ['status' => 'ported', 'url' => 'https://x.test', 'alternatives' => [['name' => 'other', 'url' => 'https://y.test', 'official' => 1]]]]],
        'alternative #0 "official" must be true or false',
    ],
    'missing description' => [
        'acme/new.json',
        ['name' => 'acme/new', 'repository' => 'https://x.test', 'ports' => []],
        '"description" is required',
    ],
]);

test('it rejects malformed json', function () {
    $directory = storage_path('framework/testing/catalog-broken');
    File::copyDirectory(base_path('tests/Fixtures/catalog'), $directory);
    File::put("{$directory}/packages/acme/quiet.json", '{"name": "acme/quiet",');

    expect(fn () => (new PortCatalog($directory))->validate())
        ->toThrow(InvalidCatalogData::class, 'packages/acme/quiet.json]: Invalid JSON');
});

test('refs identify a library by its source, so monorepo subdirectories are their own library', function () {
    expect(Ref::forUrl('go', 'https://github.com/RedZuan/LaraGoX/tree/main/activitylog/'))->toBe('go:github.com/redzuan/laragox/activitylog')
        ->and(Ref::forUrl('go', 'https://github.com/redzuan/laragox.git'))->toBe('go:github.com/redzuan/laragox')
        ->and(Ref::forUrl('rust', 'https://github.com/acme/thing/blob/v1/crates/core'))->toBe('rust:github.com/acme/thing/crates/core')
        ->and(Ref::forUrl('go', 'https://pkg.go.dev/github.com/acme/thing/v2'))->toBe('go:github.com/acme/thing/v2')
        ->and(Ref::forUrl('rust', 'https://crates.io/crates/thing'))->toBe('rust:crates.io/crates/thing');
});

test('libraries merge port entries and library files by ref', function () {
    $libraries = fixtureCatalog()->libraries();
    $native = $libraries->get('go:github.com/someone/go-kit/auth');

    expect($native->dataFile)->toBe('data/libraries/go/someone/native-auth.json')
        ->and($native->description)->toBe('Native login for Laravel for Go.')
        ->and($native->isNative())->toBeTrue()
        ->and($native->isVerified())->toBeTrue()
        ->and($native->verifications[0]['by'])->toBe('Reviewer')
        ->and($native->owner())->toBe('someone')
        ->and(array_map(fn ($relation) => $relation->type, $native->relationsTo('php:acme/popular')))
        ->toBe([RelationType::SimilarTo, RelationType::WireCompatibleWith])
        ->and($native->capabilities)->toBe(['authentication']);
});

test('main entries are ports and untyped alternatives are only similar', function () {
    $libraries = fixtureCatalog()->libraries();

    $main = $libraries->get('rust:github.com/acme/popular-rs');
    $alternative = $libraries->get('rust:github.com/someone/popular-community');
    $generalPurpose = $libraries->get('rust:github.com/other/auth-crate');

    expect($main->relations[0]->type)->toBe(RelationType::PortOf)
        ->and($main->relations[0]->main)->toBeTrue()
        ->and($main->relations[0]->official)->toBeTrue()
        ->and($main->isNative())->toBeFalse()
        ->and($main->capabilities)->toBe(['authentication'])
        ->and($alternative->relations[0]->type)->toBe(RelationType::SimilarTo)
        ->and($generalPurpose->generalPurpose)->toBeTrue()
        ->and($generalPurpose->isNative())->toBeFalse();
});

test('libraries can be found by url, name or ref', function () {
    $catalog = fixtureCatalog();

    expect($catalog->findLibraries('popular-rs')->pluck('ref')->all())->toBe(['rust:github.com/acme/popular-rs'])
        ->and($catalog->findLibraries('https://github.com/someone/go-kit/tree/dev/auth')->pluck('ref')->all())->toBe(['go:github.com/someone/go-kit/auth'])
        ->and($catalog->findLibraries('github.com/someone/go-kit/auth', 'rust'))->toBeEmpty()
        ->and($catalog->findLibraries('rust:github.com/other/auth-crate'))->toHaveCount(1);
});

test('capabilities load with their built-in notes', function () {
    $authentication = fixtureCatalog()->capabilities()->get('authentication');

    expect($authentication->area)->toBe('Auth')
        ->and($authentication->builtIn)->toBe(['go' => "Go's framework ships with session login."]);
});

/**
 * @param  array<string, mixed>  $library
 */
function catalogWithLibrary(array $library): PortCatalog
{
    $directory = storage_path('framework/testing/catalog-'.Str::random(8));
    File::copyDirectory(base_path('tests/Fixtures/catalog'), $directory);
    File::put("{$directory}/libraries/go/someone/new.json", json_encode($library));

    return new PortCatalog($directory);
}

test('it rejects invalid library files with a helpful message', function (array $library, string $message) {
    expect(fn () => catalogWithLibrary($library)->validate())
        ->toThrow(InvalidCatalogData::class, $message);
})->with([
    'wrong language directory' => [
        ['language' => 'rust', 'url' => 'https://github.com/a/b', 'name' => 'b', 'capabilities' => ['queues']],
        'should live under data/libraries/rust/',
    ],
    'unknown capability' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b', 'capabilities' => ['teleportation']],
        'Unknown capability [teleportation]',
    ],
    'relation to an untracked package' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b', 'relations' => [['type' => 'port-of', 'target' => 'acme/missing']]],
        "isn't a package in data/packages/",
    ],
    'verified by someone who is not a reviewer' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b', 'capabilities' => ['queues'], 'verified' => [['by' => 'stranger', 'on' => '2026-12-01']]],
        "[stranger], who isn't listed in data/reviewers.json",
    ],
    'same library as another file' => [
        ['language' => 'go', 'url' => 'https://github.com/Someone/go-kit/tree/main/auth', 'name' => 'x', 'capabilities' => ['queues']],
        'describes the same library as data/libraries/go/someone/native-auth.json',
    ],
    'nothing to find it by' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b'],
        'Add at least one capability or relation',
    ],
    'original that is tracked' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b', 'capabilities' => ['queues'], 'original' => 'acme/popular'],
        '[acme/popular] has a file in data/packages/',
    ],
    'original that is not a composer name' => [
        ['language' => 'go', 'url' => 'https://github.com/a/b', 'name' => 'b', 'capabilities' => ['queues'], 'original' => 'Acme/Thing'],
        'must be a lowercase Composer package name',
    ],
]);

test('a library with only its own file is listed once it clears every floor', function (array $library, bool $listed) {
    $release = ['latest_release' => ['tag' => 'v0.1.0', 'published_at' => '2026-12-01T00:00:00Z']];
    $library = new Library(...['ref' => 'rust:github.com/a/b', 'language' => 'rust', 'url' => 'https://github.com/a/b', 'name' => 'b', ...$library, 'stats' => [...$release, ...$library['stats'] ?? []]]);

    expect($library->isListed())->toBe($listed);
})->with([
    'crate at the download floor' => [['stats' => ['downloads' => ['recent' => 10, 'total' => 10]]], false],
    'crate above the download floor' => [['stats' => ['downloads' => ['recent' => 0, 'total' => 11]]], true],
    'release only on github' => [[], true],
    'official crate below the floor' => [['official' => true, 'stats' => ['downloads' => ['recent' => 2, 'total' => 2]]], true],
    'verified crate below the floor' => [['verifications' => [['by' => 'mattstauffer', 'on' => '2026-12-01', 'notes' => null]], 'stats' => ['downloads' => ['recent' => 2, 'total' => 2]]], true],
    'port of a package below 1,000 monthly downloads' => [['original' => 'acme/thing', 'stats' => ['original_monthly_downloads' => 999]], false],
    'port of a package at 1,000 monthly downloads' => [['original' => 'acme/thing', 'stats' => ['original_monthly_downloads' => 1000]], true],
    'port of a package not refreshed yet' => [['original' => 'acme/thing'], false],
]);

test('a library without a tagged release is hidden unless a package file lists it', function () {
    expect((new Library(ref: 'go:github.com/a/b', language: 'go', url: 'https://github.com/a/b', name: 'b'))->isListed())->toBeFalse()
        ->and((new Library(ref: 'go:github.com/a/b', language: 'go', url: 'https://github.com/a/b', name: 'b', inPackageFile: true))->isListed())->toBeTrue();
});

test('a library that ports an untracked php package is not native', function () {
    expect((new Library(ref: 'go:github.com/a/b', language: 'go', url: 'https://github.com/a/b', name: 'b'))->isNative())->toBeTrue()
        ->and((new Library(ref: 'go:github.com/a/b', language: 'go', url: 'https://github.com/a/b', name: 'b', original: 'acme/thing'))->isNative())->toBeFalse();
});

test('it rejects unknown capabilities and alternative relations in package files', function (array $package, string $message) {
    expect(fn () => catalogWithPackage('acme/new.json', ['name' => 'acme/new', 'description' => '', 'repository' => 'https://x.test', ...$package])->validate())
        ->toThrow(InvalidCatalogData::class, $message);
})->with([
    'unknown capability' => [['ports' => [], 'capabilities' => ['nope']], 'Unknown capability [nope]'],
    'unknown relation' => [['ports' => ['go' => ['status' => 'needs-port', 'alternatives' => [['name' => 'x', 'url' => 'https://x.test', 'relation' => 'fork']]]]], '"relation" must be one of: port, similar, plugin'],
]);

test('ports:lookup finds listed libraries by tree url and fails for new monorepo subdirectories', function () {
    config(['ports.data_path' => base_path('tests/Fixtures/catalog')]);

    $this->artisan('ports:lookup', ['query' => ['https://github.com/Someone/go-kit/tree/dev/auth/']])
        ->expectsOutputToContain('listed https://github.com/Someone/go-kit/tree/dev/auth/ as go:github.com/someone/go-kit/auth in data/libraries/go/someone/native-auth.json')
        ->assertSuccessful();

    $this->artisan('ports:lookup', ['query' => ['https://github.com/someone/go-kit/tree/main/billing']])
        ->expectsOutputToContain('not listed')
        ->assertFailed();
});

test('popularity adds one per 100 recent downloads to stars, and ignores all-time downloads', function () {
    $library = fn (array $stats): Library => new Library(ref: 'rust:github.com/a/b', language: 'rust', url: 'https://github.com/a/b', name: 'b', stats: $stats);

    expect($library(['stars' => 5, 'downloads' => ['recent' => 1050, 'total' => 900000]])->popularity())->toBe(15)
        ->and($library(['stars' => 12])->popularity())->toBe(12)
        ->and($library([])->popularity())->toBe(0);
});

test('it rejects common packages that are tracked or missing a language', function (array $entry, string $message) {
    $directory = storage_path('framework/testing/catalog-'.Str::random(8));
    File::copyDirectory(base_path('tests/Fixtures/catalog'), $directory);
    File::put("{$directory}/common-packages.json", json_encode(['packages' => $entry]));

    expect(fn () => (new PortCatalog($directory))->validate())->toThrow(InvalidCatalogData::class, $message);
})->with([
    'already tracked' => [
        ['acme/popular' => ['description' => 'x', 'rust' => ['status' => 'built-in', 'notes' => 'x'], 'go' => ['status' => 'built-in', 'notes' => 'x']]],
        '[acme/popular] has its own file in data/packages/',
    ],
    'missing a language' => [
        ['vendor/tool' => ['description' => 'x', 'rust' => ['status' => 'built-in', 'notes' => 'x']]],
        '[vendor/tool] needs a "go" entry',
    ],
    'libraries without the library status' => [
        ['vendor/tool' => ['description' => 'x', 'rust' => ['status' => 'built-in', 'notes' => 'x', 'libraries' => [['name' => 'a', 'url' => 'https://a.test']]], 'go' => ['status' => 'built-in', 'notes' => 'x']]],
        'its status should be library',
    ],
    'a port status' => [
        ['vendor/tool' => ['description' => 'x', 'rust' => ['status' => 'ported', 'notes' => 'x'], 'go' => ['status' => 'built-in', 'notes' => 'x']]],
        '[vendor/tool] needs a "rust" entry',
    ],
]);

test('a main entry can be a similar replacement rather than a port', function () {
    $catalog = catalogWithPackage('acme/errors.json', [
        'name' => 'acme/errors',
        'description' => 'Error tracking.',
        'repository' => 'https://github.com/acme/errors',
        'ports' => ['go' => ['status' => 'ported', 'name' => 'errors-go', 'url' => 'https://github.com/acme/errors-go', 'official' => true, 'relation' => 'similar', 'general_purpose' => true]],
    ]);
    $library = $catalog->libraries()->get('go:github.com/acme/errors-go');

    expect($library->relations[0]->type)->toBe(RelationType::SimilarTo)
        ->and($library->relations[0]->main)->toBeTrue()
        ->and($library->generalPurpose)->toBeTrue()
        ->and($library->isNative())->toBeFalse()
        ->and(app(EquivalentFinder::class, ['catalog' => $catalog])->forPackage('acme/errors', 'go')['best']['name'])->toBe('errors-go');
});
