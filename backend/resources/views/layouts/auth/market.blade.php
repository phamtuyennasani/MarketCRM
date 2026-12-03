<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="market-auth antialiased">
        <main class="market-auth-shell">
            <section class="market-auth-story" aria-label="MarketCRM, quản lý sạp chợ">
                <a href="{{ route('home') }}" class="market-auth-brand" wire:navigate aria-label="MarketCRM, trang chủ">
                    <span class="market-auth-brand-mark"><x-app-logo-icon /></span>
                    <span class="market-auth-brand-name">MarketCRM<span>Quản lý sạp chợ</span></span>
                </a>

                <div class="market-auth-intro">
                    <p class="market-auth-eyebrow">Đồng hành cùng mỗi phiên chợ</p>
                    <h2>Việc ở sạp,<br>trong tầm tay.</h2>
                    <p>Hàng hóa, công nợ, thu chi.<br>Nắm rõ từng sạp, an tâm mỗi ngày.</p>
                </div>

                <div class="market-auth-illustration">
                    <img src="{{ asset('images/auth/market-stall.webp') }}" width="1200" height="800"
                        alt="Quầy hàng ở chợ với mái hiên xanh, rau củ và sổ ghi chép" fetchpriority="high">
                </div>
            </section>

            <section class="market-auth-access" aria-label="{{ $title ?? 'Truy cập tài khoản' }}">
                <div class="market-auth-form-wrap">{{ $slot }}</div>
                <p class="market-auth-privacy">
                    <flux:icon.lock-closed variant="outline" aria-hidden="true" />
                    Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống.
                </p>
            </section>
        </main>
        @persist('toast')
            <flux:toast.group><flux:toast /></flux:toast.group>
        @endpersist
        @fluxScripts
    </body>
</html>
