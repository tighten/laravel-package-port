@php($code = 'block overflow-x-auto bg-zinc-100 p-4 font-mono text-[13px]/[20px] dark:bg-zinc-900')
@php($endpoints = [
    ['GET', route('api.index'), 'Index: languages, relation types, latest framework versions, counts and links.'],
    ['GET', route('api.search', ['q' => 'pdf', 'language' => 'rust']), 'Search the package directory by name, PHP package or capability.'],
    ['GET', route('api.resolve', ['package' => 'spatie/laravel-permission', 'language' => 'go']), 'The Rust or Go equivalent of one PHP package, best option first.'],
    ['POST', route('api.composer-plan', ['language' => 'go']), 'Send a composer.json as the body; get a verdict and the closest package for each dependency.'],
    ['GET', route('api.packages.index'), 'Every tracked PHP package with its port status per language.'],
    ['GET', route('api.libraries.index'), 'Every listed Rust and Go library. Add include_unlisted=1 for ones still below the listing bar, such as no release yet.'],
    ['GET', route('api.capabilities.index'), 'Every capability, such as roles-and-permissions or pdf-generation.'],
])
<x-layout
    title="JSON API and MCP server"
    description="Read-only JSON API and MCP server for Laravel for Rust and Laravel for Go packages and PHP port status."
>
    <x-domain-move-notice class="mt-4" />

    <header class="mt-4 border-t-12 border-black pt-6 pb-7 lg:pt-8 dark:border-white">
        <h1 class="text-[52px] leading-[.9] font-bold tracking-[-.045em] lg:text-[88px] lg:leading-[.88]">JSON API &amp; MCP</h1>
        <p class="mt-5 max-w-[680px] text-[17px]/[23px] lg:text-xl/[26px]">
            Everything on this site is available to scripts and AI agents, read-only and without a key.
            Ask an agent "what's the Go equivalent of spatie/laravel-permission?" or hand it your composer.json for a migration plan.
        </p>
    </header>

    <section class="border-t-3 border-black pt-3 dark:border-white" aria-labelledby="mcp-heading">
        <h2 id="mcp-heading" class="text-[28px]/[30px] font-bold tracking-tight">MCP server</h2>
        <p class="mt-3 max-w-[680px]">An HTTP MCP server at <code class="font-mono font-bold">{{ url('/mcp') }}</code>. Add it to your agent, for example:</p>
        <pre class="{{ $code }} mt-3" data-mcp-config>{{ json_encode(['mcpServers' => ['laravel-package-port' => ['type' => 'http', 'url' => url('/mcp')]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        <dl class="mt-5 grid gap-x-6 gap-y-3 text-sm md:grid-cols-[max-content_1fr]">
            @foreach ($tools as $tool)
                <dt class="font-mono font-bold">{{ $tool->name() }}</dt>
                <dd class="text-zinc-700 dark:text-zinc-300">{{ $tool->description() }}</dd>
            @endforeach
        </dl>
    </section>

    <section class="mt-12 border-t-3 border-black pt-3 dark:border-white" aria-labelledby="api-heading">
        <h2 id="api-heading" class="text-[28px]/[30px] font-bold tracking-tight">JSON API</h2>
        <p class="mt-3 max-w-[680px]">Generated from the same data files as the site. Responses wrap results in <code class="font-mono">data</code>.</p>
        <ul class="mt-4 divide-y divide-zinc-300 border-b-3 border-black text-sm dark:divide-zinc-700 dark:border-white">
            @foreach ($endpoints as [$method, $url, $about])
                <li class="grid gap-1 py-3 md:grid-cols-[3.5rem_minmax(0,1fr)_minmax(0,1fr)] md:gap-4">
                    <span class="font-mono text-xs font-bold">{{ $method }}</span>
                    @if ($method === 'GET')
                        <a href="{{ $url }}" class="font-mono break-all underline underline-offset-3 hover:text-red-600">{{ urldecode(Str::after($url, url('/'))) }}</a>
                    @else
                        <span class="font-mono break-all">{{ urldecode(Str::after($url, url('/'))) }}</span>
                    @endif
                    <span class="text-zinc-700 dark:text-zinc-300">{{ $about }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-sm">The original flat dump is still at <a href="{{ route('ports.json') }}" class="font-mono underline underline-offset-3 hover:text-red-600">/packages.json</a>.</p>
    </section>
</x-layout>
