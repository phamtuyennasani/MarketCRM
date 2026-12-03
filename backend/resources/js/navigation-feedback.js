let pendingLink;
let feedbackTimer;
let focusAfterNavigation = false;

function clearNavigationFeedback() {
    clearTimeout(feedbackTimer);
    pendingLink?.removeAttribute('data-crm-navigation-pending');
    pendingLink?.removeAttribute('aria-busy');
    pendingLink = null;
}

document.addEventListener('livewire:navigate', (event) => {
    const { url, history } = event.detail;

    queueMicrotask(() => {
        if (event.defaultPrevented) return;
        clearNavigationFeedback();
        focusAfterNavigation = false;
        if (history || url.href === window.location.href) return;
        focusAfterNavigation = true;

        const links = document.querySelectorAll('[data-crm-navigation] a[data-flux-sidebar-item][href]');
        pendingLink = Array.from(links).find((link) => link.href === url.href);
        if (!pendingLink) return;

        pendingLink.setAttribute('data-crm-navigation-pending', '');
        pendingLink.setAttribute('aria-busy', 'true');
        // Livewire's progress bar covers longer visits. Clear this cue if a failed fetch never swaps the page.
        feedbackTimer = setTimeout(() => {
            focusAfterNavigation = false;
            clearNavigationFeedback();
        }, 5000);
    });
});

document.addEventListener('livewire:navigating', clearNavigationFeedback);
document.addEventListener('livewire:navigated', clearNavigationFeedback);
document.addEventListener('livewire:navigated', () => {
    if (!focusAfterNavigation) return;
    focusAfterNavigation = false;
    document.getElementById('crm-main-content')?.focus({ preventScroll: true });
});
window.addEventListener('pagehide', clearNavigationFeedback);
