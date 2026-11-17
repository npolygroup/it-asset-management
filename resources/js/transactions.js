/**
 * Handover and takeover form behaviour (Alpine components). Used both on the
 * full pages and inside the index-page modals. The server re-validates everything.
 */
import { submitForm } from './forms';

const blankLine = () => ({ description: '', model_name: '', condition: '', remarks: '', accessories: {} });
const today = () => new Date().toISOString().slice(0, 10);

/** Tell an <x-employee-lookup scope="..."> to show this employee (or clear with null). */
const presetLookup = (scope, employee) =>
    window.dispatchEvent(new CustomEvent('lookup-set', { detail: { scope, employee } }));

export function handoverForm({ availableUrl, stockUrl, storeUrl, lookupScope, employee = null, lines = [], date = null, remarks = '', updateUrl = null, reference = null }) {
    return {
        employee,
        lines: [],
        date: date ?? today(),
        remarks,
        updateUrl,
        reference,
        query: '',
        results: [],
        searching: false,
        searched: false,
        stockLevels: [],
        stockCategory: '',
        stockQty: 1,
        saving: false,
        errors: {},

        init() {
            this.setLines(lines);
            if (this.employee) this.loadStock();
        },

        setLines(lines) {
            this.lines = lines.map((l) => ({ ...blankLine(), ...l, accessories: { ...(l.accessories || {}) } }));
        },

        /** Reset for "New handover", or fill with a draft (from GET /handovers/{id}/edit as JSON). */
        load(config = {}) {
            this.employee = config.employee ?? null;
            this.setLines(config.lines ?? []);
            this.date = config.date ?? today();
            this.remarks = config.remarks ?? '';
            this.updateUrl = config.updateUrl ?? null;
            this.reference = config.reference ?? null;
            this.errors = {};
            this.query = '';
            this.results = [];
            this.stockLevels = [];
            presetLookup(lookupScope, this.employee);
            if (this.employee) this.loadStock();
        },

        onEmployee(employee) {
            this.employee = employee;
            this.stockLevels = [];
            if (employee) this.loadStock();
        },

        async loadStock() {
            try {
                const { data } = await window.axios.get(stockUrl, { params: { unit_id: this.employee.unit_id } });
                this.stockLevels = data;
            } catch (e) {
                this.stockLevels = [];
            }
        },

        async searchDevices() {
            const q = this.query.trim();
            if (q.length < 2) {
                this.results = [];
                this.searched = false;
                return;
            }
            this.searching = true;
            try {
                const { data } = await window.axios.get(availableUrl, { params: { q } });
                const chosen = new Set(this.lines.filter((l) => l.type === 'device').map((l) => l.device.id));
                this.results = data.filter((d) => !chosen.has(d.id));
            } finally {
                this.searching = false;
                this.searched = true;
            }
        },

        addDevice(device) {
            if (this.lines.some((l) => l.type === 'device' && l.device.id === device.id)) return;
            this.lines.push({ ...blankLine(), type: 'device', device, condition: device.condition });
            this.query = '';
            this.results = [];
            this.searched = false;
            this.$nextTick(() => this.$refs.deviceSearch?.focus());
        },

        stockFor(categoryId) {
            return this.stockLevels.find((s) => String(s.id) === String(categoryId));
        },

        addStock() {
            const level = this.stockFor(this.stockCategory);
            const qty = parseInt(this.stockQty, 10);
            if (!level || !(qty > 0)) return;
            const existing = this.lines.find((l) => l.type === 'stock' && String(l.device_category_id) === String(level.id));
            if (existing) {
                existing.quantity += qty;
            } else {
                this.lines.push({ ...blankLine(), type: 'stock', device_category_id: level.id, category_name: level.name, quantity: qty });
            }
            this.stockCategory = '';
            this.stockQty = 1;
        },

        remove(index) {
            this.lines.splice(index, 1);
        },

        toggleAccessory(line, id) {
            if (line.accessories[id]) delete line.accessories[id];
            else line.accessories[id] = 1;
        },

        get overStock() {
            return this.lines.filter((l) => l.type === 'stock' && this.stockFor(l.device_category_id)
                && l.quantity > this.stockFor(l.device_category_id).available);
        },

        get errorList() {
            return [...new Set(Object.values(this.errors))];
        },

        /** Save draft or complete, in the background; errors stay in the form. */
        async submit(action) {
            this.$refs.action.value = action;
            this.saving = true;
            this.errors = {};
            const result = await submitForm(this.$refs.form, this.updateUrl
                ? { method: 'PUT', url: this.updateUrl }
                : { url: storeUrl });
            if (!result.ok) {
                this.errors = result.errors;
                this.saving = false;
                this.$refs.form.closest('.overflow-y-auto')?.scrollTo({ top: 0, behavior: 'smooth' });
                if (!this.$refs.form.closest('.overflow-y-auto')) window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        confirmComplete() {
            this.$dispatch('confirm', {
                title: 'Complete this handover?',
                message: `The ${this.lines.length} item(s) will be assigned to ${this.employee.name} and stock will be issued. Use a takeover to return items later.`,
                confirmLabel: 'Complete handover',
                tone: 'brand',
                onConfirm: () => this.submit('complete'),
            });
        },
    };
}

/**
 * Modal wrapper around a handover / takeover form on a list page.
 *   $dispatch('open-handover-modal', {})                          → blank form
 *   $dispatch('open-handover-modal', { url: '/handovers/9/edit' }) → loads the draft as JSON
 *   $dispatch('open-takeover-modal', { config: { employee } })     → preset employee
 * After opening it fires `loadEvent` (window) with the config for the embedded form.
 */
export function transactionModal({ loadEvent, createTitle, autoOpen = null }) {
    return {
        open: false,
        loading: false,
        title: createTitle,
        error: '',

        init() {
            if (autoOpen) this.$nextTick(() => this.show(autoOpen));
        },

        close() {
            this.open = false;
        },

        async show(detail = {}) {
            this.open = true;
            this.error = '';
            this.title = createTitle;
            let config = detail.config ?? {};

            if (detail.url) {
                this.loading = true;
                try {
                    const { data } = await window.axios.get(detail.url, { headers: { Accept: 'application/json' } });
                    config = data;
                    this.title = data.title ?? createTitle;
                } catch (e) {
                    this.error = 'Could not load this record.';
                } finally {
                    this.loading = false;
                }
            }
            window.dispatchEvent(new CustomEvent(loadEvent, { detail: config }));
        },
    };
}

export function takeoverForm({ holdingsUrl, storeUrl, lookupScope, employee = null }) {
    return {
        employee,
        rows: [],
        loading: false,
        saving: false,
        errors: {},

        init() {
            if (this.employee) this.load();
        },

        /** Reset the modal, optionally pre-selecting an employee. */
        reset(employee = null) {
            this.employee = employee;
            this.rows = [];
            this.errors = {};
            presetLookup(lookupScope, employee);
            if (employee) this.load();
        },

        onEmployee(employee) {
            this.employee = employee;
            this.rows = [];
            if (employee) this.load();
        },

        async load() {
            this.loading = true;
            try {
                const { data } = await window.axios.get(holdingsUrl.replace('__ID__', this.employee.id));
                this.rows = data.map((h) => ({
                    ...h,
                    selected: true,
                    return_condition: 'good',
                    quantity_returned: h.quantity,
                    damage_details: '',
                    needs_repair: false,
                    remarks: '',
                    acc: Object.fromEntries(h.accessories.map((a) => [a.id, a.quantity])),
                }));
            } finally {
                this.loading = false;
            }
        },

        get selectedCount() {
            return this.rows.filter((r) => r.selected).length;
        },

        get allSelected() {
            return this.rows.length > 0 && this.rows.every((r) => r.selected);
        },

        get errorList() {
            return [...new Set(Object.values(this.errors))];
        },

        toggleAll() {
            const value = !this.allSelected;
            this.rows.forEach((r) => (r.selected = value));
        },

        damaged(row) {
            return row.return_condition === 'poor' || row.return_condition === 'damaged';
        },

        outcome(row) {
            if (!row.is_device) {
                return ['good', 'fair'].includes(row.return_condition) ? 'Back to stock' : 'Written off';
            }
            if (row.return_condition === 'not_returned') return 'Marked lost';
            if (this.damaged(row)) return row.needs_repair ? 'Sent for maintenance' : 'Marked damaged';
            return 'Available again';
        },

        missing(row) {
            return row.accessories.filter((a) => (parseInt(row.acc[a.id], 10) || 0) < a.quantity);
        },

        confirmComplete() {
            if (!this.$refs.form.reportValidity()) return;
            this.$dispatch('confirm', {
                title: 'Complete this takeover?',
                message: `${this.selectedCount} item(s) will be returned from ${this.employee.name}. Device statuses update immediately.`,
                confirmLabel: 'Complete takeover',
                tone: 'brand',
                onConfirm: () => this.submit(),
            });
        },

        async submit() {
            this.saving = true;
            this.errors = {};
            const result = await submitForm(this.$refs.form, { url: storeUrl });
            if (!result.ok) {
                this.errors = result.errors;
                this.saving = false;
                this.$refs.form.closest('.overflow-y-auto')?.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },
    };
}
