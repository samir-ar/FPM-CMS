<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>النتائج - المجلس الوطني</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
@verbatim
<style>
    /* Same look as the live attendance board (council-meetings/{id}/board): the party's blue, the logo mark, glass
       cards, the green LIVE pill, orange for what matters. */
    :root {
        --bg1: #004a76; --bg2: #004e7c;
        --card: rgba(0, 24, 42, .14); --card-strong: rgba(0, 24, 42, .24);
        --line: rgba(247, 245, 240, .2);
        --text: #f7f5f0; --muted: #b3c9d9; --faint: #86a3b8;
        --orange: #f48d24; --gold: #f48d24; --blue: #1f86bd; --sky: #5fbbe6;
        --green: #34e0a0; --red: #ff7a7a; --radius: 22px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { min-height: 100%; background: #004a76; }
    body { min-height: 100vh; }
    body {
        font-family: 'Inter', 'Tajawal', 'Segoe UI', system-ui, sans-serif; color: var(--text);
        background:
            radial-gradient(1200px 700px at 12% -10%, rgba(244, 141, 36, .06), transparent 60%),
            radial-gradient(1000px 800px at 105% 10%, rgba(0, 78, 124, .6), transparent 55%),
            linear-gradient(160deg, var(--bg2), var(--bg1) 70%);
        background-attachment: fixed; overflow-x: hidden; font-variant-numeric: tabular-nums;
    }
    body::before {
        content: ''; position: fixed; inset: 0; pointer-events: none; opacity: .5;
        background-image: radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px); background-size: 28px 28px;
        mask-image: radial-gradient(ellipse at center, #000 30%, transparent 80%);
    }
    bdi, .auto { unicode-bidi: plaintext; }

    /* ---------- header (same as the attendance board) ---------- */
    header { position: relative; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: clamp(14px, 1.6vw, 26px) clamp(18px, 2.4vw, 44px); }
    .brand { display: flex; align-items: center; gap: 18px; min-width: 0; }
    .mark { flex: none; width: 76px; height: 76px; border-radius: 18px; overflow: hidden; background: #004e7c; box-shadow: 0 10px 30px rgba(0,0,0,.4), 0 0 0 3px rgba(247,245,240,.55); }
    .mark img { display: block; width: 100%; height: 100%; transform: scale(1.35); }
    .kicker { font-size: 12px; font-weight: 600; letter-spacing: .32em; text-transform: uppercase; color: var(--gold); }
    h1 { font-size: clamp(22px, 2.4vw, 40px); font-weight: 800; line-height: 1.1; margin-top: 4px; }
    .sub { color: var(--muted); font-size: 14px; margin-top: 4px; }
    .tools { display: flex; align-items: center; gap: 12px; flex: none; }
    .live { user-select: none; display: inline-flex; align-items: center; gap: 9px; padding: 9px 16px; border-radius: 999px; background: rgba(52,224,160,.12); border: 1px solid rgba(52,224,160,.35); font-size: 13px; font-weight: 700; letter-spacing: .14em; color: var(--green); }
    .live i { width: 9px; height: 9px; border-radius: 50%; background: var(--green); box-shadow: 0 0 0 0 rgba(52,224,160,.7); animation: ping 1.8s infinite; }
    .live.paused { background: rgba(255,255,255,.07); border-color: var(--line); color: var(--muted); }
    .live.paused i { background: var(--muted); animation: none; }
    .live:not(.lost) { display: none; }
    .live.lost { background: rgba(255,122,122,.12); border-color: rgba(255,122,122,.4); color: var(--red); }
    .live.lost i { background: var(--red); animation: none; }
    @keyframes ping { 0% { box-shadow: 0 0 0 0 rgba(52,224,160,.6); } 70% { box-shadow: 0 0 0 12px rgba(52,224,160,0); } 100% { box-shadow: 0 0 0 0 rgba(52,224,160,0); } }
    #clock { font-size: 22px; font-weight: 600; letter-spacing: .04em; min-width: 98px; text-align: right; }
    .btn { cursor: pointer; text-decoration: none; color: var(--text); font: 600 13px 'Inter', sans-serif; padding: 10px 16px; border-radius: 12px; background: var(--card-strong); border: 1px solid var(--line); transition: background .2s, transform .2s; }
    .btn:hover { background: rgba(255,255,255,.16); transform: translateY(-1px); }

    main { position: relative; z-index: 1; display: grid; gap: clamp(14px, 1.3vw, 22px); padding: 0 clamp(18px, 2.4vw, 44px) clamp(24px, 3vw, 48px); }
    .card { background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); padding: clamp(16px, 1.5vw, 26px); box-shadow: 0 24px 60px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.06); }
    .card h2 { font-size: 12px; font-weight: 700; letter-spacing: .24em; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }

    /* ---------- poll picker ---------- */
    .picker { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .chip { position: relative; cursor: pointer; }
    .chip input { position: absolute; opacity: 0; inset: 0; cursor: pointer; }
    .chip span { display: inline-block; padding: 9px 18px; border-radius: 999px; background: rgba(255,255,255,.06); border: 1px solid var(--line); font-size: 14px; font-weight: 600; color: var(--muted); transition: all .2s; }
    .chip small { margin-inline-start: 8px; font-weight: 500; color: var(--faint); font-size: 12px; }
    .chip:hover span { background: rgba(255,255,255,.12); color: var(--text); }
    .chip input:checked + span { background: var(--orange); border-color: var(--orange); color: #2b1500; box-shadow: 0 0 18px rgba(244,141,36,.45); }
    .chip input:checked + span small { color: rgba(43,21,0,.7); }
    .chip input:focus-visible + span { outline: 2px solid #fff; outline-offset: 2px; }
    .sp { flex: 1; }
    .topn { display: inline-flex; align-items: center; gap: 10px; font-size: 13px; color: var(--muted); font-weight: 600; }
    .topn input { width: 64px; padding: 9px 10px; text-align: center; border-radius: 12px; background: var(--card-strong); border: 1px solid var(--line); color: var(--text); font: 600 14px 'Inter', sans-serif; }

    /* ---------- one poll ---------- */
    .poll { display: grid; gap: clamp(14px, 1.3vw, 22px); grid-template-columns: repeat(12, 1fr); animation: rise .6s cubic-bezier(.2,.8,.2,1) both; margin-bottom: 8px; }
    @keyframes rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
    .poll-head { grid-column: 1 / -1; display: flex; align-items: baseline; justify-content: space-between; gap: 16px; padding: 14px 4px 0; }
    .poll-head h3 { font-size: clamp(22px, 2vw, 32px); font-weight: 800; line-height: 1.2; }
    .poll-head span { color: var(--muted); font-size: 13px; }
    .hero { grid-column: span 4; display: flex; flex-direction: column; align-items: center; }
    .gauge { cursor: pointer; position: relative; width: min(100%, 250px); aspect-ratio: 1; margin: 2px auto 8px; }
    .gauge svg { width: 100%; height: 100%; overflow: visible; }
    .gauge .track { fill: none; stroke: rgba(255,255,255,.08); stroke-width: 24; }
    .gauge .arc { fill: none; stroke-width: 24; stroke-linecap: round; stroke: var(--orange); transition: stroke-dashoffset 1.4s cubic-bezier(.2,.8,.2,1); }
    .gauge .arc.glow { filter: blur(11px); opacity: .55; }
    .gauge .mid { position: absolute; inset: 0; display: grid; place-items: center; text-align: center; }
    .big { font-size: clamp(40px, 3.8vw, 68px); font-weight: 800; line-height: 1; letter-spacing: -.03em; background: linear-gradient(180deg, #fff, #ffd9a1); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .gauge .mid small { display: block; margin-top: 6px; font-size: 11px; letter-spacing: .22em; text-transform: uppercase; color: var(--muted); font-weight: 700; }
    .kpis { grid-column: span 8; align-self: stretch; display: grid; grid-template-columns: repeat(3, 1fr); gap: clamp(10px, 1vw, 16px); }
    .kpi { position: relative; overflow: hidden; padding: clamp(16px, 1.4vw, 24px); border-radius: var(--radius); background: var(--card); border: 1px solid var(--line); box-shadow: 0 18px 40px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.06); display: flex; flex-direction: column; justify-content: center; }
    .kpi::after { content: ''; position: absolute; right: -30px; top: -30px; width: 110px; height: 110px; border-radius: 50%; background: var(--accent, var(--orange)); opacity: .16; filter: blur(8px); }
    .kpi .l { font-size: 11px; letter-spacing: .2em; text-transform: uppercase; color: var(--muted); font-weight: 700; margin-bottom: 10px; }
    .kpi .n { font-size: clamp(34px, 3.2vw, 56px); font-weight: 800; line-height: 1; letter-spacing: -.03em; }
    .kpi .s { margin-top: 10px; font-size: 13px; color: var(--muted); }
    .viz { margin-top: 18px; cursor: pointer; }
    .dots { display: grid; grid-template-columns: repeat(15, 1fr); gap: 6px; }
    .dots i { aspect-ratio: 1; border-radius: 50%; background: rgba(255,255,255,.12); transition: background .35s, transform .25s, box-shadow .35s; }
    .dots i.on { background: var(--accent); box-shadow: 0 0 9px var(--accent); }
    .dots i:hover { transform: scale(1.7); }
    .bars { display: flex; align-items: flex-end; gap: 4px; height: 64px; }
    .bars i { flex: 1; border-radius: 3px 3px 0 0; background: rgba(255,255,255,.12); transition: background .4s, transform .25s, box-shadow .4s; transform-origin: bottom; }
    .bars i.on { background: var(--accent); box-shadow: 0 0 10px var(--accent); }
    .bars i:hover { transform: scaleY(1.12); }
    .chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .chip { display: flex; align-items: center; gap: 8px; max-width: 100%; padding: 7px 14px 7px 8px; border-radius: 999px; background: rgba(255,255,255,.07); border: 1px solid var(--line); font-size: 13px; font-weight: 600; opacity: 0; transform: translateY(8px); transition: opacity .5s, transform .5s, background .2s; unicode-bidi: plaintext; }
    .chip.on { opacity: 1; transform: none; }
    .chip:hover { background: rgba(255,255,255,.15); }
    .chip b { flex: none; width: 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; background: var(--accent); color: #06263f; font-size: 12px; font-weight: 800; }
    .chip span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* ---------- a question ---------- */
    .q { grid-column: 1 / -1; }
    .q-title { font-size: clamp(18px, 1.6vw, 26px); font-weight: 800; line-height: 1.25; }
    .q-sub { margin: 4px 0 6px; font-size: 13px; color: var(--muted); }
    .tie { display: inline-block; margin-inline-start: 12px; padding: 3px 12px; border-radius: 99px; background: rgba(244,141,36,.16); border: 1px solid rgba(244,141,36,.4); color: #ffc88a; font-size: 12px; font-weight: 700; }

    .podium { display: flex; justify-content: center; align-items: flex-end; gap: clamp(18px, 3vw, 48px); padding: 18px 0 26px; flex-wrap: wrap; }
    .pod { text-align: center; width: clamp(150px, 16vw, 230px); animation: rise .7s cubic-bezier(.2,.8,.2,1) both; }
    .pod .face { position: relative; margin: 0 auto 14px; }
    .pod.p1 .face { width: clamp(110px, 10vw, 150px); height: clamp(110px, 10vw, 150px); }
    .pod.p2 .face, .pod.p3 .face { width: clamp(84px, 7.6vw, 112px); height: clamp(84px, 7.6vw, 112px); }
    .pod .badge { position: absolute; inset-inline-end: -4px; bottom: -2px; width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: 16px; background: #003a5e; border: 2px solid rgba(255,255,255,.4); }
    .pod.p1 .badge, .pod.win .badge { border-color: var(--orange); color: #ffc88a; }
    .pod.p1 .face::before { content: ''; position: absolute; inset: -10px; border-radius: 50%; background: radial-gradient(circle, rgba(244,141,36,.5), transparent 68%); filter: blur(10px); z-index: -1; }
    .podium { flex-direction: column; align-items: center; row-gap: 30px; }
    .prow { display: flex; justify-content: center; align-items: flex-end; gap: clamp(18px, 3vw, 48px); flex-wrap: wrap; }
    .pbreak { flex-basis: 100%; height: 0; }
    .pod.pn { width: clamp(130px, 13vw, 190px); }
    .pod.pn .face { width: clamp(72px, 6.4vw, 96px); height: clamp(72px, 6.4vw, 96px); }
    .pod.pn .w { font-size: clamp(26px, 2.4vw, 38px); }
    .pod.pn .nm { font-size: 15px; }
    .pod .nm { font-size: 16px; font-weight: 700; line-height: 1.3; margin-bottom: 8px; unicode-bidi: plaintext; }
    .pod.p1 .nm { font-size: 19px; }
    .pod .w { font-size: clamp(32px, 3vw, 48px); font-weight: 800; line-height: 1; letter-spacing: -.03em; }
    .pod.p1 .w { font-size: clamp(42px, 4vw, 64px); background: linear-gradient(180deg, #fff, #ffd9a1); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .pod .pc { margin-top: 10px; font-size: clamp(22px, 2vw, 30px); font-weight: 800; color: #ffc88a; letter-spacing: -.01em; }

    .av { width: 100%; height: 100%; border-radius: 50%; overflow: hidden; display: grid; place-items: center; font-weight: 800; color: #2b1500; background: linear-gradient(145deg, #ffd08a, var(--orange)); border: 2px solid rgba(255,255,255,.35); }
    .av img { width: 100%; height: 100%; object-fit: cover; object-position: center top; display: block; }
    .win .av, .p1 .av, .row.win .av, .row.lead .av { border-color: var(--orange); }

    .rows { display: grid; gap: 6px; }
    .row { display: grid; grid-template-columns: 34px 80px minmax(160px, 300px) 1fr 250px; align-items: center; gap: 16px; padding: 8px 16px; border-radius: 16px; background: rgba(255,255,255,.045); border: 1px solid transparent; transition: border-color .5s, background .5s; }
    .row:hover { background: rgba(255,255,255,.09); }
    .row.win, .row.lead { background: rgba(244,141,36,.1); border-color: rgba(244,141,36,.38); }
    .rank { text-align: center; font-weight: 800; color: var(--faint); font-size: 16px; }
    .row.win .rank, .row.lead .rank { color: #ffc88a; }
    .row .face { width: 80px; height: 80px; }
    .row .av { font-size: 30px; }
    .row .nm { font-size: 17px; font-weight: 600; line-height: 1.3; text-align: left; unicode-bidi: plaintext; }
    .row.win .nm, .row.lead .nm { font-weight: 800; }
    .bar { height: 12px; border-radius: 99px; background: rgba(255,255,255,.09); overflow: hidden; }
    .bar i { display: block; height: 100%; width: 0; border-radius: 99px; background: linear-gradient(90deg, var(--blue), var(--sky)); transition: width 1.2s cubic-bezier(.2,.8,.2,1); min-width: 4px; position: relative; overflow: hidden; }
    .row.win .bar i, .row.lead .bar i { background: linear-gradient(90deg, #f48d24, #ffb25c); }
    .bar i::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, rgba(255,255,255,.45) 50%, transparent 70%); transform: translateX(-100%); animation: sweep 3.2s ease-in-out infinite; }
    @keyframes sweep { 60%, 100% { transform: translateX(100%); } }
    .fig { text-align: end; white-space: nowrap; color: #ffc88a; font-size: 24px; font-weight: 800; }
    .fig b { color: var(--text); font-size: 24px; font-weight: 800; margin-inline-end: 22px; letter-spacing: -.02em; }
    .cut { display: flex; align-items: center; gap: 14px; margin: 8px 0; color: #ffc88a; font-size: 15px; font-weight: 700; }
    .podhead { align-self: stretch; display: flex; align-items: center; gap: 14px; color: #ffc88a; font: 800 clamp(18px, 1.5vw, 24px) 'Tajawal', 'Inter', sans-serif; }
    .podhead::before, .podhead::after { content: ''; flex: 1; height: 1px; background: linear-gradient(90deg, transparent, rgba(244,141,36,.7), transparent); }
    .cut::before, .cut::after { content: ''; flex: 1; height: 1px; background: linear-gradient(90deg, transparent, rgba(244,141,36,.7), transparent); }
    .wait { text-align: center; color: var(--muted); padding: 22px 0 6px; font-size: 15px; }
    .empty { text-align: center; color: var(--muted); padding: 90px 0; font-size: 16px; }
    .empty b { display: block; font-size: 24px; color: var(--text); margin-bottom: 8px; }
    /* no poll is ticked "Show on results page" (owner 2026-11-28): one big line, centred under the cards */
    .notyet { margin-top: clamp(40px, 8vh, 110px); text-align: center; direction: rtl; font: 800 clamp(32px, 3.4vw, 56px) 'Tajawal', 'Inter', sans-serif; color: #ffc88a; }

    /* ---------- "choose a poll" cards ---------- */
    .pcards { display: flex; flex-wrap: wrap; justify-content: center; gap: clamp(16px, 1.6vw, 28px); }
    .pcard { width: min(100%, 400px); text-align: center; align-items: center; cursor: pointer; color: var(--text); font-family: inherit; padding: 22px 24px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--line); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); box-shadow: 0 24px 60px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.06); transition: transform .2s, border-color .2s, background .2s; display: flex; flex-direction: column; gap: 16px; }
    .pcard:hover { transform: translateY(-4px); border-color: rgba(244,141,36,.7); background: rgba(0,24,42,.26); }
    /* a poll not ticked "Show on results page": listed, dimmed, not clickable */
    .pcard:disabled, .pcard:disabled:hover { opacity: .38; filter: grayscale(1); cursor: default; transform: none; border-color: var(--line); background: var(--card); }
    .pcard:focus-visible { outline: 2px solid #fff; outline-offset: 3px; }
    .pcard .t { font-size: 22px; font-weight: 800; line-height: 1.25; unicode-bidi: plaintext; }
    .pcard .tags { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; }
    .pcard .tag { padding: 3px 11px; border-radius: 99px; font-size: 11.5px; font-weight: 700; letter-spacing: .04em; background: rgba(255,255,255,.08); border: 1px solid var(--line); color: var(--muted); }
    .pcard .tag.ok { color: var(--green); background: rgba(52,224,160,.1); border-color: rgba(52,224,160,.35); }
    .pcard .tag.or { color: #ffc88a; background: rgba(244,141,36,.14); border-color: rgba(244,141,36,.4); }
    .pcard .st { display: flex; justify-content: center; gap: 36px; width: 100%; text-align: center; }
    .pcard .st b { display: block; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
    .pcard .st span { font-size: 11px; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); font-weight: 700; }
    .pcard .go { margin-top: auto; color: #ffc88a; font-weight: 700; font-size: 14px; }
    .pick-title { font-size: clamp(26px, 2.4vw, 38px); font-weight: 800; margin: 18px 0 4px; text-align: center; }
    .pick-sub { color: var(--muted); margin-bottom: 28px; text-align: center; }

    /* ---------- interactive bits ---------- */
    .qtools { display: none !important; }
    .qtools-old { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 10px 0 6px; }
    .qsearch { flex: 0 1 280px; padding: 9px 14px; border-radius: 12px; background: var(--card-strong); border: 1px solid var(--line); color: var(--text); font: 500 14px 'Inter', 'Tajawal', sans-serif; }
    .qsearch::placeholder { color: var(--faint); }
    .tgl { cursor: pointer; padding: 9px 16px; border-radius: 12px; background: var(--card-strong); border: 1px solid var(--line); color: var(--muted); font: 700 13px 'Inter', sans-serif; transition: all .2s; }
    .tgl:hover { color: var(--text); }
    .tgl.on { background: var(--orange); border-color: var(--orange); color: #2b1500; }
    .row.fx { display: none; }
    .rows:hover .row:not(:hover) { opacity: .55; }
    .row:hover { transform: translateX(4px); }
    .elected { margin: 12px 0 8px; padding: 18px 20px; border-radius: 18px; background: rgba(244,141,36,.08); border: 1px solid rgba(244,141,36,.3); }
    .elected { display: none !important; }   /* owner 2026-11-28: the "Elected" strip is not wanted, the row of six says it */
    .elt-l { font-size: 12px; font-weight: 800; letter-spacing: .24em; text-transform: uppercase; color: #ffc88a; margin-bottom: 14px; text-align: center; }
    .elt-list { display: flex; flex-wrap: wrap; justify-content: center; gap: 14px 22px; }
    .elt { display: flex; align-items: center; gap: 12px; cursor: pointer; padding: 6px 14px 6px 6px; border-radius: 999px; background: rgba(255,255,255,.07); border: 1px solid var(--line); transition: background .2s, transform .2s; }
    .elt:hover { background: rgba(255,255,255,.14); transform: translateY(-2px); }
    .elt .face { width: 46px; height: 46px; flex: none; }
    .elt .nm { font-size: 15px; font-weight: 700; unicode-bidi: plaintext; }
    .elt.tie { border-style: dashed; color: #ffc88a; cursor: default; padding: 12px 18px; }
    .qnav { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
    .qnav button { cursor: pointer; padding: 8px 16px; border-radius: 999px; background: var(--card-strong); border: 1px solid var(--line); color: var(--muted); font: 700 13px 'Inter', 'Tajawal', sans-serif; max-width: 360px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; transition: all .2s; unicode-bidi: plaintext; }
    .qnav button:hover { background: var(--orange); border-color: var(--orange); color: #2b1500; }
    /* before the reveal only the summary (turnout, counters) is on screen; the candidates appear when it starts */
    body:not(.reveal) .qs, body:not(.reveal) .qnav { display: none !important; }
    body.reveal:not(.finished) .qtools, body.reveal:not(.finished) .qnav { display: none; }
    body.reveal .q:not(.done) .elected { display: none !important; }

    /* ---------- reveal mode (the presenter uncovers the results step by step) ---------- */
    .btn.go { background: var(--orange); border-color: var(--orange); color: #2b1500; font-weight: 800; box-shadow: 0 0 22px rgba(244,141,36,.45); }
    .btn.go:hover { background: #ffa443; }
    .rh { opacity: 0; transform: translateY(22px) scale(.97); pointer-events: none; }
    .row, .pod, .cut { transition: opacity .7s cubic-bezier(.2,.8,.2,1), transform .7s cubic-bezier(.2,.8,.2,1), border-color .5s, background .5s; }
    .pod.rh { transform: translateY(40px) scale(.8); animation: none; opacity: 0; }
    /* during the reveal the list starts empty at the last place and grows downward; nothing hidden takes space */
    body.reveal:not(.finished) .rows .rh { display: none; }
    body.reveal:not(.finished) .pod.rh { display: none; }
    body.reveal:not(.finished) .prow:not(:has(.pod:not(.rh))) { display: none; }
    body.reveal:not(.finished) .q:not(.podon) .podium { display: none; }
    /* a candidate flashes in a little bigger, above its place, then goes down into it at normal size */
    .row.pop, .pod.pop { position: relative; z-index: 3; animation: dropin 1.4s cubic-bezier(.35,.8,.3,1) backwards; }
    /* a list row stays raised while its bar fills from 0 and its number counts up, then goes down into its place */
    .row.pop { animation-name: dropin-row; animation-duration: 2.8s; }
    .pod.pop { animation-name: dropin-pod; }
    /* the photo grows more than its row while it flashes */
    .row.pop .face { position: relative; z-index: 2; animation: dropin-face 2.8s cubic-bezier(.35,.8,.3,1) backwards; }
    @keyframes dropin-row {
        0% { opacity: 0; transform: translateY(-44px) scale(1.06); }
        7% { opacity: 1; transform: translateY(-44px) scale(1.06); background-color: #1a6b99; box-shadow: 0 0 0 0 rgba(244,141,36,.9), 0 22px 44px rgba(0,0,0,.45); }
        74% { transform: translateY(-44px) scale(1.06); background-color: #1a6b99; box-shadow: 0 0 0 9px rgba(244,141,36,.45), 0 22px 44px rgba(0,0,0,.45); }
        100% { opacity: 1; transform: none; box-shadow: 0 0 0 26px rgba(244,141,36,0), 0 0 0 rgba(0,0,0,0); }
    }
    @keyframes dropin-face {
        0% { transform: none; }
        7%, 74% { transform: scale(1.3); }
        100% { transform: none; }
    }
    @keyframes dropin {
        0% { opacity: 0; transform: translateY(-44px) scale(1.06); }
        15% { opacity: 1; transform: translateY(-44px) scale(1.06); background-color: #1a6b99; box-shadow: 0 0 0 0 rgba(244,141,36,.9), 0 22px 44px rgba(0,0,0,.45); }
        45% { transform: translateY(-44px) scale(1.06); background-color: #1a6b99; box-shadow: 0 0 0 9px rgba(244,141,36,.45), 0 22px 44px rgba(0,0,0,.45); }
        100% { opacity: 1; transform: none; box-shadow: 0 0 0 26px rgba(244,141,36,0), 0 0 0 rgba(0,0,0,0); }
    }
    @keyframes dropin-pod {
        0% { opacity: 0; transform: translateY(-44px) scale(1.18); }
        15%, 45% { opacity: 1; transform: translateY(-44px) scale(1.18); }
        100% { opacity: 1; transform: none; }
    }
    @keyframes pop { 0% { box-shadow: 0 0 0 0 rgba(244,141,36,.8); } 100% { box-shadow: 0 0 0 26px rgba(244,141,36,0); } }
    .ctl { position: fixed; z-index: 30; left: 50%; bottom: 22px; transform: translateX(-50%); display: none; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 999px; background: rgba(0,24,42,.72); border: 1px solid var(--line); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px); box-shadow: 0 18px 50px rgba(0,0,0,.45); }
    body.reveal .ctl { display: none !important; }
    .ctl .btn { padding: 10px 20px; border-radius: 999px; }
    .ctl .count { min-width: 64px; text-align: center; font-weight: 700; color: var(--muted); font-size: 13px; }
    .ctl .hint { color: var(--faint); font-size: 12px; padding: 0 8px; }
    .ctl .btn.on { background: rgba(52,224,160,.2); border-color: rgba(52,224,160,.5); color: var(--green); }
    body.reveal .picker { opacity: .35; pointer-events: none; }
    #fx { position: fixed; inset: 0; z-index: 40; pointer-events: none; }
    .spot { position: fixed; inset: 0; z-index: 50; display: none; align-items: center; justify-content: center; background: rgba(0,18,32,.72); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); cursor: pointer; }
    .spot.on { display: flex; animation: rise .35s ease both; }
    .spot .box { text-align: center; padding: 34px 48px; border-radius: 30px; background: var(--card-strong); border: 1px solid var(--line); box-shadow: 0 40px 90px rgba(0,0,0,.5); min-width: min(90vw, 460px); }
    .spot .face { width: 190px; height: 190px; margin: 0 auto 20px; position: relative; }
    .spot .face .av { border-width: 4px; border-color: var(--orange); font-size: 70px; }
    .spot .r { color: #ffc88a; letter-spacing: .26em; font-size: 12px; font-weight: 700; text-transform: uppercase; }
    .spot .n { font-size: clamp(26px, 3vw, 40px); font-weight: 800; margin: 8px 0 4px; unicode-bidi: plaintext; }
    .spot .qq { color: var(--muted); font-size: 14px; margin-bottom: 18px; unicode-bidi: plaintext; }
    .spot .big { font-size: 84px; }
    .spot .meta { color: var(--muted); margin-top: 10px; font-size: 15px; }
    .row, .pod { cursor: pointer; }
    .agetag { display: inline-block; margin-inline-start: 10px; padding: 2px 9px; border-radius: 99px; font-size: 11px; font-weight: 700; letter-spacing: .04em; color: #ffc88a; background: rgba(244,141,36,.16); border: 1px solid rgba(244,141,36,.4); vertical-align: middle; }
    .agetag.dim { color: var(--muted); background: rgba(255,255,255,.06); border-color: var(--line); }

    /* ---------- the winners in one row of six, 1st on the right (Arabic order) ---------- */
    .prow.six { direction: rtl; flex-wrap: nowrap; gap: clamp(10px, 1.2vw, 22px); }
    .prow.six .pod { direction: ltr; width: clamp(150px, 14vw, 230px); }
    .prow.six .pod .face { width: clamp(120px, 11vw, 180px); height: clamp(120px, 11vw, 180px); margin-bottom: 16px; }
    .prow.six .pod.p1 .face { width: clamp(140px, 13vw, 210px); height: clamp(140px, 13vw, 210px); }
    .prow.six .pod .av { border-width: 3px; border-color: var(--orange); font-size: 56px; }
    .prow.six .pod.p1 .av { border-width: 5px; box-shadow: 0 0 0 8px rgba(244,141,36,.28); }
    .prow.six .pod .badge { inset-inline-end: auto; left: 0; width: 46px; height: 46px; font-size: 20px; border: 3px solid var(--orange); color: #ffc88a; }
    .prow.six .pod.p1 .badge { background: var(--orange); color: #2b1500; }
    .prow.six .pod .nm { font-size: clamp(16px, 1.3vw, 21px); }
    .prow.six .pod .w { font-size: clamp(36px, 3.4vw, 58px); }
    .prow.six .pod .pc { font-size: clamp(20px, 1.8vw, 29px); margin-top: 6px; }
    /* during the reveal the six places first stand empty: a dashed circle with the place number */
    body.reveal:not(.finished) .q.seatson .prow.six { display: flex; animation: rise .7s cubic-bezier(.2,.8,.2,1) both; }
    body.reveal:not(.finished) .q.seatson .prow.six .pod.rh { display: block; opacity: 1; transform: none; pointer-events: none; }
    .prow.six .pod.rh .face { border: 3px dashed rgba(255,255,255,.28); border-radius: 50%; }
    .prow.six .pod.rh .face::before { display: none; }
    .prow.six .pod.rh .face::after { content: attr(data-rank); position: absolute; inset: 0; display: grid; place-items: center; font-size: clamp(40px, 4vw, 64px); font-weight: 800; color: rgba(255,255,255,.18); }
    .prow.six .pod.rh .face > *, .prow.six .pod.rh .nm, .prow.six .pod.rh .w, .prow.six .pod.rh .pc { visibility: hidden; }
    .pod.landed { animation: pop .9s cubic-bezier(.2,1.2,.3,1); }
    .prow.six .pod.wave { animation: wave .9s cubic-bezier(.3,.7,.3,1) both; }
    @keyframes wave { 0%, 100% { transform: none; } 45% { transform: translateY(-22px); } }
    .finalpill { padding: 10px 26px; border-radius: 99px; background: rgba(52,224,160,.14); border: 1px solid rgba(52,224,160,.5); color: var(--green); font: 800 clamp(18px, 1.6vw, 24px) 'Tajawal', 'Inter', sans-serif; animation: finalin .6s cubic-bezier(.2,1.4,.4,1) both; }
    @keyframes finalin { from { opacity: 0; transform: scale(.8); } }

    /* ---------- each of the six: a card in the middle (photo, place, name, score), then the photo flies into its seat ---------- */
    #bigWin { position: fixed; inset: 0; z-index: 35; display: none; align-items: center; justify-content: center; gap: clamp(28px, 4vw, 64px); direction: rtl; font-family: 'Tajawal', 'Inter', sans-serif; }
    #bigWin.on { display: flex; }
    #bigWin::before { content: ''; position: absolute; inset: 0; background: rgba(0,18,32,.88); animation: bwshade .4s ease backwards; transition: opacity .6s; }
    #bigWin.fly::before { opacity: 0; }
    @keyframes bwshade { from { opacity: 0; } }
    .bw-photo, .bw-txt { position: relative; opacity: 0; transform: scale(.92); transition: opacity .45s, transform .45s cubic-bezier(.2,1.2,.4,1); }
    #bigWin.in .bw-photo, #bigWin.in .bw-txt { opacity: 1; transform: none; }
    #bigWin.fly .bw-txt { opacity: 0; }
    .bw-photo { width: clamp(220px, 21vw, 330px); height: clamp(270px, 26vw, 400px); border-radius: 24px; overflow: hidden; border: 5px solid var(--orange); box-shadow: 0 0 0 8px rgba(244,141,36,.22), 0 30px 80px rgba(0,0,0,.6); background: linear-gradient(145deg, #ffd08a, var(--orange)); display: grid; place-items: center; color: #2b1500; font-size: 140px; font-weight: 800; }
    #bigWin.first .bw-photo { width: clamp(260px, 25vw, 390px); height: clamp(310px, 30vw, 470px); box-shadow: 0 0 0 10px rgba(244,141,36,.3), 0 0 90px 20px rgba(244,141,36,.45); }
    .bw-photo img { width: 100%; height: 100%; object-fit: cover; object-position: center top; display: block; }
    .bw-txt { min-width: min(40vw, 420px); }
    .bw-lbl { color: #ffc88a; font-size: clamp(20px, 1.8vw, 28px); font-weight: 800; }
    .bw-name { font-size: clamp(36px, 4vw, 64px); font-weight: 800; line-height: 1.2; margin: 8px 0 14px; unicode-bidi: plaintext; }
    .bw-w { font-family: 'Inter', sans-serif; font-size: clamp(64px, 7vw, 110px); font-weight: 800; line-height: 1; }
    .bw-pc { font-family: 'Inter', sans-serif; font-size: clamp(28px, 3vw, 44px); font-weight: 800; color: #ffc88a; margin-top: 8px; min-height: 1.2em; direction: ltr; text-align: right; }
    .bw-fly { position: fixed; z-index: 36; opacity: 1; transform: none; box-shadow: none; transition: left .9s cubic-bezier(.2,.8,.2,1), top .9s cubic-bezier(.2,.8,.2,1), width .9s cubic-bezier(.2,.8,.2,1), height .9s cubic-bezier(.2,.8,.2,1), border-radius .9s, border-width .9s; }
    /* the short wait before the first place */
    #pauseFirst { position: fixed; inset: 0; z-index: 34; display: grid; place-items: center; background: rgba(0,18,32,.88); opacity: 0; pointer-events: none; transition: opacity .6s; }
    #pauseFirst.on { opacity: 1; }
    #pauseFirst div { font: 800 clamp(56px, 7vw, 110px) 'Tajawal', 'Inter', sans-serif; color: #ffc88a; text-shadow: 0 0 50px rgba(244,141,36,.6); animation: breathe 1.6s ease-in-out infinite; }
    @keyframes breathe { 50% { transform: scale(1.06); } }

    /* Arabic labels: no letter spacing (it breaks the joined letters), Arabic font, right-to-left reading */
    .kicker, .live, .card h2, .kpi .l, .gauge .mid small, .pcard .st span, .pcard .tag, .spot .r, .elt-l { letter-spacing: 0; text-transform: none; }
    .btn, .live, .kicker, .ctl, .tgl, .qsearch, .topn, .pcard, .gauge .mid small, .kpi .l, .card h2 { font-family: 'Tajawal', 'Inter', sans-serif; }
    .kpi .s, .q-sub, .sub, .poll-head span, .wait, .pick-sub, .pick-title, .kicker, .kpi .l, .card h2 { unicode-bidi: plaintext; }

    @media (max-width: 1100px) {
        header { flex-wrap: wrap; } .hero, .kpis { grid-column: 1 / -1; } .kpis { grid-template-columns: 1fr; }
        .row { grid-template-columns: 28px 64px 1fr 160px; } .row .face { width: 64px; height: 64px; } .bar { grid-column: 2 / 5; grid-row: 2; }
        h1 { white-space: normal; }
    }
    @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
</style>
@endverbatim
</head>
<body>
<div id="stage">
<header>
    <div class="brand">
        <div class="mark"><img src="{{ url('council-board/fpm-logo.png') }}" alt=""></div>
        <div style="min-width:0">
            <h1 class="auto" id="title"></h1>
            <div class="sub" id="subtitle"></div>
        </div>
    </div>
    <div class="tools">
        <div class="live paused" id="live"><i></i><span id="liveText">النتائج</span></div>
        <div id="clock">--:--:--</div>
        <button class="btn" id="refreshBtn" type="button" style="display:none">تحديث</button>
        <button class="btn" id="changeBtn" type="button" style="display:none">تغيير الاستطلاع</button>
        <button class="btn go" id="revealBtn" type="button">بدء عرض النتائج</button>
        <button class="btn" id="fs" type="button">Full screen</button>
        <a class="btn" href="{{ $backUrl }}">Back</a>
    </div>
</header>

<main>
    <section class="card" id="pickerCard" style="display:none !important;">
        <div class="picker" id="picker">
            <span class="sub" style="margin:0 6px 0 0;">الاستطلاع</span>
            @foreach($polls->where('show_in_results', 1) as $p)
                <label class="chip">
                    <input type="radio" name="poll" value="{{ $p->id }}" @if(in_array($p->id, $chosen)) checked @endif>
                    <span><bdi>{{ $p->title }}</bdi></span>
                </label>
            @endforeach
            <span class="sp"></span>
            <label class="topn" title="اتركه فارغاً لاستخدام عدد الفائزين المحدد في الاستطلاع">عدد الفائزين المعروض <input type="number" id="top" min="0" value="{{ $top ?: '' }}" placeholder="تلقائي"></label>
        </div>
    </section>

    <div id="chooser">
        <div class="pcards">
            @foreach($polls as $p)
                @php $closed = $p->closes_at && \Carbon\Carbon::parse($p->closes_at)->isPast(); @endphp
                <button type="button" class="pcard" data-id="{{ $p->id }}" @if(!$p->show_in_results) disabled @endif>
                    <div class="t">{{ $p->title }}</div>
                    <div class="tags">
                        @if($closed)<span class="tag">مغلق</span>@endif
                        @if($p->winners)<span class="tag or">{{ $p->winners == 1 ? 'فائز واحد' : $p->winners . ' فائزين' }}</span>@endif
                    </div>
                    <div class="st">
                        <div><b>{{ $p->electors }}</b><span>الناخبون</span></div>
                        <div><b>{{ $p->question_count }}</b><span>الأسئلة</span></div>
                    </div>
                    @if($p->show_in_results)<div class="go">فتح النتائج &larr;</div>@endif
                </button>
            @endforeach
        </div>
        @if($polls->where('show_in_results', 1)->isEmpty())
            <div class="notyet">النتائج غير مفعّلة</div>
        @endif
    </div>

    <div id="stages"></div>
</main>
</div>

<canvas id="fx"></canvas>
<div class="spot" id="spot"><div class="box" id="spotBox"></div></div>
<div id="bigWin"></div>
<div id="pauseFirst"><div>المركز الأول</div></div>
<div class="ctl" id="ctl">
    <button class="btn" id="ctlReset" type="button" title="البدء من جديد">إعادة</button>
    <button class="btn go" id="ctlNext" type="button">التالي &larr;</button>
    <button class="btn" id="ctlAuto" type="button">تلقائي</button>
    <span class="count" id="ctlCount"></span>
    <span class="hint">مسافة / &rarr; التالي &middot; Esc للخروج</span>
    <button class="btn" id="ctlExit" type="button">خروج</button>
</div>

<script>
(function () {
    var cfg = {
        initial: {!! json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        dataUrl: {!! json_encode($dataUrl) !!},
        every: 5000
    };
    var stages = document.getElementById('stages'), chooser = document.getElementById('chooser'), pickerCard = document.getElementById('pickerCard');
    var liveBtn = document.getElementById('live'), liveText = document.getElementById('liveText');
    var topInput = document.getElementById('top'), titleEl = document.getElementById('title'), subEl = document.getElementById('subtitle');
    var live = false, timer = null, reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var CIRC = 2 * Math.PI * 100;   // ring radius 100 in a 240 box

    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
    function fmt(n) { return Number(n).toLocaleString('en-US'); }

    function count(node, to, ms) {
        ms = ms || 900;
        to = Number(to) || 0;
        var from = Number(node.getAttribute('data-v')); if (isNaN(from)) from = 0;
        node.setAttribute('data-v', to);
        if (reduce || from === to) { node.textContent = fmt(to); return; }
        var t0 = null;
        function step(ts) {
            if (t0 === null) t0 = ts;
            var k = Math.min(1, (ts - t0) / ms), e = 1 - Math.pow(1 - k, 3);
            node.textContent = fmt(Math.round(from + (to - from) * e));
            if (k < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    function avatar(name, photo) {
        var wrap = el('div', 'av'), initial = (name || '?').trim().charAt(0);
        if (photo) {
            var img = new Image(); img.alt = ''; img.loading = 'lazy';
            img.onerror = function () { wrap.textContent = initial; img.remove(); };
            img.src = photo; wrap.appendChild(img);
        } else { wrap.textContent = initial; }
        return wrap;
    }
    function isWin(r, top) { return top ? (r.rank <= top && r.weight > 0) : false; }
    function isLead(r, top, cast) { return !top && cast > 0 && r.rank === 1; }

    // The winners' podium: with a number of winners set it holds ALL of them (first row = 2nd, 1st, 3rd as a
    // podium, the rest below); without one it is the top three.
    function podiumRows(q, top) {
        var rows = top ? q.rows.filter(function (r) { return isWin(r, top); }) : q.rows.filter(function (r) { return r.weight > 0; }).slice(0, 3);
        return rows.slice(0, 12);
    }
    function renderPodium(box, q, top) {
        var rows = podiumRows(q, top);
        var sig = rows.map(function (r) { return r.id + ':' + r.weight; }).join('|') + '#' + top + '#' + q.text;
        if (box.getAttribute('data-sig') === sig) return;
        box.setAttribute('data-sig', sig); box.textContent = '';
        function make(r, i) {
            var pod = el('div', 'pod ' + (i < 3 ? 'p' + (i + 1) : 'pn') + (isWin(r, top) ? ' win' : '')); pod.setAttribute('data-id', r.id); pod.setAttribute('data-pos', i);
            var face = el('div', 'face'); face.setAttribute('data-rank', r.rank); face.appendChild(avatar(r.name, r.photo)); face.appendChild(el('div', 'badge', r.rank));
            pod.appendChild(face); pod.appendChild(el('div', 'nm', r.name));
            var w = el('div', 'w'); count(w, r.weight); pod.appendChild(w);
            pod.appendChild(el('div', 'pc', r.pct + '%'));
            return pod;
        }
        box.appendChild(el('div', 'podhead', top ? cutText(top) + ' في ' + q.text : q.text));   // "الفائزون الستة في المجلس السياسي" above the winners (owner 2026-11-28)
        // rows of six, 1st on the right (Arabic order); a 7th-12th winner would get a second row
        for (var i = 0; i < rows.length; i += 6) {
            var pr = el('div', 'prow six');
            rows.slice(i, i + 6).forEach(function (r, j) { pr.appendChild(make(r, i + j)); });
            box.appendChild(pr);
        }
    }
    function cutText(top) { return top === 6 ? 'الفائزون الستة' : 'الفائزون · ' + top; }

    function renderRows(list, q, top) {
        var max = 1; q.rows.forEach(function (r) { if (r.weight > max) max = r.weight; });
        var existing = {}; Array.prototype.forEach.call(list.querySelectorAll('.row'), function (n) { existing[n.getAttribute('data-id')] = n; });
        var before = {}; Object.keys(existing).forEach(function (k) { before[k] = existing[k].getBoundingClientRect().top; });
        Array.prototype.forEach.call(list.querySelectorAll('.cut'), function (n) { n.remove(); });
        var seen = {};
        // the people already shown in the top circles are NOT repeated in the list (only once there are votes: until then there is no podium)
        var inPodium = {}; if (q.cast_weight > 0) podiumRows(q, top).forEach(function (r) { inPodium[r.id] = true; });
        q.rows.forEach(function (r, idx) {
            if (inPodium[r.id]) return;   // the winners' title sits above their row of photos, not here
            var node = existing[r.id], fresh = !node;
            if (fresh) {
                node = el('div', 'row'); node.setAttribute('data-id', r.id);
                node.appendChild(el('div', 'rank'));
                var face = el('div', 'face'); face.appendChild(avatar(r.name, r.photo)); node.appendChild(face);
                node.appendChild(el('div', 'nm'));
                var bar = el('div', 'bar'); bar.appendChild(el('i')); node.appendChild(bar);
                var fig = el('div', 'fig'); fig.appendChild(el('b')); fig.appendChild(el('span')); node.appendChild(fig);
            }
            seen[r.id] = true;
            node.className = 'row' + (isWin(r, top) ? ' win' : '') + (isLead(r, top, q.cast_weight) ? ' lead' : '');
            node.children[0].textContent = r.rank;
            node.children[2].textContent = r.name;
            if (r.won_by_age) node.children[2].appendChild(el('span', 'agetag', 'الأكبر سناً – يفوز بالتعادل'));
            else if (r.tied_with_older) node.children[2].appendChild(el('span', 'agetag dim', 'تعادل – الأكبر سناً أولاً'));
            count(node.querySelector('.fig b'), r.weight);
            node.querySelector('.fig span').textContent = r.pct + '%';
            node.title = r.name + ' — الوزن ' + r.weight + '، ' + r.pct + '% من الأوزان';
            list.appendChild(node);
            var w = (r.weight * 100 / max) + '%', bi = node.querySelector('.bar i');
            if (fresh) { requestAnimationFrame(function () { requestAnimationFrame(function () { bi.style.width = w; }); }); } else { bi.style.width = w; }
            var next = q.rows[idx + 1];
            if (top && r.rank <= top && next && next.rank > top) { list.appendChild(el('div', 'cut', cutText(top))); }
        });
        Object.keys(existing).forEach(function (k) { if (!seen[k]) existing[k].remove(); });
        if (!reduce) {
            Object.keys(before).forEach(function (k) {
                var n = list.querySelector('.row[data-id="' + k + '"]'); if (!n) return;
                var dy = before[k] - n.getBoundingClientRect().top;
                if (Math.abs(dy) > 1) {
                    n.style.transition = 'none'; n.style.transform = 'translateY(' + dy + 'px)';
                    requestAnimationFrame(function () { requestAnimationFrame(function () { n.style.transition = 'transform .7s cubic-bezier(.2,.8,.2,1), border-color .5s, background .5s'; n.style.transform = ''; }); });
                }
            });
        }
    }

    // "Elected" strip: who holds the seats (only when the poll has a number of winners)
    function renderElected(box, q, top) {
        var win = q.rows.filter(function (r) { return isWin(r, top); });
        if (!top || !win.length || q.cast_weight <= 0) { box.style.display = 'none'; return; }
        box.style.display = ''; box.textContent = '';
        box.appendChild(el('div', 'elt-l', 'الفائزون \u00b7 ' + (top === 1 ? 'مقعد واحد' : top + ' مقاعد')));
        var list = el('div', 'elt-list');
        win.forEach(function (r) {
            var it = el('div', 'elt'); it.setAttribute('data-id', r.id);
            var f = el('div', 'face'); f.appendChild(avatar(r.name, r.photo)); it.appendChild(f); it.appendChild(el('div', 'nm', r.name));
            list.appendChild(it);
        });
        if (q.tie_at_cutoff) list.appendChild(el('div', 'elt tie', 'تعادل على المقعد الأخير \u2013 يلزم اتخاذ قرار'));
        box.appendChild(list);
    }
    // search box + "Winners only" toggle of one question
    function applyFilter(node) {
        var term = node.querySelector('.qsearch').value.trim().toLowerCase();
        var only = node.querySelector('.tgl').classList.contains('on');
        Array.prototype.forEach.call(node.querySelectorAll('.row'), function (row) {
            var hide = (term && row.querySelector('.nm').textContent.toLowerCase().indexOf(term) < 0) || (only && !row.classList.contains('win') && !row.classList.contains('lead'));
            row.classList.toggle('fx', !!hide);
        });
        Array.prototype.forEach.call(node.querySelectorAll('.cut'), function (c) { c.style.display = (term || only) ? 'none' : ''; });
    }

    function renderQuestion(wrap, q, top) {
        var node = wrap.querySelector('[data-q="' + q.id + '"]');
        if (!node) {
            node = el('section', 'card q'); node.setAttribute('data-q', q.id);
            node.appendChild(el('div', 'q-title')); node.appendChild(el('div', 'q-sub'));
            node.appendChild(el('div', 'elected'));
            var tools = el('div', 'qtools');
            var inp = el('input', 'qsearch'); inp.type = 'search'; inp.placeholder = 'ابحث عن مرشح\u2026';
            var tg = el('button', 'tgl', 'الفائزون فقط'); tg.type = 'button'; tg.style.display = 'none';
            inp.addEventListener('input', function () { applyFilter(node); });
            tg.addEventListener('click', function () { tg.classList.toggle('on'); applyFilter(node); });
            tools.appendChild(inp); tools.appendChild(tg); node.appendChild(tools);
            node.appendChild(el('div', 'podium')); node.appendChild(el('div', 'rows')); node.appendChild(el('div', 'wait'));
            wrap.appendChild(node);
        }
        node.querySelector('.q-title').textContent = q.text;
        node.querySelector('.q-title').style.display = q.cast_weight > 0 ? 'none' : '';   // with votes the name sits above the winners instead
        var sub = node.querySelector('.q-sub');
        sub.textContent = '';
        if (q.tie_at_cutoff) sub.appendChild(el('span', 'tie', 'تعادل عند حد الفوز – يلزم اتخاذ قرار'));
        var pod = node.querySelector('.podium');
        if (q.cast_weight > 0) { renderPodium(pod, q, top); pod.style.display = ''; } else { pod.style.display = 'none'; }
        renderRows(node.querySelector('.rows'), q, top);
        renderElected(node.querySelector('.elected'), q, top);
        applyFilter(node);
        node.querySelector('.wait').textContent = q.cast_weight > 0 ? '' : 'بانتظار أول صوت…';
    }

    function turnoutText(v) { return String(v).replace(/\.0$/, ''); }
    function setRing(sec, turnout) {
        var off = CIRC * (1 - Math.min(100, turnout) / 100);
        Array.prototype.forEach.call(sec.querySelectorAll('.arc'), function (a) { a.style.strokeDashoffset = off; });
        sec.querySelector('[data-f="turnout"]').textContent = turnoutText(turnout);
    }
    function animateRing(sec) {
        var target = Math.min(100, Number(sec.__turnout) || 0);
        var arcs = sec.querySelectorAll('.arc'), num = sec.querySelector('[data-f="turnout"]');
        if (reduce) { setRing(sec, target); return; }
        Array.prototype.forEach.call(arcs, function (a) { a.style.transition = 'none'; a.style.strokeDashoffset = CIRC; });
        num.textContent = '0';
        void sec.offsetWidth;   // let the empty ring paint first, so the sweep is visible
        var ms = 4500, t0 = null, offFinal = CIRC * (1 - target / 100);
        function step(ts) {
            if (t0 === null) t0 = ts;
            var k = Math.min(1, (ts - t0) / ms), e = 1 - Math.pow(1 - k, 3);
            Array.prototype.forEach.call(arcs, function (a) { a.style.strokeDashoffset = CIRC - (CIRC - offFinal) * e; });
            num.textContent = k < 1 ? (Math.round(target * e * 10) / 10).toFixed(1) : turnoutText(target);
            if (k < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    // little visuals under the three figures; each lights up piece by piece, click one to watch it again
    function lightUp(items, n, total) {
        items.forEach(function (it, i) { it.classList.remove('on'); });
        items.forEach(function (it, i) {
            if (i >= n) return;
            if (reduce) { it.classList.add('on'); return; }
            setTimeout(function () { it.classList.add('on'); }, 150 + (3300 * i) / Math.max(1, n));
        });
    }
    function buildViz(sec, p, animate) {
        var vv = sec.querySelector('[data-v="voted"]'), vw = sec.querySelector('[data-v="weight"]'), vq = sec.querySelector('[data-v="qs"]');
        // people: one dot per allowed voter (grouped when there are many); lit = voted
        var per = Math.max(1, Math.ceil(p.electors / 120)), N = Math.max(1, Math.ceil(p.electors / per));
        var lit = Math.round((p.voters / Math.max(1, p.electors)) * N);
        vv.textContent = ''; var dots = el('div', 'dots'), di = [];
        for (var i = 0; i < N; i++) { var d = el('i'); d.title = i < lit ? 'صوّت' : 'لم يصوّت بعد'; dots.appendChild(d); di.push(d); }
        vv.appendChild(dots); vv.onclick = function () { lightUp(di, lit); };
        // weight: a rising bar meter filled to the share of weight that voted
        var share = p.total_weight > 0 ? p.voted_weight / p.total_weight : 0, B = 24, bl = Math.round(share * B), bi = [];
        vw.textContent = ''; var bars = el('div', 'bars');
        for (var j = 0; j < B; j++) { var b = el('i'); b.style.height = (28 + 72 * j / (B - 1)) + '%'; b.title = Math.round(share * 1000) / 10 + '% من الأوزان صوّتت'; bars.appendChild(b); bi.push(b); }
        vw.appendChild(bars); vw.onclick = function () { lightUp(bi, bl); };
        // questions: one chip per question
        vq.textContent = ''; var chips = el('div', 'chips'), ci = [];
        p.questions.forEach(function (q, n) { var c = el('div', 'chip'); c.appendChild(el('b', null, String(n + 1))); c.appendChild(el('span', null, q.text)); c.title = q.text; chips.appendChild(c); ci.push(c); });
        vq.appendChild(chips); vq.onclick = function () { lightUp(ci, ci.length); };
        if (animate) { lightUp(di, lit); lightUp(bi, bl); lightUp(ci, ci.length); }
        else { di.slice(0, lit).concat(bi.slice(0, bl), ci).forEach(function (n) { n.classList.add('on'); }); }
    }

    // "أُغلق 2026-12-01 10:00 · 6 فائزين"
    function pollMeta(p) {
        // owner 2026-11-28: no "published" word here
        return [p.closes_at ? (p.closed ? 'أُغلق ' : 'يُغلق ') + p.closes_at : '', p.top ? (p.top === 1 ? 'فائز واحد' : p.top + ' فائزين') : ''].filter(Boolean).join(' · ');
    }
    function renderPoll(p, top, showHead) {
        var sec = stages.querySelector('[data-poll="' + p.id + '"]');
        var isNew = !sec;
        if (!sec) {
            sec = el('div', 'poll'); sec.setAttribute('data-poll', p.id);
            var head = el('div', 'poll-head'); head.appendChild(el('h3', 'auto')); head.appendChild(el('span')); sec.appendChild(head);
            var hero = el('section', 'card hero');
            hero.innerHTML = '<h2 style="align-self:stretch">نسبة المشاركة</h2><div class="gauge"><svg viewBox="0 0 240 240" aria-hidden="true"><g transform="rotate(-90 120 120)">' +
                '<circle class="track" cx="120" cy="120" r="100"/><circle class="arc glow" cx="120" cy="120" r="100" stroke-dasharray="' + CIRC + '" stroke-dashoffset="' + CIRC + '"/>' +
                '<circle class="arc main" cx="120" cy="120" r="100" stroke-dasharray="' + CIRC + '" stroke-dashoffset="' + CIRC + '"/></g></svg>' +
                '<div class="mid"><div><div class="big" data-f="turnout">0</div><small>% مشاركة</small></div></div></div>';
            sec.appendChild(hero);
            var k = el('div', 'kpis');
            [['voted', 'المقترعون', '--blue'], ['weight', 'الأوزان المقترعة', '--orange'], ['qs', 'الأسئلة', '--sky']].forEach(function (s) {
                var c = el('div', 'kpi'); c.style.setProperty('--accent', 'var(' + s[2] + ')');
                c.appendChild(el('div', 'l', s[1])); var n = el('div', 'n'); n.setAttribute('data-f', s[0]); c.appendChild(n);
                var sm = el('div', 's'); sm.setAttribute('data-s', s[0]); c.appendChild(sm); var vz = el('div', 'viz'); vz.setAttribute('data-v', s[0]); c.appendChild(vz); k.appendChild(c);
            });
            sec.appendChild(k); sec.appendChild(el('div', 'qs')); sec.lastChild.style.cssText = 'grid-column:1/-1;display:grid;gap:clamp(14px,1.3vw,22px)';
            stages.appendChild(sec);
        }
        sec.querySelector('.poll-head h3').textContent = p.title;
        sec.querySelector('.poll-head span').textContent = pollMeta(p);
        sec.querySelector('.poll-head').style.display = showHead ? '' : 'none';
        sec.__turnout = p.turnout;
        if (isNew) {
            // the ring sweeps from 0 up to the turnout while the number counts; click the ring to watch it again
            animateRing(sec);
            sec.querySelector('.gauge').addEventListener('click', function () { animateRing(sec); });
        } else {
            setRing(sec, p.turnout);
        }
        buildViz(sec, p, isNew);
        count(sec.querySelector('[data-f="voted"]'), p.voters, 3500);
        count(sec.querySelector('[data-f="weight"]'), p.voted_weight, 3500);
        count(sec.querySelector('[data-f="qs"]'), p.questions.length, 3500);
        sec.querySelector('[data-s="voted"]').textContent = 'من أصل ' + fmt(p.electors) + ' مسموح لهم';
        sec.querySelector('[data-s="weight"]').textContent = 'من أصل ' + fmt(p.total_weight) + ' مجموع الأوزان';
        sec.querySelector('[data-s="qs"]').textContent = '';
        var wrap = sec.querySelector('.qs');
        var nav = sec.querySelector('.qnav'); if (nav) nav.remove();
        if (p.questions.length > 1) {
            nav = el('div', 'qnav');
            p.questions.forEach(function (q) { var b = el('button', null, q.text); b.type = 'button'; b.addEventListener('click', function () { var t = wrap.querySelector('[data-q="' + q.id + '"]'); if (t) t.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' }); }); nav.appendChild(b); });
            sec.insertBefore(nav, wrap);
        }
        p.questions.forEach(function (q) { renderQuestion(wrap, q, top); });
        var keep = p.questions.map(function (q) { return String(q.id); });
        Array.prototype.forEach.call(wrap.querySelectorAll('[data-q]'), function (n) { if (keep.indexOf(n.getAttribute('data-q')) < 0) n.remove(); });
    }

    var autoStartT = null, autoArmed = false;
    var info = {}, lastData = null;   // option id => what the spotlight shows
    function render(data) {
        lastData = data;
        data.polls.forEach(function (p) { p.questions.forEach(function (q) { q.rows.forEach(function (r) { info[r.id] = { r: r, q: q.text }; }); }); });
        var ids = data.polls.map(function (p) { return String(p.id); });
        Array.prototype.forEach.call(stages.querySelectorAll('[data-poll]'), function (n) { if (ids.indexOf(n.getAttribute('data-poll')) < 0) n.remove(); });
        data.polls.forEach(function (p) { renderPoll(p, p.top, data.polls.length > 1); });
        data.polls.forEach(function (p) { stages.appendChild(stages.querySelector('[data-poll="' + p.id + '"]')); });
        chooser.style.display = data.polls.length ? 'none' : '';
        // the summary counters take ~4.5 s; 3 s after they finish the reveal starts by itself (once per opened poll)
        if (!data.polls.length) { autoArmed = false; clearTimeout(autoStartT); }
        else if (!autoArmed && !revealing) { autoArmed = true; clearTimeout(autoStartT); autoStartT = setTimeout(startReveal, 7500); }
        var open = data.polls.length > 0;
        document.getElementById('revealBtn').style.display = (open && !revealing) ? '' : 'none';
        document.getElementById('changeBtn').style.display = 'none';   // owner 2026-11-28: not wanted
        document.getElementById('refreshBtn').style.display = 'none';   // owner 2026-11-28: not wanted
        titleEl.textContent = data.polls.length === 1 ? data.polls[0].title : (data.polls.length ? data.polls.length + ' استطلاعات' : '');
        subEl.textContent = data.polls.length === 1 ? pollMeta(data.polls[0]) : (data.polls.length ? 'النتائج جنباً إلى جنب' : '');
    }

    function chosen() { return Array.prototype.map.call(document.querySelectorAll('#picker input[name=poll]:checked'), function (c) { return c.value; }); }
    function query() { var q = chosen().map(function (v) { return 'polls[]=' + encodeURIComponent(v); }); var t = parseInt(topInput.value, 10); if (t > 0) q.push('top=' + t); return q.join('&'); }
    function setUrl() { history.replaceState(null, '', location.pathname + (query() ? '?' + query() : '')); }

    function refresh() {
        if (!chosen().length) { render({ polls: [], top: 0 }); return Promise.resolve(); }
        return fetch(cfg.dataUrl + '?' + query(), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { liveBtn.classList.remove('lost'); liveText.textContent = 'النتائج'; render(d); })
            .catch(function () { liveBtn.classList.add('lost'); liveText.textContent = 'تعذّر التحميل'; });
    }
    // The voting is over when these results are shown, so nothing refreshes by itself (use Refresh to re-read).
    function schedule() {}

    document.getElementById('picker').addEventListener('change', function (e) { if (e.target === topInput) return; setUrl(); refresh(); });
    // a card in the "choose a poll" step opens that poll
    document.getElementById('chooser').addEventListener('click', function (e) {
        var c = e.target.closest('.pcard'); if (!c) return;
        var r = document.querySelector('#picker input[name=poll][value="' + c.getAttribute('data-id') + '"]');
        if (r) { r.checked = true; setUrl(); refresh(); }
    });
    var tt; topInput.addEventListener('input', function () { clearTimeout(tt); tt = setTimeout(function () { setUrl(); refresh(); }, 350); });
    document.getElementById('changeBtn').addEventListener('click', function () { location.href = location.pathname; });
    document.getElementById('refreshBtn').addEventListener('click', function () { refresh(); });
    function toggleFull() { if (document.fullscreenElement) document.exitFullscreen(); else document.documentElement.requestFullscreen && document.documentElement.requestFullscreen(); }
    document.getElementById('fs').addEventListener('click', toggleFull);
    document.addEventListener('keydown', function (e) { if ((e.key === 'f' || e.key === 'F') && !/INPUT|TEXTAREA/.test((e.target || {}).tagName || '')) toggleFull(); });
    function tick() { document.getElementById('clock').textContent = new Date().toLocaleTimeString('en-GB'); }
    tick(); setInterval(tick, 1000);

    /* ================= spotlight: click any candidate ================= */
    var spot = document.getElementById('spot'), spotBox = document.getElementById('spotBox');
    function openSpot(id) {
        var d = info[id]; if (!d) return;
        spotBox.textContent = '';
        var face = el('div', 'face'); face.appendChild(avatar(d.r.name, d.r.photo)); spotBox.appendChild(face);
        spotBox.appendChild(el('div', 'r', 'المركز ' + d.r.rank));
        spotBox.appendChild(el('div', 'n', d.r.name));
        spotBox.appendChild(el('div', 'qq', d.q));
        spotBox.appendChild(el('div', 'big', fmt(d.r.weight)));
        spot.classList.add('on');
    }
    spot.addEventListener('click', function () { spot.classList.remove('on'); });
    stages.addEventListener('click', function (e) {
        var n = e.target.closest('.row, .pod, .elt');
        if (n && !n.classList.contains('rh') && n.getAttribute('data-id')) openSpot(n.getAttribute('data-id'));
    });

    /* ================= confetti (no library) ================= */
    var fx = document.getElementById('fx'), ctx = fx.getContext('2d'), bits = [], raf = null;
    function confetti(x, y) {
        if (reduce) return;
        fx.width = innerWidth; fx.height = innerHeight;
        var cols = ['#f48d24', '#ffd08a', '#ffffff', '#5fbbe6', '#34e0a0'];
        for (var i = 0; i < 170; i++) {
            var a = Math.random() * Math.PI * 2, s = 5 + Math.random() * 11;
            bits.push({ x: x, y: y, vx: Math.cos(a) * s, vy: Math.sin(a) * s - 7, w: 6 + Math.random() * 7, h: 4 + Math.random() * 6, r: Math.random() * 6, vr: (Math.random() - .5) * .4, c: cols[i % cols.length], life: 1 });
        }
        if (!raf) raf = requestAnimationFrame(fall);
    }
    function fall() {
        ctx.clearRect(0, 0, fx.width, fx.height);
        bits = bits.filter(function (b) { return b.life > 0 && b.y < fx.height + 30; });
        bits.forEach(function (b) {
            b.vy += .32; b.vx *= .992; b.x += b.vx; b.y += b.vy; b.r += b.vr; b.life -= .0045;
            ctx.save(); ctx.globalAlpha = Math.max(0, b.life); ctx.translate(b.x, b.y); ctx.rotate(b.r); ctx.fillStyle = b.c; ctx.fillRect(-b.w / 2, -b.h / 2, b.w, b.h); ctx.restore();
        });
        raf = bits.length ? requestAnimationFrame(fall) : null;
        if (!raf) ctx.clearRect(0, 0, fx.width, fx.height);
    }

    /* ================= reveal mode ================= */
    var lastPodTop = -1, steps = [], at = 0, autoTimer = null, revealing = false;
    var ctl = { next: document.getElementById('ctlNext'), auto: document.getElementById('ctlAuto'), count: document.getElementById('ctlCount') };

    function prepare() {
        steps = []; at = 0; lastPodTop = -1;
        Array.prototype.forEach.call(stages.querySelectorAll('.q'), function (q) {
            q.classList.remove('podon');
            var rows = Array.prototype.slice.call(q.querySelectorAll('.row'));
            var pods = Array.prototype.slice.call(q.querySelectorAll('.pod')).sort(function (a, b) { return +b.getAttribute('data-pos') - +a.getAttribute('data-pos'); });
            var podIds = pods.map(function (p) { return p.getAttribute('data-id'); });
            rows.forEach(function (r) { r.classList.add('rh'); var bi = r.querySelector('.bar i'); r.setAttribute('data-w', bi.style.width); bi.style.width = '0'; var b = r.querySelector('.fig b'); r.setAttribute('data-final', b.getAttribute('data-v')); b.setAttribute('data-v', 0); b.textContent = '0'; });
            Array.prototype.forEach.call(q.querySelectorAll('.cut'), function (c) { c.classList.add('rh'); });
            pods.forEach(function (p) { p.classList.add('rh'); var w = p.querySelector('.w'); p.setAttribute('data-final', w.getAttribute('data-v')); w.setAttribute('data-v', 0); w.textContent = '0'; });
            steps.push({ q: q, kind: 'title' });
            // the winners first: the empty places, then 6th .. 2nd, a short wait, the 1st
            if (pods.length) steps.push({ q: q, kind: 'seats' });
            pods.forEach(function (p, i) {
                if (isBig(p)) photoOf(p);
                if (isBig(p) && +p.getAttribute('data-pos') === 0) steps.push({ q: q, kind: 'pause' });
                steps.push({ q: q, kind: 'pod', pod: p, row: q.querySelector('.row[data-id="' + p.getAttribute('data-id') + '"]'), last: i === pods.length - 1 });
            });
            // then everybody else, one row at a time from the 7th downwards
            rows.filter(function (r) { return podIds.indexOf(r.getAttribute('data-id')) < 0; }).forEach(function (r) { steps.push({ q: q, kind: 'row', row: r }); });
            steps[steps.length - 1].end = true;   // the question's last step shows "final results"
        });
        paintCount();
    }
    function showRow(r, ms) {
        if (!r) return;
        r.classList.remove('rh'); r.classList.add('pop');
        // while the row is still raised: the bar fills from 0 and the number counts up, both in ~1.7 s
        var bi = r.querySelector('.bar i'), b = r.querySelector('.fig b');
        bi.style.transition = 'width 1.7s cubic-bezier(.25,.8,.3,1)'; bi.style.width = '0';
        setTimeout(function () { bi.style.width = r.getAttribute('data-w'); count(b, r.getAttribute('data-final'), 1700); }, 200);
        var prev = r.previousElementSibling; // the cut-off line sits just above the first non-winner
        var next = r.nextElementSibling; if (next && next.classList.contains('cut')) next.classList.remove('rh');
        if (prev && prev.classList.contains('cut')) { prev.classList.remove('rh'); }   // the cut-off line above the first listed row
    }
    function paintCount() { ctl.count.textContent = at + ' / ' + steps.length; ctl.next.textContent = at >= steps.length ? 'انتهى' : 'التالي ←'; }
    /* ----- each of the first six winners: a card in the middle (photo, place, name, score counting up), then the
       photo flies down into the winner's seat in the row; 1st place gets a bigger card ----- */
    var BIG = 6, bigWin = document.getElementById('bigWin'), pauseFirst = document.getElementById('pauseFirst'), busy = false, photos = {};
    var ORD = { 1: 'الأول', 2: 'الثاني', 3: 'الثالث', 4: 'الرابع', 5: 'الخامس', 6: 'السادس' };
    var T = { shade: 350, show: 500, count: 1300, hold: 1500, countFirst: 1800, holdFirst: 2600, fly: 920 };
    function isBig(pod) { return !reduce && +pod.getAttribute('data-pos') < BIG; }
    function cardTime(first) { return T.shade + T.show + (first ? T.countFirst + T.holdFirst : T.count + T.hold) + 50 + T.fly; }
    // the candidate's photo, asked for early; null when there is none (or it does not arrive in 5 s)
    function photoOf(pod) {
        var id = pod.getAttribute('data-id');
        if (!photos[id]) {
            photos[id] = new Promise(function (done) {
                var src = info[id] && info[id].r.photo;
                if (!src) { done(null); return; }
                var im = new Image();
                im.onload = function () { done(im); };
                im.onerror = function () { done(null); };
                im.src = src;
                setTimeout(function () { done(null); }, 5000);
            });
        }
        return photos[id];
    }
    function place(node, left, top, w, h) { node.style.left = left + 'px'; node.style.top = top + 'px'; node.style.width = w + 'px'; node.style.height = h + 'px'; }
    function showBig(pod, done) {
        var r = info[pod.getAttribute('data-id')].r, first = +pod.getAttribute('data-pos') === 0, face = pod.querySelector('.face');
        busy = true;
        // bring the winner's seat into view first, so the photo can be seen landing on it
        var spotNow = pod.getBoundingClientRect();
        if (spotNow.top < 0 || spotNow.bottom > innerHeight) window.scrollBy(0, spotNow.top - Math.max(0, (innerHeight - spotNow.height) / 2));
        photoOf(pod).then(function (im) {
            var ph = el('div', 'bw-photo');
            if (im) { var copy = new Image(); copy.alt = ''; copy.src = im.src; ph.appendChild(copy); } else { ph.textContent = (r.name || '?').trim().charAt(0); }
            var tx = el('div', 'bw-txt');
            tx.appendChild(el('div', 'bw-lbl', 'المركز ' + (ORD[r.rank] || r.rank)));
            tx.appendChild(el('div', 'bw-name', r.name));
            var num = el('div', 'bw-w', '0'); tx.appendChild(num);
            var pc = el('div', 'bw-pc', ''); tx.appendChild(pc);
            bigWin.textContent = ''; bigWin.className = first ? 'first' : '';
            bigWin.appendChild(ph); bigWin.appendChild(tx); bigWin.classList.add('on');
            pauseFirst.classList.remove('on');
            setTimeout(function () {
                bigWin.classList.add('in');
                setTimeout(function () {
                    count(num, r.weight, first ? T.countFirst : T.count);
                    setTimeout(function () { pc.textContent = r.pct + '%'; setTimeout(fly, first ? T.holdFirst : T.hold); }, (first ? T.countFirst : T.count) + 50);
                }, T.show);
            }, T.shade);
            function fly() {
                var from = ph.getBoundingClientRect(), to = face.getBoundingClientRect();
                var c = ph.cloneNode(true); c.classList.add('bw-fly');
                place(c, from.left, from.top, from.width, from.height);
                document.body.appendChild(c);
                ph.style.visibility = 'hidden'; bigWin.classList.add('fly');
                c.getBoundingClientRect();
                place(c, to.left, to.top, to.width, to.height); c.style.borderRadius = '50%'; c.style.borderWidth = '3px';
                setTimeout(function () { land(c); }, T.fly);
            }
            function land(c) {
                var n = pod.querySelector('.w'); n.setAttribute('data-v', r.weight); n.textContent = fmt(r.weight);
                pod.classList.remove('rh'); pod.classList.add('landed');
                bigWin.className = ''; bigWin.textContent = ''; c.remove();
                busy = false; done();
            }
        });
    }
    // right after the 1st lands: the confetti falls and the six rise one after the other (6th to 1st)
    function celebrate(s) {
        setTimeout(function () {
            var b = s.pod.getBoundingClientRect(); confetti(b.left + b.width / 2, b.top + b.height / 3);
            confetti(0, innerHeight * .8); confetti(innerWidth, innerHeight * .8);
        }, 300);
        setTimeout(function () {
            var six = Array.prototype.filter.call(s.q.querySelectorAll('.prow.six .pod'), function (p) { return +p.getAttribute('data-pos') < BIG; }).reverse();
            six.forEach(function (p, i) { p.style.animationDelay = (i * 140) + 'ms'; p.classList.add('wave'); });
        }, 1400);
    }
    // after the question's last step: the "Elected" strip, the page goes back up to the winners and
    // "final results" appears above them
    function finishQuestion(q, wait) {
        setTimeout(function () {
            q.classList.add('done');
            q.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
            setTimeout(function () {
                var box = q.querySelector('.podium');
                if (box && !box.querySelector('.finalpill')) box.insertBefore(el('div', 'finalpill', '\u2713 النتائج النهائية'), box.querySelector('.prow'));
            }, 1100);
        }, wait);
    }
    // a new row at the bottom of the list: move the page just enough to keep it in view
    function keepInView(node) {
        var b = node.getBoundingClientRect();
        if (b.bottom > innerHeight - 20) window.scrollBy({ top: b.bottom - innerHeight + 40, behavior: reduce ? 'auto' : 'smooth' });
    }
    function finishAll() { if (at >= steps.length && !busy) document.body.classList.add('finished'); }

    // One step of the reveal. Returns how long (ms) the auto-play should wait before the next one.
    function next() {
        if (!revealing || at >= steps.length) { stopAuto(); return 0; }
        if (busy) return 400;   // a big picture is still on screen
        var s = steps[at++], delay = 2000;
        var target = s.kind === 'title' ? s.q : (s.pod || s.row);
        if (s.kind === 'pod') s.q.classList.add('podon');
        // rows just appear below the previous one; only move the page when the new item is off screen
        // no scrolling during the reveal: rows stack up where you are, the winners' tree opens at the end
        if (s.kind === 'title') delay = 2600;
        if (s.kind === 'row') {
            showRow(s.row, 1500); keepInView(s.row);
            delay = s.end ? 5000 : 3000;
            if (s.end) finishQuestion(s.q, 3000);
        }
        if (s.kind === 'seats') {
            s.q.classList.add('podon', 'seatson');
            var podium = s.q.querySelector('.podium');
            if (podium) { var pb = podium.getBoundingClientRect(); if (pb.top < 0 || pb.top > innerHeight * .6) window.scrollBy(0, pb.top - 20); }
            delay = 1400;
        }
        if (s.kind === 'pause') { pauseFirst.classList.add('on'); delay = 2400; }
        if (s.kind === 'pod' && isBig(s.pod)) {
            showBig(s.pod, function () { showRow(s.row, 1600); if (s.last) celebrate(s); if (s.end) finishQuestion(s.q, 2600); finishAll(); });
            delay = cardTime(+s.pod.getAttribute('data-pos') === 0) + (s.last ? 3200 : 900);
        } else if (s.kind === 'pod') {
            // a winner after the sixth: the number climbs from 0 slowly and the row fills in the list underneath
            s.pod.classList.remove('rh'); s.pod.classList.add('pop');
            count(s.pod.querySelector('.w'), s.pod.getAttribute('data-final'), 1600);
            showRow(s.row, 1600);
            delay = s.last ? 3600 : 3000;
            if (s.last) celebrate(s);
            if (s.end) finishQuestion(s.q, 2600);
        }
        paintCount();
        finishAll();
        return delay;
    }
    var autoOn = false, autoT = null;
    function stopAuto() { autoOn = false; clearTimeout(autoT); autoT = null; ctl.auto.classList.remove('on'); ctl.auto.textContent = 'تلقائي'; }
    function autoStep() {
        if (!autoOn) return;
        var d = next();
        if (!autoOn) return;
        if (at >= steps.length) { stopAuto(); return; }
        autoT = setTimeout(autoStep, d);
    }
    function toggleAuto() {
        if (autoOn) { stopAuto(); return; }
        autoOn = true; ctl.auto.classList.add('on'); ctl.auto.textContent = 'تلقائي \u2022 يعمل';
        autoStep();
    }
    function startReveal() {
        clearTimeout(autoStartT);
        if (revealing || !chosen().length) return;
        live = false; clearInterval(timer);
        refresh().then(function () {
            revealing = true; document.body.classList.add('reveal');
            liveBtn.classList.add('paused'); liveText.textContent = 'عرض النتائج';
            document.getElementById('revealBtn').style.display = 'none';
            window.scrollTo({ top: 0 });
            prepare();
            setTimeout(toggleAuto, 900);   // starts playing by itself; pause / Next stay available
        });
    }
    document.getElementById('revealBtn').addEventListener('click', startReveal);
    ctl.next.addEventListener('click', next);
    ctl.auto.addEventListener('click', toggleAuto);
    document.getElementById('ctlReset').addEventListener('click', function () { location.reload(); });
    document.getElementById('ctlExit').addEventListener('click', function () { location.reload(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { if (spot.classList.contains('on')) spot.classList.remove('on'); else if (revealing) location.reload(); return; }
        if (!revealing || /INPUT|TEXTAREA/.test((e.target || {}).tagName || '')) return;
        if (e.key === ' ' || e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); next(); }
    });

    render(cfg.initial);
    schedule();
})();
</script>
</body>
</html>
