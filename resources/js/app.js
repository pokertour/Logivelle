import './panels';
import './push';
// Livewire swaps the body. Keep one set of listeners across visits.
const activeLink = () => document.querySelector('aside a.nav[aria-current="page"]');
let previousY;

document.addEventListener('livewire:navigating', () => {
    previousY = activeLink()?.getBoundingClientRect().top;
});
document.addEventListener('livewire:navigated', () => {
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
