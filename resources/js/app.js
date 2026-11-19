import './bootstrap';
import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import employeeLookup from './employee-lookup';
import employeeModal from './employee-modal';
import { crudModal, deviceModal, maintenanceModal } from './forms';
import { handoverForm, takeoverForm, transactionModal } from './transactions';
import { initLoader } from './loader';
import { initSelect2 } from './select2';

window.Alpine = Alpine;

Alpine.plugin(collapse);
Alpine.data('employeeLookup', employeeLookup);
Alpine.data('employeeModal', employeeModal);
Alpine.data('deviceModal', deviceModal);
Alpine.data('crudModal', crudModal);
Alpine.data('maintenanceModal', maintenanceModal);

/**
 * Row action menu (<x-ui.row-actions>). The menu is teleported to <body> and
 * positioned next to its button; it flips upwards near the bottom of the screen
 * and closes on scroll/resize so it never floats away from its row.
 */
Alpine.data('rowMenu', () => ({
    open: false,
    style: '',
    init() {
        const close = () => this.open && this.close();
        window.addEventListener('scroll', close, true);
        window.addEventListener('resize', close);
    },
    toggle() {
        if (this.open) return this.close();
        const r = this.$refs.trigger.getBoundingClientRect();
        const width = 176;
        const height = this.$refs.menu?.offsetHeight || 120;
        const below = r.bottom + 6 + height <= window.innerHeight;
        const top = below ? r.bottom + 6 : Math.max(8, r.top - height - 6);
        const left = Math.min(Math.max(8, r.right - width), window.innerWidth - width - 8);
        this.style = `top:${top}px;left:${left}px`;
        this.open = true;
        this.$nextTick(() => this.$refs.menu?.querySelector('[role=menuitem]')?.focus());
    },
    close() {
        this.open = false;
    },
}));

/** Toasts: server flash messages + client events (`toast`) + one carried across a page change. */
Alpine.data('toasts', (initial = []) => ({
    items: [],
    init() {
        initial.forEach((t) => this.push(t));
        try {
            const carried = sessionStorage.getItem('itams-toast');
            if (carried) {
                sessionStorage.removeItem('itams-toast');
                this.push(JSON.parse(carried));
            }
        } catch (e) { /* storage unavailable */ }
    },
    push({ type = 'info', text }) {
        const id = Date.now() + Math.random();
        this.items.push({ id, type, text, show: true });
        setTimeout(() => this.dismiss(id), type === 'error' ? 9000 : 5000);
    },
    dismiss(id) {
        const t = this.items.find((i) => i.id === id);
        if (t) t.show = false;
    },
}));
Alpine.data('handoverForm', handoverForm);
Alpine.data('takeoverForm', takeoverForm);
Alpine.data('transactionModal', transactionModal);

/**
 * Collapsible sidebar group, accordion style: opening one group closes the others.
 * The group holding the current page starts open; otherwise the last group the
 * user opened is restored (remembered per browser).
 */
Alpine.data('menuGroup', (key, active, anyActive) => ({
    open: false,
    init() {
        if (active) {
            this.open = true;
        } else if (!anyActive) {
            try {
                this.open = localStorage.getItem('menu:open') === key;
            } catch (e) { /* storage unavailable: start closed */ }
        }
        window.addEventListener('menu-group-opened', (e) => {
            if (e.detail !== key) this.open = false;
        });
    },
    toggle() {
        this.open = !this.open;
        if (this.open) window.dispatchEvent(new CustomEvent('menu-group-opened', { detail: key }));
        try {
            localStorage.setItem('menu:open', this.open ? key : '');
        } catch (e) { /* ignore */ }
    },
}));

/**
 * Sidebar collapse state. The layout's head script sets <html data-rail> from storage
 * before paint (no flash); CSS (the `rail:` variant) does the rest.
 */
const desktop = window.matchMedia('(min-width: 64rem)');
Alpine.store('rail', {
    collapsed: document.documentElement.dataset.rail === 'collapsed',
    toggle(force) {
        this.collapsed = typeof force === 'boolean' ? force : !this.collapsed;
        document.documentElement.dataset.rail = this.collapsed ? 'collapsed' : 'expanded';
        try {
            localStorage.setItem('itams:rail', this.collapsed ? 'collapsed' : 'expanded');
        } catch (e) { /* storage unavailable: state lasts for this page only */ }
    },
    /** True when the sidebar is showing as the icon rail (collapsed, on a desktop-width screen). */
    get active() {
        return this.collapsed && desktop.matches;
    },
});

/** Quick search over the sidebar menu; `haystacks` holds each top-level item's searchable text. */
Alpine.data('navSearch', (haystacks = []) => ({
    q: '',
    matches(text) {
        const needle = this.q.trim().toLowerCase();
        return !needle || text.includes(needle);
    },
    get anyMatch() {
        return haystacks.some((h) => this.matches(h));
    },
    focusSearch() {
        if (Alpine.store('rail').active) Alpine.store('rail').toggle(false);
        // Mobile: open the drawer first (`sidebar` lives on <body>) and wait for it to slide in.
        if (!desktop.matches) this.sidebar = true;
        setTimeout(() => this.$refs.search?.focus(), desktop.matches ? 30 : 320);
    },
}));

/**
 * One sidebar entry while the sidebar is an icon rail: a name tooltip, or for a group a
 * flyout of its pages. Both are teleported to <body> and placed beside the tile.
 */
let railItemSeq = 0;
Alpine.data('railItem', () => ({
    fly: false,
    style: '',
    timer: null,
    uid: ++railItemSeq,
    railMode() {
        return Alpine.store('rail').active;
    },
    show() {
        if (!this.railMode()) return;
        clearTimeout(this.timer);
        window.dispatchEvent(new CustomEvent('rail-fly', { detail: this.uid }));
        const r = this.$refs.anchor.getBoundingClientRect();
        const place = (h = 0) => {
            // Centre on the tile, but keep a tall flyout inside the window.
            const mid = r.top + r.height / 2;
            const top = h ? Math.min(Math.max(12 + h / 2, mid), window.innerHeight - 12 - h / 2) : mid;
            this.style = `top:${top}px;left:${r.right + 16}px`;
        };
        place();
        this.fly = true;
        this.$nextTick(() => place(this.$refs.pop?.offsetHeight ?? 0));
    },
    hide() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.fly = false; }, 140);
    },
    keep() {
        clearTimeout(this.timer);
    },
    toggleFly() {
        this.fly ? (this.fly = false) : this.show();
    },
    init() {
        // Only one tooltip/flyout at a time; close them when the rail expands or the page scrolls.
        window.addEventListener('rail-fly', (e) => { if (e.detail !== this.uid) this.fly = false; });
        this.$watch('$store.rail.collapsed', () => { this.fly = false; });
        window.addEventListener('resize', () => { this.fly = false; });
    },
}));

/**
 * Confirmation dialog shared by <x-ui.confirm-form>.
 * Usage: dispatch 'confirm' with { title, message, confirmLabel, tone, form }.
 */
Alpine.data('confirmDialog', () => ({
    open: false,
    title: '',
    message: '',
    confirmLabel: 'Confirm',
    tone: 'danger',
    form: null,
    onConfirm: null, // optional callback instead of submitting a form (used by modal forms)
    show(detail) {
        Object.assign(this, { confirmLabel: 'Confirm', tone: 'danger', form: null, onConfirm: null }, detail);
        this.open = true;
        this.$nextTick(() => this.$refs.cancel?.focus());
    },
    confirm() {
        this.open = false;
        if (typeof this.onConfirm === 'function') this.onConfirm();
        else this.form?.submit();
    },
}));

/**
 * Quick filter over the rows already on screen (<x-ui.table-search>).
 * Filters every `.data-table` inside the nearest [data-search-scope]; grouped
 * cards (one table per organization/unit) whose rows all miss are hidden.
 */
Alpine.data('tableSearch', () => ({
    q: '',
    matches: null,
    filter() {
        const scope = this.$root.closest('[data-search-scope]') ?? document.querySelector('main');
        const needle = this.q.trim().toLowerCase();
        let total = 0;
        scope.querySelectorAll('table.data-table').forEach((table) => {
            let shown = 0;
            table.querySelectorAll(':scope > tbody > tr').forEach((tr) => {
                if (tr.hasAttribute('data-search-empty')) return;
                if (tr.querySelector('td[colspan]') && tr.children.length === 1) return; // "no records" row
                const hit = !needle || tr.textContent.toLowerCase().includes(needle);
                tr.hidden = !hit;
                if (hit) shown++;
            });
            total += shown;
            let empty = table.querySelector(':scope > tbody > tr[data-search-empty]');
            if (needle && shown === 0 && !table.closest('[data-search-group]')) {
                if (!empty) {
                    empty = document.createElement('tr');
                    empty.setAttribute('data-search-empty', '');
                    empty.innerHTML = `<td colspan="${table.querySelector('thead tr')?.children.length ?? 1}" class="!py-8 text-center text-sm text-slate-500"></td>`;
                    table.querySelector(':scope > tbody')?.appendChild(empty);
                }
                empty.firstElementChild.textContent = `No rows match “${this.q.trim()}”.`;
                empty.hidden = false;
            } else if (empty) {
                empty.hidden = true;
            }
        });
        // Grouped layouts: hide a group (and a parent group) once none of its rows match.
        scope.querySelectorAll('[data-search-group]').forEach((group) => {
            const any = [...group.querySelectorAll('table.data-table > tbody > tr:not([data-search-empty])')].some((tr) => !tr.hidden);
            group.hidden = needle !== '' && !any;
        });
        this.matches = needle ? total : null;
        // Collapsible groups listen for this and open, so matches are not hidden inside them.
        window.dispatchEvent(new CustomEvent('table-search', { detail: needle }));
    },
    clear() {
        this.q = '';
        this.filter();
        this.$refs.input.focus();
    },
}));

/**
 * The Content-Security-Policy blocks inline handlers (onchange="..."), so small
 * behaviours are declared with data attributes and handled here:
 *  - data-autosubmit: submit the surrounding form when the value changes
 *  - data-per-page:   reload the list with ?per_page=<value>, back on page 1
 * Select2 fires native, bubbling change events, so both work for enhanced selects.
 */
document.addEventListener('change', (e) => {
    const el = e.target;
    if (!(el instanceof HTMLElement)) return;
    if (el.matches('[data-autosubmit]')) {
        el.form?.requestSubmit();
    } else if (el.matches('[data-per-page]')) {
        const u = new URL(window.location.href);
        u.searchParams.set('per_page', el.value);
        u.searchParams.delete('page');
        window.location.assign(u.toString());
    }
});

Alpine.start();

initLoader();
initSelect2();
