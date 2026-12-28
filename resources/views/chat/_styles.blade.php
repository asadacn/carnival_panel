<style>
    .ch-app{display:grid;grid-template-columns:320px minmax(0,1fr);height:calc(100vh - 150px);height:calc(100dvh - 150px);min-height:460px;background:#fff;border:1px solid var(--cv-line);border-radius:18px;overflow:hidden}
    .ch-side{display:flex;flex-direction:column;min-width:0;border-right:1px solid var(--cv-line);min-height:0;background:#fff}
    .ch-side-head{display:flex;align-items:center;gap:8px;padding:14px 14px 8px}
    .ch-side-head h1{flex:1;margin:0;font-size:18px;font-weight:800;color:var(--cv-navy)}
    .ch-side-head h1 i{color:var(--cv-brand)}
    .ch-side-head h1 small{display:block;font-size:11px;font-weight:600;color:var(--cv-muted);margin-top:2px}
    .ch-icon{width:38px;height:38px;flex:0 0 38px;border-radius:12px;border:1px solid var(--cv-line);background:#fff;color:var(--cv-navy);display:grid;place-items:center;cursor:pointer;text-decoration:none}
    .ch-icon:hover{background:var(--cv-soft);color:var(--cv-brand)}
    .ch-alerts{margin:0 14px 8px;border:1px dashed var(--cv-brand);background:var(--cv-brand-soft);color:var(--cv-brand-d);border-radius:10px;padding:7px 10px;font-size:12.5px;font-weight:700;text-align:left}
    .ch-find{margin:0 14px 8px;border:1px solid var(--cv-line);border-radius:12px;padding:9px 12px;font-size:14px;background:var(--cv-soft);outline:none}
    .ch-find:focus{border-color:var(--cv-sky);background:#fff}
    .ch-list{flex:1;overflow-y:auto;min-height:0;padding:0 6px 10px}
    .ch-item{display:flex;gap:10px;align-items:center;padding:9px 10px;border-radius:12px;color:var(--cv-ink);text-decoration:none!important}
    .ch-item:hover{background:var(--cv-soft);color:var(--cv-ink)}
    .ch-item.is-on{background:var(--cv-brand-soft)}
    .ch-item-text{flex:1;min-width:0}
    .ch-item-top{display:flex;gap:6px;align-items:baseline}
    .ch-item-top b{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px}
    .ch-item-top time{font-size:11px;color:var(--cv-muted);white-space:nowrap}
    .ch-item p{margin:1px 0 0;font-size:12.5px;color:var(--cv-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.35}
    .ch-item.has-unread p{color:var(--cv-ink);font-weight:600}
    .ch-badge{min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:var(--cv-brand);color:#fff;font-size:11px;font-weight:800;display:inline-grid;place-items:center}
    .ch-avatar{width:42px;height:42px;flex:0 0 42px;border-radius:50%;display:grid;place-items:center;font-weight:800;color:#fff;background:var(--cv-sky);font-size:16px}
    .ch-avatar{position:relative}
    .ch-dot{position:absolute;right:-1px;bottom:-1px;width:13px;height:13px;border-radius:50%;background:#22B573;border:2px solid #fff}
    .ch-head .ch-dot{width:11px;height:11px}
    .ch-on{color:#16A34A;font-weight:700}
    .ch-avatar.is-team{background:var(--cv-brand)}
    .ch-avatar.is-ticket{background:var(--cv-orange)}
    .ch-sep{font-size:10.5px;font-weight:800;letter-spacing:.1em;color:#9AA2BD;text-transform:uppercase;padding:10px 10px 4px}
    .ch-none{padding:16px;color:var(--cv-muted);font-size:13px;text-align:center}

    .ch-main{display:flex;flex-direction:column;min-width:0;min-height:0;background:var(--cv-soft)}
    .ch-head{display:flex;align-items:center;gap:10px;padding:10px 14px;background:#fff;border-bottom:1px solid var(--cv-line)}
    .ch-head .ch-avatar{width:38px;height:38px;flex-basis:38px;font-size:15px}
    .ch-head-text{flex:1;min-width:0}
    .ch-head h2{margin:0;font-size:16px;font-weight:800;color:var(--cv-navy);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-head p{margin:0;font-size:12px;color:var(--cv-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-headbtn{border:1px solid var(--cv-line);border-radius:10px;padding:7px 11px;font-size:12.5px;font-weight:700;color:var(--cv-navy);white-space:nowrap;text-decoration:none}
    .ch-headbtn:hover{background:var(--cv-soft);color:var(--cv-brand)}
    .ch-back{display:none}

    .ch-msgs{flex:1;overflow-y:auto;min-height:0;padding:14px 16px 6px}
    .ch-older{display:block;margin:0 auto 10px;border:1px solid var(--cv-line);background:#fff;border-radius:20px;padding:5px 14px;font-size:12px;font-weight:700;color:var(--cv-navy)}
    .ch-day{text-align:center;margin:12px 0 8px}
    .ch-day span{background:#fff;border:1px solid var(--cv-line);border-radius:20px;padding:3px 12px;font-size:11.5px;font-weight:700;color:var(--cv-muted)}
    .ch-msg{display:flex;flex-direction:column;align-items:flex-start;margin-top:2px}
    .ch-msg.is-first{margin-top:10px}
    .ch-msg.is-mine{align-items:flex-end}
    .ch-who{font-size:11.5px;font-weight:800;color:var(--cv-sky);margin:0 0 2px 10px}
    .ch-bubble{position:relative;max-width:min(560px,78%);background:#fff;border:1px solid var(--cv-line);border-radius:16px;border-top-left-radius:6px;padding:7px 11px 5px;font-size:14px;line-height:1.45;color:var(--cv-ink);white-space:pre-wrap;word-wrap:break-word;overflow-wrap:anywhere}
    .ch-msg.is-mine .ch-bubble{background:var(--cv-navy);border-color:var(--cv-navy);color:#fff;border-radius:16px;border-top-right-radius:6px}
    .ch-msg.is-mine .ch-bubble a{color:#fff;text-decoration:underline}
    .ch-bubble.is-deleted{font-style:italic;color:var(--cv-muted);background:transparent}
    .ch-msg.is-mine .ch-bubble.is-deleted{background:transparent;color:var(--cv-muted);border-color:var(--cv-line)}
    .ch-bubble img{display:block;max-width:100%;max-height:320px;border-radius:10px;margin:2px 0 4px;cursor:zoom-in;background:var(--cv-soft)}
    .ch-meta{display:flex;gap:6px;justify-content:flex-end;align-items:center;font-size:10.5px;opacity:.7;margin-top:2px;white-space:nowrap}
    .ch-del{border:0;background:none;padding:0 2px;color:inherit;opacity:0;cursor:pointer;font-size:11px}
    .ch-msg:hover .ch-del,.ch-del:focus{opacity:1}
    .ch-seen{font-size:11px;color:var(--cv-muted);text-align:right;margin:2px 4px 0}
    .ch-empty{text-align:center;color:var(--cv-muted);margin-top:30px}
    .ch-sending .ch-bubble{opacity:.55}

    .ch-compose{display:flex;align-items:flex-end;gap:8px;padding:10px 12px;background:#fff;border-top:1px solid var(--cv-line)}
    .ch-input{flex:1;min-width:0;border:1px solid var(--cv-line);border-radius:18px;background:var(--cv-soft);padding:4px 6px}
    .ch-input:focus-within{border-color:var(--cv-sky);background:#fff}
    .ch-input textarea{display:block;width:100%;border:0;background:transparent;resize:none;outline:none;padding:6px 8px;font-size:14.5px;max-height:140px;line-height:1.4}
    .ch-preview{position:relative;display:inline-block;margin:4px}
    .ch-preview img{max-height:90px;border-radius:10px;display:block}
    .ch-preview button{position:absolute;top:-6px;right:-6px;width:22px;height:22px;border-radius:50%;border:0;background:var(--cv-ink);color:#fff;font-size:14px;line-height:22px;padding:0}
    .ch-photo{border-radius:50%;margin-bottom:2px}
    .ch-send{width:42px;height:42px;flex:0 0 42px;border-radius:50%;border:0;background:var(--cv-brand);color:#fff;display:grid;place-items:center;margin-bottom:1px}
    .ch-send:disabled{opacity:.5}
    .ch-call{color:#16A34A}
    .ch-calls{display:flex;gap:8px;padding:8px 12px;background:#fff;border-bottom:1px solid var(--cv-line);overflow-x:auto}
    .ch-calls a{display:inline-flex;align-items:center;gap:7px;min-width:0;max-width:260px;padding:7px 12px;border-radius:20px;background:#EAF8F0;color:#137A3E;font-size:12.5px;font-weight:700;text-decoration:none}
    .ch-calls a span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-compose[hidden]{display:none}
    .ch-rec{align-items:center}
    .ch-rec-info{flex:1;min-width:0;display:flex;align-items:center;gap:8px;font-size:14px;color:var(--cv-muted)}
    .ch-rec-info b{color:var(--cv-ink);font-variant-numeric:tabular-nums}
    .ch-rec-dot{width:11px;height:11px;flex:0 0 11px;border-radius:50%;background:#DC2626;animation:chPulse 1.1s infinite}
    .ch-rec.is-ready .ch-rec-dot{animation:none;background:var(--cv-muted)}
    @keyframes chPulse{50%{opacity:.25}}
    .ch-voice{display:flex;align-items:center;gap:10px;width:230px;max-width:100%;padding:4px 0 2px;white-space:normal}
    .ch-voice button{width:38px;height:38px;flex:0 0 38px;border-radius:50%;border:0;background:var(--cv-brand);color:#fff;display:grid;place-items:center}
    .ch-voice input{flex:1;min-width:0;accent-color:var(--cv-brand);cursor:pointer}
    .ch-voice span{font-size:12px;font-variant-numeric:tabular-nums}

    @media (max-width: 767.98px){
        .ch-app{grid-template-columns:minmax(0,1fr);height:calc(100dvh - 138px);border-radius:14px;margin:0 -6px}
        body:not(.has-m-nav) .ch-app{height:calc(100dvh - 82px)}
        .ch-app.is-open .ch-side{display:none}
        .ch-app:not(.is-open) .ch-main{display:none}
        .ch-back{display:grid}
        .ch-headbtn span{display:none}
        .ch-bubble{max-width:86%}
        .ch-del{opacity:.6}
    }
</style>
