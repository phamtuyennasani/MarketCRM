<x-layouts::auth.market title="Quên mật khẩu">
    <div class="market-login market-recovery" dusk="forgot-password">
        <div class="market-recovery-symbol" aria-hidden="true"><flux:icon.key variant="outline" /></div>
        <header class="market-login-heading">
            <h1>Quên mật khẩu?</h1>
            <p>Nhập email đã đăng ký với tài khoản để nhận liên kết đặt lại mật khẩu.</p>
        </header>

        @if (session('status'))
            <div class="market-recovery-status" role="status" aria-live="polite" dusk="recovery-status">
                <flux:icon.check-circle variant="outline" aria-hidden="true" />
                <div>
                    <h2>Kiểm tra email của bạn</h2>
                    <p>{{ session('status') }}</p>
                    <p>Nếu chưa thấy thư, hãy kiểm tra mục thư rác.</p>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="market-login-form"
            x-data="{ submitting: false }" x-on:submit="submitting = true"
            x-on:pageshow.window="submitting = false" :aria-busy="submitting">
            @csrf

            <flux:input
                name="email"
                label="Email tài khoản"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                inputmode="email"
                autocapitalize="none"
                spellcheck="false"
                placeholder="Nhập email của bạn"
            />

            <button type="submit" class="market-login-submit" x-bind:disabled="submitting"
                data-test="email-password-reset-link-button" dusk="email-password-reset-link-button">
                <span class="market-login-submit-content">
                    <span x-text="submitting ? 'Đang gửi…' : 'Gửi liên kết'">Gửi liên kết</span>
                    <flux:icon.arrow-right variant="mini" aria-hidden="true" />
                </span>
            </button>
        </form>

        <flux:link :href="route('login')" class="market-auth-back-link" wire:navigate>
            <flux:icon.arrow-left variant="mini" aria-hidden="true" />
            Quay lại đăng nhập
        </flux:link>

        <div class="market-login-help">
            <flux:icon.information-circle variant="outline" aria-hidden="true" />
            <p>Không truy cập được email? Liên hệ người quản lý để được hỗ trợ.</p>
        </div>
    </div>
</x-layouts::auth.market>
