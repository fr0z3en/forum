(() => {
    if (!/^https?:$/.test(location.protocol) || !window.history.replaceState) return;
    const clean = location.pathname.replace(/index\.php$/, '');
    const kind = (performance.getEntriesByType('navigation')[0] || {}).type;
    const saved = history.state && typeof history.state.u === 'string' && history.state.u.charAt(0) === '?' ? history.state : null;

    if (!location.search) {
        if (saved && (kind === 'reload' || kind === 'back_forward')) {
            try { sessionStorage.setItem('onyx-scroll', String(saved.y || 0)); } catch (error) {}
            if (kind === 'reload') { window.__onyxLeaving = true; try { sessionStorage.setItem('onyx-intro-redo', '1'); } catch (error) {} }
            document.documentElement.style.visibility = 'hidden';
            location.replace(clean + saved.u);
            return;
        }
        if (saved && kind === 'navigate') history.replaceState(null, '');
    }

    const here = location.search ? location.search + location.hash : '';
    window.addEventListener('load', () => {
        let y = 0;
        try { y = Number(sessionStorage.getItem('onyx-scroll')) || 0; sessionStorage.removeItem('onyx-scroll'); } catch (error) { y = 0; }
        if (y) window.scrollTo(0, y);
        if (here) history.replaceState({ u: here, y }, '', clean);
    });
    window.addEventListener('pagehide', () => {
        if (history.state && history.state.u) history.replaceState({ u: history.state.u, y: window.scrollY }, '');
    });
})();
