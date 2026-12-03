let pendingLink;
let feedbackTimer;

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
        if (history || url.href === window.location.href) return;

        const links = document.querySelectorAll('[data-crm-navigation] a[data-flux-sidebar-item][href]');
        pendingLink = Array.from(links).find((link) => link.href === url.href);
        if (!pendingLink) return;

        pendingLink.setAttribute('data-crm-navigation-pending', '');
        pendingLink.setAttribute('aria-busy', 'true');
        // Livewire's progress bar covers longer visits. Clear this cue if a failed fetch never swaps the page.
        feedbackTimer = setTimeout(clearNavigationFeedback, 5000);
    });
});

document.addEventListener('livewire:navigating', clearNavigationFeedback);
document.addEventListener('livewire:navigated', clearNavigationFeedback);
window.addEventListener('pagehide', clearNavigationFeedback);
