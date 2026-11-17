/**
 * Searchable dropdowns: every <select> becomes a Select2 control.
 *
 * Opt out with `data-no-select2` (e.g. the tiny rows-per-page picker).
 *
 * Select2 hides the real <select> and talks to it through jQuery, which Alpine
 * and plain addEventListener() never see. To keep both worlds in step:
 *  - a choice made in Select2 fires a real (native) `change` event, so x-model,
 *    @change and delegated change listeners all run exactly once;
 *  - a value set from code (x-model, form reset, options rebuilt by x-for) is
 *    picked up by a light sync loop and redrawn in Select2.
 */
import $ from 'jquery';
import select2 from 'select2';
// The stylesheet is imported from app.css, ahead of the ITAMS overrides.

window.$ = window.jQuery = $;
select2(window, $);

const SKIP = 'select[data-no-select2], select[multiple][data-native], .select2-hidden-accessible';

function placeholderFor(el) {
    const first = el.options[0];
    return first && first.value === '' ? first.text : 'Select…';
}

// Options hidden by the page (x-show, e.g. departments filtered by the chosen unit) stay hidden.
const baseMatcher = $.fn.select2.defaults.defaults.matcher;
function matcher(params, data) {
    if (data.element && (data.element.hidden || data.element.style.display === 'none')) return null;
    return baseMatcher(params, data);
}

function enhance(el) {
    if (el.matches(SKIP) || el.dataset.s2 === '1') return;
    if (el.closest('template')) return; // not rendered yet
    el.dataset.s2 = '1';

    // Inline onchange="..." would be called by jQuery's trigger AND by our native event;
    // move it to a normal listener so it runs once, on the native event only.
    if (typeof el.onchange === 'function') {
        const handler = el.onchange;
        el.onchange = null;
        el.addEventListener('change', handler);
    }

    const hasBlank = el.options[0]?.value === '';
    $(el).select2({
        matcher,
        width: '100%',
        placeholder: placeholderFor(el),
        allowClear: hasBlank && !el.required,
        minimumResultsForSearch: 0,
        dropdownAutoWidth: true,
    });

    el._s2Last = el.value;
    el._s2Options = el.options.length;
    el._s2Box = el.nextElementSibling;

    // Width utilities on the <select> (w-52, flex-1, …) size the Select2 box instead, like an input would be.
    const sizing = [...el.classList].filter((c) => /^([a-z]+:)?(w-|min-w-|max-w-|flex-|grow|shrink)/.test(c));
    if (sizing.length && el._s2Box?.classList.contains('select2')) {
        el._s2Box.classList.add(...sizing);
        el._s2Box.style.width = '';
    }

    $(el).on('select2:select select2:unselect select2:clear', () => {
        el._s2Last = el.value;
        el.dispatchEvent(new Event('change', { bubbles: true }));
        el.dispatchEvent(new Event('input', { bubbles: true }));
    });

    // Keep keyboard users in place: focus the search box as soon as it opens.
    $(el).on('select2:open', () => {
        document.querySelector('.select2-container--open .select2-search__field')?.focus();
    });
}

function enhanceAll(root = document) {
    root.querySelectorAll?.('select').forEach(enhance);
}

function sync() {
    document.querySelectorAll('select[data-s2="1"]').forEach((el) => {
        if (!el.isConnected) return;
        if (el._s2Last !== el.value || el._s2Options !== el.options.length) {
            el._s2Last = el.value;
            el._s2Options = el.options.length;
            $(el).trigger('change.select2'); // redraw only; no app handlers fire
        }
        // Mirror the validation state onto the visible control (Select2 handles `disabled` itself).
        const box = el._s2Box;
        if (box?.classList.contains('select2')) {
            box.classList.toggle('is-invalid', el.classList.contains('is-invalid'));
        }
    });
}

export function initSelect2() {
    enhanceAll();

    // Selects added later (modals rendered by x-if, line items added by x-for).
    new MutationObserver((mutations) => {
        for (const m of mutations) {
            // A select removed by Alpine leaves its Select2 box behind (it is a sibling): drop it.
            m.removedNodes.forEach((n) => {
                if (n.nodeType !== 1) return;
                const gone = n.tagName === 'SELECT' ? [n] : n.querySelectorAll?.('select[data-s2="1"]') ?? [];
                gone.forEach((s) => s._s2Box?.classList.contains('select2') && s._s2Box.remove());
            });
            m.addedNodes.forEach((n) => {
                if (n.nodeType !== 1) return;
                if (n.tagName === 'SELECT') enhance(n);
                else enhanceAll(n);
            });
        }
    }).observe(document.body, { childList: true, subtree: true });

    setInterval(sync, 200);
}
