<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>الحضور المباشر - {{ $meeting->title }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
@verbatim
<style>
    :root {
        /* the party logo's colours: blue #004E7C, orange #F48D24, with a warm off-white */
        --bg1: #004a76;
        --bg2: #004e7c;
        --card: rgba(0, 24, 42, .14);          /* panels are a touch darker than the page, never lighter: keeps the blue true */
        --card-strong: rgba(0, 24, 42, .24);
        --line: rgba(247, 245, 240, .2);
        --text: #f7f5f0;
        --muted: #b3c9d9;
        --orange: #f48d24;
        --gold: #f48d24;
        --blue: #1f86bd;
        --green: #34e0a0;
        --red: #ff7a7a;
        --radius: 22px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { min-height: 100%; }
    body {
        font-family: 'Inter', 'Tajawal', 'Segoe UI', system-ui, sans-serif;
        color: var(--text);
        background:
            radial-gradient(1200px 700px at 12% -10%, rgba(244, 141, 36, .06), transparent 60%),
            radial-gradient(1000px 800px at 105% 10%, rgba(0, 78, 124, .6), transparent 55%),
            linear-gradient(160deg, var(--bg2), var(--bg1) 70%);
        background-attachment: fixed;
        overflow-x: hidden;
    }
    /* fine dotted grid, like a control-room screen */
    body::before {
        content: ''; position: fixed; inset: 0; pointer-events: none; opacity: .5;
        background-image: radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px);
        background-size: 28px 28px;
        mask-image: radial-gradient(ellipse at center, #000 30%, transparent 80%);
    }
    bdi, .auto { unicode-bidi: plaintext; }
    .num { font-variant-numeric: tabular-nums; }

    /* ---------- header ---------- */
    header {
        position: relative; z-index: 2;
        display: flex; align-items: center; justify-content: space-between; gap: 24px;
        padding: clamp(14px, 1.6vw, 26px) clamp(18px, 2.4vw, 44px);
    }
    .brand { display: flex; align-items: center; gap: 18px; min-width: 0; }
    /* the party logo: blue square with the orange check, top left */
    .mark { flex: none; width: 76px; height: 76px; border-radius: 18px; overflow: hidden; background: #004e7c;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .4), 0 0 0 3px rgba(247, 245, 240, .55); }
    .mark img { display: block; width: 100%; height: 100%; transform: scale(1.35); }
    .kicker { font-size: 12px; font-weight: 600; letter-spacing: .32em; text-transform: uppercase; color: var(--gold); }
    h1 { font-size: clamp(22px, 2.4vw, 40px); font-weight: 800; line-height: 1.1; margin-top: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sub { color: var(--muted); font-size: 14px; margin-top: 4px; }
    .tools { display: flex; align-items: center; gap: 12px; flex: none; }
    .live {
        display: inline-flex; align-items: center; gap: 9px; padding: 9px 16px; border-radius: 999px;
        background: rgba(52, 224, 160, .12); border: 1px solid rgba(52, 224, 160, .35);
        font-size: 13px; font-weight: 700; letter-spacing: .14em; color: var(--green);
    }
    .live i { width: 9px; height: 9px; border-radius: 50%; background: var(--green); box-shadow: 0 0 0 0 rgba(52,224,160,.7); animation: ping 1.8s infinite; }
    .live.closed { background: rgba(255,255,255,.07); border-color: var(--line); color: var(--muted); }
    .live.closed i { background: var(--muted); animation: none; }
    .live.lost { background: rgba(255,122,122,.12); border-color: rgba(255,122,122,.4); color: var(--red); }
    .live.lost i { background: var(--red); }
    @keyframes ping { 0% { box-shadow: 0 0 0 0 rgba(52,224,160,.6); } 70% { box-shadow: 0 0 0 12px rgba(52,224,160,0); } 100% { box-shadow: 0 0 0 0 rgba(52,224,160,0); } }
    #clock { font-size: 22px; font-weight: 600; letter-spacing: .04em; min-width: 98px; text-align: right; }
    .btn {
        cursor: pointer; text-decoration: none; color: var(--text); font: 600 13px 'Inter', sans-serif;
        padding: 10px 16px; border-radius: 12px; background: var(--card-strong); border: 1px solid var(--line);
        transition: background .2s, transform .2s;
    }
    .btn:hover { background: rgba(255,255,255,.16); transform: translateY(-1px); }

    /* ---------- layout ---------- */
    main {
        position: relative; z-index: 1;
        display: grid; gap: clamp(14px, 1.3vw, 22px);
        grid-template-columns: repeat(12, 1fr);
        grid-template-rows: auto auto auto 1fr;
        padding: 0 clamp(18px, 2.4vw, 44px) clamp(18px, 2vw, 32px);
    }
    .card {
        background: var(--card); border: 1px solid var(--line); border-radius: var(--radius);
        backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
        padding: clamp(16px, 1.5vw, 26px);
        box-shadow: 0 24px 60px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.06);
    }
    .card h2 { font-size: 12px; font-weight: 700; letter-spacing: .24em; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }
    .hero { grid-column: span 5; grid-row: span 2; display: flex; flex-direction: column; align-items: center; }
    .kpis { grid-column: span 7; align-self: start; display: grid; grid-template-columns: repeat(4, 1fr); gap: clamp(10px, 1vw, 16px); }
    .groups { grid-column: span 7; }
    .seats { grid-column: span 10; display: flex; flex-direction: column; }
    .seats #seatMap { flex: 1; justify-content: space-evenly; }
    .ticker { grid-column: span 2; padding-left: 14px; padding-right: 14px; }
    #recent { min-width: 0; }

    /* ---------- the gauge ---------- */
    .gauge { position: relative; width: min(100%, 270px); aspect-ratio: 1; margin: 2px auto 6px; }
    .gauge svg { width: 100%; height: 100%; overflow: visible; }
    .track { fill: none; stroke: rgba(255,255,255,.08); stroke-width: 26; }
    .arc { fill: none; stroke-width: 26; stroke-linecap: round; transition: stroke-dashoffset 1.4s cubic-bezier(.2,.8,.2,1); }
    .arc.glow { filter: blur(11px); opacity: .55; }
    .tick { stroke: rgba(255,255,255,.55); stroke-width: 3; stroke-linecap: round; transition: stroke .5s; }
    .tick.hit { stroke: var(--green); }
    .tick-label { fill: #c9d8ea; font: 800 24px 'Inter', sans-serif; letter-spacing: .06em; text-anchor: middle; transition: fill .5s; }
    .tick-label.hit { fill: var(--green); }
    .gauge-center { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; }
    .big { font-size: clamp(40px, 3.8vw, 68px); font-weight: 800; line-height: 1; letter-spacing: -.03em; background: linear-gradient(180deg, #fff, #ffd9a1); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .big-sub { margin-top: 4px; font-size: 11px; letter-spacing: .22em; text-transform: uppercase; color: var(--muted); font-weight: 600; }
    .big-of { margin-top: 6px; font-size: 17px; font-weight: 600; color: var(--text); }
    .big-of b { color: var(--gold); font-weight: 700; }

    .milestones { width: 100%; display: grid; gap: 10px; margin-top: 4px; }
    .ms { padding: 11px 16px; border-radius: 16px; background: rgba(255,255,255,.045); border: 1px solid var(--line); transition: border-color .5s, background .5s; }
    .ms-top { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
    .ms-name { font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); }
    .ms-name b { color: var(--text); letter-spacing: 0; margin-left: 6px; font-size: 16px; }
    .ms-state { font-size: 15px; font-weight: 700; color: var(--gold); }
    .ms-bar { height: 8px; border-radius: 99px; background: rgba(255,255,255,.09); margin-top: 11px; overflow: hidden; }
    .ms-bar i, .grp-bar i { position: relative; overflow: hidden; }
    .ms-bar i::after, .grp-bar i::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, rgba(255,255,255,.45) 50%, transparent 70%); transform: translateX(-100%); animation: sweep 3.2s ease-in-out infinite; }
    @keyframes sweep { 0%, 55% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
    .ms-bar i { display: block; height: 100%; width: 0; border-radius: 99px; background: var(--orange); transition: width 1.2s cubic-bezier(.2,.8,.2,1); }
    .ms.reached { background: rgba(52, 224, 160, .09); border-color: rgba(52, 224, 160, .45); }
    .ms.reached .ms-state { color: var(--green); }
    .ms.reached .ms-bar i { background: linear-gradient(90deg, #19c58a, var(--green)); }

    /* ---------- KPI cards ---------- */
    .kpi { position: relative; overflow: hidden; padding: clamp(14px, 1.2vw, 20px); border-radius: var(--radius); background: var(--card); border: 1px solid var(--line); box-shadow: 0 18px 40px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.06); }
    .kpi::after { content: ''; position: absolute; right: -30px; top: -30px; width: 110px; height: 110px; border-radius: 50%; background: var(--accent, var(--orange)); opacity: .16; filter: blur(8px); }
    .kpi .label { font-size: 11px; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: var(--muted); }
    .kpi .value { display: inline-block; margin-top: 6px; font-size: clamp(26px, 2.4vw, 40px); font-weight: 800; line-height: 1; }
    .kpi .hint { display: inline-block; margin: 0 0 0 10px !important; }   /* the small caption sits beside the number, not under it */
    .kpi .value small { font-size: .42em; font-weight: 600; color: var(--muted); margin-left: 4px; }
    .kpi .hint { margin-top: 9px; font-size: 13px; color: var(--muted); }

    /* ---------- bars by sector ---------- */
    .grp { display: grid; grid-template-columns: minmax(110px, 190px) 1fr auto; gap: 18px; align-items: center; padding: 7px 0; }
    .grp-name { font-size: 18px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .grp-bar { height: 20px; border-radius: 99px; background: rgba(255,255,255,.08); overflow: hidden; }
    .grp-bar i { display: block; height: 100%; width: 0; border-radius: 99px; background: linear-gradient(90deg, var(--blue), #5fbbe6); transition: width 1.2s cubic-bezier(.2,.8,.2,1); }
    .grp-bar i.full { background: linear-gradient(90deg, #19c58a, var(--green)); }
    .grp-num { font-size: 18px; color: var(--muted); min-width: 86px; text-align: right; }
    .grp-num b { color: var(--text); font-weight: 700; }
    /* row = members count | role name | bar | weight */
    .grp, .grp-head { grid-template-columns: 90px 240px 1fr 120px; }
    .grp-head { display: grid; gap: 18px; padding: 0 0 4px; }
    .gh { font-size: 11px; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: var(--muted); }
    .gh-w { text-align: right; }
    .grp-count { font-size: 18px; color: var(--muted); text-align: left; }
    .grp-count b { color: var(--text); font-weight: 700; }
    .grp-num { font-size: 18px; min-width: 0; }

    /* ---------- seat map ---------- */
    .legend { display: flex; gap: 16px; font-size: 11px; letter-spacing: .12em; }
    .legend span { display: inline-flex; align-items: center; gap: 7px; }
    .legend i { width: 12px; height: 12px; border-radius: 50%; }
    .legend .on { background: var(--orange); box-shadow: 0 0 10px rgba(247,142,30,.8); }
    .legend .off { border: 1.5px solid rgba(255,255,255,.3); }
    /* the seat map is a tree: one centred row per level, joined by a thin line */
    #seatMap { display: flex; flex-direction: column; align-items: stretch; gap: 20px; }
    .tier { position: relative; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px 46px; }
    .tier + .tier::before { content: ''; position: absolute; top: -20px; left: 50%; height: 20px; width: 1px; background: linear-gradient(rgba(247,142,30,.0), rgba(247,142,30,.55)); }
    .tier.t0 .seat { width: 72px; height: 72px; }
    .sgroup { flex: 0 1 auto; max-width: 100%; }
    .sgroup .sg-head { justify-content: center; }
    .sg-grid { justify-content: center; }
    .tier.t3 .sgroup { max-width: 1450px; }   /* the 72 members wrap into 3 even rows of 24 */
    .seat.empty { border-style: dashed; opacity: .45; }
    .sg-head { display: flex; justify-content: space-between; gap: 14px; font-size: 16px; font-weight: 600; color: var(--muted); margin-bottom: 8px; }
    .sg-head b { color: var(--text); }
    .sg-grid { display: flex; flex-wrap: wrap; gap: 8px; }
    .seat {
        width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center;
        font-size: 17px; font-weight: 700; color: rgba(255,255,255,.45);
        border: 1.5px solid rgba(255,255,255,.22); background: rgba(255,255,255,.03);
        transition: all .5s cubic-bezier(.2,.8,.2,1);
    }
    .seat.on { color: #2b1500; border-color: transparent; background: radial-gradient(circle at 30% 25%, #ffd08a, var(--orange)); box-shadow: 0 0 14px rgba(247,142,30,.75); transform: scale(1.04); }
    /* photo seats: absent = dim black-and-white, present = full colour inside an orange ring */
    .seat.ph { overflow: hidden; background-size: cover; background-position: center top; background-repeat: no-repeat; color: transparent; }
    .seat.ph:not(.on) { filter: grayscale(1) brightness(.55); border-color: rgba(255,255,255,.18); }
    .seat.ph.on { border: 2px solid var(--orange); background-color: transparent; }
    .av.ph { background-size: cover; background-position: center top; color: transparent; border: 2px solid var(--orange); }
    .seat.pop { animation: pop .9s cubic-bezier(.2,1.6,.3,1); }
    @keyframes pop { 0% { transform: scale(.4); box-shadow: 0 0 0 0 rgba(255,198,110,.9); } 60% { transform: scale(1.5); } 100% { transform: scale(1.04); box-shadow: 0 0 14px rgba(247,142,30,.75); } }

    /* ---------- arrivals ticker ---------- */
    /* the last 10 arrivals as a slim strip: face + name + weight and time */
    .row { display: flex; gap: 12px; align-items: center; padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,.06); }
    .row:last-child { border-bottom: 0; }
    .row .who { flex: 1; min-width: 0; }
    .row .r { display: flex; align-items: center; gap: 6px; margin-top: 3px; }
    .row .role { text-align: left; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
    .row .t { display: inline; margin: 0; font-size: 12px; }
    .row .w { padding: 1px 8px; font-size: 12px; }
    .av { flex: 0 0 auto; width: 54px; height: 54px; font-size: 20px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; color: #2b1500; background: linear-gradient(145deg, #ffd08a, var(--orange)); }
    .who { min-width: 0; }
    .who .n, .who .r { text-align: left; }
    .who .n { font-size: 17px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .who .r { font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .meta { text-align: right; }
    .w { display: inline-block; padding: 3px 10px; border-radius: 99px; font-size: 12px; font-weight: 800; color: var(--gold); background: rgba(247,142,30,.16); border: 1px solid rgba(247,142,30,.35); }
    .t { display: block; margin-top: 4px; font-size: 11px; color: var(--muted); }
    .row.fresh { animation: slide .8s cubic-bezier(.2,.9,.3,1); background: linear-gradient(90deg, rgba(247,142,30,.16), transparent); }
    @keyframes slide { from { opacity: 0; transform: translateY(-14px); } to { opacity: 1; transform: none; } }
    .empty { color: var(--muted); font-size: 14px; padding: 18px 0; text-align: center; }

    /* ---------- quorum-reached banner ---------- */
    .toast {
        position: fixed; left: 50%; top: 22px; z-index: 20; transform: translate(-50%, -260%); opacity: 0;
        padding: 16px 30px; border-radius: 18px; font-size: 20px; font-weight: 800; letter-spacing: .04em;
        background: linear-gradient(135deg, #14b57f, #34e0a0); color: #032b1c;
        box-shadow: 0 20px 60px rgba(52,224,160,.45);
        transition: transform .7s cubic-bezier(.2,1.2,.3,1), opacity .4s;
    }
    .toast.show { transform: translate(-50%, 0); opacity: 1; }

    #stage { transform-origin: 0 0; }

    #confetti { position: fixed; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 30; }

    /* owner 2026-11-28 (like the results page): texts in Arabic, no small top line, the status pill only shows when
       the screen has lost the connection; Arabic labels without letter spacing (it breaks the joined letters) */
    .live:not(.lost) { display: none; }
    .live, .card h2, .kpi .label, .legend, .gh, .big-sub, .ms-name, .kpi .hint, .sub { letter-spacing: 0; text-transform: none; font-family: 'Tajawal', 'Inter', sans-serif; }
    .sub, .kpi .hint, .kpi .label, .big-sub, .big-of { unicode-bidi: plaintext; }

    /* owner 2026-11-28: the seat-map photos 1.5x bigger (52 -> 78 px, the president 72 -> 108 px; the 72 members wrap
       into 4 rows of 18), the photos in the "latest" list on the right twice as big (54 -> 108 px) */
    .seat { width: 78px; height: 78px; font-size: 26px; }
    .tier.t0 .seat { width: 108px; height: 108px; }
    .tier.t3 .sgroup { max-width: 1545px; }
    .row .av, .av { width: 108px; height: 108px; font-size: 40px; }
    .row { gap: 16px; padding: 6px 0; }

    /* owner 2026-11-28 "bigger text": the page shrinks itself to the screen height, so (1) the latest list no longer
       makes the page taller: it shows as many people as fit beside the seat map; (2) every label is bigger
       (the Arabic font also looks smaller than the English one at the same size) */
    @media (min-width: 1251px) {
        .ticker { position: relative; }
        .ticker #recent { position: absolute; left: 14px; right: 14px; top: 76px; bottom: 14px; overflow: hidden; }
    }
    /* second step (owner: "enlarge the text"): about 1.4x the first step */
    .sub { font-size: 26px; }
    .card h2 { font-size: 28px; }
    .kpi .label { font-size: 28px; } .kpi .hint { font-size: 24px; }
    .big-sub { font-size: 24px; } .big-of { font-size: 30px; }
    .ms-name { font-size: 28px; } .ms-name b { font-size: 30px; } .ms-state { font-size: 30px; }
    .gh { font-size: 22px; } .legend { font-size: 24px; }
    .grp-name { font-size: 30px; } .grp-count, .grp-num { font-size: 28px; }
    .sg-head { font-size: 28px; }
    .who .n { font-size: 30px; } .row .role { font-size: 22px; } .row .t { font-size: 22px; } .row .w { font-size: 20px; }
    .grp, .grp-head { grid-template-columns: 130px 330px 1fr 170px; }   /* room for the bigger names and numbers */

    /* owner 2026-11-28 "enlarge": the four top tiles keep their size but use their empty space - the number about
       twice as big on the left, filling the height; the title about twice as big on the right, the caption under it */
    .kpi { display: grid; grid-template-columns: auto 1fr; grid-template-areas: "value label" "value hint"; align-items: center; column-gap: 14px; padding: 10px 20px; height: 130px; direction: ltr; }
    .kpi .value { grid-area: value; margin: 0; font-size: 96px; letter-spacing: -.03em; white-space: nowrap; }
    .kpi .value small { font-size: .42em; }
    .kpi .label { grid-area: label; align-self: end; font-size: 52px; line-height: 1.05; text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .kpi .hint { grid-area: hint; align-self: start; display: block; margin: 2px 0 0 !important; font-size: 26px; line-height: 1.15; text-align: right; }

    /* owner 2026-11-28: clock and the two buttons with bigger text, the header stays the same height */
    #clock { font-size: 44px; min-width: 190px; }
    .btn { font-size: 22px; padding: 8px 16px; }

    /* owner 2026-11-28: the quorum circle fills its card - it takes all the free height, starting in the empty middle
       of the title row, and the numbers inside grow with it */
    @media (min-width: 1251px) {
        .hero h2 { margin-bottom: 0; position: relative; z-index: 1; }
        .hero .gauge { flex: 1 1 0; width: 100%; max-width: none; min-height: 350px; aspect-ratio: auto; margin: -66px 0 6px; container-type: size; }
        .hero .gauge .big { font-size: 29cqmin; }
        .hero .gauge .big-sub { margin-top: 0; font-size: 7.5cqmin; }
        .hero .gauge .big-of { margin-top: 0; font-size: 9cqmin; }
        .hero .milestones { flex: none; }
    }

    /* owner 2026-11-28: the "next target" tile has no title; its caption is bigger and centred beside the number */
    .kpi.next .hint { grid-row: 1 / span 2; align-self: center; justify-self: stretch; margin: 0 !important; font-size: 44px; font-weight: 700; line-height: 1.2; text-align: center; }

    /* owner 2026-11-28: no "half + 1" / "2/3" label under the circle and no quorum name and figure in its bar
       (the tick on the circle, the bar and what is still missing stay) */
    .tick-label, .hero .ms-name { display: none; }
    .hero .ms-top { justify-content: flex-end; }

    /* owner 2026-11-28: "latest arrivals" zigzag - photos alternate left / right, so each one can be taller than its
       row (it reaches into the free side of the rows above and below): about 170 px instead of 131 */
    @media (min-width: 1251px) {
        .ticker #recent { top: 62px; bottom: 4px; padding: 20px 0; display: flex; flex-direction: column; }
        .ticker #recent .row { flex: 0 0 10%; min-height: 0; padding: 0; gap: 12px; border: 0; }
        .ticker #recent .row:nth-child(even) { flex-direction: row-reverse; }
        .ticker #recent .row .av { height: 128%; max-height: 172px; width: auto; aspect-ratio: 1; }
        .ticker #recent .row:nth-child(even) .who .n, .ticker #recent .row:nth-child(even) .who .role { text-align: right; }
        .ticker #recent .row:nth-child(even) .who .r:not(.role) { justify-content: flex-end; }
        .ticker #recent .row .who .n { font-size: 28px; line-height: 1.25; }
        .ticker #recent .row .who .role { font-size: 20px; line-height: 1.2; margin-top: 0; }
        .ticker #recent .row .who .r:not(.role) { margin-top: 1px; }
    }

    .ticker h2 { justify-content: flex-end; }   /* owner 2026-11-28: the "latest arrivals" title on the right */

    /* owner 2026-11-28: bigger seat photos (128 px) - president, vice presidents and MPs share one row (read from the
       right), the 72 district members fill 3 rows of 24, and every name with its count sits below its photos */
    @media (min-width: 1251px) {
        .seat, .tier.t0 .seat { width: 128px; height: 128px; font-size: 42px; }
        .tier.t3 .sgroup { max-width: 3258px; }
        #seatMap { gap: 18px; }
        .tier { gap: 12px 30px; align-items: flex-start; }
        .tier.t0 { direction: rtl; gap: 12px 60px; }
        .tier.t0 .sg-head > * { direction: ltr; }
        .tier + .tier::before { display: none; }
        .sgroup { display: flex; flex-direction: column-reverse; align-items: center; justify-content: flex-end; }
        .sgroup .sg-head { margin: 6px 0 0; justify-content: center; align-items: baseline; text-align: center; gap: 8px; line-height: 1.2; flex-wrap: wrap; }
        .sgroup:has(.sg-grid > :only-child) { width: 300px; }
        .sg-grid { gap: 8px; }
    }

    /* owner 2026-11-28: a face in the seat map opens large with the name */
    #seatMap .seat:not(.empty) { cursor: pointer; }
    .zoom { position: fixed; inset: 0; z-index: 40; display: none; flex-direction: column; align-items: center; justify-content: center; gap: 3vh; background: rgba(0,18,32,.9); cursor: pointer; }
    .zoom.show { display: flex; animation: zoomin .35s ease both; }
    @keyframes zoomin { from { opacity: 0; } }
    .zoom-photo { width: min(64vh, 80vw); height: min(64vh, 80vw); border-radius: 50%; border: 6px solid var(--orange); background-color: #003a5e; background-size: cover; background-position: center top; background-repeat: no-repeat; display: grid; place-items: center; font: 800 24vh 'Tajawal', sans-serif; color: var(--orange); box-shadow: 0 0 80px 10px rgba(244,141,36,.35); }
    .zoom-name { direction: rtl; text-align: center; padding: 0 24px; font: 800 clamp(30px, 6.5vh, 80px) 'Tajawal', sans-serif; color: #f7f5f0; }

    @media (max-width: 1250px) {
        .hero, .kpis, .groups, .seats, .ticker { grid-column: span 12; grid-row: auto; }
        .kpis { grid-template-columns: repeat(2, 1fr); }
    }
    @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
</style>
@endverbatim
</head>
<body>

<div id="stage">
<header>
    <div class="brand">
        <div class="mark">
            <img src="{{ url('council-board/fpm-logo.png') }}" alt="">
        </div>
        <div style="min-width:0">
            <h1 class="auto" id="title">{{ $meeting->title }}</h1>
            <div class="sub" id="subtitle"></div>
        </div>
    </div>
    <div class="tools">
        <div class="live" id="live"><i></i><span id="liveText">مباشر</span></div>
        <div id="clock" class="num">--:--:--</div>
        @if(!empty($candidatesUrl))<a class="btn" href="{{ $candidatesUrl }}">المرشحون</a>@endif
        <button class="btn" id="fs" type="button">Full screen</button>
        <a class="btn" href="{{ $backUrl }}">Back</a>
    </div>
</header>

<main>
    <section class="card hero">
        <h2 style="align-self:stretch">النصاب <span id="pctTop" class="num"></span></h2>
        <div class="gauge">
            <svg viewBox="0 0 520 520" aria-hidden="true">
                <defs>
                    <linearGradient id="g1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f48d24"/><stop offset="1" stop-color="#f48d24"/></linearGradient>
                    <linearGradient id="g2" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#34e0a0"/><stop offset="1" stop-color="#19b57f"/></linearGradient>
                </defs>
                <g transform="rotate(-90 260 260)">
                    <circle class="track" cx="260" cy="260" r="212"/>
                    <circle class="arc glow" id="arcGlow" cx="260" cy="260" r="212" stroke="url(#g1)"/>
                    <circle class="arc" id="arc" cx="260" cy="260" r="212" stroke="url(#g1)"/>
                </g>
                <g id="ticks"></g>
            </svg>
            <div class="gauge-center">
                <div class="big num" id="bigNum">0</div>
                <div class="big-sub">الأوزان الحاضرة</div>
                <div class="big-of">من أصل <b class="num" id="bigTotal">0</b></div>
            </div>
        </div>
        <div class="milestones">
            <div class="ms" id="msMaj">
                <div class="ms-top"><span class="ms-name">النصف + 1 <b class="num" id="majNum">0</b></span><span class="ms-state" id="majState"></span></div>
                <div class="ms-bar"><i id="majBar"></i></div>
            </div>
            <div class="ms" id="msTwo">
                <div class="ms-top"><span class="ms-name">الثلثان <b class="num" id="twoNum">0</b></span><span class="ms-state" id="twoState"></span></div>
                <div class="ms-bar"><i id="twoBar"></i></div>
            </div>
        </div>
    </section>

    <section class="kpis">
        <div class="kpi" style="--accent: var(--orange)"><div class="label">الحاضرون</div><div class="value num"><span id="kPresent">0</span><small>/ <span id="kMembers">0</span></small></div><div class="hint">من أعضاء المجلس</div></div>
        <div class="kpi" style="--accent: var(--red)"><div class="label">الغائبون</div><div class="value num"><span id="kAbsent">0</span></div><div class="hint">لم يصلوا بعد</div></div>
        <div class="kpi" style="--accent: var(--blue)"><div class="label">نسبة الحضور</div><div class="value num"><span id="kPct">0</span><small>%</small></div><div class="hint">من مجموع الأوزان</div></div>
        <div class="kpi next" style="--accent: var(--green)"><div class="value num" id="kNext">-</div><div class="hint" id="kNextHint">أوزان متبقية</div></div>
    </section>

    <section class="card groups">
        <h2>الحضور حسب الصفة<span id="grpCount" class="num"></span></h2>
        <div class="grp grp-head"><div class="gh">الأعضاء</div><div></div><div></div><div class="gh gh-w">الأوزان</div></div>
        <div id="groupBars"></div>
    </section>

    <section class="card seats">
        <h2>خريطة المقاعد <span class="legend"><span><i class="on"></i>حاضر</span><span><i class="off"></i>غائب</span></span></h2>
        <div id="seatMap"></div>
    </section>

    <section class="card ticker">
        <h2>آخر الواصلين</h2>
        <div id="recent"></div>
    </section>
</main>
</div>

<canvas id="confetti"></canvas>
<div class="toast" id="toast"></div>

<script>
    window.BOARD = {!! json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    window.BOARD_URL = {!! json_encode($dataUrl) !!};
</script>
@verbatim
<div class="zoom" id="zoom" role="dialog" aria-modal="true"></div>

<script>
(function () {
    var R = 212, C = 2 * Math.PI * R, CX = 260, CY = 260;
    var $ = function (id) { return document.getElementById(id); };
    var state = { first: true, seen: {}, presentIds: {}, reached: { maj: false, two: false }, shown: { weight: 0, present: 0, absent: 0, pct: 0 } };

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fmt(n) { return Number(n).toLocaleString('en-US'); }

    // numbers glide to their new value instead of jumping
    function countTo(el, key, to) {
        var from = state.shown[key] || 0;
        state.shown[key] = to;
        if (from === to) { el.textContent = fmt(to); return; }
        var t0 = performance.now(), dur = 1100;
        clearTimeout(el._final);
        el._final = setTimeout(function () { el.textContent = fmt(to); }, dur + 80);
        (function step(now) {
            var p = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - p, 3);
            el.textContent = fmt(Math.round(from + (to - from) * e));
            if (p < 1) requestAnimationFrame(step);
        })(t0);
    }

    function tickAt(frac, cls) {
        var a = frac * 2 * Math.PI - Math.PI / 2;
        var x1 = CX + (R - 22) * Math.cos(a), y1 = CY + (R - 22) * Math.sin(a);
        var x2 = CX + (R + 24) * Math.cos(a), y2 = CY + (R + 24) * Math.sin(a);
        var lx = CX + (R + 46) * Math.cos(a), ly = CY + (R + 46) * Math.sin(a) + 5;
        return { line: '<line class="tick ' + cls + '" x1="' + x1 + '" y1="' + y1 + '" x2="' + x2 + '" y2="' + y2 + '"/>', lx: lx, ly: ly };
    }

    // the one quorum this meeting needs (chosen when it was created in the CMS)
    function quorumOf(s) {
        return s.quorum_type === 'two_thirds'
            ? { two: true, target: s.quorum_two_thirds, needed: s.needed_two_thirds, reached: s.two_thirds_reached, tick: '2/3', name: 'الثلثين', title: 'الثلثان' }
            : { two: false, target: s.quorum_majority, needed: s.needed_majority, reached: s.majority_reached, tick: '&#189; + 1', name: 'النصف + 1', title: 'النصف + 1' };
    }

    function drawGauge(s) {
        var total = s.total_weight || 1;
        var frac = Math.min(1, s.present_weight / total);
        var off = C * (1 - frac);
        [$('arc'), $('arcGlow')].forEach(function (el) {
            el.setAttribute('stroke-dasharray', C);
            el.setAttribute('stroke-dashoffset', off);
            el.setAttribute('stroke', quorumOf(s).reached ? 'url(#g2)' : 'url(#g1)');
        });
        var q = quorumOf(s), m = tickAt(q.target / total, q.reached ? 'hit' : '');
        $('ticks').innerHTML = m.line +
            '<text class="tick-label ' + (q.reached ? 'hit' : '') + '" x="' + m.lx + '" y="' + m.ly + '">' + q.tick + '</text>';
    }

    function drawMilestone(prefix, needed, target, present, reached) {
        $(prefix + 'Num').textContent = fmt(target);
        $(prefix + 'State').textContent = reached ? '✔ تحقق النصاب' : 'باقٍ ' + fmt(needed);
        $(prefix + 'Bar').style.width = Math.min(100, target ? (present / target) * 100 : 0) + '%';
        $(prefix === 'maj' ? 'msMaj' : 'msTwo').classList.toggle('reached', !!reached);
    }

    function drawStats(d) {
        var s = d.stats;
        var pct = s.total_weight ? Math.round(s.present_weight * 100 / s.total_weight) : 0;
        countTo($('bigNum'), 'weight', s.present_weight);
        $('bigTotal').textContent = fmt(s.total_weight);
        $('pctTop').textContent = 'حضور ' + pct + '%';
        countTo($('kPresent'), 'present', s.present_count);
        $('kMembers').textContent = fmt(s.member_count);
        countTo($('kAbsent'), 'absent', s.absent_count);
        countTo($('kPct'), 'pct', pct);
        drawGauge(s);
        var q = quorumOf(s);
        $('msMaj').style.display = q.two ? 'none' : '';
        $('msTwo').style.display = q.two ? '' : 'none';
        drawMilestone(q.two ? 'two' : 'maj', q.needed, q.target, s.present_weight, q.reached);

        // what is still missing for the quorum
        if (!q.reached) { $('kNext').textContent = fmt(q.needed); $('kNextHint').textContent = 'أوزان متبقية لبلوغ ' + q.name; }
        else { $('kNext').textContent = '✔'; $('kNextHint').textContent = 'تحقق النصاب'; }

        var live = $('live');
        live.className = 'live' + (d.meeting.is_active ? '' : ' closed');
        $('liveText').textContent = d.meeting.is_active ? 'مباشر' : 'مغلق';
        $('title').textContent = d.meeting.title;
        $('subtitle').textContent = [d.meeting.date, 'الأعضاء: ' + fmt(s.member_count) + ' · الأوزان: ' + fmt(s.total_weight)].filter(Boolean).join('  ·  ');
    }

    // ---- the council tree: the level (row) every role belongs to ----
    function norm(s) { return String(s || '').replace(/[أإآ]/g, 'ا').replace(/\s+/g, ' ').trim(); }
    // offices that always get a place beside the vice presidents, even while nobody holds them
    var VP_OFFICES = ['مكتب طلاب الجامعات والمعاهد العليا', 'مكتب طلاب المهنيات', 'مكتب تلامذة المدارس', 'مكتب شباب الاقضية'];
    function officeIndex(name) {
        var n = norm(name);
        for (var i = 0; i < VP_OFFICES.length; i++) { if (norm(VP_OFFICES[i]) === n) { return i; } }
        return -1;
    }
    // 0 president | 1 نائب | 2 vice presidents | 3 عضو | 4 انتشار | 5 sector representatives | 6 offices
    function tierOf(name) {
        if (name === 'الرئيس') { return 0; }
        if (name === 'نائب') { return 1; }
        if (name.indexOf('نائب') === 0) { return 2; }
        if (name === 'عضو') { return 3; }
        if (name.indexOf('انتشار') === 0) { return 4; }
        var n = norm(name);
        if (officeIndex(name) > -1 || n.indexOf('مكتب') === 0 || n.indexOf('ارباب') === 0) { return 6; }
        return 5;
    }

    function drawGroups(d) {
        // one bar per level of the tree: all the انتشار regions are a single bar, all the other offices another
        var levels = [
            { name: 'الرئاسة والنواب', weight: 0, weight_present: 0 },   // الرئيس + نائب + نائب الرئيس (owner 2026-11-28)
            { name: 'مجلس قضاء', weight: 0, weight_present: 0 },   // the عضو role is shown as "مجلس قضاء"
            { name: 'انتشار', weight: 0, weight_present: 0 },
            { name: 'القطاعات والمكاتب', weight: 0, weight_present: 0 }
        ];
        d.groups.forEach(function (g) {
            var t = Math.max(0, Math.min(tierOf(g.name), 5) - 2);   // tiers 0-2 share the first bar; sector representatives and offices the last
            levels[t].weight += g.weight; levels[t].weight_present += g.weight_present;
            levels[t].members = (levels[t].members || 0) + g.members; levels[t].present = (levels[t].present || 0) + g.present;
        });
        levels = levels.filter(function (l) { return l.weight > 0; });
        $('grpCount').textContent = levels.length + ' مستويات';
        $('groupBars').innerHTML = levels.map(function (g) {
            var p = g.weight ? Math.round(g.weight_present * 100 / g.weight) : 0;
            return '<div class="grp"><div class="grp-count num"><b>' + g.present + '</b> / ' + g.members + '</div>' +
                '<div class="grp-name auto" title="' + esc(g.name) + '">' + esc(g.name) + '</div>' +
                '<div class="grp-bar"><i class="' + (p >= 100 ? 'full' : '') + '" style="width:' + p + '%"></i></div>' +
                '<div class="grp-num num"><b>' + g.weight_present + '</b> / ' + g.weight + '</div></div>';
        }).join('') || '<div class="empty">لا يوجد أعضاء بعد</div>';
    }

    // click a face in the seat map: the photo opens large with the name; click anywhere (or Esc) to close
    var memberById = {};
    function showMember(m) {
        var z = $('zoom'), p = document.createElement('div'), n = document.createElement('div');
        z.textContent = '';
        p.className = 'zoom-photo';
        if (m.photo) { p.style.backgroundImage = 'url("' + m.photo + '")'; closerFace(p, m.photo); }
        else { p.textContent = (m.name || '?').trim().charAt(0); }
        n.className = 'zoom-name'; n.textContent = m.name;
        z.appendChild(p); z.appendChild(n); z.classList.add('show');
    }
    $('seatMap').addEventListener('click', function (e) {
        var s = e.target.closest('.seat');
        if (s && s.id && memberById[s.id.slice(1)]) { showMember(memberById[s.id.slice(1)]); }
    });
    $('zoom').addEventListener('click', function () { this.classList.remove('show'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { $('zoom').classList.remove('show'); } });

    function drawSeats(d) {
        var map = $('seatMap');
        // rebuilt whenever the council itself changes (e.g. the women's representative is added to the roster mid-meeting)
        var sig = d.members.map(function (m) { return m.id + '|' + m.sector; }).join(',');
        var rebuilt = false;
        if (map.getAttribute('data-built') !== sig) {
            rebuilt = !!map.getAttribute('data-built');
            if (rebuilt) { state.presentIds = {}; }
            var byGroup = {};
            d.members.forEach(function (m) { (byGroup[m.sector] = byGroup[m.sector] || []).push(m); });
            var order = d.groups.map(function (g) { return g.name; });
            // the council as a tree: president, نائب, vice presidents + offices, members, the diaspora, then the rest
            var tiers = [[], [], [], [], [], [], []];
            order.forEach(function (name) { tiers[tierOf(name)].push(name); });
            // row 5 = sector representatives, row 6 (the last) = the offices: the other offices first, then the four fixed
            // offices at the very end (a placeholder when nobody holds one)
            var others = tiers[6].filter(function (n) { return officeIndex(n) < 0; });
            var offices = VP_OFFICES.map(function (canon) {
                var found = tiers[6].filter(function (n) { return norm(n) === norm(canon); })[0];
                return found || canon;
            });
            tiers[6] = others.concat(offices);
            // one top row: the president first (on the right, Arabic order), then the vice presidents, then the MPs
            tiers[0] = tiers[0].concat(tiers[2], tiers[1]); tiers[1] = []; tiers[2] = [];
            map.innerHTML = tiers.map(function (names, t) {
                if (!names.length) { return ''; }
                return '<div class="tier t' + t + '">' + names.map(function (name) {
                    var list = byGroup[name] || [];
                    return '<div class="sgroup" data-g="' + esc(name) + '"><div class="sg-head"><span class="auto">' + esc(name === 'عضو' ? 'مجلس قضاء' : name) + '</span><span class="num"><b data-c="' + esc(name) + '">0</b> / ' + list.length + '</span></div><div class="sg-grid">' +
                        (list.length ? list.map(function (m) { return '<i class="seat" id="s' + esc(m.id) + '"></i>'; }).join('') : '<i class="seat empty"></i>') + '</div></div>';
                }).join('') + '</div>';
            }).join('');
            map.setAttribute('data-built', sig);
        }
        d.members.forEach(function (m) {
            memberById[m.id] = m;
            var el = document.getElementById('s' + m.id);
            if (!el) { return; }
            el.title = m.name + (m.role ? ' — ' + m.role : '') + ' (الوزن ' + m.weight + ')' + (m.at ? ' · ' + m.at : '');
            if (m.photo) {
                // the picture replaces the letter; if it cannot be loaded the letter comes back
                if (!el.getAttribute('data-ph')) {
                    el.setAttribute('data-ph', '1');
                    var probe = new Image();
                    probe.onload = function () { el.style.backgroundImage = 'url("' + m.photo + '")'; el.classList.add('ph'); el.textContent = ''; closerFace(el, m.photo); };
                    probe.onerror = function () { el.textContent = (m.name || '?').trim().charAt(0); };
                    probe.src = m.photo;
                }
            } else {
                el.textContent = (m.name || '?').trim().charAt(0);
            }
            var was = !!state.presentIds[m.id];
            if (m.present && !was) {
                el.classList.add('on');
                if (!state.first && !rebuilt) { el.classList.remove('pop'); void el.offsetWidth; el.classList.add('pop'); }
            }
            if (!m.present) { el.classList.remove('on', 'pop'); }
            state.presentIds[m.id] = m.present;
        });
        d.groups.forEach(function (g) {
            var c = map.querySelector('[data-c="' + g.name.replace(/"/g, '\\"') + '"]');
            if (c) { c.textContent = g.present; }
        });
    }

    // The large wide pictures uploaded under Representatives (1250x1125 posters, 1600x1066 studio shots) show the
    // person small and off-centre: zoom those so the face fills the circle. Member-list photos (small) are untouched.
    var photoSize = {};
    function closerFace(el, url) {
        if (!url) { return; }
        photoSize[url] = photoSize[url] || new Promise(function (done) {
            var im = new Image();
            im.onload = function () { done([im.naturalWidth, im.naturalHeight]); };
            im.onerror = function () { delete photoSize[url]; done(null); };
            im.src = url;
        });
        photoSize[url].then(function (s) {
            if (!s || s[0] < 1200 || s[0] / s[1] <= 1.05) { return; }
            var poster = s[0] / s[1] < 1.3;
            el.style.backgroundSize = poster ? '179% auto' : '300% auto';
            el.style.backgroundPosition = poster ? '81% 5%' : '57% 18%';
        });
    }

    function drawRecent(d) {
        if (!d.recent.length) { $('recent').innerHTML = '<div class="empty">بانتظار أول الواصلين&hellip;</div>'; return; }
        $('recent').innerHTML = d.recent.slice(0, 10).map(function (r) {
            var fresh = !state.first && !state.seen[r.id];
            return '<div class="row' + (fresh ? ' fresh' : '') + '"><div class="av' + (r.photo ? ' ph' : '') + '"' + (r.photo ? ' style="background-image:url(&quot;' + esc(r.photo) + '&quot;)"' : '') + '>' + (r.photo ? '' : esc((r.name || '?').trim().charAt(0))) + '</div>' +
                '<div class="who"><div class="n auto">' + esc(r.name) + '</div><div class="role auto">' + esc(r.role === 'عضو' ? 'مجلس قضاء' : r.role) + '</div>' +
                '<div class="r"><span class="w num">+' + r.weight + '</span><span class="t num">' + esc(r.at) + '</span></div></div></div>';
        }).join('');
        Array.prototype.forEach.call($('recent').querySelectorAll('.row'), function (row, n) { closerFace(row.querySelector('.av'), d.recent[n].photo); });
        d.recent.forEach(function (r) { state.seen[r.id] = true; });
    }

    // a short burst of confetti in the party colours
    function confetti() {
        var cv = $('confetti'), ctx = cv.getContext('2d');
        cv.width = window.innerWidth; cv.height = window.innerHeight;
        var colors = ['#f78e1e', '#ffc66e', '#34e0a0', '#1f86bd', '#f7f5f0'];
        var bits = [];
        for (var i = 0; i < 160; i++) {
            bits.push({ x: cv.width / 2 + (Math.random() - .5) * 240, y: cv.height * .18, vx: (Math.random() - .5) * 16, vy: Math.random() * -13 - 3,
                        g: .32 + Math.random() * .2, s: 5 + Math.random() * 7, r: Math.random() * 6, vr: (Math.random() - .5) * .4, c: colors[i % colors.length] });
        }
        var t0 = performance.now();
        (function frame(now) {
            ctx.clearRect(0, 0, cv.width, cv.height);
            bits.forEach(function (b) {
                b.vy += b.g; b.x += b.vx; b.y += b.vy; b.r += b.vr; b.vx *= .995;
                ctx.save(); ctx.translate(b.x, b.y); ctx.rotate(b.r); ctx.fillStyle = b.c; ctx.fillRect(-b.s / 2, -b.s / 3, b.s, b.s * .6); ctx.restore();
            });
            if (now - t0 < 4200) { requestAnimationFrame(frame); } else { ctx.clearRect(0, 0, cv.width, cv.height); }
        })(t0);
    }

    // on a projector the board must fit the screen without scrolling: shrink it to fit when it is taller
    // Scale the whole board so it fills the screen exactly (down on a small screen, up a little on a big one).
    // The scaled page is laid out at a different width, which changes its height, so measure again after
    // every step until the scale settles.
    function fit() {
        var st = $('stage');
        if (window.innerWidth < 1250) { st.style.transform = ''; st.style.width = ''; document.body.style.overflow = ''; return; }
        document.body.style.overflow = 'hidden';
        var have = window.innerHeight, z = 1;
        for (var i = 0; i < 8; i++) {
            st.style.width = (100 / z) + '%';
            st.style.transform = 'scale(' + z + ')';
            var nz = Math.min(1.4, Math.max(.2, have / st.offsetHeight));   // low floor: a short window must not cut the bottom row
            var done = Math.abs(nz - z) < .004;
            z = nz;
            if (done) { break; }
        }
        // safety: never end up taller than the screen (nudge the scale down until it fits)
        for (var j = 0; j < 12; j++) {
            st.style.width = (100 / z) + '%';
            st.style.transform = 'scale(' + z + ')';
            if (st.offsetHeight * z <= have - 2) { break; }
            z *= 0.985;
        }
    }

    function celebrate(text) {
        confetti();
        var t = $('toast');
        t.textContent = text;
        t.classList.add('show');
        setTimeout(function () { t.classList.remove('show'); }, 5200);
    }

    function render(d) {
        drawStats(d);
        drawGroups(d);
        drawSeats(d);
        drawRecent(d);
        var s = d.stats;
        if (!state.first) {
            if (quorumOf(s).reached && !state.reached.quorum) { celebrate('✔  تحقق النصاب — ' + quorumOf(s).title); }
        }
        state.reached.quorum = quorumOf(s).reached;
        state.first = false;
        setTimeout(fit, 50);
    }

    // ---- clock, full screen, live refresh ----
    function clock() { var n = new Date(); $('clock').textContent = n.toLocaleTimeString('en-GB'); }
    clock(); setInterval(clock, 1000);

    $('fs').addEventListener('click', function () {
        if (!document.fullscreenElement) { document.documentElement.requestFullscreen && document.documentElement.requestFullscreen(); }
        else { document.exitFullscreen(); }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'f' || e.key === 'F') { $('fs').click(); } });
    document.addEventListener('fullscreenchange', function () {
        $('fs').textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
        setTimeout(fit, 120);   // the window size settles a moment after the switch
    });

    render(window.BOARD);
    setTimeout(fit, 150);
    window.addEventListener('resize', fit);

    function refresh() {
        fetch(window.BOARD_URL, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) { render(d); })
            .catch(function () { var l = $('live'); l.className = 'live lost'; $('liveText').textContent = 'جارٍ إعادة الاتصال…'; });
    }
    setInterval(refresh, 4000);
})();
</script>
@endverbatim
</body>
</html>
