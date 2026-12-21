<?php

namespace App\Catalog;

use App\Enums\PortStatus;
use App\Enums\RelationType;
use App\Exceptions\Catalog\InvalidCatalogData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\Finder\Finder;

/**
 * Reads the flat-file catalog in data/ that contributors edit via pull requests.
 */
class PortCatalog
{
    /** @var Collection<int, Language>|null */
    protected ?Collection $languages = null;

    /** @var array{generated_at: ?string, packages: array<string, array{total_downloads?: int, monthly_downloads?: int, stars?: int}>}|null */
    protected ?array $stats = null;

    /** @var Collection<int, Package>|null */
    protected ?Collection $packages = null;

    /** @var Collection<string, Capability>|null */
    protected ?Collection $capabilities = null;

    /** @var Collection<string, array{github: string, name: ?string}>|null */
    protected ?Collection $reviewers = null;

    /** @var Collection<string, Library>|null */
    protected ?Collection $libraries = null;

    /** @var Collection<string, array{description: string, ports: array<string, array{status: string, notes: string, libraries: list<array{name: string, url: string}>}>}>|null */
    protected ?Collection $commonPackages = null;

    /** @var array<string, mixed>|null */
    protected ?array $libraryStats = null;

    /** @var array<string, list<string>>|null Lowercase alias => library refs. */
    protected ?array $aliases = null;

    /**
     * Verdicts for a common package in data/common-packages.json: the framework covers it, the
     * language needs nothing like it, or a well-known library in that language does the job.
     */
    public const COMMON_STATUSES = ['built-in', 'not-applicable', 'library'];

    /**
     * The values an alternative's "relation" field takes.
     */
    public const ALTERNATIVE_RELATIONS = ['port', 'similar', 'plugin'];

    /**
     * @param  int  $topPackageCount  How many of the most-downloaded packages the coverage summaries count.
     */
    public function __construct(
        public readonly string $dataPath,
        public readonly int $topPackageCount = 200,
    ) {}

    /**
     * @return Collection<int, Language>
     */
    public function languages(): Collection
    {
        return $this->languages ??= collect($this->readJson('languages.json'))
            ->map(function (mixed $language, int $index): Language {
                if (! is_array($language) || ! is_string($language['key'] ?? null) || ! is_string($language['name'] ?? null)) {
                    throw InvalidCatalogData::inFile('languages.json', "Entry #{$index} needs a string \"key\" and \"name\".");
                }

                return new Language(
                    key: $language['key'],
                    name: $language['name'],
                    framework: $language['framework'] ?? null,
                    frameworkUrl: $language['framework_url'] ?? null,
                );
            });
    }

    /**
     * All packages, most downloaded first.
     *
     * @return Collection<int, Package>
     */
    public function packages(): Collection
    {
        if ($this->packages !== null) {
            return $this->packages;
        }

        $files = Finder::create()->files()->in($this->path('packages'))->name('*.json')->sortByName();

        return $this->packages = collect(iterator_to_array($files, false))
            ->map(fn (\SplFileInfo $file): Package => $this->parsePackage(
                'packages/'.str_replace('\\', '/', $file->getRelativePathname()),
            ))
            ->sortBy([
                fn (Package $a, Package $b): int => $b->monthlyDownloads <=> $a->monthlyDownloads,
                fn (Package $a, Package $b): int => $b->totalDownloads <=> $a->totalDownloads,
                fn (Package $a, Package $b): int => $a->name <=> $b->name,
            ])
            ->values();
    }

    /**
     * The most-downloaded packages. Coverage only counts these, so it stays comparable as smaller packages are added.
     *
     * @return Collection<int, Package>
     */
    public function topPackages(): Collection
    {
        return $this->packages()->take($this->topPackageCount);
    }

    public function statsGeneratedAt(): ?CarbonImmutable
    {
        $generatedAt = $this->stats()['generated_at'] ?? null;

        return $generatedAt ? CarbonImmutable::parse($generatedAt) : null;
    }

    /**
     * Port progress for each language, across the top packages.
     *
     * @return Collection<int, array{language: Language, counts: array<string, int>, covered: int, total: int, percent: int}>
     */
    public function summaries(): Collection
    {
        $packages = $this->topPackages();

        return $this->languages()->map(function (Language $language) use ($packages): array {
            $counts = collect(PortStatus::cases())
                ->mapWithKeys(fn (PortStatus $status): array => [$status->value => 0])
                ->all();

            foreach ($packages as $package) {
                $counts[$package->portFor($language)->status->value]++;
            }

            $covered = $packages->filter(fn (Package $package): bool => $package->portFor($language)->status->isCovered())->count();

            return [
                'language' => $language,
                'counts' => $counts,
                'covered' => $covered,
                'total' => $packages->count(),
                'percent' => $packages->isEmpty() ? 0 : (int) floor($covered / $packages->count() * 100),
            ];
        });
    }

    /**
     * Capabilities from data/capabilities/{slug}.json, keyed by slug.
     *
     * @return Collection<string, Capability>
     */
    public function capabilities(): Collection
    {
        if ($this->capabilities !== null) {
            return $this->capabilities;
        }

        if (! is_dir($this->path('capabilities'))) {
            return $this->capabilities = collect();
        }

        $files = Finder::create()->files()->in($this->path('capabilities'))->name('*.json')->depth(0)->sortByName();
        $languageKeys = $this->languages()->pluck('key')->all();

        return $this->capabilities = collect(iterator_to_array($files, false))
            ->mapWithKeys(function (\SplFileInfo $file) use ($languageKeys): array {
                $relativePath = 'capabilities/'.$file->getFilename();
                $data = $this->readJson($relativePath);
                $fail = fn (string $problem) => throw InvalidCatalogData::inFile($relativePath, $problem);

                foreach (['slug', 'name', 'area', 'description'] as $field) {
                    if (! is_string($data[$field] ?? null) || $data[$field] === '') {
                        $fail("\"{$field}\" is required and must be a string.");
                    }
                }

                if ("capabilities/{$data['slug']}.json" !== $relativePath) {
                    $fail("\"slug\" is [{$data['slug']}], so the file should live at data/capabilities/{$data['slug']}.json.");
                }

                $aliases = $data['aliases'] ?? [];

                if (! is_array($aliases) || ! array_is_list($aliases) || collect($aliases)->contains(fn (mixed $alias): bool => ! is_string($alias))) {
                    $fail('"aliases" must be a list of strings.');
                }

                $builtIn = $data['built_in'] ?? [];

                if (! is_array($builtIn) || array_is_list($builtIn) && $builtIn !== []) {
                    $fail('"built_in" must be an object of notes keyed by language.');
                }

                foreach ($builtIn as $languageKey => $notes) {
                    if (! in_array($languageKey, $languageKeys, true) || ! is_string($notes)) {
                        $fail("\"built_in\" needs a string of notes for each language from data/languages.json; [{$languageKey}] is not valid.");
                    }
                }

                return [$data['slug'] => new Capability(
                    slug: $data['slug'],
                    name: $data['name'],
                    area: $data['area'],
                    description: $data['description'],
                    aliases: $aliases,
                    builtIn: $builtIn,
                )];
            });
    }

    /**
     * People who may mark a library as verified, from data/reviewers.json, keyed by lowercase GitHub login.
     *
     * @return Collection<string, array{github: string, name: ?string}>
     */
    public function reviewers(): Collection
    {
        if ($this->reviewers !== null) {
            return $this->reviewers;
        }

        if (! is_file($this->path('reviewers.json'))) {
            return $this->reviewers = collect();
        }

        return $this->reviewers = collect($this->readJson('reviewers.json'))
            ->mapWithKeys(function (mixed $reviewer, int $index): array {
                if (! is_array($reviewer) || ! is_string($reviewer['github'] ?? null)) {
                    throw InvalidCatalogData::inFile('reviewers.json', "Entry #{$index} needs a string \"github\" login.");
                }

                return [strtolower($reviewer['github']) => ['github' => $reviewer['github'], 'name' => $reviewer['name'] ?? null]];
            });
    }

    /**
     * Common PHP packages that aren't Laravel packages, such as fakerphp/faker or pestphp/pest,
     * from data/common-packages.json, keyed by name, with what each language uses instead. They
     * aren't on the port status page, so they don't change its coverage numbers.
     *
     * @return Collection<string, array{description: string, ports: array<string, array{status: string, notes: string, libraries: list<array{name: string, url: string}>}>}>
     */
    public function commonPackages(): Collection
    {
        if ($this->commonPackages !== null) {
            return $this->commonPackages;
        }

        if (! is_file($this->path('common-packages.json'))) {
            return $this->commonPackages = collect();
        }

        $fail = fn (string $problem) => throw InvalidCatalogData::inFile('common-packages.json', $problem);
        $languageKeys = $this->languages()->pluck('key')->all();
        $tracked = $this->packages()->pluck('name')->all();

        return $this->commonPackages = collect($this->readJson('common-packages.json')['packages'] ?? [])
            ->map(function (mixed $entry, string $name) use ($fail, $languageKeys, $tracked): array {
                if (in_array($name, $tracked, true)) {
                    $fail("[{$name}] has its own file in data/packages/, so remove it here.");
                }

                if (! is_array($entry) || ! is_string($entry['description'] ?? null)) {
                    $fail("[{$name}] needs a string \"description\".");
                }

                $ports = [];

                foreach ($languageKeys as $languageKey) {
                    $port = $entry[$languageKey] ?? null;

                    if (! is_array($port) || ! in_array($port['status'] ?? null, self::COMMON_STATUSES, true) || ! is_string($port['notes'] ?? null)) {
                        $fail("[{$name}] needs a \"{$languageKey}\" entry with \"status\" (".implode(', ', self::COMMON_STATUSES).') and "notes" saying what to use instead.');
                    }

                    $libraries = $port['libraries'] ?? [];

                    if (! is_array($libraries) || ! array_is_list($libraries) || collect($libraries)->contains(fn (mixed $library): bool => ! is_string($library['name'] ?? null) || ! is_string($library['url'] ?? null))) {
                        $fail("[{$name}] {$languageKey} \"libraries\" must be a list of objects with a \"name\" and \"url\".");
                    }

                    if ($libraries !== [] && $port['status'] !== 'library') {
                        $fail("[{$name}] {$languageKey} lists \"libraries\", so its status should be library.");
                    }

                    $ports[$languageKey] = ['status' => $port['status'], 'notes' => $port['notes'], 'libraries' => $libraries];
                }

                return ['description' => $entry['description'], 'ports' => $ports];
            });
    }

    /**
     * Every Rust and Go package the catalog knows about, keyed by ref: the port entries in
     * package files merged with the files in data/libraries/.
     *
     * @return Collection<string, Library>
     */
    public function libraries(): Collection
    {
        if ($this->libraries !== null) {
            return $this->libraries;
        }

        /** @var array<string, array<string, mixed>> $entries */
        $entries = [];
        $packages = $this->packages()->keyBy(fn (Package $package): string => $package->ref());

        $add = function (string $language, string $url, ?string $name, array $fields, array $relations) use (&$entries): void {
            $ref = Ref::forUrl($language, $url);
            $entry = $entries[$ref] ?? ['language' => $language, 'url' => $url, 'names' => [], 'relations' => [], 'capabilities' => [], 'verified' => [], 'general_purpose' => false];

            if ($name !== null) {
                $entry['names'][] = $name;
            }

            foreach ($fields as $key => $value) {
                $entry[$key] = $key === 'url' ? $value : ($value ?? $entry[$key] ?? null);
            }

            // A package file and a library file can state the same relation; keep the first, which knows whether it is the main entry.
            foreach ($relations as $relation) {
                $entry['relations']["{$relation->type->value} {$relation->target}"] ??= $relation;
            }

            $entries[$ref] = $entry;
        };

        foreach ($packages as $package) {
            foreach ($package->ports as $language => $port) {
                if ($port->status->isPort() && $port->url !== null) {
                    $relations = [new Relation(RelationType::fromAlternative($port->relation ?? 'port'), $package->ref(), main: true, official: $port->official)];

                    if ($port->wireCompatible !== null) {
                        $relations[] = new Relation(RelationType::WireCompatibleWith, $package->ref(), $port->wireCompatible, official: $port->official);
                    }

                    $add($language, $port->url, $port->name, ['status' => $port->status, 'general_purpose' => $port->generalPurpose ?: null, 'in_package_file' => true], $relations);
                }

                foreach ($port->alternatives as $alternative) {
                    $relations = [new Relation(RelationType::fromAlternative($alternative['relation']), $package->ref(), official: $alternative['official'])];

                    if ($alternative['wire_compatible'] !== null) {
                        $relations[] = new Relation(RelationType::WireCompatibleWith, $package->ref(), $alternative['wire_compatible'], official: $alternative['official']);
                    }

                    $add($language, $alternative['url'], $alternative['name'], ['general_purpose' => $alternative['general_purpose'] ?: null, 'in_package_file' => true], $relations);
                }
            }
        }

        foreach ($this->libraryFiles() as $relativePath => $data) {
            $add($data['language'], $data['url'], $data['name'], [
                'url' => $data['url'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => isset($data['status']) ? PortStatus::from($data['status']) : null,
                'general_purpose' => $data['general_purpose'] ?? null,
                'data_file' => "data/{$relativePath}",
                'official' => $data['official'] ?? null,
                'original' => $data['original'] ?? null,
            ], array_map(
                fn (array $relation): Relation => new Relation(
                    RelationType::from($relation['type']),
                    $this->resolveTarget($relation['target'], $relativePath),
                    $relation['notes'] ?? null,
                    official: $data['official'] ?? false,
                ),
                $data['relations'] ?? [],
            ));

            $ref = Ref::forUrl($data['language'], $data['url']);
            $entries[$ref]['capabilities'] = $data['capabilities'] ?? [];
            $entries[$ref]['verified'] = array_map(
                fn (array $check): array => ['by' => $check['by'], 'on' => $check['on'], 'notes' => $check['notes'] ?? null],
                $data['verified'] ?? [],
            );
        }

        $stats = $this->libraryStats()['libraries'] ?? [];

        return $this->libraries = collect($entries)
            ->map(function (array $entry, string $ref) use ($packages, $stats): Library {
                $names = array_values(array_unique($entry['names']));
                $inherited = collect($entry['relations'])
                    ->filter(fn (Relation $relation): bool => $relation->type->isEquivalent())
                    ->flatMap(fn (Relation $relation): array => $packages->get($relation->target)?->capabilities ?? []);

                return new Library(
                    ref: $ref,
                    language: $entry['language'],
                    url: $entry['url'],
                    name: $entry['name'] ?? $names[0] ?? Ref::path($ref),
                    aliases: $names,
                    description: $entry['description'] ?? null,
                    status: $entry['status'] ?? PortStatus::Ported,
                    generalPurpose: (bool) $entry['general_purpose'],
                    capabilities: collect($entry['capabilities'])->merge($inherited)->unique()->values()->all(),
                    relations: array_values($entry['relations']),
                    verifications: $entry['verified'],
                    stats: $stats[$ref] ?? [],
                    dataFile: $entry['data_file'] ?? null,
                    inPackageFile: (bool) ($entry['in_package_file'] ?? false),
                    official: (bool) ($entry['official'] ?? false),
                    original: $entry['original'] ?? null,
                );
            })
            ->sortKeys();
    }

    /**
     * The latest release of each language's framework, from data/library-stats.json, e.g. ["rust" => "0.2.0", "go" => "v0.2.0"].
     *
     * @return array<string, string>
     */
    public function latestFrameworkVersions(): array
    {
        return $this->libraryStats()['frameworks'] ?? [];
    }

    /**
     * Whether a library builds against its framework's latest release line.
     *
     * @return array{latest: string, requirement: string, supports_latest: ?bool, releases_behind: ?int}|null null when either version is unknown.
     */
    public function frameworkSupport(Library $library): ?array
    {
        $latest = $this->latestFrameworkVersions()[$library->language] ?? null;
        $requirement = $library->stats['framework_version'] ?? null;

        if ($latest === null || $requirement === null) {
            return null;
        }

        return [
            'latest' => $latest,
            'requirement' => $requirement,
            'supports_latest' => FrameworkVersion::supportsLatest($library->language, $requirement, $latest),
            'releases_behind' => FrameworkVersion::releasesBehind($library->language, $requirement, $this->libraryStats()['framework_releases'][$library->language] ?? []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function libraryStats(): array
    {
        return $this->libraryStats ??= is_file($this->path('library-stats.json')) ? $this->readJson('library-stats.json') : [];
    }

    /**
     * How many libraries the same owner created within three days of this one, itself included,
     * from the creation dates in data/library-stats.json. A high number means a burst of new
     * repositories, often written by agents, which deserve a closer look.
     */
    public function ownerBurst(Library $library): int
    {
        $created = $library->stats['created_at'] ?? null;

        if ($created === null) {
            return 1;
        }

        $created = CarbonImmutable::parse($created);

        return $this->libraries()
            ->filter(fn (Library $other): bool => $other->owner() === $library->owner()
                && isset($other->stats['created_at'])
                && abs(CarbonImmutable::parse($other->stats['created_at'])->diffInDays($created)) <= 3)
            ->count();
    }

    /**
     * The libraries shown to people: see Library::isListed().
     *
     * @return Collection<string, Library>
     */
    public function listedLibraries(): Collection
    {
        return $this->libraries()->filter(fn (Library $library): bool => $library->isListed());
    }

    /**
     * Find libraries by ref, URL, crate name or Go module path.
     *
     * @return Collection<int, Library>
     */
    public function findLibraries(string $query, ?string $language = null): Collection
    {
        $query = trim($query);
        $libraries = $this->libraries();
        $refs = [];

        if ($libraries->has($query)) {
            $refs[] = $query;
        } elseif (filter_var($query, FILTER_VALIDATE_URL)) {
            foreach ($this->languages() as $candidate) {
                $refs[] = Ref::forUrl($candidate->key, $query);
            }
        } else {
            $refs = $this->aliases()[strtolower($query)] ?? [];
        }

        return collect($refs)
            ->map(fn (string $ref): ?Library => $libraries->get($ref))
            ->filter()
            ->when($language !== null, fn (Collection $found) => $found->filter(fn (Library $library): bool => $library->language === $language))
            ->values();
    }

    /**
     * @return array<string, list<string>>
     */
    protected function aliases(): array
    {
        if ($this->aliases !== null) {
            return $this->aliases;
        }

        $aliases = [];

        foreach ($this->libraries() as $ref => $library) {
            foreach ([Ref::path($ref), ...$library->aliases] as $alias) {
                $aliases[strtolower($alias)][] = $ref;
            }
        }

        return $this->aliases = array_map(fn (array $refs): array => array_values(array_unique($refs)), $aliases);
    }

    /**
     * Read and validate every file in data/libraries/, keyed by its path relative to data/.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function libraryFiles(): array
    {
        if (! is_dir($this->path('libraries'))) {
            return [];
        }

        $files = Finder::create()->files()->in($this->path('libraries'))->name('*.json')->sortByName();
        $languageKeys = $this->languages()->pluck('key')->all();
        $libraries = [];
        $seen = [];

        foreach ($files as $file) {
            $relativePath = 'libraries/'.str_replace('\\', '/', $file->getRelativePathname());
            $data = $this->readJson($relativePath);
            $fail = fn (string $problem) => throw InvalidCatalogData::inFile($relativePath, $problem);

            if (! in_array($data['language'] ?? null, $languageKeys, true)) {
                $fail('"language" must be one of: '.implode(', ', $languageKeys).'.');
            }

            if (! str_starts_with($relativePath, "libraries/{$data['language']}/")) {
                $fail("\"language\" is [{$data['language']}], so the file should live under data/libraries/{$data['language']}/.");
            }

            if (! filter_var($data['url'] ?? null, FILTER_VALIDATE_URL)) {
                $fail('"url" is required and must be a valid URL.');
            }

            if (! is_string($data['name'] ?? null)) {
                $fail('"name" is required: the crate name or Go module path.');
            }

            $ref = Ref::forUrl($data['language'], $data['url']);

            if (isset($seen[$ref])) {
                $fail("It describes the same library as data/{$seen[$ref]} ({$ref}).");
            }

            $seen[$ref] = $relativePath;

            if (isset($data['status']) && ! in_array($data['status'], [PortStatus::Ported->value, PortStatus::InProgress->value], true)) {
                $fail('"status" must be "ported" or "in-progress".');
            }

            foreach (['official', 'general_purpose'] as $field) {
                if (! is_bool($data[$field] ?? false)) {
                    $fail("\"{$field}\" must be true or false.");
                }
            }

            if (isset($data['original'])) {
                if (! is_string($data['original']) || ! preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9]([_.-]?[a-z0-9]+)*$#', $data['original'])) {
                    $fail('"original" must be a lowercase Composer package name, such as acme/laravel-thing.');
                } elseif ($this->packages()->contains(fn (Package $package): bool => $package->name === $data['original'])) {
                    $fail("[{$data['original']}] has a file in data/packages/, so list this library as its port there, or add a port-of relation instead of \"original\".");
                }
            }

            foreach ($data['capabilities'] ?? [] as $slug) {
                if (! $this->capabilities()->has($slug)) {
                    $fail("Unknown capability [{$slug}]. Use a slug from data/capabilities/, or add one there.");
                }
            }

            $types = array_column(RelationType::cases(), 'value');

            foreach ($data['relations'] ?? [] as $index => $relation) {
                if (! is_array($relation) || ! in_array($relation['type'] ?? null, $types, true) || ! is_string($relation['target'] ?? null)) {
                    $fail("Relation #{$index} needs a \"type\" of ".implode(', ', $types).' and a "target".');
                }

                $this->resolveTarget($relation['target'], $relativePath);
            }

            foreach ($data['verified'] ?? [] as $index => $check) {
                if (! is_array($check) || ! is_string($check['by'] ?? null) || ! is_string($check['on'] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $check['on'])) {
                    $fail("Verification #{$index} needs \"by\" (a GitHub login) and \"on\" (a YYYY-MM-DD date).");
                }

                if (! $this->reviewers()->has(strtolower($check['by']))) {
                    $fail("Verification #{$index} is by [{$check['by']}], who isn't listed in data/reviewers.json.");
                }
            }

            if (($data['relations'] ?? []) === [] && ($data['capabilities'] ?? []) === []) {
                $fail('Add at least one capability or relation, so people can find it.');
            }

            $libraries[$relativePath] = $data;
        }

        return $libraries;
    }

    /**
     * Turn a relation target into a ref: "php:vendor/package", a ref to another library, or a
     * Composer package name, which is short for its php: ref. PHP targets must be in the catalog.
     */
    protected function resolveTarget(string $target, string $relativePath): string
    {
        if (preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#i', $target)) {
            $target = Ref::php($target);
        }

        if (str_starts_with($target, 'php:')) {
            if (! $this->packages()->contains(fn (Package $package): bool => $package->ref() === $target)) {
                throw InvalidCatalogData::inFile($relativePath, "Relation target [{$target}] isn't a package in data/packages/.");
            }

            return $target;
        }

        if (! in_array(Ref::language($target), $this->languages()->pluck('key')->all(), true)) {
            throw InvalidCatalogData::inFile($relativePath, "Relation target [{$target}] needs to be a Composer package name or a ref such as go:github.com/owner/repo.");
        }

        return Ref::language($target).':'.Ref::normalizeUrl('https://'.Ref::path($target));
    }

    /**
     * Load and validate every file, throwing on the first problem.
     */
    public function validate(): void
    {
        $this->languages();
        $this->capabilities();
        $this->reviewers();
        $this->packages();
        $this->libraries();
        $this->commonPackages();
    }

    protected function parsePackage(string $relativePath): Package
    {
        $data = $this->readJson($relativePath);
        $fail = fn (string $problem) => throw InvalidCatalogData::inFile($relativePath, $problem);

        foreach (['name', 'description', 'repository'] as $field) {
            if (! is_string($data[$field] ?? null)) {
                $fail("\"{$field}\" is required and must be a string.");
            }
        }

        if ("packages/{$data['name']}.json" !== $relativePath) {
            $fail("\"name\" is [{$data['name']}], so the file should live at data/packages/{$data['name']}.json.");
        }

        if (! is_array($data['ports'] ?? null)) {
            $fail('"ports" is required and must be an object (use {} if there are none yet).');
        }

        $languageKeys = $this->languages()->pluck('key')->all();
        $ports = [];

        foreach ($data['ports'] as $languageKey => $port) {
            if (! in_array($languageKey, $languageKeys, true)) {
                $fail("Unknown language [{$languageKey}]. Use one from data/languages.json.");
            }

            $status = is_array($port) ? PortStatus::tryFrom($port['status'] ?? '') : null;

            if ($status === null) {
                $allowed = implode(', ', array_column(PortStatus::cases(), 'value'));
                $fail("The {$languageKey} port needs a \"status\" of: {$allowed}.");
            }

            if ($status->isPort() && ! filter_var($port['url'] ?? null, FILTER_VALIDATE_URL)) {
                $fail("The {$languageKey} port is [{$status->value}], so it needs a valid \"url\".");
            }

            if (! is_bool($port['official'] ?? false)) {
                $fail("The {$languageKey} port's \"official\" must be true or false.");
            }

            $alternatives = $port['alternatives'] ?? [];

            if (! is_array($alternatives) || ! array_is_list($alternatives)) {
                $fail("The {$languageKey} port's \"alternatives\" must be a list.");
            }

            if (! is_string($port['wire_compatible'] ?? '')) {
                $fail("The {$languageKey} port's \"wire_compatible\" must be a string saying what it shares, such as its tables.");
            }

            if (! in_array($port['relation'] ?? 'port', ['port', 'similar'], true)) {
                $fail("The {$languageKey} port's \"relation\" must be port or similar.");
            }

            if (! is_bool($port['general_purpose'] ?? false)) {
                $fail("The {$languageKey} port's \"general_purpose\" must be true or false.");
            }

            foreach ($alternatives as $index => $alternative) {
                if (! is_array($alternative) || ! is_string($alternative['name'] ?? null) || ! filter_var($alternative['url'] ?? null, FILTER_VALIDATE_URL)) {
                    $fail("The {$languageKey} port's alternative #{$index} needs a \"name\" and a valid \"url\".");
                }

                if (! is_bool($alternative['official'] ?? false)) {
                    $fail("The {$languageKey} port's alternative #{$index} \"official\" must be true or false.");
                }

                if (! in_array($alternative['relation'] ?? 'similar', self::ALTERNATIVE_RELATIONS, true)) {
                    $fail("The {$languageKey} port's alternative #{$index} \"relation\" must be one of: ".implode(', ', self::ALTERNATIVE_RELATIONS).'.');
                }

                if (! is_bool($alternative['general_purpose'] ?? false)) {
                    $fail("The {$languageKey} port's alternative #{$index} \"general_purpose\" must be true or false.");
                }

                if (! is_string($alternative['wire_compatible'] ?? '')) {
                    $fail("The {$languageKey} port's alternative #{$index} \"wire_compatible\" must be a string.");
                }
            }

            $ports[$languageKey] = new Port(
                status: $status,
                name: $port['name'] ?? null,
                url: $port['url'] ?? null,
                notes: $port['notes'] ?? null,
                alternatives: array_map(
                    fn (array $alternative): array => [
                        'name' => $alternative['name'],
                        'url' => $alternative['url'],
                        'official' => $alternative['official'] ?? false,
                        'relation' => $alternative['relation'] ?? null,
                        'general_purpose' => $alternative['general_purpose'] ?? false,
                        'wire_compatible' => $alternative['wire_compatible'] ?? null,
                    ],
                    $alternatives,
                ),
                official: $port['official'] ?? false,
                wireCompatible: $port['wire_compatible'] ?? null,
                relation: $port['relation'] ?? null,
                generalPurpose: $port['general_purpose'] ?? false,
            );
        }

        $capabilities = $data['capabilities'] ?? [];

        if (! is_array($capabilities) || ! array_is_list($capabilities)) {
            $fail('"capabilities" must be a list of capability slugs.');
        }

        foreach ($capabilities as $slug) {
            if (! $this->capabilities()->has($slug)) {
                $fail("Unknown capability [{$slug}]. Use a slug from data/capabilities/, or add one there.");
            }
        }

        $stats = $this->stats()['packages'][$data['name']] ?? [];

        return new Package(
            name: $data['name'],
            description: $data['description'],
            repository: $data['repository'],
            firstParty: (bool) ($data['first_party'] ?? false),
            abandoned: (bool) ($data['abandoned'] ?? false),
            ports: $ports,
            totalDownloads: (int) ($stats['total_downloads'] ?? 0),
            monthlyDownloads: (int) ($stats['monthly_downloads'] ?? 0),
            stars: (int) ($stats['stars'] ?? 0),
            capabilities: $capabilities,
        );
    }

    /**
     * @return array{generated_at: ?string, packages: array<string, array{total_downloads?: int, monthly_downloads?: int, stars?: int}>}
     */
    protected function stats(): array
    {
        if ($this->stats !== null) {
            return $this->stats;
        }

        return $this->stats = is_file($this->path('stats.json'))
            ? $this->readJson('stats.json')
            : ['generated_at' => null, 'packages' => []];
    }

    /**
     * @return array<mixed>
     */
    protected function readJson(string $relativePath): array
    {
        $path = $this->path($relativePath);

        if (! is_file($path)) {
            throw InvalidCatalogData::inFile($relativePath, 'File not found.');
        }

        try {
            $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw InvalidCatalogData::inFile($relativePath, "Invalid JSON ({$e->getMessage()}).");
        }

        if (! is_array($data)) {
            throw InvalidCatalogData::inFile($relativePath, 'Expected a JSON object or array.');
        }

        return $data;
    }

    public function path(string $relativePath = ''): string
    {
        return rtrim($this->dataPath, '/').($relativePath === '' ? '' : '/'.$relativePath);
    }
}
