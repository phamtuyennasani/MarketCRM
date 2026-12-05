<!DOCTYPE html>
<html lang="vi">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <title inertia>Chợ Đầu Mối CRM</title>
        <script>
            try {
                const preference = localStorage.getItem('marketcrm.theme') || 'system';
                document.documentElement.dataset.theme = preference === 'system'
                    ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                    : preference;
            } catch (_) {}
        </script>
        @vite('resources/js/app.ts')
        <x-inertia::head />
    </head>
    <body>
        <x-inertia::app />
        <noscript>Bạn cần bật JavaScript để sử dụng Chợ Đầu Mối CRM.</noscript>
    </body>
</html>
