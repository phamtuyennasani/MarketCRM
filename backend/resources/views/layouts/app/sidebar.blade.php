<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="crm-app antialiased">
        @php
            $shellGrants = app(\App\Modules\Identity\Access::class)->permissions(auth()->user());
            $showInbox = in_array('notifications.view', $shellGrants['global'], true)
                || collect($shellGrants['sites'])->contains(fn($permissions) => in_array('notifications.view', $permissions, true));
        @endphp
        <a href="#crm-main-content" class="crm-skip-link">Đến nội dung chính</a>
        <flux:sidebar sticky collapsible="mobile" class="crm-sidebar">
            <flux:sidebar.header>
                <a class="crm-brand" href="{{ route('dashboard') }}" wire:navigate aria-label="MarketCRM, tổng quan">
                    <span class="crm-brand-mark"><x-app-logo-icon /></span>
                    <span class="crm-brand-name">MarketCRM<small>Quản lý sạp chợ</small></span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav class="crm-sidebar-nav" data-crm-navigation>
                <flux:sidebar.group :heading="__('Workspace')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
                <x-crm.navigation :grants="$shellGrants" />
                <flux:sidebar.group :heading="__('Account')" class="mt-6 grid">
                    <flux:sidebar.item icon="user" :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate>
                        {{ __('Profile') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="lock-closed" :href="route('security.edit')" :current="request()->routeIs('security.edit')" wire:navigate>
                        {{ __('Security') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />
            <x-desktop-user-menu :name="auth()->user()->name" />
        </flux:sidebar>

        <flux:header class="crm-topbar">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" :label="__('Open navigation')" />
            <div class="crm-workspace-context">
                <livewire:context.site-switcher />
                <livewire:context.operating-context />
            </div>
            @if($showInbox)
                <flux:button :href="route('crm.notifications.index')" wire:navigate icon="bell" variant="subtle" square aria-label="Hộp thư" />
            @endif
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist
        @fluxScripts
    </body>
</html>
