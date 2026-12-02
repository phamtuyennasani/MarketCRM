// Observation only: do not focus, click, set values, or change application state.
(() => {
    const events = [];
    const nodeIds = new WeakMap();
    let nextNodeId = 1;
    const append = entry => {
        events.push({at: performance.now(), ...entry});
        if (events.length > 400) events.shift();
    };
    const valueState = (value, showValue) => {
        if (typeof value === 'boolean' || typeof value === 'number' || value === null) return value;
        if (typeof value === 'string') return showValue ? value.slice(0, 120) : {length: value.length};
        return {type: typeof value};
    };
    const describe = element => {
        if (!(element instanceof Element)) return null;
        if (!nodeIds.has(element)) nodeIds.set(element, nextNodeId++);
        const binding = element.getAttributeNames().find(name => name.startsWith('wire:model'));
        const root = element.closest('[wire\\:id]');
        const dusk = element.getAttribute('dusk');
        const showValue = !!dusk && /(code|qty)/.test(dusk) && element.type !== 'password';
        let model = null;
        try {
            const component = root && window.Livewire?.find(root.getAttribute('wire:id'));
            if (binding && component) model = valueState(component.$get(element.getAttribute(binding)), showValue);
        } catch (error) { model = {error: error.name}; }
        const box = element.getBoundingClientRect();
        return {
            node: nodeIds.get(element), tag: element.tagName, dusk, name: element.getAttribute('name'),
            type: element.getAttribute('type'), binding: binding ? element.getAttribute(binding) : null,
            wireId: root?.getAttribute('wire:id'), connected: element.isConnected,
            disabled: !!element.disabled, inert: !!element.closest('[inert]'), alpineBound: !!element._x_model,
            value: 'value' in element ? valueState(element.value, showValue) : null,
            checked: element.type === 'checkbox' ? element.checked : null, model,
            rect: {x: box.x, y: box.y, width: box.width, height: box.height},
            onTop: box.width > 0 && box.height > 0 && document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === element,
        };
    };
    for (const type of ['pointerdown', 'mousedown', 'click', 'focusin', 'focusout', 'keydown', 'keyup', 'beforeinput', 'input', 'change']) {
        window.addEventListener(type, event => {
            append({kind: 'event', type, trusted: event.isTrusted, key: event.key?.length === 1 ? '<character>' : event.key,
                target: describe(event.target), active: describe(document.activeElement)});
            if (type === 'input' || type === 'change') {
                queueMicrotask(() => append({kind: 'after-microtask', type, target: describe(event.target)}));
                requestAnimationFrame(() => append({kind: 'after-frame', type, target: describe(event.target)}));
            }
        }, true);
    }
    for (const type of ['livewire:init', 'livewire:initialized', 'livewire:navigating', 'livewire:navigated']) {
        document.addEventListener(type, () => append({kind: 'lifecycle', type, url: location.href}));
    }
    new MutationObserver(records => {
        for (const record of records) {
            for (const [kind, nodes] of [['removed', record.removedNodes], ['added', record.addedNodes]]) {
                for (const node of nodes) {
                    if (!(node instanceof Element)) continue;
                    const fields = [...(node.matches('input,select,textarea') ? [node] : []), ...node.querySelectorAll('input,select,textarea')];
                    for (const field of fields) if (field.hasAttribute('dusk')) append({kind: 'dom-'+kind, target: describe(field)});
                }
            }
        }
    }).observe(document, {childList: true, subtree: true});
    window.__crmInputDiagnostics = () => ({
        url: location.href, readyState: document.readyState, focus: document.hasFocus(), visibility: document.visibilityState,
        viewport: {width: innerWidth, height: innerHeight, dpr: devicePixelRatio},
        active: describe(document.activeElement),
        fields: Array.from(document.querySelectorAll('input,select,textarea')).map(describe), events,
    });
})();
