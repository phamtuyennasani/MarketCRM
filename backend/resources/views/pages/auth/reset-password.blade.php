<x-layouts::auth.market title="Đặt lại mật khẩu">
    <div class="market-login market-recovery" dusk="reset-password">
        <div class="market-recovery-symbol" aria-hidden="true"><flux:icon.lock-closed variant="outline" /></div>
        <header class="market-login-heading"><h1>Đặt lại mật khẩu</h1><p>Chọn mật khẩu mới để tiếp tục truy cập tài khoản đã được cấp.</p></header>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.update') }}" class="market-login-form"
            x-data="{ submitting: false }" x-on:submit="submitting = true"
            x-on:pageshow.window="submitting = false" :aria-busy="submitting">
            @csrf
            <!-- Token -->
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <!-- Email Address -->
            <flux:input
                name="email"
                value="{{ request('email') }}"
                :label="__('Email')"
                type="email"
                required
                autocomplete="email"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('New password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="market-login-submit" dusk="reset-password-button" data-test="reset-password-button" x-bind:disabled="submitting">
                    <span x-text="submitting ? 'Đang đặt lại…' : 'Đặt lại mật khẩu'">{{ __('Reset password') }}</span>
                </flux:button>
            </div>
        </form>

        <flux:link :href="route('login')" class="market-auth-back-link" wire:navigate><flux:icon.arrow-left variant="mini" aria-hidden="true" />Quay lại đăng nhập</flux:link>
    </div>
</x-layouts::auth.market>
