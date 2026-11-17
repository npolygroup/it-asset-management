/**
 * <x-employee-lookup> behaviour.
 *
 * Looks up an Employee ID (local DB, then the HR directory on the server) and
 * shows the result. "Create New Employee" opens the GLOBAL employee modal
 * (employee-modal.js); when that modal saves with our `source` id, the new
 * employee is selected here automatically.
 *
 * Dispatches `employee-selected` (detail: employee | null) for parent forms.
 */
let counter = 0;

export default function employeeLookup({ lookupUrl, initial = null, canCreate = false }) {
    return {
        uid: `lookup-${++counter}`,
        code: initial?.employee_code ?? '',
        employee: initial,
        state: initial ? 'found' : 'idle', // idle | loading | found | not_found | prefill | forbidden | unavailable | error
        message: '',
        prefillData: null,
        canCreate,

        async search() {
            const code = this.code.trim();
            if (!/^[A-Za-z0-9-]{1,30}$/.test(code)) {
                this.state = 'error';
                this.message = 'Enter a valid Employee ID (letters, numbers and dashes).';
                return;
            }

            this.state = 'loading';
            this.message = '';
            this.prefillData = null;
            this.select(null);

            try {
                const { data } = await window.axios.get(lookupUrl, { params: { code } });
                this.state = data.status;
                this.message = data.message ?? '';
                if (data.status === 'found') this.select(data.employee);
                if (data.status === 'prefill') {
                    this.prefillData = data.prefill;
                    this.openCreate(data.prefill);
                }
            } catch (e) {
                this.state = 'error';
                this.message = e.response?.status === 429
                    ? 'Too many lookups. Wait a moment and try again.'
                    : 'Lookup failed. Please try again.';
            }
        },

        select(employee) {
            this.employee = employee;
            this.$dispatch('employee-selected', employee);
        },

        reset() {
            this.select(null);
            this.state = 'idle';
            this.code = '';
            this.$nextTick(() => this.$refs.code?.focus());
        },

        openCreate(prefill = null) {
            window.dispatchEvent(new CustomEvent('open-employee-modal', {
                detail: { mode: 'create', source: this.uid, prefill: { employee_code: this.code.trim(), ...(prefill ?? this.prefillData ?? {}) } },
            }));
        },

        /** Set from outside (a reused modal form): show this employee, or clear with null. */
        preset(employee) {
            this.prefillData = null;
            this.message = '';
            if (employee) {
                this.code = employee.employee_code;
                this.state = 'found';
                this.employee = employee; // no event: the parent already knows
            } else {
                this.code = '';
                this.state = 'idle';
                this.employee = null;
            }
        },

        /** The global modal saved an employee we asked for: select it. */
        onSaved(detail) {
            if (detail.source !== this.uid) return;
            this.code = detail.employee.employee_code;
            this.state = 'found';
            this.message = '';
            this.select(detail.employee);
        },
    };
}
