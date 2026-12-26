import './appearance';
import './dashboard-studio';
import {queryAssist} from "./query-assist";
window.queryAssist = queryAssist;
import {sourceCatalog} from './catalog';
import './panels';
import './push';
window.sourceCatalog = sourceCatalog;
// Livewire swaps the body. Keep one set of listeners across visits.
const activeLink = () => document.querySelector('aside a.nav[aria-current="page"]');
let previousY;

document.addEventListener('livewire:navigating', () => {
    previousY = activeLink()?.getBoundingClientRect().top;
});
document.addEventListener('livewire:navigated', () => {
    // Reveal the selected tab without moving the page or changing scroll restoration.
    for (const nav of document.querySelectorAll('.subnav')) {
        const tab = nav.querySelector('[aria-current="page"]');
        if (!tab || nav.scrollWidth <= nav.clientWidth) continue;
        const bounds = nav.getBoundingClientRect();
        const active = tab.getBoundingClientRect();
        if (active.right > bounds.right || active.left < bounds.left) {
            nav.scrollLeft += active.left - bounds.left - (bounds.width - active.width) / 2;
        }
    }
    const link = activeLink();
    if (link && previousY !== undefined && link.getClientRects().length) {
        const offset = previousY - link.getBoundingClientRect().top;
        link.style.setProperty('--travel', offset + 'px');
        link.classList.add('arrived');
    }
    previousY = undefined;
});
document.addEventListener('pointermove', (event) => {
    const row = event.target.closest?.('aside .nav');
    if (!row || event.pointerType === 'touch') return;
    row.style.setProperty('--pointer', (event.clientX - row.getBoundingClientRect().left) + 'px');
}, { passive: true });
import './parser.js'

window.geoMap = () => {
    let dispose, removed = false;
    return {
        failed: false,
        async init() {
            try {
                const {mount} = await import('./geo-map');
                if (!removed) dispose = mount(this.$refs.map, this.$el.dataset,
                    code => this.$dispatch('country', code), () => this.failed = true);
            } catch { this.failed = true; }
        },
        destroy() { removed = true; dispose?.(); }
    };
};

// Live Tail keeps one request in flight and backs off on idle tabs.
window.adaptiveTail = () => ({
    delay: 3000, timer: null, stopped: false,
    init() { this.schedule() },
    schedule() {
        if (this.stopped) return
        this.timer = setTimeout(async () => {
            if (document.hidden || !navigator.onLine || this.stopped) {
                this.schedule()
                return
            }
            try {
                const changed = await this.$wire.refreshTail()
                this.delay = changed ? 3000 : Math.min(this.delay * 2, 15000)
            } catch {
                this.delay = 15000
            }
            this.schedule()
        }, this.delay)
    },
    destroy() { this.stopped = true; clearTimeout(this.timer) },
})

// Clipboard access may be missing on HTTP or denied by the browser.
window.copyLogivelle = async (value, fallback) => {
    const {copied, copyError} = document.body.dataset;
    try {
        await navigator.clipboard.writeText(value);
        window.dispatchEvent(new CustomEvent('toast', {detail:{message:copied}}));
    } catch {
        fallback?.();
        window.dispatchEvent(new CustomEvent('toast', {detail:{type:'error', message:copyError}}));
    }
};
