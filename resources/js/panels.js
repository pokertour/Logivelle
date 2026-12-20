// Only explicitly marked forms participate. Keep writes on their protected HTTP routes.
const busy = new WeakSet();
const toast = (message,type='success') => window.dispatchEvent(new CustomEvent('toast',{detail:{message,type}}));

export async function refreshPanel(panel) {
    if (!panel.isConnected) return;
    await window.Livewire.find(panel.getAttribute('wire:id')).$refresh();
}

document.addEventListener('submit',async event => {
    const form = event.target;
    const panel = form.closest('[data-panel]');
    if (!panel || !form.hasAttribute('data-panel-form') || !window.Livewire || event.defaultPrevented) return;
    event.preventDefault();
    if (busy.has(panel)) return;
    const body = new FormData(form,event.submitter ?? undefined);
    const url = form.getAttribute('action') || location.pathname;
    const messages = document.querySelector('[data-panel-error]')?.dataset;
    const failure = messages?.panelError ?? 'Error';
    busy.add(panel);
    panel.setAttribute('aria-busy','true');
    form.setAttribute('data-saving','');
    try {
        const response = await fetch(url,{
            method:'POST', body, redirect:'manual', mode:'same-origin',
            headers:{Accept:'application/json','X-Logivelle-Panel':'1'}
        });
        if (!panel.isConnected) return;
        if (response.status===423) {
            return window.Livewire.navigate('/user/confirm-password');
        }
        if (response.type==='opaqueredirect' || [401,419].includes(response.status)) {
            toast(messages.sessionError,'error');
            return;
        }
        const result = await response.json();
        if (!response.ok) {
            toast(response.status===422 || response.status===429 ? result.message || failure : failure,'error');
            return;
        }
        if (result.navigate) return window.Livewire.navigate(result.navigate);
        form.querySelectorAll('input[type=password]').forEach(input=>input.value='');
        if (form.hasAttribute('data-clear')) form.reset();
        form.dispatchEvent(new CustomEvent('panel-saved'));
        await refreshPanel(panel);
        if (!panel.isConnected) return;
        if (url.startsWith('/admin/applications/') && ['rename',null].includes(body.get('action'))) {
            window.Livewire.dispatch('projects-changed');
        }
        toast(result.message);
    } catch {
        if (panel.isConnected) toast(failure,'error');
    } finally {
        busy.delete(panel);
        panel.removeAttribute('aria-busy');
        form.removeAttribute('data-saving');
    }
});

// Keep native disclosure state while updating host metadata used by the local filters.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morph.updating', ({el,toEl}) => {
        if (el.matches('details.agent-row[open]')) toEl.open = true;
    });
    window.Livewire.hook('morphed', ({el}) => {
        if (el.matches('[data-panel]') && el.querySelector('.agent-row')) {
            window.dispatchEvent(new CustomEvent('agents-refreshed'));
        }
    });
});
