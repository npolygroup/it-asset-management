/**
 * Global employee create / edit modal (one instance in the app layout).
 *
 * Open from anywhere:
 *   $dispatch('open-employee-modal', { mode: 'create', prefill: {...}, source: 'lookup-1' })
 *   $dispatch('open-employee-modal', { mode: 'edit', url: '/employees/12/edit' })
 *
 * On save it dispatches `employee-saved` { employee, mode, source } on window.
 * Without a `source` (opened from the Employees module) it navigates to the result.
 * The server validates and scope-checks everything; this only builds the request.
 */
const blank = () => ({
    employee_code: '', name: '', mobile: '', email: '', department_id: '', designation: '', pabx: '', floor: '',
    joining_date: '', organization_id: '', unit_id: '', reporting_manager_id: '', working_zone: '', ip_address: '', end_date: '',
});

const clean = (obj) => Object.fromEntries(Object.entries(obj || {}).map(([k, v]) => [k, v ?? '']));

export function toast(type, text, persist = false) {
    if (persist) {
        try { sessionStorage.setItem('itams-toast', JSON.stringify({ type, text })); } catch (e) { /* ignore */ }
        return;
    }
    window.dispatchEvent(new CustomEvent('toast', { detail: { type, text } }));
}

export default function employeeModal({ optionsUrl, storeUrl, floors = [] }) {
    return {
        open: false,
        mode: 'create',
        loading: false,
        saving: false,
        more: false,
        errors: {},
        options: { organizations: [], units: [], departments: [], managers: [] },
        optionsLoaded: false,
        form: blank(),
        meta: {},
        source: null,

        get editing() {
            return this.mode === 'edit';
        },
        // Editing without the transfer permission: organization and unit are read-only.
        get unitLocked() {
            return this.editing && !this.meta.can_change_unit;
        },
        // Fixed floor list; an older free-text floor on the employee stays selectable.
        get floorOptions() {
            const f = this.form.floor;
            return f && !floors.includes(f) ? [...floors, f] : floors;
        },
        // The employee's current unit/org stay selectable even if deactivated since.
        get allOrganizations() {
            const list = [...this.options.organizations];
            const cur = this.meta.current_organization;
            if (cur && !list.some((o) => o.id === cur.id)) list.push(cur);
            return list;
        },
        get allUnits() {
            const list = [...this.options.units];
            const cur = this.meta.current_unit;
            if (cur && !list.some((u) => u.id === cur.id)) list.push(cur);
            return list;
        },
        get multiOrg() {
            return this.allOrganizations.length > 1;
        },
        get selectedOrg() {
            return this.form.organization_id === '' ? null : Number(this.form.organization_id);
        },
        get organizationOptions() {
            return this.allOrganizations;
        },
        // Organization narrows both Department and Unit.
        get departmentOptions() {
            return this.options.departments
                .filter((d) => !this.selectedOrg || d.organization_id === this.selectedOrg)
                .map((d) => ({ ...d, label: this.multiOrg && !this.selectedOrg ? `${d.name} (${d.org})` : d.name }));
        },
        get unitOptions() {
            return this.allUnits
                .filter((u) => !this.selectedOrg || u.organization_id === this.selectedOrg)
                .map((u) => ({ ...u, label: this.multiOrg && !this.selectedOrg ? `${u.name} (${u.org})` : u.name }));
        },

        async show(detail = {}) {
            this.mode = detail.mode === 'edit' ? 'edit' : 'create';
            this.source = detail.source ?? null;
            this.errors = {};
            this.meta = {};
            this.form = { ...blank(), ...clean(detail.prefill) };
            this.more = false;
            this.open = true;
            this.loading = true;

            try {
                if (!this.optionsLoaded) {
                    const { data } = await window.axios.get(optionsUrl);
                    this.options = data;
                    this.optionsLoaded = true;
                }
                if (this.editing) {
                    const { data } = await window.axios.get(detail.url, { headers: { Accept: 'application/json' } });
                    this.meta = data;
                    this.form = { ...blank(), ...clean(data.fields) };
                    this.more = ['reporting_manager_id', 'working_zone', 'ip_address', 'end_date'].some((k) => data.fields[k]);
                } else {
                    // Derive the organization from a prefilled unit/department, or preselect the only one.
                    const fromUnit = this.options.units.find((u) => String(u.id) === String(this.form.unit_id))?.organization_id;
                    const fromDept = this.options.departments.find((d) => String(d.id) === String(this.form.department_id))?.organization_id;
                    const only = this.options.organizations.length === 1 ? this.options.organizations[0].id : null;
                    if (!this.form.organization_id) this.form.organization_id = String(fromUnit ?? fromDept ?? only ?? '');
                }
            } catch (e) {
                this.errors = { _general: 'Could not load the form. Check your connection and try again.' };
            } finally {
                this.loading = false;
                this.$nextTick(() => (this.editing ? this.$refs.nameField : this.$refs.first)?.focus());
            }
        },

        // Unit and department must belong to the selected organization.
        onOrgChange() {
            const org = this.selectedOrg;
            const unitOrg = this.allUnits.find((u) => String(u.id) === String(this.form.unit_id))?.organization_id;
            const deptOrg = this.options.departments.find((d) => String(d.id) === String(this.form.department_id))?.organization_id;
            if (this.form.unit_id && unitOrg !== org) this.form.unit_id = '';
            if (this.form.department_id && deptOrg !== org) this.form.department_id = '';
        },
        onUnitChange() {
            const unitOrg = this.allUnits.find((u) => String(u.id) === String(this.form.unit_id))?.organization_id;
            if (unitOrg && !this.selectedOrg) this.form.organization_id = String(unitOrg);
        },
        onDeptChange() {
            const deptOrg = this.options.departments.find((d) => String(d.id) === String(this.form.department_id))?.organization_id;
            if (deptOrg && !this.selectedOrg) this.form.organization_id = String(deptOrg);
        },

        close() {
            if (!this.saving) this.open = false;
        },

        async save() {
            this.saving = true;
            this.errors = {};

            const payload = { ...this.form };

            try {
                const { data } = this.editing
                    ? await window.axios.put(this.meta.update_url, payload, { headers: { Accept: 'application/json' } })
                    : await window.axios.post(storeUrl, payload, { headers: { Accept: 'application/json' } });

                this.saving = false;
                this.open = false;
                window.dispatchEvent(new CustomEvent('employee-saved', {
                    detail: { employee: data.employee, mode: this.mode, source: this.source },
                }));

                if (!this.source) {
                    const verb = this.editing ? 'updated' : 'created';
                    toast('success', `Employee ${data.employee.employee_code} ${verb}.`, true);
                    if (this.editing) window.location.reload();
                    else window.location.href = data.show_url;
                } else {
                    toast('success', `Employee ${data.employee.employee_code} created and selected.`);
                }
            } catch (e) {
                this.saving = false;
                if (e.response?.status === 422) {
                    this.errors = Object.fromEntries(Object.entries(e.response.data.errors ?? {}).map(([k, v]) => [k, v[0]]));
                    if (['reporting_manager_id', 'working_zone', 'ip_address', 'end_date'].some((k) => this.errors[k])) this.more = true;
                } else if (e.response?.status === 403 || e.response?.status === 404) {
                    this.errors = { _general: 'You no longer have access to this employee.' };
                } else {
                    this.errors = { _general: 'Could not save the employee. Please try again.' };
                }
            }
        },
    };
}
