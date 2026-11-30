<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} · Peppa documentation</title>
    <meta name="description" content="{{ $pages[$page][1] }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .doc h2 { font-size: 1.4rem; font-weight: 700; margin: 2.5rem 0 .75rem; padding-top: .5rem; scroll-margin-top: 1rem; }
        .doc h3 { font-size: 1.1rem; font-weight: 600; margin: 1.75rem 0 .5rem; scroll-margin-top: 1rem; }
        .doc p { margin: .75rem 0; line-height: 1.7; color: #374151; }
        .doc ul, .doc ol { margin: .75rem 0 .75rem 1.25rem; line-height: 1.7; color: #374151; }
        .doc ul { list-style: disc; } .doc ol { list-style: decimal; }
        .doc li { margin: .25rem 0; }
        .doc a { color: #2563eb; } .doc a:hover { text-decoration: underline; }
        .doc code { font-size: .85em; background: #f3f4f6; padding: .1rem .35rem; border-radius: .25rem; }
        .doc pre { background: #111827; color: #e5e7eb; padding: 1rem 1.25rem; border-radius: .5rem; overflow-x: auto; font-size: .82rem; line-height: 1.55; margin: 1rem 0; }
        .doc pre code { background: none; padding: 0; color: inherit; font-size: inherit; }
        .doc table { width: 100%; border-collapse: collapse; margin: 1rem 0; font-size: .875rem; }
        .doc th { text-align: left; background: #f9fafb; font-weight: 600; color: #4b5563; }
        .doc th, .doc td { border: 1px solid #e5e7eb; padding: .5rem .75rem; vertical-align: top; }
        .doc .note { background: #eff6ff; border-left: 3px solid #3b82f6; padding: .75rem 1rem; border-radius: .25rem; margin: 1rem 0; color: #1e3a8a; }
        .doc .warn { background: #fffbeb; border-left: 3px solid #f59e0b; padding: .75rem 1rem; border-radius: .25rem; margin: 1rem 0; color: #78350f; }
        .doc .method { display: inline-block; font-family: ui-monospace, monospace; font-size: .7rem; font-weight: 700; padding: .1rem .4rem; border-radius: .25rem; margin-right: .35rem; }
        .doc .get { background: #dcfce7; color: #166534; } .doc .post { background: #dbeafe; color: #1e40af; }
        .doc .put { background: #fef3c7; color: #92400e; } .doc .delete { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body class="bg-white text-gray-900">
    <header class="border-b sticky top-0 bg-white/95 backdrop-blur z-20">
        <div class="max-w-7xl mx-auto px-4 h-14 flex items-center justify-between">
            <a href="{{ route('docs') }}" class="font-bold text-lg">Peppa <span class="font-normal text-gray-500">docs</span></a>
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('merchant.login') }}" class="text-gray-600 hover:text-gray-900">Sign in</a>
                <a href="{{ route('merchant.register') }}" class="bg-blue-600 text-white px-3 py-1.5 rounded-md hover:bg-blue-700">Get an account</a>
                <button onclick="document.getElementById('docnav').classList.toggle('hidden')" class="lg:hidden text-gray-600">Menu</button>
            </div>
        </div>
    </header>
    <div class="max-w-7xl mx-auto px-4 flex gap-10">
        <nav id="docnav" class="hidden lg:block w-60 shrink-0 py-8 lg:sticky lg:top-14 lg:self-start lg:max-h-[calc(100vh-3.5rem)] lg:overflow-y-auto">
            <ul class="space-y-1 text-sm">
                @foreach ($pages as $slug => [$label, $summary])
                    <li>
                        <a href="{{ route('docs', $slug === 'index' ? [] : ['page' => $slug]) }}"
                           class="block px-3 py-2 rounded-md {{ $slug === $page ? 'bg-blue-50 text-blue-700 font-medium' : 'text-gray-700 hover:bg-gray-50' }}">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
            @hasSection('toc')
                <div class="mt-6 pt-6 border-t">
                    <p class="px-3 text-xs font-semibold uppercase tracking-wide text-gray-400 mb-2">On this page</p>
                    <ul class="space-y-1 text-sm">@yield('toc')</ul>
                </div>
            @endif
        </nav>
        <main class="flex-1 min-w-0 py-8 lg:py-10 doc max-w-3xl">
            <h1 class="text-3xl font-bold mb-2">{{ $title }}</h1>
            <p class="text-lg text-gray-500 !mt-0 mb-8">{{ $pages[$page][1] }}</p>
            @yield('content')
            <div class="flex justify-between border-t mt-12 pt-6 text-sm">
                <div>@if ($prev)<a href="{{ route('docs', $prev === 'index' ? [] : ['page' => $prev]) }}">&larr; {{ $pages[$prev][0] }}</a>@endif</div>
                <div>@if ($next)<a href="{{ route('docs', ['page' => $next]) }}">{{ $pages[$next][0] }} &rarr;</a>@endif</div>
            </div>
        </main>
    </div>
</body>
</html>
