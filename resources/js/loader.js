/**
 * Loading feedback.
 *  - A thin progress bar at the top of the window while a page loads, a form
 *    submits, or any axios request is in flight.
 *  - Data tables (`.table-scroll`) dim with a spinner while the page they are
 *    on is being replaced (filter, sort, paging), so it is clear the rows are stale.
 */
let pending = 0;
let bar;
let timer;

function el() {
    if (!bar) {
        bar = document.createElement('div');
        bar.className = 'page-loader';
        bar.setAttribute('role', 'progressbar');
        bar.setAttribute('aria-label', 'Loading');
        bar.innerHTML = '<span></span>';
        document.body.appendChild(bar);
    }
    return bar;
}

export function startLoading() {
    pending++;
    clearTimeout(timer);
    el().classList.add('is-active');
}

export function stopLoading() {
    pending = Math.max(0, pending - 1);
    if (pending === 0) {
        timer = setTimeout(() => el().classList.remove('is-active'), 150);
    }
}

let safety;
function navigating() {
    startLoading();
    document.querySelectorAll('.table-scroll').forEach((t) => t.classList.add('is-loading'));
    // A response that turned out to be a file download never unloads the page.
    clearTimeout(safety);
    safety = setTimeout(reset, 15000);
}

function reset() {
    pending = 0;
    el().classList.remove('is-active');
    document.querySelectorAll('.table-scroll.is-loading').forEach((t) => t.classList.remove('is-loading'));
}

export function initLoader() {
    el();

    window.axios.interceptors.request.use((config) => { startLoading(); return config; }, (error) => { stopLoading(); return Promise.reject(error); });
    window.axios.interceptors.response.use((res) => { stopLoading(); return res; }, (error) => { stopLoading(); return Promise.reject(error); });

    // Full-page form submits (modal forms post with axios and preventDefault, so they are skipped).
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || form.target === '_blank' || form.hasAttribute('data-no-loader')) return;
        navigating();
    });

    // Same-tab navigation through links.
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-loader')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        if (/\.(pdf|xlsx|csv)$/i.test(url.pathname) || /export|download|pdf/i.test(url.pathname + url.search)) return;
        navigating();
    });

    // Back/forward cache restores the old page with the loader still showing.
    window.addEventListener('pageshow', reset);
}
