// Redeye: screens, input and sound. The server owns the rules and the saved game;
// `s` is only the latest view it sent.
{
  const R = BOOT.rules, A = self.Art;
  const $ = (id) => document.getElementById(id);
  const app = $('app'), sheet = $('sheet');
  const MUTE = 'redeye.mute';
  const store = {
    get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* storage blocked: the setting just won’t stick */ } },
  };
  const money = (n) => (n < 0 ? '−$' : '$') + Math.abs(Math.round(n)).toLocaleString('en-US');
  const short = (n) => Math.abs(n) < 100000 ? money(n) : (n < 0 ? '−$' : '$') + (Math.abs(n) >= 1e6 ? (Math.abs(n) / 1e6).toFixed(2) + 'M' : Math.round(Math.abs(n) / 1000) + 'k');
  const pct = (n) => Math.round(n * 100) + '%';
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  const good = (id) => R.goods.find((g) => g.id === id);
  const place = (id) => R.places.find((p) => p.id === id);
  const esc = (x) => String(x).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const free = () => s.bags - s.load;
  const maxBuy = (id) => s.prices[id] ? Math.min(free(), Math.floor(s.cash / s.prices[id])) : 0;
  const maxSell = (id) => s.prices[id] ? s.cargo[id] : 0;

  // Who meets you where is dealt per run; places without crew have one of two tipsters
  const CREW = {
    lender: ['Mother Quill', 'Interest never sleeps, dear. Neither do I.'],
    bags: ['Big Tam', 'False bottoms, false sides. More room in every case.'],
    papers: ['Inks', 'Wrong name, right photo. Good papers do half the talking.'],
    fixer: ['Mr Pim', 'Every file has a page that can go missing. For a fee.'],
    lookout: ['Wren', 'Quiet today. Keep your ears open and your bags shut.'],
    insider: ['Dr Vane', 'My guests pay well and ask nothing. Do be discreet.'],
  };
  const JOB = { lender: 'Lender', bags: 'Luggage', papers: 'Papers', fixer: 'Fixer' };
  const crewAt = (id) => s.crew[id] || (R.places.findIndex((x) => x.id === id) % 2 ? 'insider' : 'lookout');
  const REGIONS = { europe: 'Europe', africa: 'Africa and Gulf', asia: 'Asia Pacific', americas: 'Americas', world: 'World' };

  const flat = () => R.homes[s.flat - 1];
  const gun = () => R.guns.find((x) => x.id === s.gun);
  const stashed = () => Object.values(s.stash).reduce((a, b) => a + b, 0);
  const full = (x) => `${x.name}, ${x.calibre}`;
  const ENDING = { jailed: 'jailed', killed: 'killed', left: 'got out' };

  let view = null;
  let s = null, saved = BOOT.game, best = BOOT.best, sel = null, busy = false, signed = false, mute = !!store.get(MUTE), trade = null;

  // --- Server ---
  let sayTimer;
  function say(text, quiet) {
    const box = $('say');
    box.className = quiet ? 'quiet' : ''; box.textContent = text;
    clearTimeout(sayTimer);
    if (!quiet) sayTimer = setTimeout(() => { box.textContent = ''; }, 5000);
  }
  const send = (path, data) => fetch(path, {
    method: 'POST', credentials: 'same-origin', body: JSON.stringify(data || {}),
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
  });
  const isJson = (res) => (res.headers.get('Content-Type') || '').includes('json');
  let direct = false; // true once we know the web server doesn't rewrite /game to index.php
  async function post(url, data) {
    try {
      // Only the path, so the page's own http or https and host always apply
      const path = new URL(url, location.href).pathname;
      const viaIndex = path.replace(/\/(?:index\.php\/)?(game(?:\/\w+)?)$/, '/index.php/$1');
      let res = await send(direct ? viaIndex : path, data);
      if (!direct && [404, 405].includes(res.status) && !isJson(res)) {
        res = await send(viaIndex, data);
        direct = isJson(res);
      }
      if (res.status === 419) { location.reload(); return null; } // the page is too old: the game is safe on the server
      if (!isJson(res)) { say(`The web server answered with error ${res.status} instead of the game. Check its site configuration.`); return null; }
      const out = await res.json();
      if (res.ok) return out;
      say(res.status === 429 ? 'Slow down a little, then try again.' : out.message || 'The server had a problem. Try again.');
      if ('game' in out) { s = out.game; saved = s; sel = null; closeSheet(); render(); }
      if (out.best) best = out.best;
    } catch { say('No answer from the server. Check the connection and try again.'); }
    return null;
  }
  // One move at a time. Returns true once the server has accepted it.
  async function act(action, id, amount) {
    if (busy) return false;
    busy = true;
    const out = await post(BOOT.urls.act, { action, id, amount, rev: s.rev });
    busy = false;
    if (!out) return false;
    s = saved = out.game;
    if (out.best) best = out.best;
    if (s.over) { saved = null; signed = false; closeSheet(); }
    return true;
  }

  // --- Sound: short tones made on the spot ---
  let audio;
  function tone(notes) {
    if (mute) return;
    try {
      audio = audio || new (self.AudioContext || self.webkitAudioContext)();
      audio.resume();
      notes.forEach(([f, at, len, type = 'triangle']) => {
        const o = audio.createOscillator(), v = audio.createGain(), t = audio.currentTime + at;
        o.type = type; o.frequency.value = f;
        v.gain.setValueAtTime(0.0001, t); v.gain.exponentialRampToValueAtTime(0.12, t + 0.015); v.gain.exponentialRampToValueAtTime(0.0001, t + len);
        o.connect(v).connect(audio.destination); o.start(t); o.stop(t + len + 0.05);
      });
    } catch { /* no audio here */ }
  }
  // A jet passing from left to right: filtered noise for the air, a falling low tone for the engine
  function jet(ctx, out, seconds) {
    const t = ctx.currentTime, peak = t + seconds * 0.45, end = t + seconds;
    const noise = ctx.createBufferSource(), buf = ctx.createBuffer(1, Math.ceil(ctx.sampleRate * seconds), ctx.sampleRate), d = buf.getChannelData(0);
    for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
    noise.buffer = buf;
    const air = ctx.createBiquadFilter(), engine = ctx.createOscillator(), hum = ctx.createGain(), vol = ctx.createGain(), pan = ctx.createStereoPanner();
    air.type = 'bandpass'; air.Q.value = 0.8;
    air.frequency.setValueAtTime(250, t); air.frequency.exponentialRampToValueAtTime(2400, peak); air.frequency.exponentialRampToValueAtTime(180, end);
    engine.type = 'sawtooth';
    engine.frequency.setValueAtTime(130, t); engine.frequency.setValueAtTime(130, peak - seconds * 0.1); engine.frequency.exponentialRampToValueAtTime(70, end);
    hum.gain.value = 0.07;
    vol.gain.setValueAtTime(0, t); vol.gain.linearRampToValueAtTime(0.1, t + seconds * 0.12); vol.gain.exponentialRampToValueAtTime(0.75, peak); vol.gain.exponentialRampToValueAtTime(0.08, t + seconds * 0.88); vol.gain.linearRampToValueAtTime(0, end);
    pan.pan.setValueAtTime(-0.8, t); pan.pan.linearRampToValueAtTime(0.8, end);
    noise.connect(air).connect(vol); engine.connect(hum).connect(vol); vol.connect(pan).connect(out);
    noise.start(t); engine.start(t); noise.stop(end); engine.stop(end);
  }
  function swoosh(seconds) {
    if (mute) return;
    try {
      audio = audio || new (self.AudioContext || self.webkitAudioContext)();
      audio.resume();
      jet(audio, audio.destination, seconds);
    } catch { /* no audio here */ }
  }
  const SFX = {
    buy: [[220, 0, 0.12], [165, 0.07, 0.16]], sell: [[523, 0, 0.1], [784, 0.07, 0.22]],
    good: [[392, 0, 0.12], [494, 0.09, 0.12], [659, 0.18, 0.3]], bad: [[196, 0, 0.2], [139, 0.16, 0.4]],
  };

  const rumourText = (r) => `${good(r.good).name} is ${r.kind === 'short' ? 'running short in' : 'flooding'} ${/^United|^Nether/.test(place(r.place).name) ? 'the ' : ''}${place(r.place).name}`;
  const when = (r) => `days ${r.start} to ${Math.min(r.end, s.days)}`;

  // --- Screens ---
  const scores = (days) => `<section class="board"><h2>${days} days</h2><ol>${best[days].map((b) => `<li><span>${b.name ? esc(b.name) : 'Unsigned'}<small>${ENDING[b.outcome] || 'got out'} on day ${b.day}</small></span><b class="num">${money(b.score)}</b></li>`).join('') || '<li><span>No runs yet. The top spot is free.</span></li>'}</ol></section>`;
  const allScores = () => `<h2 class="boards-title">High scores</h2><div class="boards">${R.plans.map((x) => scores(x.days)).join('')}</div>`;

  function title() {
    app.innerHTML = `<div class="poster"><div class="pic">${A.sunset()}</div><div class="words"><div>
      <h1>Redeye</h1><p>You have a suitcase, $2,000 and 30 or 90 days. You owe Mother Quill $5,000, and it grows every day. Buy cheap in one country, sell dear in another, and get out before anyone reads your file.</p>
      <div class="row">${saved ? `<button class="main" id="resume" data-act="resume">Continue day ${saved.day} of ${saved.days}</button><button id="new" data-act="new">New game</button>` : '<button class="main" id="new" data-act="new">Start flying</button>'}</div></div>
      <ul class="tips">
        <li>${A.goodIcon('cocaine')}<span>${R.places.length} countries. Each is cheap for one of the goods and pays well for another, and it changes every run.</span></li>
        <li>${A.goodIcon('amph')}<span>Contacts pass on rumours of shortages and gluts. Most are true.</span></li>
        <li>${A.goodIcon('oxy')}<span>Selling draws heat, and heat draws customs. Three strikes and you’re done.</span></li></ul>
      <div class="full">${allScores()}</div></div></div>`;
  }

  function stat(name, val, bar) { return `<div><dt>${name}</dt><dd class="num">${val}</dd>${bar || ''}</div>`; }
  const meter = (v, hot) => `<div class="bar ${hot ? 'hot' : ''}"><i style="width:${Math.round(v * 100)}%"></i></div>`;

  function item(g) {
    const price = s.prices[g.id], have = s.cargo[g.id], ev = s.events[g.id];
    const pos = price ? Math.max(0, Math.min(1, (price / g.base - 0.4) / 1.4)) : 0;
    return `<div class="item">${A.goodIcon(g.id)}<div><b>${g.name} ${ev ? `<span class="tag">${ev === 'short' ? 'Shortage' : 'Glut'}</span>` : ''}</b>
      ${price ? `<div class="gauge" role="img" aria-label="${pos < 0.35 ? 'Cheap' : pos > 0.6 ? 'Dear' : 'Fair'} for ${g.name}"><i style="left:${pos * 100}%"></i></div>` : ''}
      ${have ? `<small>${have} packed, paid ${money(s.paid[g.id])}</small>` : `<small>${price ? `Pack of ${g.unit}` : 'Nobody is dealing today'}</small>`}</div>
      <div class="price num">${price ? money(price) : '–'}</div>
      <div class="acts"><button id="buy-${g.id}" data-act="buy" data-id="${g.id}" aria-label="Buy ${g.name}" ${maxBuy(g.id) ? '' : 'disabled'}>Buy</button><button class="sand" id="sell-${g.id}" data-act="sell" data-id="${g.id}" aria-label="Sell ${g.name}" ${maxSell(g.id) ? '' : 'disabled'}>Sell</button></div></div>`;
  }

  function services() {
    const kind = s.crew[s.at];
    if (kind === 'lender') return `<div class="row" style="margin:0">${s.debt ? `<button id="repay" data-act="repay" ${s.cash ? '' : 'disabled'}>Pay the debt</button>` : ''}<button id="borrow" data-act="borrow" ${s.borrowLimit ? '' : 'disabled'}>Borrow more</button></div>`;
    if (kind === 'bags') { const b = s.nextBags; return `<div><button id="bags" data-act="bags" ${b && s.cash >= b.cost ? '' : 'disabled'}>${b ? `Get luggage for ${b.size}: ${money(b.cost)}` : 'Your luggage can’t get any bigger'}</button></div>`; }
    if (kind === 'papers') return `<div><button id="papers" data-act="papers" ${!s.papers && s.cash >= R.papersCost ? '' : 'disabled'}>${s.papers ? 'You carry first-rate papers' : `Buy forged papers for ${money(R.papersCost)}: bluff better`}</button></div>`;
    if (kind === 'fixer') { const c = s.fixerCost; return `<div><button id="fixer" data-act="fixer" ${s.heat >= 1 && s.cash >= c ? '' : 'disabled'}>${s.heat >= 1 ? `Lose some paperwork for ${money(c)}: heat down 50` : 'No heat to lose'}</button></div>`; }
    return '';
  }

  // Shown while you are in your home country
  function homeCard() {
    if (s.at !== s.home) return '';
    const f = flat(), next = R.plans.find((x) => x.days === s.days).property && R.homes[s.flat], cost = next ? next.price - f.price : 0, room = f.stash - stashed(), mine = gun();
    const rows = R.goods.filter((g) => s.cargo[g.id] || s.stash[g.id]).map((g) => `<li>${A.goodIcon(g.id)}<span><b>${g.name}</b><small>${s.stash[g.id]} in stash, ${s.cargo[g.id]} in luggage</small></span>
      <button id="stash-${g.id}" data-act="stash" data-id="${g.id}" aria-label="Put ${g.name} in the stash" ${s.cargo[g.id] && room ? '' : 'disabled'}>Store</button><button class="sand" id="take-${g.id}" data-act="take" data-id="${g.id}" aria-label="Take ${g.name} from the stash" ${s.stash[g.id] && free() ? '' : 'disabled'}>Take</button></li>`).join('');
    const ware = (act, id, icon, name, price, odds, owned, worse) => `<li>${A.weapon(icon)}<span><b>${name}</b><small>+${pct(odds)} in a fight</small></span><button id="${act}-${icon}" data-act="${act}" data-id="${id}" ${owned || worse || s.cash < price ? 'disabled' : ''}>${owned ? 'Yours' : worse ? 'Weaker' : money(price)}</button></li>`;
    return `<section class="card homecard"><div class="view">${A.home(s.flat, f.name)}<h2>${f.name}<small>Your home. Stash ${stashed()} of ${f.stash}</small></h2></div>
      <div class="pad trip"><p>${f.text}</p>${next ? `<button class="main" id="home-up" data-act="moveup" ${s.cash >= cost ? '' : 'disabled'}>Move to a ${next.name.toLowerCase()} for ${money(cost)}<small>Stash for ${next.stash} packs, and lying low takes off ${next.hide} heat. Get out alive and the full ${money(next.price)} counts in your score</small></button>` : ''}
      <button id="lielow" data-act="lielow" ${s.day < s.days ? '' : 'disabled'}>Lie low for a day<small>${s.heat >= 1 ? `Heat down ${Math.round(Math.min(s.heat, f.hide))}, to ${Math.round(Math.max(0, s.heat - f.hide))}%` : 'You have no heat, but tomorrow brings new prices'}${s.debt ? '. The debt still grows' : ''}</small></button>
      <h3>Stash</h3><p class="dim">Nobody searches your home. Packs here are safe on every trip.</p>${rows ? `<ul class="wares">${rows}</ul>` : '<p>Nothing to store yet.</p>'}
      <h3>Gun store</h3><p class="dim">You survive ${pct(s.fight)} of fights as you are. One gun at a time.</p><ul class="wares">${R.guns.map((x) => ware('gun', x.id, x.id, full(x), x.price, x.odds, x.id === s.gun, mine && x.odds < mine.odds)).join('')}${ware('armor', '', 'armor', R.armor.name, R.armor.price, R.armor.odds, s.armor)}</ul></div></section>`;
  }

  function courierButton(to) {
    const out = s.couriers.find((x) => x.to === to), cost = s.trips[to].courier, w = s.trips[to].fly;
    if (out) return `<p>Your courier ${out.due > s.day ? `lands on day ${out.due}` : 'is there'} and reports prices until day ${out.until}.</p>`;
    const why = s.couriers.length >= R.courier.max ? `You already have ${R.courier.max} out` : s.day + w.days > s.days ? 'Too far for the days left' : `Lands in ${w.days} day${w.days > 1 ? 's' : ''}, reports prices for ${R.courier.stay} days`;
    return `<button id="courier" data-act="courier" data-id="${to}" ${s.cash < cost || s.couriers.length >= R.courier.max || s.day + w.days > s.days ? 'disabled' : ''}>Send a courier to scout, ${money(cost)}<small>${why}</small></button>`;
  }

  const tabs = () => `<div class="tabs" role="group" aria-label="Map region">${Object.entries(REGIONS).map(([k, v]) => `<button id="tab-${k}" data-act="tab" data-id="${k}" aria-pressed="${view === k}">${v}</button>`).join('')}</div>`;
  // A shortage or glut that is on right now, if you can see it: 'short', 'glut' or undefined
  const now = (id, g) => (s.known[id] || {})[g];
  const nowText = (id, g) => ({ short: ' (shortage now)', glut: ' (glut now)' })[now(id, g)] || '';
  const mark = (kind) => `<svg class="now ${kind}" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="7.2"/><path d="${kind === 'short' ? 'M8 3.6L12 10.6L4 10.6Z' : 'M8 12.4L4 5.4L12 5.4Z'}"/></svg>`;
  const arrow = (id, g) => (now(id, g) ? mark(now(id, g)) : '');

  const chips = () => view === 'world' ? '' : `<div class="chips">${R.places.filter((x) => x.region === view).map((x) => {
    const t = s.traits[x.id], job = JOB[s.crew[x.id]], here = x.id === s.at;
    return `<button id="spot-${x.id}" class="chip" data-act="spot" data-id="${x.id}" aria-pressed="${x.id === sel}" ${here ? 'disabled' : ''}><b>${x.name}</b><span class="hidden">, usually cheap for ${good(t.cheap).name}${nowText(x.id, t.cheap)}, usually pays well for ${good(t.dear).name}${nowText(x.id, t.dear)}</span><span class="tr" aria-hidden="true"><i class="lo">${A.goodIcon(t.cheap)}${arrow(x.id, t.cheap)}</i><i class="hi">${A.goodIcon(t.dear)}${arrow(x.id, t.dear)}</i></span><small>${here ? 'You are here' : (x.id === s.home ? 'Home' : '') || (s.couriers.some((k) => k.to === x.id) ? 'Courier out' : '') || job || x.city}</small></button>`;
  }).join('')}</div>`;

  function trip() {
    if (s.day >= s.days) return `<div class="pad trip"><p>This is the last day. Sell what you can: goods you still carry count for only half price.</p><button class="main" id="leave" data-act="leave">Retire</button></div>`;
    const key = `<p class="key"><span><i class="lo"></i> usually cheap</span><span><i class="hi"></i> usually pays well</span><span>${mark('short')} shortage now</span><span>${mark('glut')} glut now</span></p>`;
    if (!sel) return `<div class="pad trip">${view === 'world' ? '<p>Pick a country on the map, or a region above.</p>' : key + chips()}</div>`;
    const seen = s.seen[sel], t = s.traits[sel], job = JOB[s.crew[sel]];
    const way = (f) => { const w = s.trips[sel][f.id], late = s.day + w.days > s.days, poor = w.fare > s.cash; return `<button class="${f.id === 'fly' ? 'main' : 'sand'}" id="go-${f.id}" data-act="go" data-id="${f.id}" ${late || (poor && f.id === 'charter') ? 'disabled' : ''}>${f.name}, ${money(w.fare)}<small>${late ? 'Too far for the days left' : `${w.days} day${w.days > 1 ? 's' : ''}, ${s.load ? pct(w.risk) + ' customs risk' : 'nothing to find'}${poor && f.id === 'fly' ? '. Shortfall goes on the debt' : ''}`}</small></button>`; };
    return `<div class="pad trip"><h3>${place(sel).city}, ${place(sel).name}</h3><p>Usually cheap for ${good(t.cheap).name}, usually pays well for ${good(t.dear).name}.${Object.entries(s.known[sel] || {}).map(([g, k]) => ` <b>${good(g).name}: ${k === 'short' ? 'shortage' : 'glut'} right now.</b>`).join('')}${job ? ` ${CREW[s.crew[sel]][0]} works here (${job.toLowerCase()}).` : ''}</p>
      <div class="ways">${R.flights.map(way).join('')}</div>${courierButton(sel)}
      ${seen ? `<p>${seen.courier ? `Your courier’s prices from day ${seen.day}:` : `Prices on day ${seen.day}, when you were last there:`}</p><div class="last">${R.goods.map((g) => `<div>${A.goodIcon(g.id)}<span class="num">${seen.prices[g.id] ? money(seen.prices[g.id]) : 'none'}</span></div>`).join('')}</div>` : ''}
      ${chips()}</div>`;
  }

  function board() {
    const pl = place(s.at), role = crewAt(s.at), [who, line] = CREW[role], focus = document.activeElement && document.activeElement.id;
    if (sel === s.at) sel = null;
    view = view || pl.region;
    app.innerHTML = `<header><div class="in"><h1>Redeye</h1><dl class="stats">
        ${stat('Day', `${s.day} of ${s.days}`, meter(s.day / s.days))}${stat('Cash', short(s.cash))}${stat('Debt', short(s.debt))}
        ${stat('Luggage', `${s.load}/${s.bags}`, meter(s.load / s.bags))}${stat('Heat', `${Math.round(s.heat)}%`, meter(s.heat / 100, true))}</dl>
        <button id="mute" data-act="mute" aria-pressed="${mute}">${mute ? 'Sound off' : 'Sound on'}</button><button id="menu" data-act="menu">Menu</button></div></header>
      <main><div class="col">
        <section class="card scene"><div class="view">${A.scene(s.at, role, `${who} in ${pl.city}, ${pl.name}`)}<h2>${pl.name}<small>${pl.city}</small></h2></div>
          ${s.news ? `<p class="news ${s.news.tone}-t">${s.news.text}</p>` : ''}
          <div class="talk"><p><span class="who">${who}:</span> ${s.tips.length ? `“Word is that ${s.tips.map((r) => `${rumourText(r)}, ${when(r)}`).join('. And ')}.”` : `“${line}”`}</p>${services()}</div></section>
        <section class="card market"><div class="head"><h2>Today’s prices</h2><span>${free()} free in luggage</span></div><div class="goods">${R.goods.map(item).join('')}</div></section><section class="card pad notebook"><h2 style="margin-bottom:12px">Notebook</h2><ul class="notes">
          ${s.heard.map((r) => `<li>${A.goodIcon(r.good)}<span>${rumourText(r)}, ${when(r)}</span></li>`).join('') || '<li style="display:block">No live rumours. Contacts share them when you land.</li>'}
          ${s.couriers.map((k) => `<li class="wide">Courier ${k.due > s.day ? `flying to ${place(k.to).name}, lands day ${k.due}` : `in ${place(k.to).name} until day ${k.until}`}</li>`).join('')}
          <li class="wide">Home: ${place(s.home).name}, ${flat().name.toLowerCase()}, ${stashed()} of ${flat().stash} stashed</li>
          <li class="wide">Carrying: ${gun() ? full(gun()) : 'no gun'}, ${s.armor ? 'body armor' : 'no armor'}. ${pct(s.fight)} to survive a fight</li>
          <li style="display:block">Strikes: ${s.strikes} of 3. Debt grows 5% a day. Retiring now would net you <b class="num">${money(s.worth)}</b>.</li></ul>${s.debt && s.crew[s.at] !== 'lender' ? `<button class="wire" id="wire" data-act="wire" ${s.cash >= s.wireCost ? '' : 'disabled'}>Clear the debt from here for ${money(s.wireCost)}<small>Twice what you owe. Mother Quill takes it at face value in person</small></button>` : ''}</section></div>
      <div class="col"><section class="card map">${tabs()}${A.map(s, sel, view)}${trip()}</section>
        ${homeCard()}</div></main>`;
    if (focus && $(focus) && !sheet.open) $(focus).focus({ preventScroll: true });
  }

  function ending() {
    const o = s.over;
    app.innerHTML = `<div class="poster"><div class="pic">${o.how === 'jailed' ? A.customs() : o.how === 'killed' ? A.rival() : A.dawn()}</div><div class="words"><div>
      <h1>${o.rank}</h1><p>${o.text}</p><div class="row"><button class="main" id="new" data-act="new">Play again</button><button id="home" data-act="home">Title screen</button></div></div>
      <div><p>Net worth after debt, day ${o.day} of ${s.days}</p><p class="big num">${money(o.score)}</p>
      ${signed ? '' : `<form class="sign" id="sign-form"><label>Sign the ${s.days}-day high-score table<input id="name" maxlength="20" required autocomplete="nickname"></label><button class="sand" id="sign">Sign</button></form>`}
      <p>${flat().name} in ${place(s.home).name}, ${stashed()} packs in the stash.${o.homeValue ? ` The apartment adds ${money(o.homeValue)} to your score.` : ''}</p>
      </div><div class="full">${allScores()}</div></div></div>`;
  }
  function render() { if (!s) title(); else if (s.over) ending(); else { board(); if (s.encounter) customsSheet(); } }

  // --- Dialogs ---
  function open(html, wide) { sheet.className = wide ? 'wide' : ''; sheet.innerHTML = html; if (!sheet.open) sheet.showModal(); }
  function closeSheet() { if (sheet.open) sheet.close(); }
  sheet.addEventListener('cancel', (ev) => { if (s && s.encounter) ev.preventDefault(); });
  sheet.addEventListener('close', () => { if (s && s.encounter && !s.over) customsSheet(); });
  sheet.addEventListener('click', (ev) => { if (ev.target === sheet && !(s && s.encounter)) closeSheet(); });

  function amount(kind, id) {
    const g = id && good(id), price = g ? s.prices[id] : 1;
    const spec = {
      buy: () => ({ title: `Buy ${g.name}`, max: maxBuy(id), sum: (n) => ['Cost', money(n * price)], note: () => `${money(price)} per pack of ${g.unit}. ${free()} free in your luggage.` }),
      sell: () => ({ title: `Sell ${g.name}`, max: maxSell(id), sum: (n) => { const d = n * (price - s.paid[id]); return [d >= 0 ? 'Profit' : 'Loss', `${money(Math.abs(d))} on ${money(n * price)}`]; }, note: (n) => `${money(price)} each, paid ${money(s.paid[id])}. Heat up ${(g.heat * n).toFixed(1)}.` }),
      repay: () => ({ title: 'Pay the debt', max: Math.min(s.cash, s.debt), sum: (n) => ['Still owed', money(s.debt - n)], note: () => `You have ${money(s.cash)}${s.cash < s.debt ? `, not enough to clear all ${money(s.debt)}` : ''}.` }),
      stash: () => ({ title: `Store ${g.name}`, max: Math.min(s.cargo[id], flat().stash - stashed()), sum: (n) => ['In stash after', String(s.stash[id] + n)], note: () => `${flat().stash - stashed()} packs of room at home.` }),
      take: () => ({ title: `Take ${g.name}`, max: Math.min(s.stash[id], free()), sum: (n) => ['Left in stash', String(s.stash[id] - n)], note: () => `${free()} free in your luggage.` }),
      borrow: () => ({ title: 'Borrow more', max: s.borrowLimit, sum: (n) => ['New debt', money(s.debt + n)], note: () => 'Mother Quill lends until you owe $15,000. It all grows 5% a day.' }),
    }[kind]();
    trade = { kind, id, ...spec };
    const start = kind === 'borrow' ? Math.min(1000, spec.max) : spec.max;
    open(`<form class="pad" id="amount-form"><div class="${g ? 'top' : ''}">${g ? A.goodIcon(id) : ''}<h2 id="sheet-title">${spec.title}</h2></div><p id="note"></p>
      <input type="range" id="slide" min="1" max="${spec.max}" value="${start}" aria-label="Amount">
      <div class="amt"><input type="number" id="amount" inputmode="numeric" min="1" max="${spec.max}" value="${start}" aria-label="Exact amount"><button type="button" class="quiet" data-act="half">Half</button><button type="button" class="quiet" data-act="max">Max ${spec.max.toLocaleString('en-US')}</button></div>
      <p class="sum num"><span id="sum-k"></span><span id="sum-v"></span></p>
      <div class="amt"><button class="main" id="confirm">${spec.title}</button><button type="button" class="quiet" data-act="close">Cancel</button></div></form>`);
    setAmount(start); $('confirm').focus();
  }
  function setAmount(n, from) {
    const ok = Number.isInteger(n) && n >= 1 && n <= trade.max, m = ok ? n : 0;
    if (from !== 'amount') $('amount').value = n;
    if (from !== 'slide' && ok) $('slide').value = n;
    const [k, v] = trade.sum(m);
    $('sum-k').textContent = k; $('sum-v').textContent = v;
    $('note').textContent = trade.note(m); $('confirm').disabled = !ok;
  }
  sheet.addEventListener('input', (ev) => { if (ev.target.id === 'slide' || ev.target.id === 'amount') setAmount(Number(ev.target.value), ev.target.id); });
  sheet.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const n = Number($('amount').value), { kind, id } = trade;
    $('confirm').disabled = true;
    if (!await act(kind, id, n)) { if ($('confirm')) $('confirm').disabled = false; return; }
    tone(kind === 'sell' || kind === 'borrow' ? SFX.sell : SFX.buy);
    if (kind === 'repay') say(s.debt ? `Paid. You still owe ${money(s.debt)}.` : 'Debt cleared. You owe nothing.');
    else say(`Done. Cash ${money(s.cash)}.`, true);
    closeSheet(); board();
  });

  function fightSheet(e) {
    const cop = e.type === 'police', short = cop && s.cash < e.bribe;
    open(`${cop ? A.police() : A.rival()}<div class="pad"><h2 id="sheet-title">${cop ? 'Police stop' : 'A rival wants your business'}</h2><p>${cop ? 'A patrol car cuts you off on the way from the airport. They want to look in the luggage.' : 'A local drug lord doesn’t like visitors. Hand it all over, or settle it here.'} You carry ${s.load} packs${gun() ? ` and a ${gun().name}` : ''}.</p><div class="choices">
      ${cop ? `<button class="main" data-act="solve" data-id="bribe">Pay them off<small>${short ? `They want ${money(e.bribe)}. You’re short, so they take all your drugs and half your cash.` : `${money(e.bribe)}, and they forget your face.`}</small></button>` : '<button class="main" data-act="solve" data-id="yield">Give up everything you carry<small>All drugs and your gun. You keep your cash and armor.</small></button>'}
      <button data-act="solve" data-id="fight">Fight<small>${pct(s.fight)} chance to survive. ${cop ? 'Win: keep everything, heat up 25.' : 'Win: keep everything and take some cash.'} Lose: you die and the run ends. Only your home and stash count.</small></button></div></div>`, true);
  }

  function customsSheet() {
    const e = s.encounter;
    if (e.type !== 'customs') return fightSheet(e);
    open(`${A.customs()}<div class="pad"><h2 id="sheet-title">Anything to declare?</h2><p>An officer waves you over to the scanner. ${s.load} units in your luggage. Strikes: ${s.strikes} of 3.</p><div class="choices">
      <button class="main" data-act="solve" data-id="run">Bluff your way through<small>${pct(s.escape)} chance. If caught: lose all drugs and any gun, a fifth of your cash, and take a strike.</small></button>
      <button data-act="solve" data-id="dump">Abandon half on the carousel<small>They stop to search it. Heat down 15.</small></button>
      <button data-act="solve" data-id="bribe" ${s.cash >= e.bribe ? '' : 'disabled'}>Slip the officer an envelope<small>${money(e.bribe)}${s.cash >= e.bribe ? ', no questions asked.' : ', more than you have.'}</small></button></div></div>`, true);
  }

  async function takeOff(flight) {
    if (busy || !sel) return;
    // Show the whole flight, also when it leaves the region on the map
    if (place(sel).region !== place(s.at).region && view !== 'world') { view = 'world'; board(); }
    const path = $('route'), ship = $('plane');
    document.querySelectorAll('main button, header button').forEach((b) => { b.disabled = true; });
    const ms = calm.matches ? 0 : s.trips[sel][flight].days > 1 ? 1500 : 1000, t0 = performance.now(), len = path.getTotalLength();
    swoosh((ms || 1000) / 1000 + 0.6); // rings out just after landing
    (function step(t) {
      if (!ms || !ship.isConnected) return;
      const k = Math.max(0, Math.min(1, (t - t0) / ms)), q = path.getPointAtLength(len * k * k * (3 - 2 * k));
      const d = len * k * k * (3 - 2 * k), a = path.getPointAtLength(Math.max(0, d - len / 100)), b = path.getPointAtLength(Math.min(len, d + len / 100));
      ship.setAttribute('transform', `translate(${q.x} ${q.y}) scale(${ship.dataset.k}) rotate(${Math.atan2(b.y - a.y, b.x - a.x) * 180 / Math.PI})`);
      if (k < 1) requestAnimationFrame(step);
    })(t0);
    // The server decides while the plane flies; show the result once both are done
    const [ok] = await Promise.all([act(flight, sel), new Promise((r) => setTimeout(r, ms))]);
    if (!ok) return render();
    sel = null; view = null;
    tone(s.encounter ? SFX.alarm : s.news ? SFX[s.news.tone] : []);
    render(); scrollTo({ top: 0, behavior: calm.matches ? 'auto' : 'smooth' });
    say(`Day ${s.day}, ${place(s.at).name}. ${s.news ? s.news.text : ''}`, true);
  }

  // A run starts by choosing where home is
  let plan = R.plans.some((x) => x.days === store.get('redeye.days')) ? store.get('redeye.days') : R.plans[0].days;
  function chooseHome() {
    const last = store.get('redeye.home');
    open(`<div class="pad"><h2 id="sheet-title">How long do you stay in?</h2><div class="plans" role="group" aria-label="Length of the run">${R.plans.map((x) => `<button id="plan-${x.days}" data-act="plan" data-id="${x.days}" aria-pressed="${x.days === plan}">${x.days} days<small>${x.name}. ${x.text}</small></button>`).join('')}</div>
      <h2>Where is home?</h2><p>You start here, in a one-bedroom apartment with room to stash ${R.homes[0].stash} packs. Mother Quill and the gun store are here too. Countries close together mean shorter, cheaper flights.</p>
      ${Object.entries(REGIONS).filter(([k]) => k !== 'world').map(([k, v]) => `<h3>${v}</h3><div class="homes">${R.places.filter((x) => x.region === k).map((x) => `<button class="${x.id === last ? 'main' : ''}" id="home-${x.id}" data-act="begin" data-id="${x.id}">${x.name}<small>${x.city}</small></button>`).join('')}</div>`).join('')}
      <button class="quiet" data-act="close">Cancel</button></div>`, true);
    sheet.scrollTop = 0;
  }

  async function start(home) {
    if (busy) return;
    store.set('redeye.home', home);
    busy = true;
    const out = await post(BOOT.urls.start, { home, days: plan });
    busy = false;
    if (!out) return;
    s = saved = out.game; sel = view = null; closeSheet(); render(); scrollTo(0, 0);
  }
  const service = async (name, id) => { if (await act(name, id)) { tone(SFX.good); board(); } };
  const ACTS = {
    plan(id) { plan = Number(id); store.set('redeye.days', plan); R.plans.forEach((x) => $(`plan-${x.days}`).setAttribute('aria-pressed', String(x.days === plan))); },
    new: chooseHome, begin: start, stash: (id) => amount('stash', id), take: (id) => amount('take', id),
    gun: (id) => service('gun', id), armor: () => service('armor'), moveup: () => service('home'), lielow: () => service('lielow'), async wire() { await service('wire'); if (!s.debt) say('Debt cleared. You owe nothing.'); }, courier: (id) => service('courier', id),
    resume() { s = saved; sel = view = null; render(); },
    home() { s = null; closeSheet(); render(); },
    spot(id) { if (!busy && id !== s.at) { sel = id; board(); } },
    tab(id) { if (!busy) { view = id; sel = null; board(); } },
    go: takeOff, buy: (id) => amount('buy', id), sell: (id) => amount('sell', id), repay: () => amount('repay'), borrow: () => amount('borrow'),
    bags: () => service('bags'), papers: () => service('papers'), fixer: () => service('fixer'),
    half: () => setAmount(Math.max(1, Math.floor(trade.max / 2))), max: () => setAmount(trade.max), close: closeSheet,
    async solve(id) {
      if (!await act('solve', id)) return;
      tone(SFX[s.news.tone]); say(s.news.text, true);
      closeSheet(); render();
    },
    mute() { mute = !mute; store.set(MUTE, mute); board(); },
    menu() { open(`<div class="pad"><h2 id="sheet-title">Menu</h2><p>Your game is saved after every move. Retiring now ends the run with a net worth of ${money(s.worth)}.</p><div class="choices"><button data-act="close">Keep playing</button><button data-act="home">Save and go to the title</button><button class="main" data-act="leave">Retire and end this run</button></div></div>`); },
    async leave() { if (await act('leave')) { render(); scrollTo(0, 0); } },
  };
  document.addEventListener('click', (ev) => { const b = ev.target.closest('[data-act]'); if (b && !b.disabled && ACTS[b.dataset.act]) ACTS[b.dataset.act](b.dataset.id); });
  app.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const out = await post(BOOT.urls.name, { name: $('name').value.trim() });
    if (out) { best = out.best; signed = true; ending(); }
  });

  self.BOOT_PLACES = R.places;
  render();
}
