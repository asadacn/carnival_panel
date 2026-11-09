{{-- Shared JS for the employees & salary pages: flash toasts, filter form auto-submit, confirm dialogs. --}}
@include('due_bills.partials.flash')
@include('partials.fit_dropdown')
@if(isset($errors) && $errors->any() && !request()->routeIs('employees.create', 'employees.edit'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Swal === 'undefined') { return; }
    Swal.fire({ icon: 'error', title: 'Please check', html: @json(implode('<br>', array_map('e', $errors->all()))) });
});
</script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Filters live in a GET form, so the URL always keeps them (refresh / share / back button work).
    document.querySelectorAll('form[data-hr-filters]').forEach(function (form) {
        form.querySelectorAll('select, input[type="month"]').forEach(function (el) {
            el.addEventListener('change', function () { form.submit(); });
        });
        var search = form.querySelector('input[type="search"]');
        var clear = form.querySelector('[data-hr-clear-search]');
        if (search) {
            var timer = null, start = search.value;
            var sync = function () { if (clear) { clear.classList.toggle('d-none', search.value === ''); } };
            sync();
            search.addEventListener('input', function () {
                sync();
                clearTimeout(timer);
                timer = setTimeout(function () { if (search.value.trim() !== start.trim()) { form.submit(); } }, 600);
            });
            search.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && search.value !== '') { search.value = ''; form.submit(); }
            });
            if (clear) { clear.addEventListener('click', function () { search.value = ''; form.submit(); }); }
        }
    });

    // <form data-confirm="Question?" data-confirm-ok="Yes, do it"> asks first.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches || !form.matches('form[data-confirm]') || form.dataset.confirmed === '1') { return; }
        e.preventDefault();
        var go = function () { form.dataset.confirmed = '1'; form.submit(); };
        if (typeof Swal === 'undefined') { if (window.confirm(form.dataset.confirm)) { go(); } return; }
        Swal.fire({
            title: form.dataset.confirmTitle || 'Are you sure?',
            text: form.dataset.confirm,
            icon: form.dataset.confirmIcon || 'warning',
            showCancelButton: true,
            confirmButtonText: form.dataset.confirmOk || 'Yes',
            confirmButtonColor: form.dataset.confirmColor || '#dc2626',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then(function (r) { if (r.isConfirmed) { go(); } });
    }, true);

    // Stop double submits on modal forms.
    document.querySelectorAll('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var b = form.querySelector('button[type="submit"]');
            if (b) { setTimeout(function () { b.disabled = true; b.dataset.label = b.innerHTML; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving…'; }, 0); }
        });
    });
});
</script>
