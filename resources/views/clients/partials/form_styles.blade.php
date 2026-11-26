{{-- Add / edit client form in the Carnival brand look. The fields themselves are in clients/fields. --}}
<style>
    .cv-form { --ink:#0F1B3D; --muted:#5A6482; --line:#E6E8F1; --soft:#F6F7FB; --brand:#E5267B; }
    .cv-form > .card { background:transparent; border:0; box-shadow:none; }
    .cv-form > .card > .card-body { padding:0; }
    .cv-form .container { max-width:1080px; margin-top:0 !important; padding:0; }
    .cv-form .card.shadow-sm { background:#fff; border:1px solid var(--line); border-radius:18px; box-shadow:none !important; overflow:hidden; transition:box-shadow .3s, border-color .3s; }
    .cv-form .card.shadow-sm:focus-within { border-color:#F8C6DD; box-shadow:0 18px 36px -24px rgba(229,38,123,.55) !important; }
    .cv-form .card-header { background:#fff !important; color:var(--ink) !important; border-bottom:1px solid var(--line); padding:16px 20px; }
    .cv-form .card-header h5 { margin:0; font-family:"Outfit",system-ui,sans-serif; font-weight:700; font-size:17px; color:var(--ink); display:flex; align-items:center; gap:10px; }
    .cv-form .card-header h5 i { width:34px; height:34px; border-radius:10px; display:inline-grid; place-items:center; margin:0 !important; font-size:14px; }
    .cv-form .card-header.bg-primary h5 i { background:#FDECF4; color:#C21766; }
    .cv-form .card-header.bg-info h5 i    { background:#E7F0FC; color:#1E6FD9; }
    .cv-form .card-header.bg-success h5 i { background:#E3F6EC; color:#16A36A; }
    .cv-form .card-header.bg-warning h5 i { background:#FEF1DF; color:#E07B0B; }
    .cv-form .card-header.bg-secondary h5 i, .cv-form .card-header.bg-dark h5 i { background:#EEF0F6; color:#13224F; }
    .cv-form .card-body { padding:18px 20px 20px; }
    .cv-form .form-label { font-weight:700; font-size:13px; color:#334155; margin-bottom:6px; }
    .cv-form .form-control, .cv-form .form-select {
        height:44px; border:1.5px solid var(--line); border-radius:12px; background-color:var(--soft); font-size:14.5px; color:var(--ink);
        transition:border-color .2s, box-shadow .2s, background-color .2s;
    }
    .cv-form textarea.form-control { height:auto; min-height:90px; }
    .cv-form .form-control:hover, .cv-form .form-select:hover { border-color:#CDD2E3; }
    .cv-form .form-control:focus, .cv-form .form-select:focus { background-color:#fff; border-color:var(--brand); box-shadow:0 0 0 4px rgba(229,38,123,.12); }
    .cv-form .btn-primary, .cv-form button[type="submit"], .cv-form input[type="submit"] { min-height:46px; padding:0 26px; border-radius:12px; }
</style>
