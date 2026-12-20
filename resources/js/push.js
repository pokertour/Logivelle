import { refreshPanel } from './panels';
let installPrompt;
const supported = window.isSecureContext && 'serviceWorker' in navigator;
const registration = supported ? navigator.serviceWorker.register('/sw.js').catch(() => null) : Promise.resolve(null);

function setup() {
    const panel = document.querySelector('[data-push]');
    if (!panel) return;
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    const install = panel.querySelector('[data-install]');
    install.hidden = standalone || !installPrompt;
    install.style.display = install.hidden ? 'none' : '';
    panel.querySelector('[data-install-help]').hidden = standalone || !!installPrompt;
    install.onclick = async () => {
        if (!installPrompt) return;
        const prompt = installPrompt;
        installPrompt = null;
        await prompt.prompt();
        setup();
    };
    const form = panel.querySelector('[data-push-form]');
    if (!form) return;
    const status = panel.querySelector('[data-push-status]');
    const button = form.querySelector('button');
    registration.then(reg => {
        const available = reg && 'PushManager' in window && 'Notification' in window;
        status.textContent = !available ? status.dataset.unavailable : Notification.permission === 'denied' ? status.dataset.blocked : '';
        button.disabled = !!status.textContent;
    });
    form.onsubmit = async event => {
        event.preventDefault();
        button.disabled = true;
        try {
            if (await Notification.requestPermission() !== 'granted') throw new Error();
            const reg = await navigator.serviceWorker.ready;
            const key = Uint8Array.from(atob(form.dataset.key.replace(/-/g,'+').replace(/_/g,'/')), c => c.charCodeAt(0));
            let sub = await reg.pushManager.getSubscription();
            const previous = sub?.options.applicationServerKey;
            if (previous && String(new Uint8Array(previous)) !== String(key)) {
                await sub.unsubscribe();
                sub = null;
            }
            sub ??= await reg.pushManager.subscribe({userVisibleOnly:true, applicationServerKey:key});
            const data = Object.fromEntries(new FormData(form));
            const {endpoint,keys} = sub.toJSON();
            const response = await fetch('/notifications/push', {
                method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'},
                body: JSON.stringify({...data,monitor_alerts:!!data.monitor_alerts,endpoint,keys})
            });
            if (!response.ok || !(await response.json()).saved) {
                if (response.status === 409) status.textContent = form.dataset.limit;
                throw new Error();
            }
            await refreshPanel(form.closest('[data-panel]'));
            window.dispatchEvent(new CustomEvent('toast',{detail:{message:form.dataset.saved}}));
            button.disabled = false;
        } catch {
            if (!status.textContent) status.textContent = Notification.permission === 'denied' ? status.dataset.blocked : form.dataset.error;
            window.dispatchEvent(new CustomEvent('toast',{detail:{message:status.textContent,type:'error'}}));
            button.disabled = Notification.permission === 'denied';
        }
    };
}

window.addEventListener('beforeinstallprompt', event => { installPrompt = event; setup(); });
window.addEventListener('appinstalled', () => { installPrompt = null; setup(); });
document.addEventListener('livewire:navigated', setup);
setup();
