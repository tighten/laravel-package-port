<?php

namespace App\Catalog;

use App\Enums\PortStatus;
use App\Enums\RelationType;
use Illuminate\Support\Str;

/**
 * A Rust or Go package. It comes from the port entries in PHP package files, from its own
 * file in data/libraries/, or both, merged by ref.
 */
class Library
{
    /**
     * A library that ports a PHP package is only listed when that package has at least this many
     * monthly Packagist downloads, the same floor as for adding a package file.
     */
    public const int ORIGINAL_MONTHLY_DOWNLOAD_FLOOR = 1000;

    /**
     * A Rust library published on crates.io is only listed once it has more total downloads than this.
     */
    public const int CRATE_DOWNLOAD_FLOOR = 10;

    /**
     * @param  list<string>  $aliases  Crate names and Go module paths it is listed under.
     * @param  list<string>  $capabilities  Its own capabilities plus those of the PHP packages it ports or is similar to.
     * @param  list<Relation>  $relations
     * @param  list<array{by: string, on: string, notes: ?string}>  $verifications  Reviewers who checked that it works.
     * @param  array<string, mixed>  $stats  Release, download and parity details from data/library-stats.json.
     * @param  ?string  $dataFile  Its file in data/libraries/, relative to the repository root, when it has one.
     * @param  ?string  $original  The untracked Composer package it ports, from its file in data/libraries/.
     */
    public function __construct(
        public readonly string $ref,
        public readonly string $language,
        public readonly string $url,
        public readonly string $name,
        public readonly array $aliases = [],
        public readonly ?string $description = null,
        public readonly PortStatus $status = PortStatus::Ported,
        public readonly bool $generalPurpose = false,
        public readonly array $capabilities = [],
        public readonly array $relations = [],
        public readonly array $verifications = [],
        public readonly array $stats = [],
        public readonly ?string $dataFile = null,
        public readonly bool $inPackageFile = false,
        public readonly bool $official = false,
        public readonly ?string $original = null,
    ) {}

    /**
     * Whether it is shown in the package directory, search and suggestions. Libraries in a package
     * file are curated there and always shown. A library that only has its own file in
     * data/libraries/ needs a tagged release; when it ports a PHP package, that package needs
     * ORIGINAL_MONTHLY_DOWNLOAD_FLOOR monthly downloads; and a crate on crates.io needs more than
     * CRATE_DOWNLOAD_FLOOR downloads unless it is official or verified. Until the weekly refresh
     * confirms all that, the library is tracked, so it isn't added twice, but hidden.
     */
    public function isListed(): bool
    {
        if ($this->inPackageFile) {
            return true;
        }

        if (! isset($this->stats['latest_tag']) && ! isset($this->stats['latest_release'])) {
            return false;
        }

        if ($this->original !== null && ($this->stats['original_monthly_downloads'] ?? 0) < self::ORIGINAL_MONTHLY_DOWNLOAD_FLOOR) {
            return false;
        }

        // Crates only on GitHub have no download count; they're judged by their release alone.
        if (isset($this->stats['downloads']) && ! $this->official && ! $this->isVerified()) {
            return $this->stats['downloads']['total'] > self::CRATE_DOWNLOAD_FLOOR;
        }

        return true;
    }

    /**
     * Built natively for the framework: not a general-purpose library, and it ports no PHP package.
     */
    public function isNative(): bool
    {
        return ! $this->generalPurpose && $this->original === null && ! collect($this->relations)->contains(
            fn (Relation $relation): bool => $relation->type === RelationType::PortOf && str_starts_with($relation->target, 'php:'),
        );
    }

    /**
     * How popular it is: GitHub stars, plus one per 100 crates.io downloads in the last 90 days
     * for Rust. The Go module proxy publishes no download counts, so Go ranks by stars alone.
     */
    public function popularity(): int
    {
        return (int) ($this->stats['stars'] ?? 0) + intdiv((int) ($this->stats['downloads']['recent'] ?? 0), 100);
    }

    public function isVerified(): bool
    {
        return $this->verifications !== [];
    }

    /**
     * The GitHub account or host that publishes it, e.g. "spatie".
     */
    public function owner(): string
    {
        $path = Ref::path($this->ref);

        return str_starts_with($path, 'github.com/')
            ? Str::of($path)->after('github.com/')->before('/')->toString()
            : Str::before($path, '/');
    }

    /**
     * Its relations to one package, strongest first.
     *
     * @return list<Relation>
     */
    public function relationsTo(string $target): array
    {
        return collect($this->relations)
            ->filter(fn (Relation $relation): bool => $relation->target === $target)
            ->sortBy(fn (Relation $relation): int => array_search($relation->type, RelationType::cases(), true))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ref' => $this->ref,
            'language' => $this->language,
            'name' => $this->name,
            'url' => $this->url,
            'aliases' => $this->aliases,
            'description' => $this->description,
            'status' => $this->status->value,
            'native' => $this->isNative(),
            'original' => $this->original,
            'listed' => $this->isListed(),
            'general_purpose' => $this->generalPurpose,
            'capabilities' => $this->capabilities,
            'relations' => array_map(fn (Relation $relation): array => $relation->toArray(), $this->relations),
            'verified' => $this->verifications,
            'stats' => (object) $this->stats,
        ];
    }
}
