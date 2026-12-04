<flux:dropdown position="top" align="start">
    <flux:sidebar.profile :name="auth()->user()->name" :initials="auth()->user()->initials()" icon:trailing="chevrons-up-down" data-test="sidebar-menu-button" dusk="account-menu" />
    <flux:menu>
        <div class="office-account-identity"><strong>{{ auth()->user()->name }}</strong><span>{{ auth()->user()->email }}</span></div>
        <flux:menu.separator />
        <flux:menu.item :href="route('profile.edit')" icon="user" wire:navigate>Hồ sơ cá nhân</flux:menu.item>
        <flux:menu.item :href="route('security.edit')" icon="lock-closed" wire:navigate>Bảo mật</flux:menu.item>
        <flux:menu.item :href="route('appearance.edit')" icon="sun" wire:navigate>Giao diện</flux:menu.item>
        <flux:menu.separator />
        <form method="POST" action="{{ route('logout') }}">@csrf<flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" data-test="logout-button" dusk="logout-button">Đăng xuất</flux:menu.item></form>
    </flux:menu>
</flux:dropdown>
