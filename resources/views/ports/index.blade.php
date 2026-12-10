@use('Illuminate\Support\Number')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Search Laravel PHP packages to see which have been ported to the {{ $languages->pluck('name')->join(', ', ' and ') }} versions of Laravel, and which still need a port.">

        <title>Laravel Package Port Status</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white font-sans text-black antialiased dark:bg-zinc-950 dark:text-white">
        @php($coverageStatuses = [App\Enums\PortStatus::Ported, App\Enums\PortStatus::BuiltIn, App\Enums\PortStatus::NotApplicable, App\Enums\PortStatus::InProgress, App\Enums\PortStatus::NeedsPort])

        <x-community-banner />

        <div class="mx-auto flex max-w-7xl flex-col px-5 pb-16 lg:px-12 lg:pb-30">
            <x-site-nav />

            <header class="mt-4 grid gap-7 border-t-12 border-black pt-6 pb-9 lg:grid-cols-12 lg:items-end lg:gap-x-6 lg:pt-8 lg:pb-10 dark:border-white">
                <div class="flex flex-col gap-5 lg:col-span-9 lg:gap-7">
                    <h1 class="text-[52px] leading-[.9] font-bold tracking-[-.045em] lg:text-[104px] lg:leading-[.88]">Laravel Package Port Status</h1>
                    <p class="max-w-[620px] text-[17px]/[23px] lg:text-xl/[26px]">
                        Laravel now runs on {{ $languages->pluck('name')->join(', ', ' and ') }}. Search {{ $packages->count() }} Laravel PHP packages to see which have a port and where to find it.
                        Maintain a package? Add your port when it ships, or add your package if it isn't here yet.
                    </p>
                </div>

                <div class="flex flex-col gap-2 lg:col-span-3">
                    <a href="{{ $reportPortUrl }}" target="_blank" rel="noopener" class="flex h-12 items-center bg-black px-4 text-[15px] font-bold text-white hover:bg-zinc-700 dark:bg-white dark:text-black dark:hover:bg-zinc-200">
                        Add your port
                    </a>
                    <a href="{{ $addPackageUrl }}" target="_blank" rel="noopener" class="flex h-12 items-center px-4 text-[15px] font-bold ring-2 ring-black ring-inset hover:bg-zinc-100 dark:ring-white dark:hover:bg-zinc-900">
                        Add a package
                    </a>
                    <a href="{{ route('ports.json') }}" class="mt-1.5 self-start text-[13px] font-medium underline underline-offset-3 hover:text-red-600 dark:hover:text-red-400">Data as JSON <span aria-hidden="true">↗</span></a>
                </div>
            </header>

            {{-- Below lg the coverage table reflows: Rust and Go become two halves, and the counts a list. --}}
            <section class="relative mb-7 border-t-12 border-black lg:mb-14 lg:overflow-x-auto dark:border-white" aria-labelledby="coverage-heading">
                <table class="w-full text-[15px]/5 max-lg:block lg:min-w-4xl lg:table-fixed">
                    <thead class="border-b-3 border-black text-left max-lg:block dark:border-white">
                        <tr class="grid grid-cols-2 lg:table-row">
                            <th scope="col" class="col-span-2 py-5 align-top font-normal lg:pr-6 lg:pb-7">
                                <h2 id="coverage-heading" class="text-[28px]/[30px] font-bold tracking-tight lg:text-[32px]/[34px]">Coverage</h2>
                                <p class="mt-2 text-sm/[19px] lg:mt-4 lg:max-w-80 lg:text-[15px]/5">Measured across the <strong class="font-bold">top {{ $topPackageCount }}</strong> packages by monthly downloads, so the numbers stay comparable as more packages are added. Ported, built in and not applicable all count as covered.</p>
                            </th>
                            @foreach ($summaries as $summary)
                                <th scope="col" @class([
                                    'border-black pt-4 pb-6 align-top font-normal max-lg:border-t-3 lg:w-[332px] lg:border-l-2 lg:pt-5 lg:pr-6 lg:pb-7 lg:pl-4 dark:border-white',
                                    'pr-3.5' => $loop->first,
                                    'border-l-2 pl-3.5' => ! $loop->first,
                                ])>
                                    <div class="flex items-baseline justify-between gap-2 lg:gap-4">
                                        <span class="text-2xl/[26px] font-bold tracking-tight lg:text-[32px]/[34px]">{{ $summary['language']->name }}</span>
                                        @if ($summary['language']->framework)
                                            <a href="{{ $summary['language']->frameworkUrl }}" target="_blank" rel="noopener" class="text-xs whitespace-nowrap underline underline-offset-3 hover:text-red-600 lg:text-[13px] dark:hover:text-red-400">{{ $summary['language']->framework }} <span aria-hidden="true">↗</span></a>
                                        @endif
                                    </div>

                                    <p class="mt-5 -ml-[3px] flex flex-col text-[76px] leading-[.85] font-bold tracking-[-.06em] tabular-nums lg:mt-8 lg:mb-5 lg:-ml-[5px] lg:text-[120px] lg:leading-[.82]">
                                        {{ $summary['percent'] }}%
                                        <span class="mt-3 ml-[3px] text-[13px]/5 font-medium tracking-normal lg:mt-5 lg:ml-1.5 lg:text-[15px]/5">{{ $summary['covered'] }} of the top {{ $summary['total'] }} covered</span>
                                    </p>

                                    <div class="mt-3.5 flex h-4 lg:mt-0 lg:h-6 {{ App\Enums\PortStatus::NeedsPort->barClasses() }}">
                                        @foreach ($coverageStatuses as $status)
                                            @if ($status !== App\Enums\PortStatus::NeedsPort && $summary['counts'][$status->value] > 0)
                                                <div class="{{ $status->barClasses() }}" style="width: {{ $summary['counts'][$status->value] / max($summary['total'], 1) * 100 }}%" title="{{ $status->label() }}: {{ $summary['counts'][$status->value] }}"></div>
                                            @endif
                                        @endforeach
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black max-lg:block dark:divide-white">
                        <tr class="grid grid-cols-[1fr_56px_56px] pt-2.5 pb-2 text-xs font-bold lg:hidden">
                            <th scope="col" class="text-left">Status</th>
                            @foreach ($summaries as $summary)
                                <th scope="col" class="text-right">{{ $summary['language']->name }}</th>
                            @endforeach
                        </tr>
                        @foreach ($coverageStatuses as $status)
                            <tr class="grid grid-cols-[1fr_56px_56px] items-start py-3 lg:table-row lg:py-0">
                                <th scope="row" class="pr-2 text-left font-normal lg:py-3.5 lg:pr-6">
                                    <div class="flex flex-col items-start gap-1.5 lg:grid lg:grid-cols-[128px_1fr] lg:items-center lg:gap-4">
                                        <x-status-block :status="$status" class="justify-self-start" />
                                        <span class="text-xs/4 lg:text-[15px]/5">{{ $status->description() }}</span>
                                    </div>
                                </th>
                                @foreach ($summaries as $summary)
                                    <td class="border-black text-right text-[22px]/6 font-bold tracking-[-.02em] tabular-nums lg:border-l-2 lg:py-3.5 lg:pr-6 lg:pl-4 lg:text-left lg:text-[28px]/7 dark:border-white">{{ $summary['counts'][$status->value] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-3 border-black max-lg:block dark:border-white">
                        <tr class="max-lg:block">
                            <td colspan="{{ $summaries->count() + 1 }}" class="pt-3 pb-10 text-xs/4 max-lg:block lg:py-4 lg:text-sm">
                                Ports are <strong class="font-bold">Official</strong>, by the package's author, or <strong class="font-bold">Community</strong>, by someone else; both count the same.
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            <section class="mb-7 border-t-12 border-black pt-5 lg:mb-14 lg:pt-6 dark:border-white" aria-labelledby="composer-heading" data-composer-plan data-endpoint="{{ route('api.composer-plan', absolute: false) }}">
                <div class="lg:flex lg:items-baseline lg:gap-6">
                    <h2 id="composer-heading" class="text-[28px]/[30px] font-bold tracking-tight lg:shrink-0 lg:text-[32px]/[34px]">Check your composer.json</h2>
                    <p class="mt-2 max-w-[640px] text-sm/[19px] lg:mt-0 lg:text-[15px]/5">
                        Paste an app's composer.json to see the closest {{ $languages->pluck('name')->join(' or ') }} package for each dependency, and what's missing. Nothing is stored.
                    </p>
                </div>

                <form class="mt-4 flex flex-col gap-3 lg:mt-5" data-composer-form>
                    <label>
                        <span class="sr-only">composer.json</span>
                        <textarea name="composer" rows="6" required spellcheck="false" placeholder='{ "require": { "spatie/laravel-permission": "^6.0" } }' class="w-full bg-white p-3 font-mono text-xs text-black ring-2 ring-black ring-inset placeholder:text-zinc-500 focus:ring-red-500 focus:outline-none dark:bg-zinc-950 dark:text-white dark:ring-white"></textarea>
                    </label>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-select label="Target language" name="language">
                            @foreach ($languages as $language)
                                <option value="{{ $language->key }}">{{ $language->name }}</option>
                            @endforeach
                        </x-select>
                        <button type="submit" class="flex h-11 items-center bg-black px-4 text-[15px] font-bold text-white hover:bg-zinc-700 dark:bg-white dark:text-black dark:hover:bg-zinc-200">Plan the migration</button>
                        <p class="text-sm text-red-600 dark:text-red-400" data-composer-error role="alert"></p>
                    </div>
                </form>

                <div class="mt-5 hidden" data-composer-result>
                    <p class="text-sm/5 font-medium" data-composer-summary></p>
                    <table class="mt-3 w-full border-t-3 border-black text-left text-sm dark:border-white">
                        <thead class="text-xs font-bold max-lg:hidden">
                            <tr class="border-b border-black dark:border-white">
                                <th scope="col" class="py-2 pr-4">Dependency</th>
                                <th scope="col" class="py-2 pr-4">Verdict</th>
                                <th scope="col" class="py-2 pr-4">Closest package</th>
                                <th scope="col" class="py-2">Gaps and notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-300 dark:divide-zinc-700" data-composer-rows></tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="packages-heading">
                <div class="border-t-12 border-black pt-5 lg:flex lg:items-baseline lg:gap-6 lg:pt-6 dark:border-white">
                    <h2 id="packages-heading" class="text-[28px]/[30px] font-bold tracking-tight lg:shrink-0 lg:text-[32px]/[34px]">All packages</h2>
                    <p class="mt-2 max-w-[640px] text-sm/[19px] lg:mt-0 lg:text-[15px]/5">
                        Every package on the list, popular or not. The top {{ $topPackageCount }} by monthly downloads make up the coverage numbers above; the rest are here so you can still find them and their ports.
                    </p>
                </div>

                <div class="flex flex-col gap-3.5 pt-4 pb-4 lg:flex-row lg:items-center lg:gap-3 lg:py-5" data-filters>
                    <label class="flex-1">
                        <span class="sr-only">Search packages</span>
                        <input type="search" data-filter="search" placeholder="Search packages…" class="h-12 w-full bg-white px-3.5 text-base font-medium text-black ring-2 ring-black ring-inset placeholder:text-zinc-500 focus:ring-red-500 focus:outline-none lg:h-11 lg:px-3 lg:text-[15px] dark:bg-zinc-950 dark:text-white dark:ring-white dark:placeholder:text-zinc-400">
                    </label>

                    <div class="grid grid-cols-2 gap-x-2.5 gap-y-3 lg:flex lg:flex-wrap lg:gap-3">
                        <x-select label="Language" data-filter="language">
                            <option value="">Any language</option>
                            @foreach ($languages as $language)
                                <option value="{{ $language->key }}">{{ $language->name }}</option>
                            @endforeach
                        </x-select>

                        <x-select label="Port status" data-filter="status">
                            <option value="">Any status</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </x-select>

                        <x-select label="Sort by" data-sort>
                            <option value="monthly">Downloads (30d)</option>
                            <option value="total">Downloads (all time)</option>
                            <option value="stars">GitHub stars</option>
                            <option value="name">Name (A–Z)</option>
                        </x-select>

                        <x-select label="Scope" data-filter="scope">
                            <option value="">All packages</option>
                            <option value="top">Top {{ $topPackageCount }} only</option>
                        </x-select>

                        <x-select label="Maintainer" data-filter="party">
                            <option value="">Any maintainer</option>
                            <option value="first">First-party only</option>
                            <option value="third">Third-party only</option>
                        </x-select>
                    </div>
                </div>

                <p class="pb-5 text-xs/4 lg:pb-6 lg:text-[13px]">
                    Showing <span data-visible-count>{{ $packages->count() }}</span> of {{ $packages->count() }} packages.
                    @if ($statsGeneratedAt)
                        Download and star counts from Packagist, updated {{ $statsGeneratedAt->diffForHumans() }}.
                    @endif
                </p>

                {{-- Below lg each row is a grid: name and figures on top, then a Rust half and a Go half on the coverage block's edges. --}}
                <div class="relative lg:overflow-x-auto">
                    <table class="w-full divide-y divide-black border-t-3 border-black text-sm max-lg:block lg:min-w-5xl lg:table-fixed dark:divide-white dark:border-white">
                        <thead class="text-left text-sm/[18px] font-bold max-lg:hidden">
                            <tr>
                                <th scope="col" class="w-14 pt-[18px] pr-4 pb-4">#</th>
                                <th scope="col" class="px-4 pt-[18px] pb-4">Package</th>
                                <th scope="col" class="w-30 px-4 pt-[18px] pb-4 text-right">Popularity</th>
                                @foreach ($languages as $language)
                                    <th scope="col" @class(['px-4 pt-[18px] pb-4', $loop->last ? 'w-[268px]' : 'w-[332px]'])>{{ $language->name }}</th>
                                @endforeach
                                <th scope="col" class="w-16 pt-[18px] pb-4 pl-4"><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-300 border-b-3 border-black max-lg:block dark:divide-zinc-700 dark:border-white" data-rows>
                            @foreach ($packages as $package)
                                <tr
                                    class="group grid cursor-pointer grid-cols-[34px_1fr_1fr_34px] pt-4 pb-[18px] align-top hover:bg-zinc-100 data-open:bg-zinc-100 max-lg:data-open:-mx-5 max-lg:data-open:px-5 lg:table-row lg:p-0 dark:hover:bg-zinc-900 dark:data-open:bg-zinc-900"
                                    data-row
                                    data-name="{{ $package->name }}"
                                    data-search="{{ Str::lower($package->name.' '.$package->description.' '.implode(' ', $package->capabilities)) }}"
                                    data-first-party="{{ $package->firstParty ? '1' : '0' }}"
                                    data-top="{{ $loop->iteration <= $topPackageCount ? '1' : '0' }}"
                                    data-monthly="{{ $package->monthlyDownloads }}"
                                    data-total="{{ $package->totalDownloads }}"
                                    data-stars="{{ $package->stars }}"
                                    @foreach ($languages as $language)
                                        data-status-{{ $language->key }}="{{ $package->portFor($language)->status->value }}"
                                    @endforeach
                                >
                                    <td class="row-start-1 text-lg/[22px] font-bold tracking-[-.02em] tabular-nums lg:py-4 lg:pr-4 lg:text-xl/[22px]" data-rank>{{ $loop->iteration }}</td>
                                    <td class="col-span-2 row-start-1 pr-2 pl-1 lg:px-4 lg:py-4">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <a href="{{ $package->repository }}" target="_blank" rel="noopener" class="text-base/[21px] font-bold tracking-[-.01em] [overflow-wrap:anywhere] hover:text-red-600 hover:underline lg:text-base/[22px] dark:hover:text-red-400">{{ $package->name }}</a>
                                            @if ($package->firstParty)
                                                <span class="px-1 py-px text-[9px] font-bold tracking-wide uppercase ring-1 ring-black ring-inset dark:ring-white">First-party</span>
                                            @endif
                                            @if ($package->abandoned)
                                                <span class="px-1 py-px text-[9px] font-bold tracking-wide uppercase ring-1 ring-black ring-inset dark:ring-white">Abandoned</span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 text-sm/[19px] text-zinc-600 lg:line-clamp-1 lg:text-sm lg:group-data-open:line-clamp-none dark:text-zinc-400">{{ $package->description }}</p>
                                        @if ($package->capabilities)
                                            <p class="mt-1.5 hidden flex-wrap gap-1.5 group-data-open:flex">
                                                @foreach ($package->capabilities as $slug)
                                                    <a href="{{ route('directory.index', ['capability' => $slug]) }}" class="px-1.5 py-0.5 text-[11px] font-medium ring-1 ring-zinc-400 ring-inset hover:text-red-600 hover:ring-red-600" title="Everything for this need in each language">{{ $capabilities->get($slug)?->name ?? $slug }}</a>
                                                @endforeach
                                            </p>
                                        @endif
                                    </td>
                                    <td class="col-span-3 col-start-2 row-start-2 mt-1.5 pl-1 tabular-nums lg:mt-0 lg:px-4 lg:py-4 lg:text-right lg:whitespace-nowrap">
                                        <dl class="flex flex-wrap gap-x-1 text-[13px]/[18px] text-zinc-600 lg:flex-col lg:gap-0.5 lg:text-xs dark:text-zinc-400">
                                            <div title="{{ Number::format($package->monthlyDownloads) }} downloads in the last month">
                                                <dt class="sr-only">Monthly downloads</dt>
                                                <dd><span class="font-bold text-black lg:text-base dark:text-white">{{ Number::abbreviate($package->monthlyDownloads, maxPrecision: 1) }}</span> /mo</dd>
                                            </div>
                                            <div class="hidden group-data-open:block max-lg:before:content-['·_']" title="{{ Number::format($package->totalDownloads) }} downloads all-time">
                                                <dt class="sr-only">Total downloads</dt>
                                                <dd class="inline">{{ Number::abbreviate($package->totalDownloads, maxPrecision: 1) }} total</dd>
                                            </div>
                                            <div class="max-lg:before:content-['·_']" title="{{ Number::format($package->stars) }} GitHub stars">
                                                <dt class="sr-only">GitHub stars</dt>
                                                <dd class="inline">★ {{ Number::abbreviate($package->stars, maxPrecision: 1) }}</dd>
                                            </div>
                                        </dl>
                                    </td>
                                    @foreach ($languages as $language)
                                        <td @class([
                                            'col-span-2 row-start-3 mt-3.5 min-w-0 border-black lg:mt-0 lg:border-l-0 lg:px-4 lg:py-4 dark:border-white',
                                            'pr-3.5' => $loop->first,
                                            'border-l-2 pl-3.5' => ! $loop->first,
                                        ])>
                                            <span class="mb-1.5 block text-[11px]/[14px] font-bold lg:hidden">{{ $language->name }}</span>
                                            <x-port-status :port="$package->portFor($language)" />
                                        </td>
                                    @endforeach
                                    <td class="contents lg:table-cell lg:py-4 lg:pl-4">
                                        <div class="contents lg:flex lg:flex-col lg:items-end lg:gap-2">
                                            <a href="{{ $editUrl($package) }}" target="_blank" rel="noopener" class="col-span-4 row-start-4 mt-4 hidden justify-self-start text-[13px] font-bold whitespace-nowrap underline underline-offset-3 group-data-open:block hover:text-red-600 lg:mt-0 lg:text-xs dark:hover:text-red-400" title="Edit {{ $package->dataFile() }} on GitHub">Edit on GitHub <span aria-hidden="true">↗</span></a>
                                            <button type="button" class="col-start-4 row-start-1 flex size-7 items-center justify-center justify-self-end bg-white ring-2 ring-black ring-inset group-data-open:bg-black group-data-open:text-white lg:-mt-[3px] dark:bg-zinc-950 dark:ring-white dark:group-data-open:bg-white dark:group-data-open:text-black" aria-expanded="false" aria-label="Details for {{ $package->name }}" data-toggle>
                                                <svg class="size-4 group-data-open:hidden" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                                    <path d="M8.75 3.75a.75.75 0 0 0-1.5 0v3.5h-3.5a.75.75 0 0 0 0 1.5h3.5v3.5a.75.75 0 0 0 1.5 0v-3.5h3.5a.75.75 0 0 0 0-1.5h-3.5v-3.5Z" />
                                                </svg>
                                                <svg class="hidden size-4 group-data-open:block" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                                    <path d="M3.75 7.25a.75.75 0 0 0 0 1.5h8.5a.75.75 0 0 0 0-1.5h-8.5Z" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                {{-- The script moves this between the last top package and the first other one, and hides it unless sorted by downloads. --}}
                                @if ($loop->iteration === $topPackageCount && ! $loop->last)
                                    <tr class="border-t-3 border-black max-lg:block dark:border-white" data-top-divider>
                                        <td colspan="{{ $languages->count() + 4 }}" class="py-4 text-[13px]/[18px] max-lg:block lg:py-5 lg:text-sm">
                                            <strong class="font-bold">End of the top {{ $topPackageCount }}.</strong>
                                            Packages below don't count toward coverage, but they're listed so you can find them and their ports.
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>

                    <p class="hidden px-4 py-10 text-center text-sm text-zinc-600 dark:text-zinc-400" data-empty>No packages match those filters.</p>
                </div>
            </section>

            <footer class="mt-14 grid gap-x-6 gap-y-4 border-t-12 border-black pt-6 md:grid-cols-[5fr_7fr] lg:mt-24 lg:pt-8 dark:border-white">
                <h2 class="max-w-[420px] text-[40px] leading-[.95] font-bold tracking-[-.04em] md:text-[56px]">Help keep this accurate</h2>

                <div class="flex flex-col gap-5 text-base/[22px] md:gap-4 md:text-[17px]/6">
                    <p>
                        Every package is a small JSON file in <code class="font-mono text-xs font-bold">data/packages/</code>.
                        Know of a port, or started one? Open its row with <strong class="font-bold">+</strong>, choose <strong class="font-bold">Edit on GitHub</strong>, add the port, and open a pull request. No setup required.
                    </p>
                    <pre class="overflow-x-auto bg-black p-4 font-mono text-xs text-zinc-100 dark:bg-zinc-900">"ports": {
    "{{ $languages->first()?->key ?? 'rust' }}": {
        "status": "ported",
        "name": "my-port",
        "url": "https://github.com/you/my-port"
    }
}</pre>
                    <p>
                        Don't see a package? Add it. Anything built for Laravel with at least 1,000 monthly downloads on Packagist is welcome, top {{ $topPackageCount }} or not.
                    </p>
                    <a href="{{ $addPackageUrl }}" target="_blank" rel="noopener" class="self-start font-bold underline underline-offset-4 hover:text-red-600 dark:hover:text-red-400">Read the contributing guide →</a>
                </div>
            </footer>
        </div>
    </body>
</html>
