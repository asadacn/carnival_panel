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
    .ch-act{border:0;background:none;padding:2px 4px;color:inherit;opacity:0;cursor:pointer;font-size:12px}
    .ch-msg:hover .ch-act,.ch-act:focus{opacity:1}
    .ch-meta time{margin-left:auto}
    .ch-at{font-weight:800;color:var(--cv-brand)}
    .ch-msg.is-mine .ch-at{color:#FF9CCB}
    .ch-msg.is-for-me .ch-bubble{border-color:#F3B5D2;background:#FFF5FA}
    .ch-quote{display:block;width:100%;margin:2px 0 6px;padding:5px 9px;border:0;border-left:3px solid var(--cv-brand);border-radius:8px;background:rgba(19,34,79,.06);color:inherit;text-align:left;font-size:12.5px;line-height:1.35;white-space:normal}
    .ch-msg.is-mine .ch-quote{background:rgba(255,255,255,.13)}
    .ch-quote b,.ch-quote span{display:block;overflow-wrap:anywhere}
    .ch-msg.is-found .ch-bubble{animation:chFound 1.6s}
    @keyframes chFound{0%,60%{box-shadow:0 0 0 4px rgba(229,38,123,.35)}100%{box-shadow:none}}
    .ch-card{margin:7px 0 4px;padding:10px 12px;border:1px solid var(--cv-line);border-radius:12px;background:#fff;color:var(--cv-ink);white-space:normal;font-size:13px;line-height:1.4;min-width:min(250px,100%)}
    .ch-card-top{display:flex;align-items:flex-start;gap:8px}
    .ch-card-top b{flex:1;min-width:0;font-size:14px}
    .ch-card small{display:block;color:var(--cv-muted);font-size:12px}
    .ch-state{flex:none;padding:1px 8px;border-radius:20px;background:#EAF8F0;color:#137A3E;font-size:11px;font-weight:800}
    .ch-state.is-bad{background:#FFF1F0;color:#B42318}
    .ch-due{font-weight:700;color:#B42318}
    .ch-card-go{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
    .ch-msg .ch-bubble .ch-card-go a{padding:5px 11px;border:1px solid var(--cv-line);border-radius:9px;color:var(--cv-navy);font-size:12.5px;font-weight:700;text-decoration:none}
    .ch-chip{display:inline-block;margin:5px 0 2px;padding:3px 10px;border-radius:20px;background:var(--cv-orange);color:#241400;font-size:12px;font-weight:800;text-decoration:none!important}
    .ch-msg.is-mine .ch-bubble a.ch-chip,.ch-msg .ch-bubble a.ch-chip{color:#241400}
    .ch-ago{display:block;margin-top:1px;color:var(--cv-muted);font-size:11.5px;font-weight:400}
    .ch-found{white-space:normal!important}
    .ch-said{margin:2px 0 4px;padding:6px 10px;border-radius:9px;background:rgba(19,34,79,.06);font-size:13.5px;max-width:420px}
    .ch-msg.is-mine .ch-said{background:rgba(255,255,255,.13)}
    .ch-reacts{display:flex;flex-wrap:wrap;gap:5px;margin:5px 0 2px;white-space:normal}
    .ch-react{min-height:27px;padding:1px 9px;border:1px solid var(--cv-line);border-radius:20px;background:#fff;color:var(--cv-ink);font-size:13px;font-weight:700}
    .ch-react.is-mine-too{border-color:var(--cv-brand);background:var(--cv-brand-soft)}
    .ch-task{display:flex;align-items:flex-start;gap:10px;margin:7px 0 4px;padding:9px 11px;border:1px solid var(--cv-line);border-left:4px solid var(--cv-sky);border-radius:11px;background:#fff;color:var(--cv-ink);white-space:normal;font-size:13.5px;line-height:1.35}
    .ch-task.is-late{border-left-color:#D92D20}.ch-task.is-late small{color:#B42318}
    .ch-task.is-done{border-left-color:#22B573}.ch-task.is-done b,.ch-task.is-done a{text-decoration:line-through;opacity:.7}
    .ch-task input{width:21px;height:21px;flex:none;margin:0;accent-color:#22B573}
    .ch-task div{flex:1;min-width:0;overflow-wrap:anywhere}
    .ch-task small{display:block;margin-top:2px;color:var(--cv-muted);font-size:12px}
    .ch-task a{color:var(--cv-ink);font-weight:700}
    .ch-task-x{flex:none;width:28px;height:28px;margin:-4px -5px 0 0;border:0;background:none;color:var(--cv-muted)}
    .ch-tasks-btn{position:relative}
    .ch-tasks-btn .ch-badge{position:absolute;top:-7px;right:-7px}
    .ch-badge[hidden]{display:none}
    .ch-pinned{display:flex;align-items:center;gap:10px;width:100%;flex:none;min-height:40px;padding:8px 16px;border:0;border-bottom:1px solid var(--cv-line);background:#FFFAEE;color:#6B4A00;text-align:left;font-size:13px}
    .ch-pinned[hidden],.ch-menu[hidden]{display:none}
    .ch-pinned span{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-menu{max-height:calc(100dvh - 16px);overflow-y:auto;position:fixed;z-index:1200;min-width:210px;padding:6px;background:#fff;border:1px solid var(--cv-line);border-radius:14px;box-shadow:0 14px 34px -10px rgba(19,34,79,.35)}
    .ch-menu button{display:flex;align-items:center;gap:11px;width:100%;min-height:42px;padding:8px 12px;border:0;border-radius:9px;background:none;color:var(--cv-ink);font-size:14px;text-align:left}
    .ch-menu button:hover,.ch-menu button:focus-visible{background:var(--cv-soft)}
    .ch-menu button i{width:18px;text-align:center;color:var(--cv-muted)}
    .ch-menu.is-emoji{display:flex;min-width:0}
    .ch-menu.is-emoji[hidden]{display:none}
    .ch-menu.is-emoji button{width:44px;justify-content:center;padding:0;font-size:22px}
    .ch-dialog{width:min(480px,calc(100vw - 24px));max-height:calc(100dvh - 40px);padding:18px 20px 20px;border:0;border-radius:18px;color:var(--cv-ink);overflow-y:auto}
    .ch-dialog::backdrop{background:rgba(19,34,79,.5)}
    .ch-dialog-head{display:flex;align-items:center;gap:10px;margin-bottom:12px}
    .ch-dialog-head h3{flex:1;margin:0;font-size:18px;font-weight:800;color:var(--cv-navy)}
    .ch-dialog h4{margin:14px 0 6px;font-size:13px;font-weight:800;color:var(--cv-muted)}
    .ch-dialog label{display:block;margin-bottom:12px;font-weight:700;font-size:13.5px}
    .ch-dialog textarea,.ch-dialog select,.ch-dialog input[type=datetime-local]{display:block;width:100%;min-height:44px;margin-top:5px;padding:9px 12px;border:1px solid var(--cv-line);border-radius:11px;background:#fff;font-size:15px;color:var(--cv-ink)}
    .ch-quick{display:flex;flex-wrap:wrap;gap:7px;margin:-4px 0 16px}
    .ch-quick button{min-height:36px;padding:5px 12px;border:1px solid var(--cv-line);border-radius:20px;background:var(--cv-soft);color:var(--cv-navy);font-size:12.5px;font-weight:700}
    .ch-quick button[hidden]{display:none}
    .ch-primary{width:100%;min-height:46px;border:0;border-radius:12px;background:var(--cv-brand);color:#fff;font-weight:800}
    .ch-readers ul{margin:0;padding:0;list-style:none}.ch-readers li{padding:7px 0;border-bottom:1px solid var(--cv-line)}
    .ch-photos{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px}
    .ch-photos img{display:block;width:100%;aspect-ratio:1;object-fit:cover;border-radius:10px;background:var(--cv-soft)}
    .ch-photos small{display:block;font-size:11px;color:var(--cv-muted)}
    .ch-reply{display:flex;align-items:center;gap:11px;padding:8px 12px 8px 16px;background:#fff;border-top:1px solid var(--cv-line);color:var(--cv-brand)}
    .ch-reply[hidden],.ch-names[hidden]{display:none}
    .ch-reply div{flex:1;min-width:0;font-size:12.5px}
    .ch-reply b,.ch-reply span{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-reply span{color:var(--cv-muted)}
    .ch-names{max-height:230px;overflow-y:auto;flex:none;background:#fff;border-top:1px solid var(--cv-line);padding:5px 8px}
    .ch-names button{display:flex;align-items:baseline;gap:8px;width:100%;min-height:42px;padding:9px 11px;border:0;border-radius:10px;background:none;text-align:left;font-size:14px;color:var(--cv-ink)}
    .ch-names button.is-on,.ch-names button:hover{background:var(--cv-brand-soft)}
    .ch-names small{color:var(--cv-muted)}
    .ch-you{background:var(--cv-orange);color:#241400}
    .ch-seen{font-size:11px;color:var(--cv-muted);text-align:right;margin:2px 4px 0}
    .ch-empty{text-align:center;color:var(--cv-muted);margin-top:30px}
    .ch-sending .ch-bubble{opacity:.7}
    .ch-state-line{margin:3px 4px 4px;font-size:12px;color:var(--cv-muted);text-align:right}
    .ch-state-line button{min-height:30px;padding:2px 8px;border:0;background:none;color:var(--cv-brand-d);font-size:12px;font-weight:800;text-decoration:underline}
    .ch-sending.is-failed .ch-state-line{color:#B42318}
    .ch-msg.is-mine span.ch-quote span{display:block}
    .ch-event{display:flex;gap:9px;align-items:flex-start;max-width:min(560px,92%);margin:9px auto;padding:7px 13px;border:1px solid var(--cv-line);border-radius:12px;background:#F5F7FC;color:var(--cv-ink);font-size:12.5px;line-height:1.4}
    .ch-event>i{flex:none;width:16px;margin-top:3px;text-align:center;color:var(--cv-muted)}
    .ch-event>div{min-width:0;overflow-wrap:anywhere}
    .ch-event small{color:var(--cv-muted);font-size:11.5px}
    .ch-event p{margin:1px 0 0;color:#48526E;white-space:pre-line}
    .ch-event.is-go>i{color:var(--cv-sky)}.ch-event.is-good>i{color:#137A3E}.ch-event.is-bad>i{color:#B42318}
    .ch-fwd{margin:1px 0 4px;font-size:12px;font-style:italic;opacity:.75}
    .ch-reply.is-edit>i::before{content:"\f304"}
    .ch-compose.is-editing .ch-photo,.ch-compose.is-editing .ch-preview{display:none}
    .ch-note{position:fixed;left:50%;bottom:110px;z-index:1300;transform:translateX(-50%);padding:9px 18px;border-radius:20px;background:var(--cv-navy);color:#fff;font-size:13.5px;font-weight:700}
    .ch-note[hidden]{display:none}
    .ch-dialog .ch-find{display:block;width:100%;margin:0 0 8px}
    .ch-fwd-what{margin:0 0 12px;padding:8px 12px;border-left:3px solid var(--cv-brand);border-radius:8px;background:var(--cv-soft);font-size:13.5px;overflow-wrap:anywhere}
    .ch-fwd-list{height:min(46vh,360px);overflow-y:auto}
    .ch-fwd-row{display:flex;align-items:center;gap:10px;padding:8px 2px;border-bottom:1px solid var(--cv-line)}
    .ch-fwd-row span{flex:1;min-width:0}
    .ch-fwd-row b,.ch-fwd-row small{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-fwd-row small{color:var(--cv-muted)}
    .ch-fwd-row button{flex:none;min-width:84px;min-height:40px;border:0;border-radius:11px;background:var(--cv-brand);color:#fff;font-weight:800}
    .ch-fwd-row button:disabled{background:var(--cv-soft);color:#137A3E}
    .ch-draft{color:#B42318;font-weight:700}
    .ch-quickies{display:flex;flex:none;gap:8px;padding:9px 12px 0;background:#fff;border-top:1px solid var(--cv-line);overflow-x:auto;scrollbar-width:none}
    .ch-quickies[hidden]{display:none}
    .ch-quickies::-webkit-scrollbar{display:none}
    .ch-quickies button{flex:none;min-height:40px;padding:6px 15px;border:1px solid var(--cv-line);border-radius:20px;background:var(--cv-soft);color:var(--cv-navy);font-size:14px;font-weight:700;white-space:nowrap}
    .ch-quickies button:active{background:var(--cv-brand-soft)}
    .ch-quickies button:disabled{opacity:.5}
    .ch-quickies:not([hidden])+.ch-compose{border-top:0}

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
        .ch-act{opacity:.75;padding:7px 9px;font-size:13px;margin:-3px 0}
    }
</style>
