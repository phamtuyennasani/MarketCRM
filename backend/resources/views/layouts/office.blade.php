<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>@include('partials.head', ['presentation' => 'office'])</head>
<body class="office-app antialiased">
    @php
        $officeGrants = app(\App\Modules\Identity\Access::class)->permissions(auth()->user());
        $officeInbox = in_array('notifications.view', $officeGrants['global'], true) || collect($officeGrants['sites'])->contains(fn($permissions) => in_array('notifications.view', $permissions, true));
        $officeGroups = app(\App\Support\Crm\OfficeNavigation::class)->groups(auth()->user());
    @endphp
    <a href="#crm-main-content" class="office-skip-link">Đến nội dung chính</a>
    <flux:sidebar sticky collapsible="mobile" class="office-sidebar">
        <flux:sidebar.header class="office-sidebar-header">
            <a class="office-brand" href="{{ route('dashboard') }}" wire:navigate aria-label="MarketCRM, tổng quan"><span class="office-brand-mark"><x-app-logo-icon /></span><span>MarketCRM<small>Văn phòng quản lý</small></span></a>
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>
        <x-office.shell.navigation :groups="$officeGroups" />
        <div class="office-sidebar-utility" data-crm-navigation>
            @if($officeInbox)<flux:sidebar.item icon="bell" :href="route('crm.notifications.index')" :current="request()->routeIs('crm.notifications.*','crm.notification-preferences')" wire:navigate>Hộp thư</flux:sidebar.item>@endif
            <x-office.shell.account />
        </div>
    </flux:sidebar>
    <flux:header class="office-mobile-header lg:hidden"><flux:sidebar.toggle icon="bars-2" inset="left" dusk="sidebar-toggle" aria-label="Mở điều hướng" /><a href="{{ route('dashboard') }}" wire:navigate class="office-mobile-brand">MarketCRM</a><flux:spacer />@if($officeInbox)<flux:button :href="route('crm.notifications.index')" wire:navigate variant="ghost" icon="bell" aria-label="Hộp thư" />@endif</flux:header>
    <flux:main class="office-main" id="crm-main-content" role="main" tabindex="-1"><div class="office-main-inner">{{ $slot }}</div></flux:main>
    @persist('toast')<flux:toast />@endpersist
    @fluxScripts
</body>
</html>
