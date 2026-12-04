<x-layouts::auth.market title="Xác nhận mật khẩu">
    <div class="market-login market-recovery" dusk="confirm-password">
        <div class="market-recovery-symbol" aria-hidden="true"><flux:icon.lock-closed variant="outline" /></div>
        <header class="market-login-heading"><h1>Xác nhận mật khẩu</h1><p>Nhập mật khẩu hiện tại để tiếp tục thay đổi thông tin bảo mật.</p></header>

        <x-auth-session-status class="text-center" :status="session('status')" />

        {{-- @chisel-passkeys --}}
        <x-passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            :label="__('Confirm with passkey')"
            :loading-label="__('Confirming...')"
            :separator="__('Or confirm with password')"
        />
        {{-- @end-chisel-passkeys --}}

        <form method="POST" action="{{ route('password.confirm.store') }}" class="market-login-form"
            x-data="{ submitting: false }" x-on:submit="submitting = true"
            x-on:pageshow.window="submitting = false" :aria-busy="submitting">
            @csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:button variant="primary" type="submit" class="market-login-submit" dusk="confirm-password-button" data-test="confirm-password-button" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Đang xác nhận…' : 'Xác nhận'">{{ __('Confirm') }}</span>
            </flux:button>
        </form>

        <flux:link :href="route('profile.edit')" class="market-auth-back-link" wire:navigate><flux:icon.arrow-left variant="mini" aria-hidden="true" />Trở lại tài khoản</flux:link>
    </div>
</x-layouts::auth.market>
