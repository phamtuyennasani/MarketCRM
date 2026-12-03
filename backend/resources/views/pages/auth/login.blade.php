<x-layouts::auth.market title="Đăng nhập">
    <div class="market-login" dusk="market-login">
        <header class="market-login-heading">
            <h1>Chào mừng trở lại</h1>
            <p>Đăng nhập để quản lý các sạp của bạn.</p>
        </header>

        <!-- Session Status -->
        <x-auth-session-status class="market-login-status" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="market-login-form"
            x-data="{ submitting: false }" x-on:submit="submitting = true"
            x-on:pageshow.window="submitting = false" :aria-busy="submitting">
            @csrf

            <flux:input
                name="username"
                label="Tên đăng nhập"
                :value="old('username')"
                type="text"
                required
                autofocus
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                maxlength="64"
                placeholder="Nhập tên đăng nhập"
            />

            <flux:input
                name="password"
                label="Mật khẩu"
                type="password"
                required
                autocomplete="current-password"
                placeholder="Nhập mật khẩu"
                viewable
            />

            <div class="market-login-options">
                <flux:checkbox name="remember" label="Ghi nhớ đăng nhập" :checked="old('remember')" />
                @if (Route::has('password.request'))
                    <flux:link :href="route('password.request')" wire:navigate>
                        Quên mật khẩu?
                    </flux:link>
                @endif
            </div>

            <button type="submit" class="market-login-submit"
                x-bind:disabled="submitting" data-test="login-button" dusk="login-button">
                <span class="market-login-submit-content">
                    <span x-text="submitting ? 'Đang đăng nhập…' : 'Đăng nhập'">Đăng nhập</span>
                    <flux:icon.arrow-right variant="mini" aria-hidden="true" />
                </span>
            </button>
        </form>

        <div class="market-login-help">
            <flux:icon.information-circle variant="outline" aria-hidden="true" />
            <p>Chưa có tài khoản? Liên hệ quản trị viên để được cấp quyền truy cập.</p>
        </div>
    </div>
</x-layouts::auth.market>
