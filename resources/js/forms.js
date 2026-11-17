/**
 * Modal forms that save in the background.
 *
 * submitForm() posts a <form> (multipart, so file inputs work) with Accept: JSON.
 *  - 2xx: { redirect, message } → toast carried to the next page, then navigate
 *  - 422: Laravel validation errors → returned to the caller to show inline
 * The server validates and authorizes everything; nothing here is trusted.
 */
import { toast } from './employee-modal';

export function firstErrors(e) {
    return Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, v]) => [k, v[0]]));
}

export async function submitForm(form, { method = 'POST', url = null } = {}) {
    const data = new FormData(form);
    if (method !== 'POST') data.set('_method', method);

    try {
        const res = await window.axios.post(url ?? form.action, data, { headers: { Accept: 'application/json' } });
        if (res.data?.message) toast('success', res.data.message, true);
        window.location.href = res.data?.redirect ?? window.location.href;
        return { ok: true };
    } catch (e) {
        if (e.response?.status === 422) return { ok: false, errors: firstErrors(e) };
        if (e.response?.status === 403) return { ok: false, errors: { _general: 'You are not allowed to do this.' } };
        if (e.response?.status === 404) return { ok: false, errors: { _general: 'This record is no longer available to you.' } };
        if (e.response?.status === 413) return { ok: false, errors: { _general: 'The upload is too large.' } };
        return { ok: false, errors: { _general: 'Could not save. Check your connection and try again.' } };
    }
}

/** Shared modal state: open/close, loading, saving, errors. */
const modalBase = () => ({
    open: false,
    loading: false,
    saving: false,
    errors: {},
    close() {
        if (!this.saving) this.open = false;
    },
    get errorList() {
        return [...new Set(Object.values(this.errors))];
    },
});

/**
 * Generic create / edit modal for simple records (Setup: organizations, units,
 * departments, categories, suppliers, accessories). Used by <x-crud-modal>.
 *   $dispatch('open-unit-modal', { mode: 'create' })
 *   $dispatch('open-unit-modal', { mode: 'edit', url: '/units/3/edit' })
 * Edit URLs return JSON: { update_url, title, fields: {...}, ...meta }.
 */
export function crudModal({ storeUrl, defaults = {} }) {
    const fresh = () => JSON.parse(JSON.stringify(defaults));

    return {
        ...modalBase(),
        mode: 'create',
        form: fresh(),
        meta: {},

        get editing() { return this.mode === 'edit'; },

        async show(detail = {}) {
            this.mode = detail.mode === 'edit' ? 'edit' : 'create';
            this.errors = {};
            this.meta = {};
            this.form = { ...fresh(), ...(detail.prefill ?? {}) };
            this.$refs.form?.querySelectorAll('input[type=file]').forEach((i) => (i.value = ''));
            this.open = true;

            if (this.editing) {
                this.loading = true;
                try {
                    const { data } = await window.axios.get(detail.url, { headers: { Accept: 'application/json' } });
                    this.meta = data;
                    const fields = Object.fromEntries(Object.entries(data.fields).map(([k, v]) => [k, v ?? '']));
                    this.form = { ...fresh(), ...fields };
                } catch (e) {
                    this.errors = { _general: 'Could not load this record.' };
                } finally {
                    this.loading = false;
                }
            }
            this.$nextTick(() => this.$refs.form?.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled])')?.focus());
        },

        async save() {
            this.saving = true;
            this.errors = {};
            const result = await submitForm(this.$refs.form, this.editing
                ? { method: 'PUT', url: this.meta.update_url }
                : { url: storeUrl });
            if (!result.ok) {
                this.errors = result.errors;
                this.saving = false;
            }
        },
    };
}

/**
 * Device register / edit modal.
 *   $dispatch('open-device-modal', { mode: 'create' })
 *   $dispatch('open-device-modal', { mode: 'edit', url: '/devices/5/edit' })
 */
export function deviceModal({ storeUrl, categories, unitOrgs = {} }) {
    const blank = () => ({
        device_category_id: '', name: '', brand_id: '', model: '', serial_number: '', asset_tag: '',
        processor: '', ram: '', storage: '', operating_system: '', mac_address: '',
        supplier_id: '', invoice_no: '', purchase_date: '', purchase_price: '', warranty_start: '', warranty_end: '',
        unit_id: '', department_id: '', location: '', condition: 'new', remarks: '',
    });

    return {
        ...modalBase(),
        mode: 'create',
        form: blank(),
        meta: {},
        categories,
        unitOrgs,

        get editing() { return this.mode === 'edit'; },
        get hasSpecs() {
            if (this.editing) return !!this.meta.has_specs;
            return !!this.categories.find((c) => String(c.id) === String(this.form.device_category_id))?.has_specs;
        },
        get unitLocked() { return this.editing && !this.meta.allows_relocation; },

        async show(detail = {}) {
            this.mode = detail.mode === 'edit' ? 'edit' : 'create';
            this.errors = {};
            this.meta = {};
            this.form = blank();
            this.$refs.image && (this.$refs.image.value = '');
            this.$refs.invoice && (this.$refs.invoice.value = '');
            this.open = true;

            if (this.editing) {
                this.loading = true;
                try {
                    const { data } = await window.axios.get(detail.url, { headers: { Accept: 'application/json' } });
                    this.meta = data;
                    this.form = { ...blank(), ...Object.fromEntries(Object.entries(data.fields).map(([k, v]) => [k, v ?? ''])) };
                } catch (e) {
                    this.errors = { _general: 'Could not load the device.' };
                } finally {
                    this.loading = false;
                }
            }
            this.$nextTick(() => this.$refs.first?.focus());
        },

        async save() {
            this.saving = true;
            this.errors = {};
            const result = await submitForm(this.$refs.form, this.editing
                ? { method: 'PUT', url: this.meta.update_url }
                : { url: storeUrl });
            if (!result.ok) {
                this.errors = result.errors;
                this.saving = false;
                this.$refs.body?.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },
    };
}

/**
 * Maintenance modal: send a device for repair, or edit an open record's details.
 *   $dispatch('open-maintenance-modal', { mode: 'create', deviceId: 5 })
 *   $dispatch('open-maintenance-modal', { mode: 'edit', url: '/maintenance/3/edit' })
 */
export function maintenanceModal({ storeUrl }) {
    const blank = () => ({
        device_id: '', issue: '', supplier_id: '', sent_at: new Date().toISOString().slice(0, 10),
        expected_return_at: '', cost: '', mark_in_progress: false,
    });

    return {
        ...modalBase(),
        mode: 'create',
        form: blank(),
        meta: {},

        get editing() { return this.mode === 'edit'; },

        async show(detail = {}) {
            this.mode = detail.mode === 'edit' ? 'edit' : 'create';
            this.errors = {};
            this.meta = {};
            this.form = { ...blank(), device_id: detail.deviceId ? String(detail.deviceId) : '' };
            this.open = true;

            if (this.editing) {
                this.loading = true;
                try {
                    const { data } = await window.axios.get(detail.url, { headers: { Accept: 'application/json' } });
                    this.meta = data;
                    this.form = { ...blank(), ...Object.fromEntries(Object.entries(data.fields).map(([k, v]) => [k, v ?? ''])) };
                } catch (e) {
                    this.errors = { _general: 'Could not load the maintenance record.' };
                } finally {
                    this.loading = false;
                }
            }
            this.$nextTick(() => this.$refs.first?.focus());
        },

        async save() {
            this.saving = true;
            this.errors = {};
            const result = await submitForm(this.$refs.form, this.editing
                ? { method: 'PUT', url: this.meta.update_url }
                : { url: storeUrl });
            if (!result.ok) {
                this.errors = result.errors;
                this.saving = false;
            }
        },
    };
}
