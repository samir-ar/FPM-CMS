<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>المرشحون - {{ $data['title'] }}</title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
{{-- The candidates screen of a National Council poll (projected in the hall): the list of candidates, and one page per candidate with the photo, a five-minute countdown and the text typed under "candidate pages". List and candidate are ONE page, so full screen stays when moving between them. --}}
@verbatim
<style>
:root{--bg:#003a5e;--blue:#004e7c;--orange:#f48d24;--gold:#ffc88a;--text:#f7f5f0;--muted:#b3c9d9;--line:rgba(247,245,240,.16);--green:#34e0a0;--amber:#ffb020;--red:#ff5d5d}
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%}
body{font-family:'Cairo','Tajawal',sans-serif;color:var(--text);overflow:hidden;
  background:radial-gradient(900px 600px at 88% 0%,rgba(244,141,36,.16),transparent 62%),radial-gradient(1200px 900px at 0% 100%,rgba(31,134,189,.28),transparent 60%),linear-gradient(155deg,#004e7c,#00263f 85%)}
.app{display:grid;grid-template-columns:minmax(300px,30vw) 1fr;gap:2.4vh;height:100vh;padding:2.4vh}

/* ---------- the candidate (right side) ---------- */
.side{display:flex;flex-direction:column;align-items:center;gap:1.6vh;min-height:0;padding:2.2vh 1.6vw;border-radius:28px;background:linear-gradient(180deg,rgba(0,24,42,.5),rgba(0,24,42,.28));border:1px solid var(--line);box-shadow:0 30px 70px rgba(0,0,0,.35)}
.photo{flex:1 1 0;min-height:0;aspect-ratio:4/5;max-width:100%;border-radius:24px;overflow:hidden;background:#fff;border:4px solid var(--orange);box-shadow:0 0 0 8px rgba(244,141,36,.18),0 20px 50px rgba(0,0,0,.45)}
.photo img{width:100%;height:100%;object-fit:cover;object-position:center top;display:block}
.who{text-align:center}
.kicker{font-size:1.9vh;font-weight:700;color:var(--gold)}
.name{font-size:4.4vh;font-weight:900;line-height:1.35}

/* ---------- the five minutes ---------- */
.timer{display:flex;flex-direction:column;align-items:center;gap:1.4vh;width:100%}
.ring{position:relative;width:27vh;height:27vh}
.ring svg{width:100%;height:100%;transform:rotate(-90deg)}
.ring circle{fill:none;stroke-width:14}
.ring .track{stroke:rgba(255,255,255,.1)}
.ring .arc{stroke:var(--green);stroke-linecap:round;transition:stroke-dashoffset .3s linear,stroke .5s}
.digits{position:absolute;inset:0;display:grid;place-content:center;text-align:center}
.digits b{direction:ltr;font-size:7.6vh;font-weight:900;line-height:1;font-variant-numeric:tabular-nums}
.digits span{font-size:1.7vh;font-weight:700;color:var(--muted);margin-top:.4vh}
.timer.warn .arc{stroke:var(--amber)} .timer.warn .digits b{color:var(--amber)}
.timer.last .arc{stroke:var(--red)} .timer.last .digits b{color:var(--red);animation:beat 1s ease-in-out infinite}
.timer.done .ring{animation:flash 1s ease-in-out infinite;border-radius:50%} .timer.done .digits span{color:var(--red);font-size:2.4vh}
@keyframes beat{50%{transform:scale(1.07)}}
@keyframes flash{50%{box-shadow:0 0 60px 14px rgba(255,93,93,.55)}}
.btns{display:flex;gap:1vw;width:100%;justify-content:center}
.btn{cursor:pointer;font:800 2.5vh 'Cairo',sans-serif;color:var(--text);padding:1vh 0;width:11vw;min-width:120px;border-radius:99px;background:rgba(255,255,255,.08);border:1.5px solid var(--line);transition:transform .15s,background .2s}
.btn:hover{transform:translateY(-2px);background:rgba(255,255,255,.16)}
.btn.go{background:var(--orange);border-color:var(--orange);color:#2b1500;box-shadow:0 10px 30px rgba(244,141,36,.4)}
.btn.go.running{background:transparent;color:var(--gold);box-shadow:none}

/* ---------- the text (left side) ---------- */
.main{position:relative;display:flex;flex-direction:column;gap:2vh;min-width:0;min-height:0}
.tabs{display:flex;gap:1vw;flex-wrap:wrap;padding-left:max(21vh,185px)}
/* the way back and full screen: small, in the top left corner, out of the way of the tabs */
.corner{position:absolute;top:0;left:0;z-index:2;display:flex;gap:.6vh;direction:ltr}
.main .corner .tab{margin:0;font-size:max(11px,1.4vh);padding:.3vh .9vh;opacity:.85}
.corner .back{direction:rtl}
.tab{cursor:pointer;font:800 2.2vh 'Cairo',sans-serif;color:var(--muted);padding:.9vh 1.6vw;border-radius:99px;background:rgba(0,24,42,.35);border:1.5px solid var(--line);transition:all .25s}
.tab.on{background:var(--orange);border-color:var(--orange);color:#2b1500;box-shadow:0 8px 26px rgba(244,141,36,.35)}
.stage{position:relative;flex:1;min-height:0;border-radius:28px;background:rgba(0,24,42,.28);border:1px solid var(--line);overflow:hidden}
.page{position:absolute;inset:0;padding:3.4vh 2.6vw;display:flex;flex-direction:column;justify-content:center;gap:1.4em;font-size:var(--fs,3vh);animation:in .5s cubic-bezier(.2,.8,.2,1) both}
@keyframes in{from{opacity:0;transform:translateY(22px)}}
.page>*{flex-shrink:0}
.page.pic{padding:1.2vh;align-items:center}
.page.pic img{width:100%;height:100%;object-fit:contain}
.head .over{font-size:.82em;font-weight:800;color:var(--orange)}
.head h2{font-size:1.9em;font-weight:900;line-height:1.35}
.head h2:after{content:'';display:block;width:3.2em;height:.12em;margin-top:.22em;border-radius:9px;background:linear-gradient(270deg,var(--orange),transparent)}
.lead{display:grid;gap:.45em}
.lead p{position:relative;padding-inline-start:1.1em;font-weight:600;line-height:1.65}
.lead p:before{content:'';position:absolute;inset-inline-start:0;top:.68em;width:.38em;height:.38em;border-radius:50%;background:var(--orange)}
.para{display:grid;gap:.75em}
.para p{line-height:1.85;font-weight:500;color:#e8f0f6}
.timeline{position:relative;display:grid;gap:.42em}
.t{display:grid;grid-template-columns:7.6em 1fr;align-items:center;gap:1em;padding:.32em .9em;border-radius:.7em;background:rgba(255,255,255,.055);border-inline-start:.22em solid var(--orange);animation:in .5s ease both}
.t b{direction:ltr;text-align:center;color:var(--gold);font-weight:900;white-space:nowrap}
.t span{font-weight:600;line-height:1.6}
.cards{display:grid;grid-template-columns:1fr 1fr;gap:.9em}
.card{position:relative;padding:.9em 1.1em 1em;border-radius:.9em;background:linear-gradient(160deg,rgba(255,255,255,.1),rgba(255,255,255,.035));border:1px solid var(--line);border-top:.2em solid var(--orange);animation:in .55s ease both}
.card h3{display:flex;align-items:center;gap:.55em;font-size:1.12em;font-weight:900;line-height:1.5;margin-bottom:.35em}
.card h3 i{flex:none;display:grid;place-items:center;width:1.7em;height:1.7em;border-radius:50%;background:var(--orange);color:#2b1500;font-style:normal;font-size:.9em}
.card p{font-weight:500;line-height:1.75;color:#d9e6ef}
.nav{display:flex;align-items:center;justify-content:space-between;gap:1vw}
.nav .btn{font-size:2vh;width:9vw}
.dots{display:flex;gap:.6vw}
.dots i{width:1.1vh;height:1.1vh;border-radius:9px;background:rgba(255,255,255,.22);transition:all .3s}
.dots i.on{width:3.4vh;background:var(--orange)}
.demo{position:fixed;left:14px;top:14px;display:flex;gap:6px;align-items:center;font-size:12px;color:var(--muted);z-index:9;opacity:.75}
.demo button{cursor:pointer;font:700 12px 'Cairo';color:var(--text);background:rgba(0,0,0,.35);border:1px solid var(--line);border-radius:99px;padding:3px 10px}
/* ---------- the list of candidates ---------- */
body.list .app{display:none} body:not(.list) .grid{display:none}
.grid{height:100vh;display:flex;flex-direction:column;gap:2.4vh;padding:2.6vh 2vw}
.grid h1{text-align:center;font-size:4.6vh;font-weight:900;line-height:1.4}
.grid h1:after{content:'';display:block;width:12vh;height:.5vh;margin:.8vh auto 0;border-radius:9px;background:var(--orange)}
.cards14{flex:1;min-height:0;display:grid;grid-template-columns:repeat(var(--cols,7),minmax(0,1fr));grid-auto-rows:minmax(0,1fr);gap:2.2vh 1.2vw}
.pick{min-width:0;cursor:pointer;display:flex;flex-direction:column;min-height:0;gap:1vh;padding:1.2vh .8vw;border-radius:24px;background:rgba(0,24,42,.38);border:1px solid var(--line);color:var(--text);font-family:inherit;transition:transform .2s,border-color .2s,background .2s,box-shadow .2s;animation:in .5s ease both}
.pick:hover,.pick:focus-visible{transform:translateY(-8px);border-color:var(--orange);background:rgba(0,24,42,.6);box-shadow:0 22px 50px rgba(0,0,0,.45),0 0 0 3px rgba(244,141,36,.35);outline:none}
.pick .ph{flex:1;min-height:0;border-radius:18px;overflow:hidden;background:#fff;border:3px solid var(--orange)}
.pick .ph img{width:100%;height:100%;object-fit:cover;object-position:center top;display:block}
.pick b{font-size:2.3vh;font-weight:800;line-height:1.5}
.back{margin-inline-start:auto;border-color:var(--orange);color:var(--gold)}
.fsbtn{direction:ltr}
.tab.fsbtn{align-self:center;font-size:1.4vh;padding:.45vh .7vw;opacity:.8}
.grid{position:relative} .grid>.fsbtn{position:absolute;top:2.6vh;left:2vw}
.grid>.fsbtn.backlink{left:auto;right:2vw}
a.tab{text-decoration:none;display:inline-block}
.none{position:absolute;inset:0;display:grid;place-content:center;font-size:3.4vh;font-weight:700;color:var(--muted)}
@media (max-width:900px){.grid{height:auto}.cards14{grid-template-columns:repeat(2,1fr);grid-auto-rows:34vh}body.list{overflow:auto}}
@media (max-width:900px){body{overflow:auto}.app{grid-template-columns:1fr;height:auto}.photo{flex:none;width:60vw}.main{height:90vh}.cards{grid-template-columns:1fr}}
</style>
@endverbatim
</head>
<body class="list">
<div class="grid"><h1 id="listTitle"></h1><div class="cards14" id="cards14"></div></div>
<div class="app">
  <aside class="side">
    <div class="photo"><img id="photo" alt=""></div>
    <div class="who"><div class="kicker" id="kicker"></div><div class="name" id="name"></div></div>
    <div class="timer" id="timer">
      <div class="ring"><svg viewBox="0 0 200 200"><circle class="track" cx="100" cy="100" r="90"/><circle class="arc" id="arc" cx="100" cy="100" r="90"/></svg>
        <div class="digits"><b id="clock">05:00</b><span id="state">الوقت المتاح</span></div></div>
      <div class="btns"><button class="btn go" id="start">▶ ابدأ</button><button class="btn" id="reset">⟲ إعادة</button></div>
    </div>
  </aside>
  <section class="main">
    <div class="corner" id="corner"></div>
    <nav class="tabs" id="tabs"></nav>
    <div class="stage" id="stage"></div>
    <div class="nav"><button class="btn" id="prev">→ السابق</button><div class="dots" id="dots"></div><button class="btn" id="next">التالي ←</button></div>
  </section>
</div>
<script>var DATA = {!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, BACK = {!! json_encode($backUrl, JSON_HEX_TAG) !!};</script>
@verbatim
<script>
var C = DATA.candidates;
function $(i) { return document.getElementById(i); }
function iso(x) { return String(x).replace(/\(([A-Za-z0-9][^()؀-ۿ]*)\)/g, '(⁦$1⁩)'); }
function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = iso(x); return e; }
var cand = 0, page = 0;

function draw() {
  if (!C[cand].pages.length) { $('stage').innerHTML = '<div class="none">لم يُضف نص هذا المرشح بعد</div>'; $('tabs').textContent = ''; $('dots').textContent = ''; $('prev').style.visibility = $('next').style.visibility = 'hidden'; return; }
  var p = C[cand].pages[page], box = el('div', p.image ? 'page pic' : 'page'), head = el('div', 'head');
  // a picture page shows only the picture; otherwise the heading and the typed blocks
  if (p.image) { var im = new Image(); im.alt = p.title; im.src = p.image; box.appendChild(im); }
  else { head.appendChild(el('div', 'over', p.over)); head.appendChild(el('h2', '', p.title)); box.appendChild(head); }
  if (p.lead && p.lead.length) { var l = el('div', 'lead'); p.lead.forEach(function (x) { l.appendChild(el('p', '', x)); }); box.appendChild(l); }
  if (p.para && p.para.length) { var pa = el('div', 'para'); p.para.forEach(function (x) { pa.appendChild(el('p', '', x)); }); box.appendChild(pa); }
  if (p.timeline && p.timeline.length) { var tl = el('div', 'timeline'); p.timeline.forEach(function (x, i) { var r = el('div', 't'); r.style.animationDelay = (i * 70) + 'ms'; r.appendChild(el('b', '', x[0])); r.appendChild(el('span', '', x[1])); tl.appendChild(r); }); box.appendChild(tl); }
  if (p.cards && p.cards.length) { var cs = el('div', 'cards'); p.cards.forEach(function (x, i) { var c = el('div', 'card'); c.style.animationDelay = (i * 110) + 'ms'; var h = el('h3'); if (p.numbered) h.appendChild(el('i', '', String(i + 1))); h.appendChild(el('span', '', x[0])); c.appendChild(h); c.appendChild(el('p', '', x[1])); cs.appendChild(c); }); box.appendChild(cs); }
  $('stage').textContent = ''; $('stage').appendChild(box); fit(box);
  $('tabs').textContent = '';
  C[cand].pages.forEach(function (x, i) { var b = el('button', 'tab' + (i === page ? ' on' : ''), x.tab); b.onclick = function () { page = i; draw(); }; $('tabs').appendChild(b); });
  $('dots').textContent = ''; C[cand].pages.forEach(function (x, i) { $('dots').appendChild(el('i', i === page ? 'on' : '')); });
  $('prev').style.visibility = page ? '' : 'hidden'; $('next').style.visibility = page < C[cand].pages.length - 1 ? '' : 'hidden';
}
// the biggest text size at which the whole page fits without scrolling
function fit(box) {
  if (box.classList.contains('pic')) return;
  var lo = 1.2, hi = 3.6;
  for (var i = 0; i < 12; i++) {
    var mid = (lo + hi) / 2; box.style.setProperty('--fs', mid + 'vh'); box.style.justifyContent = 'flex-start';
    var pad = parseFloat(getComputedStyle(box).paddingBottom), last = box.lastElementChild;
    if (last.offsetTop + last.offsetHeight <= box.clientHeight - pad) lo = mid; else hi = mid;
  }
  box.style.setProperty('--fs', lo + 'vh'); box.style.justifyContent = 'center';
}
/* full screen: one button on the list and one on a candidate's page (also the F key); it stays full screen when moving between them */
function toggleFull() { if (document.fullscreenElement) document.exitFullscreen(); else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen(); }
function fsLabel() { return document.fullscreenElement ? 'Exit full screen' : 'Full screen'; }
function fsButton() { var b = el('button', 'tab fsbtn', fsLabel()); b.onclick = function () { b.blur(); toggleFull(); }; return b; }
document.addEventListener('fullscreenchange', function () { document.querySelectorAll('.fsbtn').forEach(function (b) { b.textContent = fsLabel(); }); });
document.addEventListener('keydown', function (e) { if (e.key === 'f' || e.key === 'F' || e.key === 'ب') toggleFull(); });
document.querySelector('.grid').appendChild(fsButton());
$('listTitle').textContent = 'المرشحون لعضوية ' + DATA.title; $('kicker').textContent = 'المرشح لعضوية المجلس السياسي';
function backLink() { var a = el('a', 'tab fsbtn', 'Back'); a.href = BACK; return a; }
document.querySelector('.grid').appendChild(backLink()).classList.add('backlink');
function backButton() { var b = el('button', 'tab back', '→ المرشحون'); b.onclick = function () { location.hash = ''; }; return b; }
$('corner').appendChild(fsButton()); $('corner').appendChild(backButton());
function choose(i) { cand = i; page = 0; $('photo').src = C[i].photo; $('name').textContent = C[i].name; C[i].pages.forEach(function (x) { if (x.image) new Image().src = x.image; }); reset(); document.body.classList.remove('list'); draw(); }
// "#<member number>" is that candidate's page, no "#" is the list (so the browser's own back button works too)
function route() {
  var h = location.hash.slice(1).split('-'), i = -1;
  C.forEach(function (c, n) { if (String(c.id) === h[0]) i = n; });
  if (i < 0) { reset(); document.body.classList.add('list'); return; }
  choose(i); if (h[1] && C[i].pages[+h[1]]) { page = +h[1]; draw(); }
}
$('cards14').style.setProperty('--cols', C.length > 7 ? Math.ceil(C.length / 2) : Math.max(1, C.length));
C.forEach(function (c, n) {
  var b = el('button', 'pick'), ph = el('div', 'ph'), im = new Image(); b.style.animationDelay = (n * 45) + 'ms';
  im.src = c.photo; im.alt = ''; ph.appendChild(im); b.appendChild(ph); b.appendChild(el('b', '', c.name));
  b.onclick = function () { location.hash = c.id; }; $('cards14').appendChild(b);
});

/* five minutes */
var TOTAL = 300, left = TOTAL * 1000, endAt = 0, tick = null, L = 2 * Math.PI * 90;
function paint() {
  var s = Math.ceil(left / 1000), t = $('timer');
  $('clock').textContent = ('0' + Math.floor(s / 60)).slice(-2) + ':' + ('0' + (s % 60)).slice(-2);
  $('arc').style.strokeDasharray = L; $('arc').style.strokeDashoffset = L * (1 - left / (TOTAL * 1000));
  t.className = 'timer' + (s === 0 ? ' last done' : s <= 30 ? ' last' : s <= 60 ? ' warn' : '');
  $('state').textContent = s === 0 ? 'انتهى الوقت' : tick ? 'الوقت المتبقي' : left < TOTAL * 1000 ? 'متوقف مؤقتاً' : 'الوقت المتاح';
  $('start').textContent = tick ? '❚❚ إيقاف' : (left < TOTAL * 1000 && s > 0 ? '▶ متابعة' : '▶ ابدأ');
  $('start').className = 'btn go' + (tick ? ' running' : '');
}
function stop() { clearInterval(tick); tick = null; }
function startPause() {
  if (tick) { left = Math.max(0, endAt - Date.now()); stop(); paint(); return; }
  if (left <= 0) return;
  endAt = Date.now() + left;
  tick = setInterval(function () { left = Math.max(0, endAt - Date.now()); if (left <= 0) stop(); paint(); }, 200);
  paint();
}
function reset() { stop(); left = TOTAL * 1000; paint(); }
$('start').onclick = startPause; $('reset').onclick = reset;
function go(d) { var n = page + d; if (n >= 0 && n < C[cand].pages.length) { page = n; draw(); } }
$('next').onclick = function () { go(1); }; $('prev').onclick = function () { go(-1); };
document.addEventListener('keydown', function (e) {
  if (document.body.classList.contains('list')) return;
  if (e.key === 'ArrowLeft') go(1); else if (e.key === 'ArrowRight') go(-1);
  else if (e.key === ' ') { e.preventDefault(); if (document.activeElement) document.activeElement.blur(); startPause(); }
  else if (e.key === 'r' || e.key === 'R' || e.key === 'ق') reset();
  else if (e.key === 'Escape' && !document.fullscreenElement) location.hash = '';
});
window.addEventListener('hashchange', route);
window.addEventListener('resize', function () { if (!document.body.classList.contains('list')) draw(); });
route();
function refit() { var b = document.querySelector('#stage .page'); if (b) fit(b); }
if (document.fonts) { document.fonts.ready.then(refit); document.fonts.addEventListener('loadingdone', refit); }
setTimeout(refit, 1500);
</script>
@endverbatim
</body>
</html>
