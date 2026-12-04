document.addEventListener('livewire:navigate', (event) => {
    if (event.defaultPrevented) return;
    const { url, history } = event.detail;
    if (url.origin !== window.location.origin) return;
    const current = document.querySelector('meta[name="crm-presentation"]')?.content === 'office';
    const patterns = JSON.parse(document.querySelector('[data-crm-presentation-routes]')?.textContent || '[]');
    const target = patterns.some((pattern) => new RegExp(pattern).test(url.pathname));
    if (current === target) return;
    event.preventDefault();
    if (history) window.location.replace(url.href);
    else window.location.assign(url.href);
});
