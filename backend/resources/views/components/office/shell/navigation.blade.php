@props(['groups'])
<nav class="office-navigation" data-crm-navigation aria-label="Điều hướng chính">
    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Tổng quan</flux:sidebar.item>
    @foreach($groups as $group)
        <details class="office-nav-group" @if($group['active']) open @endif>
            <summary><flux:icon :name="$group['icon']" aria-hidden="true" /><span>{{ $group['label'] }}</span><flux:icon name="chevron-down" class="office-nav-chevron" aria-hidden="true" /></summary>
            <div class="office-nav-items">
                @foreach($group['items'] as $item)
                    <flux:sidebar.item :href="$item['url']" :current="$item['active']" wire:navigate>{{ $item['label'] }}</flux:sidebar.item>
                @endforeach
            </div>
        </details>
    @endforeach
</nav>
