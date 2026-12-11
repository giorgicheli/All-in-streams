<style>
    .creator-directory-identity{display:flex;align-items:center;gap:12px;min-width:190px;padding:8px 0}
    .creator-directory-avatar{width:42px;height:42px;flex-shrink:0;display:grid;place-items:center;border-radius:14px;background:#c5f65c18;color:#c5f65c;font-size:18px;font-weight:650}
    .creator-directory-identity strong{display:block;font-size:14px;line-height:1.45;color:#f4f4f5;overflow-wrap:anywhere}
    .creator-directory-identity small{display:block;color:#a1a1aa;font-size:11px;margin-top:3px}
    .creator-directory-badges{display:flex;flex-wrap:wrap;gap:5px;margin-top:6px}
    .creator-directory-badges:empty{display:none}
    .creator-directory-badge{display:inline-flex;align-items:center;padding:2px 7px;border-radius:6px;font-size:10px;font-weight:550;color:#5eead4;background:#14b8a616}
    .creator-directory-badge-muted{color:#a1a1aa;background:#71717a20}
    .creator-directory-platforms{display:flex;flex-direction:column;gap:6px;padding:6px 0;min-width:135px;font-size:12px}
    .creator-directory-platforms>div{display:flex;align-items:center;gap:7px}
    .creator-directory-platforms a,.creator-directory-platforms span{color:#d4d4d8}
    .creator-directory-platforms a:hover{color:#c5f65c}
    .creator-directory-platforms a:focus-visible{outline:2px solid #c5f65c;outline-offset:3px}
    .creator-directory-platforms strong{margin-left:auto;color:#f4f4f5;font-variant-numeric:tabular-nums;font-weight:600}
    .creator-directory-platform-dot{display:inline-block;width:7px;height:7px;flex-shrink:0;border-radius:3px;background:#8b5cf6}
    .creator-directory-platform-dot[data-platform=Kick]{background:#67e339}
    .creator-directory-platform-dot[data-platform=Instagram]{background:#e879b6}
    .creator-directory-platform-dot[data-platform=YouTube]{background:#f87171}
    .creator-directory-platform-dot[data-platform=TikTok]{background:#2dd4bf}
    .creator-directory-platform-dot[data-platform=Facebook]{background:#60a5fa}
    .creator-directory-card{width:100%;min-width:0;white-space:normal}
    .creator-directory-card-location{display:flex;align-items:center;gap:7px;color:#a1a1aa;font-size:12px;margin:14px 0 10px;overflow-wrap:anywhere}
    .creator-directory-card .creator-directory-platforms{max-width:100%;padding:8px 0}
    .creator-directory-card-metrics{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:18px 0}
    .creator-directory-card-metrics>div:last-child{grid-column:1/-1}
    .creator-directory-card dt{color:#a1a1aa;font-size:11px}
    .creator-directory-card-metrics dd{color:#f4f4f5;font-size:23px;font-weight:600;font-variant-numeric:tabular-nums;line-height:1.4}
    .creator-directory-card-metrics>div:last-child dd{color:#c5f65c;font-size:19px}
    .creator-directory-tags{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 18px}
    .creator-directory-tags span{background:#71717a18;color:#d4d4d8;font-size:11px;border-radius:7px;padding:4px 8px}
    .creator-directory-card-facts{display:flex;flex-direction:column;gap:9px}
    .creator-directory-card-facts>div{display:grid;grid-template-columns:108px minmax(0,1fr);gap:10px}
    .creator-directory-card-facts dd{font-size:12px;color:#e4e4e7;overflow-wrap:anywhere;line-height:1.5}
    .creator-directory-ftds{display:flex;align-items:center;gap:12px;min-width:100px}
    .creator-directory-ftds-mask{filter:blur(3px);font-size:23px;letter-spacing:3px;user-select:none}
    .creator-directory-ftds strong{color:#f4f4f5;font-size:16px;font-weight:600}
    .creator-directory-ftds button{display:inline-flex;align-items:center;gap:5px;padding:7px 0;background:transparent;border:0;color:#c5f65c;font-size:11px;cursor:pointer}
    .creator-directory-ftds button:focus-visible{outline:2px solid #c5f65c;outline-offset:3px;border-radius:3px}
    .creator-directory-ftds-unknown,.creator-directory-platforms-hidden{font-size:12px;font-weight:400;color:#a1a1aa}
    @media(max-width:600px){.creator-directory-card-facts>div{grid-template-columns:96px minmax(0,1fr)}}
</style>
