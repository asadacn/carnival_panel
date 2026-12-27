{{-- Shared by the Users and the Roles & permissions pages --}}
<style>
    /* Scoped under .us-page: the layout's global .btn / table rules would otherwise win. */
    .us-page{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f8fafc;--blue:#2563eb;--red:#dc2626;--green:#16a34a;--brand:#E5267B;color:var(--ink)}
    .us-page *{box-sizing:border-box}
    .us-head{display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end;margin-bottom:22px}
    .us-head h1{font-size:1.6rem;font-weight:800;margin:0;display:flex;align-items:center;gap:10px;color:var(--ink)}
    .us-head h1 i{color:var(--brand)}
    .us-head p{margin:4px 0 0;color:var(--muted)}
    .us-btn{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 16px;border-radius:11px;border:1.5px solid var(--line);background:#fff;color:var(--ink);font-weight:700;font-size:.9rem;cursor:pointer;text-decoration:none;transition:all .2s}
    .us-btn:hover{border-color:#94a3b8;color:var(--ink);text-decoration:none}
    .us-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 8px 18px -10px rgba(229,38,123,.8)}
    .us-btn.is-primary:hover{background:#c21766;border-color:#c21766;color:#fff}
    .us-btn.is-sm{height:34px;padding:0 11px;font-size:.8rem;border-radius:9px}
    .us-btn.is-danger{color:var(--red);border-color:#fecaca}
    .us-btn.is-danger:hover{background:#fef2f2}
    .us-btn.is-good{color:var(--green);border-color:#bbf7d0}
    .us-btn.is-good:hover{background:#f0fdf4}
    .us-btn[disabled]{opacity:.45;cursor:not-allowed}

    .us-flash{border-radius:12px;padding:12px 16px;margin-bottom:16px;font-weight:600;display:flex;gap:10px;align-items:center}
    .us-flash.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
    .us-flash.bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
    .us-flash.warn{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
    .us-flash code{background:rgba(0,0,0,.06);padding:2px 6px;border-radius:6px}

    .us-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
    .us-chip{border-radius:999px;padding:7px 14px;font-size:.84rem;font-weight:700;background:#fff;border:1px solid var(--line);color:#475569;cursor:pointer;display:inline-flex;gap:8px;align-items:center}
    .us-chip:hover{border-color:#94a3b8}
    .us-chip .n{background:var(--soft);border-radius:999px;padding:1px 8px;font-size:.75rem}
    .us-chip.is-on{background:var(--ink);border-color:var(--ink);color:#fff}
    .us-chip.is-on .n{background:rgba(255,255,255,.2)}
    .us-chip .dot{width:8px;height:8px;border-radius:50%}

    .us-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:20px;align-items:start}
    @media (max-width:1500px){.us-grid{grid-template-columns:1fr}}
    .us-card{background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden}
    .us-card-h{padding:16px 18px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:10px}
    .us-card-h h2{font-size:1.02rem;font-weight:800;margin:0;color:var(--ink)}
    .us-card-h span{color:var(--muted);font-size:.82rem}

    .us-list{display:grid}
    .us-row{display:grid;grid-template-columns:minmax(0,1fr) 140px auto;gap:14px;align-items:center;padding:14px 18px;border-bottom:1px solid var(--line);transition:background .2s}
    .us-row:last-child{border-bottom:0}
    .us-row:hover{background:var(--soft)}
    .us-row.is-off{opacity:.6}
    .us-who{display:flex;gap:12px;align-items:center;min-width:0}
    .us-av{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;color:#fff;font-weight:800;flex:0 0 auto;font-size:.95rem}
    .us-who b{display:block;font-size:.95rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .us-who small{display:block;color:var(--muted);font-size:.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .us-you{font-size:.68rem;font-weight:800;background:#eef2ff;color:#4338ca;border-radius:6px;padding:1px 6px;margin-left:6px;vertical-align:2px}
    .us-role{display:grid;gap:3px}
    .us-badge{display:inline-flex;align-items:center;gap:6px;font-size:.78rem;font-weight:800;border-radius:999px;padding:4px 10px;width:max-content}
    .us-badge::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
    .us-role small{color:var(--muted);font-size:.74rem}
    .us-act{display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap}
    @media (max-width:900px){.us-row{grid-template-columns:minmax(0,1fr) auto}.us-act{grid-column:1 / -1;justify-content:flex-start}}
    @media (max-width:520px){.us-row{grid-template-columns:1fr}}
    .us-empty{padding:40px 18px;text-align:center;color:var(--muted)}

    .us-matrix{overflow-x:auto}
    .us-matrix table{width:100%;border-collapse:collapse;font-size:.84rem;min-width:420px}
    .us-matrix th,.us-matrix td{padding:9px 12px;border-bottom:1px solid var(--line);text-align:center}
    .us-matrix th{font-size:.74rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:var(--soft);position:sticky;top:0}
    .us-matrix td:first-child,.us-matrix th:first-child{text-align:left}
    .us-matrix tr:last-child td{border-bottom:0}
    .us-yes{color:var(--green);font-size:1rem}
    .us-no{color:#cbd5e1}
    .us-roles{display:grid;gap:10px;padding:16px 18px;border-bottom:1px solid var(--line)}
    .us-roles div{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;align-items:start;font-size:.84rem;color:#475569}

    /* Users | Roles & permissions */
    .us-tabs{display:flex;gap:4px;border-bottom:1px solid var(--line);margin-bottom:20px}
    .us-tabs a{padding:11px 16px;font-weight:700;font-size:.92rem;color:var(--muted);text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px;white-space:nowrap}
    .us-tabs a:hover{color:var(--ink)}
    .us-tabs a.is-on{color:var(--brand);border-color:var(--brand)}

    /* dialogs */
    .us-dialog{border:0;border-radius:18px;padding:0;width:min(460px,calc(100vw - 32px));box-shadow:0 30px 80px -20px rgba(15,23,42,.45)}
    .us-dialog::backdrop{background:rgba(15,23,42,.45);backdrop-filter:blur(2px)}
    .us-dialog form{display:grid;gap:14px;padding:22px}
    .us-dialog h3{font-size:1.15rem;font-weight:800;margin:0;color:var(--ink)}
    .us-dialog p.sub{margin:-8px 0 0;color:var(--muted);font-size:.86rem}
    .us-f{display:grid;gap:6px}
    .us-f label{font-weight:700;font-size:.82rem;color:#334155;margin:0}
    .us-f input,.us-f select{height:44px;border:1.5px solid var(--line);border-radius:11px;padding:0 12px;font-size:.95rem;width:100%;color:var(--ink);background:#fff}
    .us-f select:focus,.us-f input:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
    .us-f .err{color:var(--red);font-size:.8rem}
    .us-f small{color:var(--muted);font-size:.78rem}
    .us-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    @media (max-width:520px){.us-two{grid-template-columns:1fr}}
    .us-pick{display:grid;gap:8px}
    .us-pick label{display:grid;grid-template-columns:auto 1fr;gap:2px 10px;align-items:center;border:1.5px solid var(--line);border-radius:12px;padding:10px 12px;cursor:pointer;font-weight:700;font-size:.9rem;margin:0;transition:border-color .2s,background .2s}
    .us-pick label small{grid-column:2;font-weight:500;color:var(--muted);font-size:.78rem;line-height:1.35}
    .us-pick input{accent-color:var(--brand);width:16px;height:16px;margin:0}
    .us-pick label:has(input:checked){border-color:var(--brand);background:#fdf2f8}
    .us-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}
    .us-gen{border:0;background:none;color:var(--blue);font-weight:700;font-size:.8rem;cursor:pointer;padding:0;justify-self:start}
</style>
