<!DOCTYPE html>
<html lang="vi">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <meta name="color-scheme" content="light dark">
        <title>@yield('code') | @yield('title') | MarketCRM</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <script>
            (() => {
                try {
                    const appearance = localStorage.getItem('flux.appearance');
                    if (appearance === 'light' || appearance === 'dark') {
                        document.documentElement.dataset.appearance = appearance;
                    }
                } catch (_) {}
            })();
        </script>
        {{-- Keep error pages independent of Vite, Livewire, sessions and database reads. --}}
        <style>
            :root { --page: #fdfefd; --ink: #203c31; --muted: #52655b; --line: #c9d4cb; --accent: #286047; --hover: #1e4d38; --on-accent: #fff; color-scheme: light; }
            :root[data-appearance="dark"] { --page: #15231d; --ink: #edf4ed; --muted: #b2c3b6; --line: #536c5c; --accent: #9ed5b0; --hover: #b7e3c5; --on-accent: #15231d; color-scheme: dark; }
            @media (prefers-color-scheme: dark) {
                :root:not([data-appearance="light"]) { --page: #15231d; --ink: #edf4ed; --muted: #b2c3b6; --line: #536c5c; --accent: #9ed5b0; --hover: #b7e3c5; --on-accent: #15231d; color-scheme: dark; }
            }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100dvh; background: var(--page); color: var(--ink); font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; -webkit-font-smoothing: antialiased; }
            a { color: inherit; }
            .error-page { display: flex; flex-direction: column; min-height: 100dvh; }
            .error-header { padding: 36px clamp(24px, 5vw, 80px); }
            .error-brand { display: inline-flex; align-items: center; gap: 12px; text-decoration: none; }
            .error-brand-mark { display: grid; place-items: center; width: 46px; height: 46px; border-radius: 14px; background: var(--accent); color: var(--on-accent); }
            .error-brand-mark svg { width: 27px; height: 27px; }
            .error-brand-name { font-size: 22px; line-height: 1.2; letter-spacing: -0.7px; font-weight: 700; }
            .error-brand-name small { display: block; margin-top: 4px; font-size: 12px; letter-spacing: 0; font-weight: 500; color: var(--muted); }
            .error-main { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: center; gap: clamp(32px, 5vw, 80px); width: min(calc(100% - 96px), 1160px); margin: auto; padding-block: 24px 48px; }
            .error-copy { min-width: 0; }
            .error-code { margin: 0 0 12px; font-size: clamp(96px, 9vw, 140px); font-weight: 650; line-height: 1; letter-spacing: -7px; color: var(--accent); }
            .error-label { margin: 0 0 18px; color: var(--muted); font-size: 14px; font-weight: 600; }
            .error-title { margin: 0; font-size: clamp(28px, 2.8vw, 38px); line-height: 1.25; letter-spacing: -1.25px; font-weight: 650; }
            .error-description { margin: 20px 0 0; font-size: 16px; line-height: 1.8; color: var(--muted); }
            .error-actions { margin-top: 30px; }
            .error-primary { display: inline-flex; align-items: center; justify-content: center; min-height: 50px; padding: 12px 28px; border-radius: 10px; background: var(--accent); color: var(--on-accent); font-size: 15px; line-height: 1.5; font-weight: 600; text-decoration: none; white-space: nowrap; transition: transform 150ms ease; }
            .error-primary:hover { background: var(--hover); }
            .error-primary:active { transform: translateY(1px); }
            a:focus-visible { outline: 2px solid var(--accent); outline-offset: 5px; }
            .error-help { margin: 24px 0 0; padding-top: 22px; border-top: 1px solid var(--line); font-size: 13px; line-height: 1.8; color: var(--muted); }
            .error-visual { margin: 0 -20px 0 0; }
            .error-visual img { display: block; width: 100%; height: auto; mix-blend-mode: multiply; }
            :root[data-appearance="dark"] .error-visual img { mix-blend-mode: normal; opacity: 0.88; }
            @media (prefers-color-scheme: dark) {
                :root:not([data-appearance="light"]) .error-visual img { mix-blend-mode: normal; opacity: 0.88; }
            }
            .error-footer { padding: 24px; text-align: center; font-size: 12px; line-height: 1.7; color: var(--muted); }
            @media (max-width: 900px) {
                .error-header { padding: 28px 24px; }
                .error-main { grid-template-columns: minmax(0, 1fr); width: min(calc(100% - 48px), 480px); padding-block: 32px; }
                .error-visual { display: none; }
                .error-code { font-size: 96px; letter-spacing: -5px; }
                .error-title { font-size: 30px; }
                .error-footer { width: min(100%, 480px); align-self: center; text-align: left; }
            }
            @media (max-width: 380px) {
                .error-header { padding: 24px 20px; }
                .error-main { width: calc(100% - 40px); padding-block: 20px 28px; }
                .error-code { font-size: 80px; }
                .error-title { font-size: 27px; }
                .error-description { font-size: 15px; }
                .error-primary { width: 100%; }
                .error-footer { padding-inline: 20px; }
            }
            @media (min-width: 901px) and (max-height: 760px) {
                .error-header { padding-block: 24px; }
                .error-code { font-size: 96px; }
                .error-main { padding-block: 12px 24px; }
                .error-title { font-size: 32px; }
                .error-footer { padding-block: 18px; }
            }
            @media (prefers-reduced-motion: reduce) { .error-primary { transition: none; } }
        </style>
    </head>
    <body>
        <div class="error-page" data-error-page="@yield('code')">
            <header class="error-header">
                <a href="/" class="error-brand" aria-label="MarketCRM, trang chủ">
                    <span class="error-brand-mark"><x-app-logo-icon /></span>
                    <span class="error-brand-name">MarketCRM<small>Quản lý sạp chợ</small></span>
                </a>
            </header>
            <main class="error-main">
                <div class="error-copy">
                    <p class="error-code" aria-label="Mã lỗi @yield('code')">@yield('code')</p>
                    <p class="error-label">@yield('title')</p>
                    <h1 class="error-title">@yield('heading')</h1>
                    <p class="error-description">@yield('description')</p>
                    <div class="error-actions">
                        <a href="/" class="error-primary">@yield('action', 'Về trang chủ')</a>
                    </div>
                    <p class="error-help">@yield('help')</p>
                </div>
                <figure class="error-visual" aria-hidden="true">
                    <img src="{{ asset('images/auth/market-stall.webp') }}" width="1200" height="800" alt="">
                </figure>
            </main>
            <footer class="error-footer">Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống.</footer>
        </div>
    </body>
</html>
