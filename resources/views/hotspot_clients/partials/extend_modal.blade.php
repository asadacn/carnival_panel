{{--
    "Pay tomorrow" extension dialog. Open it with an element that has class "js-hs-extend" and:
      data-name, data-action (POST url), data-recent (extensions in the last 30 days)
--}}
<div class="modal fade" id="hsExtendModal" tabindex="-1" aria-labelledby="hsExtendTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" action="" id="hsExtendForm" class="modal-content border-0 shadow rounded-4 overflow-hidden">
            @csrf
            <div class="modal-header bg-warning py-3">
                <h5 class="modal-title fw-bold" id="hsExtendTitle"><i class="fas fa-hourglass-half me-2"></i> Pay later</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="fw-bold mb-2" id="hsExtendName"></div>
                <div class="small text-muted mb-3">Keeps the internet on without payment. These days are counted in when the client renews.</div>
                <label class="form-label fw-bold small mb-1">For</label>
                <div class="d-flex gap-2 mb-3">
                    @foreach([1 => '1 day (pays tomorrow)', 3 => '3 days'] as $d => $label)
                        <input type="radio" class="btn-check" name="days" id="hsExt{{ $d }}" value="{{ $d }}" {{ $d === 1 ? 'checked' : '' }}>
                        <label class="btn btn-sm btn-outline-warning text-dark flex-fill" for="hsExt{{ $d }}">{{ $label }}</label>
                    @endforeach
                </div>
                <input type="text" name="note" class="form-control form-control-sm" maxlength="255" placeholder="Note, e.g. will pay by bKash tomorrow">
                <div class="alert alert-warning small mt-3 mb-0 d-none" id="hsExtendRecent"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning fw-bold"><i class="fas fa-check me-1"></i> Give extension</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('hsExtendModal');
    if (!modalEl) return;
    document.body.appendChild(modalEl);   // above the backdrop, whatever section it was rendered in
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-hs-extend');
        if (!btn) return;
        e.preventDefault();
        document.getElementById('hsExtendForm').action = btn.getAttribute('data-action');
        document.getElementById('hsExtendName').textContent = btn.getAttribute('data-name');
        document.getElementById('hsExt1').checked = true;
        modalEl.querySelector('input[name=note]').value = '';
        var recent = parseInt(btn.getAttribute('data-recent') || '0', 10);
        var warn = document.getElementById('hsExtendRecent');
        warn.textContent = recent ? 'Already given ' + recent + ' extension' + (recent > 1 ? 's' : '') + ' in the last 30 days.' : '';
        warn.classList.toggle('d-none', !recent);
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
})();
</script>
@endpush
