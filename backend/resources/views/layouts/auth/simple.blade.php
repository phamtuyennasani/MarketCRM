<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <main class="flex min-h-svh flex-col items-center justify-center px-6 py-12">
            <div class="w-full max-w-sm">
                <a href="{{ route('home') }}" class="mb-10 flex items-center justify-center gap-3 text-xl font-semibold tracking-tight" wire:navigate>
                    <span class="flex size-10 items-center justify-center rounded-lg bg-zinc-900 text-white dark:bg-white dark:text-zinc-900">
                        <x-app-logo-icon class="size-6" />
                    </span>
                    <span>MarketCRM</span>
                </a>
                {{ $slot }}
                <p class="mt-8 text-center text-xs leading-5 text-zinc-500 dark:text-zinc-400">Hệ thống quản lý nội bộ dành cho nhân viên được phân quyền.</p>
            </div>
        </main>
        @persist('toast')
            <flux:toast.group><flux:toast /></flux:toast.group>
        @endpersist
        @fluxScripts
    </body>
</html>
