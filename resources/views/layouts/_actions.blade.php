{{-- OpenRiC Workspace - the page actions that were inline event handlers (onclick, onsubmit and the like), as data attributes, so the strict Content-Security-Policy can be enforced: a nonce covers this script, never an attribute. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- data-confirm="text" on a form (asked before it is sent) or a button or link (asked before it acts); data-autosubmit on a select;
     data-print on a button or link; data-print-on-load on body; data-remove-on-error on an image; data-theme-choice on the theme select;
     data-disables="id" on a checkbox (that field is off while it is ticked); data-kind-from="select name" on a button (sets the form's kind). --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
(function () {
    document.addEventListener('submit', function (e) {
        var m = e.target.getAttribute && e.target.getAttribute('data-confirm');
        if (m && !window.confirm(m)) { e.preventDefault(); }
    }, true);
    document.addEventListener('click', function (e) {
        var el = e.target.closest && e.target.closest('[data-confirm]:not(form), [data-print], [data-kind-from]');
        if (!el) { return; }
        if (el.hasAttribute('data-confirm') && !window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); return; }
        if (el.hasAttribute('data-print')) { e.preventDefault(); window.print(); }
        if (el.hasAttribute('data-kind-from')) { var s = el.form[el.getAttribute('data-kind-from')]; el.form.kind.value = s.selectedOptions[0].dataset.kind; }
    });
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (el.hasAttribute('data-autosubmit')) { el.form.submit(); }
        if (el.hasAttribute('data-theme-choice') && window.workspaceTheme) { window.workspaceTheme(el.value); }
        if (el.hasAttribute('data-disables')) { document.getElementById(el.getAttribute('data-disables')).disabled = el.checked; }
    });
    document.addEventListener('error', function (e) {
        if (e.target.hasAttribute && e.target.hasAttribute('data-remove-on-error')) { e.target.remove(); }
    }, true);
    window.addEventListener('load', function () {
        if (document.body.hasAttribute('data-print-on-load')) { window.print(); }
    });
})();
</script>
