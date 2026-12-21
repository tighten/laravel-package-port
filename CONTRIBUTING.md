# Contributing

Thanks for helping track the Laravel ecosystem beyond PHP! All of the data on the site lives in flat JSON files in [`data/`](data). There's no database, so most contributions are a one-file pull request you can make right in GitHub's web editor.

## How this list is maintained

Matt Stauffer maintains this list with help from [Amp](https://ampcode.com), an AI coding agent, so don't be surprised to see automated replies:

- **Hourly port check.** Every hour, Amp searches GitHub for new Laravel for Rust and Laravel for Go repositories, matches them to the packages on the list (adding the PHP package when it qualifies and isn't listed yet), and commits the ones that qualify straight to `main`. Native libraries with no PHP original get a file in `data/libraries/`. It never marks anything as verified; only reviewers do that. If your port shows up on the site before your pull request is merged, that's why, and your PR may be closed as a duplicate.
- **Pull request review.** Amp also reviews pull requests against the rules in this file, then merges them, closes them with a reason, applies a corrected version, or flags them for Matt. Its comments are posted from Matt's GitHub account and say they're automated.

Both follow the same rules as everyone else, all described below:

- A port must be a real, usable Laravel for Rust or Laravel for Go library, not an app, demo or general-purpose library.
- The original author's port is always the main entry. Otherwise the main entry is the most complete direct port, covering roughly 75% or more of the package. Everything else goes under `alternatives`, and entries are promoted or demoted as ports improve.
- New packages need at least 1,000 monthly Packagist downloads. Coverage numbers only count the top 200 by monthly downloads.

Matt reads every thread. If a decision looks wrong, reply on the pull request and a human will take a look.

## Reporting a port

Found (or built) a Rust or Go port of a package? Open its file in `data/packages/{vendor}/{package}.json` (or click **Edit** on its row on the site) and add an entry to `ports`, keyed by the language:

```json
{
    "$schema": "../../schema/package.schema.json",
    "name": "spatie/laravel-permission",
    "description": "Permission handling for Laravel 12 and up",
    "repository": "https://github.com/spatie/laravel-permission",
    "first_party": false,
    "ports": {
        "rust": {
            "status": "ported",
            "name": "laravel-permission-rust",
            "url": "https://github.com/spatie/laravel-permission-rust",
            "official": true,
            "notes": "Roles and permissions; no wildcard permissions yet."
        },
        "go": {
            "status": "in-progress",
            "url": "https://github.com/someone/go-permission"
        }
    }
}
```

Any language you leave out of `ports` shows as **Needs port**.

### What counts as a port

A port must be a real, usable library for [Laravel for Rust](https://github.com/laravel/rust-framework) or [Laravel for Go](https://github.com/laravel/go-framework): published source code with install instructions that plugs into the framework. We don't list apps, demos, tutorials, course projects, starter kits, personal sites, or empty repositories. General-purpose Rust or Go libraries that aren't built for Laravel can only be listed under `alternatives` (see [More than one port](#more-than-one-port)).

Before opening a pull request, check that the package's file doesn't already list your repository's URL as its main entry or under `alternatives`.

### Official and community ports

Set `"official": true` when the package's original author made the port: the same person or organization that owns the package's repository or Composer vendor (for example `spatie/laravel-csp-rust` for `spatie/laravel-csp`, or `barryvdh/go-laravel-debugbar` for `barryvdh/laravel-debugbar`). A port by a different account also counts as official when the same person wrote both, such as an author who made a new organization for their Rust or Go packages: every commit to the port comes from the original package's author or main maintainer (for example `Laracrust/TwoFactor`, written entirely by DarkGhostHunter, the author of `laragear/two-factor`). It also counts when the original repository or its README links to it as the official port, or when the author hosts it on their own site (for example Flux for React on fluxui.dev for `livewire/flux`). Leave the flag out for ports by anyone else, which the site labels as community ports (for example `rivervo/laravel-cashier`, a port of `laravel/cashier` that isn't by the Laravel team), even when they port the package one-for-one. Only `ported` and `in-progress` entries are labeled; both kinds count the same in every total.

`official` works on entries under `alternatives` too.

### Statuses

| Status           | Use it when…                                                                 | `url` required? |
|------------------|------------------------------------------------------------------------------|-----------------|
| `ported`         | A usable port exists.                                                        | Yes             |
| `in-progress`    | Someone is actively building one, or its README says it's unfinished or unreleased. Link to the repo, issue, or PR. | Yes |
| `built-in`       | The framework in that language already covers it, so no package is needed.  | No, but add `notes` |
| `not-applicable` | The package only makes sense in PHP (e.g. a PHP static analyzer).            | No, but add `notes` |
| `needs-port`     | Nothing exists yet. This is the default, so you rarely need to write it.     | No              |

An early release that works, such as a v0.x or beta version, counts as `ported`. An alpha release, one whose version or README says alpha (such as `0.1.0-alpha.1` or "Status: alpha"), counts as `in-progress`.

### More than one port

If a package has several ports, list the extras under `alternatives`. The main entry should always be the port that's the best choice for someone picking one today, so it changes as ports appear and improve:

- When the original author has a port, it is always the main entry, even if it is still `in-progress` and a community port is more complete.
- Otherwise, the main entry is the most complete direct port (see below).
- When a better port appears, promote it and move the previous main entry into `alternatives`. When the main entry falls behind, or turns out not to port this package, demote it the same way. A pull request that does this should explain why the new main entry is the better choice.
- A community port only replaces another community port as the main entry when it is clearly more complete: it has several substantial features of the package that the current main entry lacks, and keeps up with it on almost everything else. Catching up, or pulling ahead by one command or feature, isn't enough; on a close call the current main entry stays. We check each feature in the code of a tagged release, so comparison tables in pull requests help us review but don't decide it.
- A port that is two or more releases of Laravel for Rust or Go behind (its `Cargo.toml` or `go.mod` can't use the newest two framework releases) counts against it in this comparison. A current community port can replace a main entry that has fallen that far behind, unless the main entry is official. The site shows each port's framework requirement and how many releases it is behind.
- Never remove a port, and never replace an official main entry with a community port.

```json
"rust": {
    "status": "ported",
    "name": "spatie-laravel-permission",
    "url": "https://github.com/spatie/laravel-permission-rust",
    "official": true,
    "alternatives": [
        { "name": "laravel-permission", "url": "https://github.com/rivervo/laravel-permission" }
    ]
}
```

Be picky about the main entry. It should be the original author's port, or a port that covers the vast majority (roughly 75% or more) of the package's features, including its Laravel integration. A package that is only similar, covers part of the package (one provider, one country, no Laravel integration), ports a different package, or is a general-purpose library goes under `alternatives` instead, even when there is no main entry. Keep the status as `needs-port` (or `built-in` / `not-applicable`) and explain the gap in `notes`:

```json
"go": {
    "status": "needs-port",
    "notes": "No Laravel port yet. `github.com/yeqown/go-qrcode/v2` is a general-purpose library, not a Laravel package.",
    "alternatives": [
        { "name": "github.com/yeqown/go-qrcode/v2", "url": "https://github.com/yeqown/go-qrcode", "relation": "similar", "general_purpose": true }
    ]
}
```

### How an alternative relates to the package

Give every alternative a `relation`, so readers and the API can tell a demoted port from a look-alike:

| `relation` | Use it when…                                                                                   |
|------------|------------------------------------------------------------------------------------------------|
| `port`     | Its README says it ports this package, but it isn't the main entry.                            |
| `similar`  | It covers the same need but isn't a port of this package. This is the default when you leave `relation` out. |
| `plugin`   | It's an add-on for a port of this package, such as extra Socialite providers.                  |

Two more optional fields work on the main entry and on alternatives:

- `"general_purpose": true` for a library that isn't built for Laravel for Rust or Go, such as casbin or chromedp.

The main entry is a port unless it says `"relation": "similar"`. Use that when the best replacement does the same job without porting the package, such as Sentry's own Go SDK for `sentry/sentry-laravel`. A similar package can be the main entry only when it functionally replaces the package and covers at least 75% of what it does; say in `notes` roughly how much it covers and what's missing. It still counts as ported for coverage, since that's what people should use. A direct port that covers less stays the main entry, as ports always do. One exception to the 75% bar: when the PHP package is a SaaS or developer tool's own integration, such as `bugsnag/bugsnag-laravel`, and the vendor publishes an official Rust or Go SDK, that SDK is the main entry. It's the supported way to use the service, even when it does less than the Laravel package; mark it `"official": true`, `"relation": "similar"` and `"general_purpose": true`, and list what's missing in `notes`.
- `"wire_compatible": "Same activity_log table and JSON properties"` when it reads and writes the same tables, sessions or serialized formats as the PHP package, so a PHP app and a Rust or Go app can run side by side. Say what is shared.

### Monorepos

When a port lives in a subdirectory of a larger repository, link the subdirectory, for example `https://github.com/redzuandikasasmito/laragox/tree/main/activitylog`. The site treats each subdirectory as its own library (ignoring the branch name, casing, `.git` and trailing slashes), so one monorepo can be listed under many packages. To check whether a URL, crate name or Go module path is already listed, run:

```bash
php artisan ports:lookup https://github.com/owner/repo/tree/main/subdir
```

### Port manifests (parity.toml)

Port authors can put a `parity.toml` in the root of the port (or of its monorepo subdirectory) listing each ability of the PHP package as `covered`, `diverged` or `planned`. The format is the one [bowerbird-si's ports](https://github.com/bowerbird-si/oxblade-spaceless/blob/main/parity.toml) use:

```toml
schema = 1

[upstream]
package = "spatie/laravel-permission"
version = "6.20.0"

[parity]
level = "core"
verified = 2026-12-06

[[ability]]
id = "assign-role"
upstream = "assignRole() gives a user one or more roles"
status = "covered"
tests = ["tests/roles.rs::assigns_roles"]

[[ability]]
id = "wildcard-permissions"
upstream = "Wildcard permissions such as posts.*"
status = "planned"
```

The weekly refresh reads it and shows the counts next to the port, along with its latest release, stars, crates.io downloads and the Laravel for Rust or Go version it builds against. Laravel for Rust and Go release quickly, so the site also checks whether that requirement includes the framework's latest release line (for example `laravel-rust = "0.2"` when 0.2.0 is out) and marks ports that are behind; they rank lower until they catch up. It isn't required, but it's the strongest signal you can give that a port is complete.

## Adding a package

The site aims to be the place to look up any Laravel package's ports, so you're welcome to add yours even if it's small. Packages are ranked by **monthly** Packagist downloads (total downloads favor packages that peaked years ago). The coverage percentages at the top of the site only count the **top 200** by that ranking, so adding smaller packages never changes what those numbers measure. Everything else is listed and searchable below them.

A new package must:

- have at least **1,000 monthly downloads** on Packagist,
- be built for Laravel: not a general-purpose PHP library, not a framework internal such as `illuminate/*`, and not a package that mostly arrives as another package's dependency,
- not be a plugin or add-on of a package we already track (for example a single Socialite provider), or a renamed copy of one,
- not be a product built on Laravel, such as a CMS,
- be maintained: not abandoned on Packagist, with a release in the last two years.

Packages aren't removed when their downloads drop. They just move down the list, and in or out of the top 200, as download counts change.

To add one, create `data/packages/{vendor}/{package}.json`. The file path must match the Composer package name. Copy an existing file as a starting point and fill in:

- `name`: the Composer package name
- `description`: a one-line description (the Packagist description is fine)
- `repository`: the source repository URL
- `first_party`: `true` for packages maintained by the Laravel team
- `abandoned`: `true` if Packagist marks it abandoned (optional)
- `capabilities`: one to three slugs from [`data/capabilities/`](data/capabilities), the needs it meets, such as `["roles-and-permissions"]`
- `ports`: `{}` if you don't know of any ports

Leave download and star counts alone. They're pulled from Packagist automatically into `data/stats.json`.

## Adding a library

Some Laravel for Rust and Laravel for Go libraries don't port a package we track: they were built natively for the framework, they port a PHP package without its own file here, or they're add-ons for another Rust or Go library. List those in `data/libraries/{language}/{owner}/{slug}.json`. The same quality bar applies as for ports (a real, usable library built for the framework, not an app, demo or general-purpose library).

A library file is kept even when the site doesn't show it, so the library isn't added twice. The site, the API and MCP only show it once the weekly refresh confirms all of these:

- It has a tagged release: a version on crates.io, a tag on the Go module proxy, or a GitHub release. Alpha releases count; mark them `in-progress`.
- If it ports a PHP package, that package has at least **1,000 monthly downloads** on Packagist, the same floor as for adding a package. A port of a package almost nobody uses isn't a sign anyone needs it in Rust or Go.
- If it's a Rust crate on crates.io, it has more than **10 total downloads**. Official and verified libraries are exempt, and so are crates only released on GitHub, since Go has no download counts either.

A hidden library appears on its own once it clears them, for example when its crate passes 10 downloads.

```json
{
    "$schema": "../../../schema/library.schema.json",
    "language": "go",
    "url": "https://github.com/redzuandikasasmito/laragox/tree/main/activitylog",
    "name": "github.com/redzuandikasasmito/laragox/activitylog",
    "description": "Activity log for Laravel for Go.",
    "status": "ported",
    "capabilities": ["activity-log"],
    "relations": [
        { "type": "similar-to", "target": "spatie/laravel-activitylog" },
        { "type": "wire-compatible-with", "target": "spatie/laravel-activitylog", "notes": "Same activity_log table" }
    ]
}
```

- `name` is the crate name or Go module path.
- `capabilities` and `relations` are how people find it; add at least one.
- Relation `type` is one of `port-of`, `similar-to`, `plugin-of`, `wire-compatible-with` or `depends-on`. `target` is a Composer package name with a file in `data/packages/`, or another library's ref, such as `rust:github.com/owner/repo`.
- `original` is the Composer package it ports, when that package has no file in `data/packages/`, such as `"original": "acme/laravel-thing"`. Set it whenever the README says it ports or is based on a PHP package, even an obscure one; a port isn't native, and the 1,000 download floor applies to its original.
- A library that ports a tracked PHP package belongs in that package's file instead, as described in [Reporting a port](#reporting-a-port). You can still add a library file for it to record extra relations; the site merges the two.
- The site labels a library **Native** when it has no `original` and no package file lists it as a port.

### Verified

A library can carry `verified` entries from reviewers who installed it and checked that it does what it says:

```json
"verified": [
    { "by": "mattstauffer", "on": "2026-12-07", "notes": "Ran the README example against laravel-rust 0.2" }
]
```

Only people listed in [`data/reviewers.json`](data/reviewers.json) can verify, and validation rejects anyone else. Don't add a `verified` entry for your own library; ask a reviewer. To become a reviewer, open a pull request adding yourself to `data/reviewers.json` and Matt will decide.

## Common PHP packages

The composer.json check also knows common PHP packages that aren't Laravel packages, such as `fakerphp/faker`, `pestphp/pest`, `guzzlehttp/guzzle` and `tightenco/duster`. Rust and Go apps never need a port of these: the framework has the feature built in, or the language's own tools cover it. They live in [`data/common-packages.json`](data/common-packages.json), not in `data/packages/`, so they stay off the port status page and don't change its coverage numbers.

Each entry has a short `description` and, for every language, a `status` and `notes` naming what to use instead:

- `built-in`: the framework covers it. Name the feature from the framework's docs.
- `not-applicable`: the language's own tools cover it, or nothing is needed.
- `library`: a well-known library in that language does the job, such as goldmark for `league/commonmark`. List the usual choices, best first, in `libraries` as `{ "name": ..., "url": ... }`. It doesn't have to be a port: replacing the PHP package is what counts. A package with its own file in `data/packages/` can't also be listed here.

## Adding a capability

A capability is a need an app has, such as "roles and permissions" or "PDF generation". The package directory (the home page) lets people browse and filter by capability, and search matches capability names and aliases. Add `data/capabilities/{slug}.json`:

```json
{
    "$schema": "../schema/capability.schema.json",
    "slug": "roles-and-permissions",
    "name": "Roles and permissions",
    "area": "Auth",
    "description": "Decide what each user may do by giving them roles and permissions.",
    "aliases": ["acl", "rbac", "authorization"],
    "built_in": { "go": "Only when the framework covers the whole need without a package." }
}
```

Reuse an existing `area`, and prefer an existing capability over a near-duplicate.

## Adding a language

Add an entry to [`data/languages.json`](data/languages.json):

```json
{
    "key": "elixir",
    "name": "Elixir",
    "framework": "The Laravel-style framework's name",
    "framework_url": "https://..."
}
```

A new column will appear on the site, with every package marked **Needs port**.

## Checking your change

Your editor should autocomplete and validate files using the JSON schemas in [`data/schema/`](data/schema): `package.schema.json`, `library.schema.json` and `capability.schema.json`. CI runs the full validation on every pull request. To run it locally:

```bash
composer install
php artisan test --filter=CatalogData
```

Failures say exactly which file is wrong and why.

## Working on the site itself

```bash
composer setup     # install, build assets
composer dev       # run the dev server
php artisan test   # run the tests
php artisan ports:refresh-stats   # re-pull download/star counts from Packagist
php artisan ports:refresh-library-stats   # re-pull Rust/Go releases, framework versions and parity.toml (set GITHUB_TOKEN)
php artisan ports:lookup <url-or-name>    # is this Rust/Go library already listed?
```
