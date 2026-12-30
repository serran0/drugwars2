// Redeye: people, goods, planes, customs and the map, drawn as SVG strings. Light comes from the upper left.
// The 30 country views are in scenes.js and use the helpers in Art.kit.
(function (root) {
  const W = 900, H = 420;
  let uid = 0;
  const r = (x, y, w, h, f, rx = 0) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${f}" rx="${rx}"/>`;
  const c = (x, y, rad, f, extra = '') => `<circle cx="${x}" cy="${y}" r="${rad}" fill="${f}" ${extra}/>`;
  const e = (x, y, a, b, f, extra = '') => `<ellipse cx="${x}" cy="${y}" rx="${a}" ry="${b}" fill="${f}" ${extra}/>`;
  const p = (d, f, extra = '') => `<path d="${d}" fill="${f}" ${extra}/>`;
  const l = (d, stroke, w = 3, extra = '') => `<path d="${d}" fill="none" stroke="${stroke}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" ${extra}/>`;
  const g = (x, y, body, s = 1) => `<g transform="translate(${x} ${y}) scale(${s})">${body}</g>`;
  const many = (n, f) => Array.from({ length: n }, (_, i) => f(i)).join('');
  const noise = (i) => { const v = Math.sin(i * 127.1 + 11.7) * 43758.5453; return v - Math.floor(v); };

  function sky(top, low) {
    const id = 'sky' + (++uid);
    return `<defs><linearGradient id="${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${top}"/><stop offset="1" stop-color="${low}"/></linearGradient></defs>${r(0, 0, W, H, `url(#${id})`)}`;
  }
  const cloud = (x, y, s, f) => g(x, y, p('M0 20Q4 2 26 6Q38 -14 62 0Q82 -8 92 8Q116 6 120 20Z', f), s);
  function windows(x, y, cols, rows, dx, dy, w, h, on, off) {
    return many(cols * rows, (i) => r(x + (i % cols) * dx, y + Math.floor(i / cols) * dy, w, h, noise(i + x) > 0.45 ? on : off, 1));
  }

  // --- People. Feet at 0,0, about 270 tall. ---
  function person(o) {
    const id = 'coat' + (++uid);
    const coat = o.coatPath || 'M-34 -178Q0 -196 34 -178Q52 -168 56 -120L64 -22Q0 -8 -64 -22L-56 -120Q-52 -168 -34 -178Z';
    return `<g class="person">
      ${e(6, 0, 74, 9, 'rgba(0,0,0,.28)')}
      ${p('M-30 -30L-28 -6Q-44 -4 -46 2L-8 2L-6 -30Z', o.boots)}${p('M30 -30L28 -6Q44 -4 46 2L8 2L6 -30Z', o.boots)}
      <defs><clipPath id="${id}"><path d="${coat}"/></clipPath></defs>
      ${p(coat, o.coat)}
      <g clip-path="url(#${id})">${p('M8 -200L80 -200L80 0L18 0Q26 -90 8 -200Z', 'rgba(0,0,0,.22)')}${l('M-36 -176Q-52 -160 -55 -118L-63 -24', 'rgba(255,255,255,.28)', 6)}</g>
      ${o.front || l('M0 -178L2 -16', 'rgba(0,0,0,.3)', 3) + many(3, (i) => c(-8, -140 + i * 34, 4, o.trim))}
      ${r(-12, -204, 24, 28, o.skinShade, 8)}
      ${o.collar || p('M-30 -182L0 -160L30 -182L24 -196L0 -180L-24 -196Z', o.trim)}
      ${o.hairBack || ''}
      ${p('M-29 -238Q-29 -268 0 -268Q29 -268 29 -238Q29 -196 0 -193Q-29 -196 -29 -238Z', o.skin)}
      ${p('M10 -267Q29 -262 29 -238Q29 -198 2 -193Q20 -214 10 -267Z', o.skinShade)}
      ${o.eyes || c(-12, -236, 3.4, '#1c1512') + c(9, -236, 3.4, '#1c1512') + l('M-18 -246L-7 -245M4 -245L15 -247', '#1c1512', 3)}
      ${p('M-3 -234Q-9 -221 -1 -220L3 -221Z', o.skinShade)}
      ${o.mouth || l('M-8 -210Q0 -206 9 -211', '#5b2a22', 3)}
      ${o.head || ''}${o.prop || ''}
    </g>`;
  }
  const arm = (d, col, hx, hy, skin) => l(d, col, 24) + c(hx, hy, 11, skin);

  const PEOPLE = {
    lender: () => person({
      coat: '#7d2338', trim: '#f2d9a2', boots: '#2a1218', skin: '#e9b48c', skinShade: '#c98a66',
      hairBack: c(2, -278, 19, '#cfc6bd') + p('M-34 -230Q-36 -276 0 -278Q36 -276 34 -230L24 -252Q0 -264 -24 -252Z', '#e4dcd2'),
      eyes: c(-12, -236, 10, '#fff6df', 'stroke="#3a1a1f" stroke-width="3"') + c(12, -236, 10, '#fff6df', 'stroke="#3a1a1f" stroke-width="3"') + c(-11, -235, 3, '#1c1512') + c(12, -235, 3, '#1c1512') + l('M-2 -237L2 -237', '#3a1a1f', 3),
      mouth: l('M-8 -208L8 -210', '#5b2a22', 3),
      prop: r(-34, -138, 60, 44, '#2c5a55', 4) + r(-30, -134, 52, 36, '#f2e3bd', 2) + l('M-22 -124L14 -124M-22 -115L8 -115M-22 -106L12 -106', '#9b7f58', 2.5) + arm('M-46 -158Q-66 -118 -34 -108', '#8d2c43', -32, -108, '#e9b48c') + arm('M46 -158Q66 -118 28 -112', '#5f1829', 26, -112, '#c98a66'),
    }),
    bags: () => person({
      coat: '#e2a12e', trim: '#7a4a12', boots: '#23303a', skin: '#a9683f', skinShade: '#854c2b',
      head: p('M-31 -226Q-34 -180 0 -172Q34 -180 31 -226Q22 -212 0 -216Q-22 -212 -31 -226Z', '#2b1c17') + l('M-8 -205L8 -205', '#d98d6a', 3) + p('M-32 -246Q-34 -290 0 -290Q34 -290 32 -246Z', '#c6402c') + r(-35, -256, 70, 15, '#9c2c1d', 7),
      mouth: ' ',
      prop: l('M-14 -128Q-14 -142 0 -142Q14 -142 14 -128', '#3a2a26', 6) + r(-52, -128, 100, 66, '#2f7f86', 8) + r(18, -128, 30, 66, '#225f65', 8) + r(-36, -128, 8, 66, '#f4e3bd') + r(22, -128, 8, 66, '#d9c5a2') + c(-6, -98, 10, '#d8432f') + p('M-6 -105L-1 -94L-11 -94Z', '#f4e3bd') + arm('M-46 -160Q-78 -120 -52 -88', '#efb245', -50, -86, '#a9683f') + arm('M46 -160Q76 -120 50 -88', '#b87f1c', 48, -86, '#854c2b'),
    }),
    lookout: () => person({
      coat: '#3f6b4c', trim: '#24402e', boots: '#1b2a22', skin: '#d9c09a', skinShade: '#a98f69',
      coatPath: 'M-36 -180Q0 -200 36 -180Q58 -160 62 -110L78 -18Q0 0 -78 -18L-62 -110Q-58 -160 -36 -180Z',
      head: `<path fill-rule="evenodd" fill="#4c7d5a" d="M-44 -180Q-54 -290 2 -296Q54 -290 44 -180Q0 -160 -44 -180ZM-23 -236Q-23 -206 0 -198Q23 -206 23 -236Q18 -262 0 -262Q-18 -262 -23 -236Z"/>` + p('M8 -296Q54 -288 44 -180Q36 -174 24 -172Q46 -230 8 -296Z', 'rgba(0,0,0,.22)'),
      prop: arm('M46 -156Q84 -144 80 -170', '#335a3f', 80, -174, '#a98f69') + `<g transform="rotate(10 80 -190)">${r(66, -214, 28, 46, '#1b2220', 5)}${r(69, -209, 22, 34, '#ffd66e', 2)}${l('M73 -202L87 -202M73 -195L84 -195M73 -188L87 -188', '#8a6a1c', 2.5)}</g>` + arm('M-46 -156Q-74 -120 -50 -96', '#4c7d5a', -48, -94, '#d9c09a'),
    }),
    insider: () => person({
      coat: '#f4f1e6', trim: '#d85c45', boots: '#38232b', skin: '#8a5238', skinShade: '#6b3b27',
      hairBack: p('M-40 -196Q-46 -284 0 -286Q46 -284 40 -196L24 -200L24 -250L-24 -250L-24 -200Z', '#1f1518'),
      head: p('M-31 -240Q-26 -284 4 -282Q34 -280 31 -240Q14 -262 -4 -262Q-22 -260 -31 -240Z', '#1f1518') + c(-30, -214, 4, '#f2c14e') + c(30, -214, 4, '#f2c14e'),
      mouth: p('M-8 -211Q0 -215 9 -211Q0 -203 -8 -211Z', '#d85c45'),
      prop: arm('M-46 -158Q-74 -128 -66 -96', '#fffdf4', -65, -92, '#8a5238') + arm('M46 -158Q86 -148 78 -186', '#cfcabb', 78, -190, '#6b3b27') + p('M66 -234Q66 -208 80 -206Q94 -208 94 -234Z', 'rgba(255,255,255,.55)') + p('M67 -224Q68 -208 80 -207Q92 -208 93 -224Z', '#d85c45') + l('M80 -206L80 -186M71 -184L89 -184', '#fff', 3),
    }),
    papers: () => person({
      coat: '#34495a', trim: '#e8743b', boots: '#1d1716', skin: '#edbb94', skinShade: '#c98f69',
      front: p('M-26 -150L26 -150L36 -24Q0 -14 -36 -24Z', '#a35a2e') + r(-16, -92, 32, 26, '#7e4220', 4) + l('M-24 -150L-30 -180M24 -150L30 -180', '#7e4220', 6),
      hairBack: p('M-36 -214Q-44 -280 0 -284Q46 -280 38 -206L26 -220L26 -250L-26 -250Z', '#c9462b'),
      head: p('M-30 -246Q-30 -276 0 -277Q30 -276 30 -246Q0 -256 -30 -246Z', '#c9462b') + r(-33, -270, 66, 12, '#2a2422', 5) + c(-13, -264, 13, '#2a2422') + c(13, -264, 13, '#2a2422') + c(-13, -264, 8, '#ffc65c') + c(13, -264, 8, '#ffc65c') + c(-16, -267, 3, '#fff'),
      mouth: l('M-9 -211Q2 -202 12 -213', '#5b2a22', 3),
      prop: arm('M-46 -158Q-78 -130 -64 -98', '#40596d', -64, -94, '#edbb94') + arm('M46 -158Q80 -138 72 -104', '#26374a', 72, -104, '#c98f69') + `<g transform="rotate(12 72 -120)">${r(52, -168, 44, 60, '#7d2338', 4)}${r(56, -168, 40, 60, '#93304a', 4)}${c(75, -144, 11, 'none', 'stroke="#f2c14e" stroke-width="3"')}${l('M64 -144L86 -144M75 -155L75 -133M66 -122L84 -122', '#f2c14e', 2.5)}</g>`,
    }),
    fixer: () => person({
      coat: '#243a6b', trim: '#f4c64f', boots: '#15172a', skin: '#f0c7a4', skinShade: '#cf9c78',
      front: p('M-16 -178L16 -178L10 -96L-10 -96Z', '#f7efdc') + many(3, (i) => c(0, -152 + i * 20, 3.5, '#d8432f')) + p('M-34 -178L-14 -178L-8 -92L-30 -110Z', '#31508f') + p('M34 -178L14 -178L8 -92L30 -110Z', '#1a2b52'),
      collar: p('M-18 -186L0 -176L18 -186L18 -166L0 -176L-18 -166Z', '#d8432f'),
      head: r(-26, -326, 52, 62, '#1b2444', 4) + r(-26, -284, 52, 12, '#d8432f') + e(0, -264, 44, 8, '#1b2444') + r(-22, -322, 7, 36, 'rgba(255,255,255,.2)', 3) + p('M0 -214Q-14 -224 -30 -214Q-18 -204 0 -210Q18 -204 30 -214Q14 -224 0 -214Z', '#3a2118'),
      prop: arm('M-46 -158Q-82 -128 -72 -98', '#2d4781', -72, -94, '#fff7e6') + l('M-72 -100L-72 -4', '#6b3a22', 7) + c(-72, -106, 9, '#f4c64f') + arm('M46 -158Q82 -138 84 -168', '#192a54', 85, -174, '#fff7e6') + g(85, -196, `<g transform="rotate(12)">${r(-11, -17, 22, 30, '#fffaf0', 3)}${p('M0 -10L6 -2L0 6L-6 -2Z', '#d8432f')}</g>`),
    }),
  };

  // --- Goods, 48 by 48 ---
  const shadeTone = 'rgba(0,0,0,.14)';
  const pill = (x, y, a, f, dark, mark = '') => `<g transform="translate(${x} ${y}) rotate(${a})">${c(0, 0, 9, dark)}${c(-1, -1, 8, f)}${l('M-5 -1L4 -1', dark, 1.8)}${mark}</g>`;
  const capsule = (x, y, a, f1, f2) => `<g transform="translate(${x} ${y}) rotate(${a})">${r(-14, -6, 28, 12, f1, 6)}${p('M0 -6L8 -6A6 6 0 0 1 8 6L0 6Z', f2)}${r(-10, -4, 19, 3, 'rgba(255,255,255,.45)', 1.5)}</g>`;
  const baggie = (fill, seal) => p('M9 12L39 12L42 40Q42 44 38 44L10 44Q6 44 6 40Z', '#dfeaf0') + p('M8 27Q16 22 24 26T40 25L42 40Q42 44 38 44L10 44Q6 44 6 40Z', fill) + r(8, 6, 32, 8, seal, 2) + l('M12 18L11 36', '#fff', 2.5) + p('M34 14L39 14L42 40Q42 44 38 44L33 44Q38 30 34 14Z', shadeTone);
  const GOODS = {
    tramadol: capsule(20, 15, -24, '#f7f1e0', '#3f9c6b') + capsule(28, 33, 18, '#f7f1e0', '#3f9c6b'),
    fentanyl: `<g transform="rotate(-10 24 24)">${r(5, 9, 38, 30, '#c98f62', 7)}${r(5, 9, 38, 28, '#efc199', 7)}${r(14, 15, 20, 16, '#fbe3c8', 4)}${l('M19 20L29 20M19 25L26 25', '#b57a4c', 2)}${many(4, (i) => c(9.5 + (i % 2) * 29, 14 + Math.floor(i / 2) * 18, 1.5, '#b57a4c'))}</g>`,
    heroin: p('M13 14L35 14L42 40Q42 44 38 44L10 44Q6 44 6 40Z', '#b98a5a') + p('M30 14L35 14L42 40Q42 44 38 44L30 44Q36 30 30 14Z', '#8f6539') + p('M10 5L38 5L34 15L14 15Z', '#d9b287') + r(12, 12, 24, 5, '#d8432f', 2) + c(23, 31, 7, '#f3e0c0') + l('M20 31L26 31', '#8f6539', 2),
    percocet: pill(16, 17, -20, '#ffd84d', '#c99a14') + pill(32, 21, 30, '#ffd84d', '#c99a14') + pill(22, 34, 5, '#ffe37a', '#c99a14'),
    amph: baggie('#f6c1cf', '#d8557a'),
    oxy: r(12, 13, 24, 31, '#e8873a', 4) + r(29, 13, 7, 31, '#bf6420', 3) + r(9, 4, 30, 10, '#fbf6ea', 3) + r(12, 21, 24, 15, '#fbf6ea') + l('M16 26L31 26M16 31L26 31', '#7d8a90', 2),
    meth: p('M8 30L15 12L23 27L18 42Z', '#8fd3ea') + p('M15 12L23 27L18 42Z', '#5fb0d0') + p('M20 28L29 5L38 25L30 44Z', '#c3ecf7') + p('M29 5L38 25L30 44Z', '#7cc4de') + p('M33 32L40 22L45 36L38 44Z', '#a8dff0'),
    cocaine: p('M5 17L30 8L44 15L44 32L19 43L5 35Z', '#e9e4d8') + p('M5 17L30 8L44 15L19 25Z', '#ffffff') + p('M19 25L44 15L44 32L19 43Z', '#c9c2b2') + p('M15 13.5L22 11L36 18.5L36 35.5L29 38.5L29 21Z', '#d8432f') + p('M29 21L36 18.5L36 35.5L29 38.5Z', '#a52c1e'),
  };
  const goodIcon = (id) => `<svg class="good" viewBox="0 0 48 48" aria-hidden="true">${GOODS[id]}</svg>`;

  const frame = (body, label) => `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="xMaxYMax slice" role="img" aria-label="${label}">${body}</svg>`;
  const scene = (place, who, label) => frame(root.SCENES[place]() + g(735, 404, PEOPLE[who](), 1.12), label);

  // Airliner seen from the side, nose to the right, about 460 long
  const plane = (x, y, s = 1) => g(x, y, `<g class="bob">
    ${p('M-60 6L-150 -74L-112 -74L20 6Z', '#a9402f')}
    ${p('M-196 -22L-240 -104L-196 -104L-138 -22Z', '#f2553a')}${p('M-218 -62L-240 -104L-196 -104L-166 -62Z', '#ffcb1f')}
    ${p('M-226 -20Q-170 -36 -40 -36L150 -36Q212 -34 232 -2Q214 26 150 28L-60 28Q-170 22 -226 -20Z', '#fbf3df')}
    ${p('M-226 -20Q-170 4 -40 8L230 4Q214 26 150 28L-60 28Q-170 22 -226 -20Z', '#d8c9a8')}
    ${p('M-200 -10Q-120 6 -20 8L229 4L224 11L-20 16Q-130 14 -200 -10Z', '#f2553a')}
    ${p('M178 -27Q202 -22 212 -14L184 -13Q176 -18 178 -27Z', '#2b3a40')}
    ${many(13, (i) => r(-108 + i * 21, -20, 11, 14, i === 4 || i === 9 ? '#ffcb1f' : '#3d5660', 5))}
    ${r(20, 34, 66, 26, '#8d2f21', 13)}${r(66, 34, 22, 26, '#d9cdb4', 9)}
    ${p('M-6 8L70 8L-60 98L-104 98Z', '#c9b994')}${p('M-6 8L70 8L56 18L-20 18Z', '#fbf3df')}
    ${p('M-206 -24L-146 -24L-214 8L-240 8Z', '#c9b994')}</g>`, s);

  function sky_(dawn) {
    const a = dawn ? ['#f08a5d', '#ffe6b0', '#fff6e0', '#fbd3a4', '#f3b27c', '#fff'] : ['#7c2230', '#f6924a', '#ffd98a', '#d9633f', '#a83e35', '#ffcb1f'];
    return frame(sky(a[0], a[1]) + c(560, 230, 128, a[2]) + cloud(60, 60, 1.6, a[3]) + cloud(640, 40, 1.3, a[3]) + cloud(330, 110, 0.9, a[3]) +
      p('M0 300Q70 240 150 280Q210 220 300 272Q380 232 450 284Q540 240 620 288Q700 246 780 284Q850 250 900 282L900 420L0 420Z', a[3]) +
      p('M0 350Q90 290 180 334Q260 284 350 330Q450 290 520 338Q620 300 700 340Q800 298 900 336L900 420L0 420Z', a[4]) + plane(400, 200, 1.15) +
      p('M0 400Q80 350 170 384Q260 346 340 390Q430 356 540 392Q650 352 740 390Q830 362 900 388L900 420L0 420Z', dawn ? '#fbe3bd' : '#7c2a2c'), dawn ? 'Your plane climbing into the morning' : 'A late flight above the clouds at sunset');
  }

  const cop = () => person({
    coat: '#27406b', trim: '#e9eee6', boots: '#12161c', skin: '#8f5a3c', skinShade: '#6f4229',
    front: l('M0 -178L2 -16', '#182a49', 3) + p('M-34 -146L-22 -151L-12 -146L-14 -132L-22 -125L-31 -132Z', '#ffcb1f') + r(-60, -98, 120, 13, '#12161c') + r(-8, -100, 17, 17, '#c9b994', 2) + r(-46, -96, 18, 24, '#12161c', 3),
    head: p('M-36 -250Q-46 -276 0 -286Q46 -276 36 -250Z', '#1c3056') + r(-34, -258, 68, 11, '#12161c', 3) + p('M-34 -248Q0 -236 34 -248L27 -240Q0 -230 -27 -240Z', '#12161c') + p('M-7 -272L0 -278L7 -272L5 -262L-5 -262Z', '#ffcb1f'),
    eyes: c(-12, -232, 3.4, '#120c0a') + c(9, -232, 3.4, '#120c0a') + l('M-19 -240L-6 -238M4 -238L16 -241', '#120c0a', 3.5), mouth: p('M-13 -216Q0 -222 13 -216L11 -210Q0 -215 -11 -210Z', '#241510'),
    prop: arm('M-46 -158Q-86 -140 -96 -168', '#31508a', -98, -174, '#8f5a3c') + `<g transform="rotate(-14 -98 -176)">${r(-104, -186, 46, 14, '#2b2422', 6)}${r(-112, -189, 14, 20, '#4d4446', 4)}</g>` + arm('M46 -158Q72 -124 46 -100', '#1b2e50', 44, -98, '#6f4229'),
  });
  const boss = () => person({
    coat: '#efe3cf', trim: '#7d2338', boots: '#5b2015', skin: '#d9a27a', skinShade: '#b57f58',
    front: p('M-16 -180L16 -180L6 -92L-6 -92Z', '#7d2338') + l('M-16 -180L-4 -92L0 -20M16 -180L4 -92', '#c9b994', 3) + c(4, -74, 4, '#7d2338') + p('M-40 -140L-26 -144L-24 -132L-38 -130Z', '#f2553a'),
    collar: p('M-20 -190L0 -168L20 -190L26 -176L6 -150L0 -158L-6 -150L-26 -176Z', '#93304a'),
    head: p('M-31 -236Q-36 -280 6 -280Q38 -276 31 -236L26 -250Q4 -262 -24 -252Z', '#1b1516') + l('M-20 -270Q4 -278 24 -262', '#4d4446', 3),
    eyes: r(-24, -244, 21, 14, '#15131a', 5) + r(2, -244, 21, 14, '#15131a', 5) + l('M-4 -239L3 -239M-24 -240L-29 -242M23 -240L28 -242', '#15131a', 3) + l('M-20 -241L-14 -241M6 -241L12 -241', '#8d99a0', 2.5),
    mouth: l('M-8 -208Q4 -205 11 -211', '#5b2a22', 3) + l('M10 -209L30 -203', '#7a4a26', 6) + c(32, -202, 3.6, '#f2553a'),
    prop: arm('M-46 -158Q-76 -128 -56 -100', '#fffaf0', -54, -98, '#d9a27a') + arm('M46 -158Q82 -138 74 -106', '#cdbfa4', 74, -100, '#b57f58') + l('M74 -98L82 -4', '#2b2422', 7) + c(73, -106, 9, '#ffcb1f'),
  });
  const car = (x, y, s, body, dark, extra = '') => g(x, y, e(0, 4, 190, 10, 'rgba(0,0,0,.35)') + p('M-176 -14L-172 -54Q-150 -68 -96 -70L-58 -110Q-50 -116 -38 -116L54 -116Q66 -116 76 -108L112 -70Q164 -66 174 -48L178 -14Z', body) + p('M-176 -14L-174 -34L177 -34L178 -14Z', dark) + p('M-78 -70L-48 -104L4 -104L4 -70ZM14 -70L14 -104L56 -104L92 -70Z', '#9fb8c4') + p('M-78 -70L-66 -84L4 -84L4 -70ZM14 -70L14 -84L77 -84L92 -70Z', '#6f8a98') + l('M9 -68L9 -20', dark, 3) + c(-104, -14, 28, '#15131a') + c(-104, -14, 14, '#a8a2a0') + c(110, -14, 28, '#15131a') + c(110, -14, 14, '#a8a2a0') + r(-176, -50, 12, 13, '#ffe3a0', 3) + r(166, -46, 11, 12, '#f2553a', 3) + extra, s);
  const street = (top, low, lit) => sky(top, low) + many(30, (i) => c(noise(i) * W, noise(i + 30) * 120, 1.5, '#fff')) + many(9, (i) => { const h = 130 + noise(i + 4) * 120; return r(i * 104 - 12, 330 - h, 98, h, i % 2 ? '#2b2733' : '#34303d') + windows(i * 104, 346 - h, 4, Math.floor(h / 34) - 1, 21, 32, 11, 17, lit, 'rgba(255,255,255,.05)'); }) + r(0, 330, W, 90, '#3a3438') + r(0, 330, W, 9, '#5f575a') + many(7, (i) => r(i * 140 + 10, 384, 74, 6, '#d3c7b8', 2));
  const police = () => frame(street('#161c33', '#4a3f63', '#ffd27a') + c(330, 212, 120, 'rgba(70,120,255,.16)') + c(250, 212, 110, 'rgba(255,70,60,.16)') + car(290, 374, 1.25, '#eef1ee', '#27406b', r(-34, -130, 34, 15, '#f2553a', 4) + r(6, -130, 34, 15, '#3f7bff', 4) + r(-34, -118, 74, 5, '#15131a') + r(-92, -60, 180, 18, '#27406b') + `<text x="-4" y="-46" text-anchor="middle" font-family="Overpass, Arial, sans-serif" font-weight="900" font-size="16" fill="#fff">Police</text>`) + g(735, 404, cop(), 1.12), 'A police officer stops you beside a patrol car at night');
  const rival = () => frame(street('#3a1524', '#b3402b', '#ff9d5c') + car(290, 376, 1.25, '#1f1c22', '#0f0d11', l('M-160 -52L160 -52', '#6d6261', 3)) + [[470, 0.86], [560, 0.94]].map(([x, s]) => g(x, 398, person({ coat: '#2b2730', trim: '#15131a', boots: '#0f0d11', skin: '#b98a68', skinShade: '#94694a', head: p('M-32 -248Q-34 -284 0 -284Q34 -284 32 -248Z', '#15131a') + r(-34, -254, 68, 9, '#0f0d11', 4), eyes: r(-22, -242, 19, 11, '#15131a', 4) + r(3, -242, 19, 11, '#15131a', 4) + l('M-3 -238L3 -238', '#15131a', 3), prop: arm('M-46 -158Q-62 -120 -14 -116', '#38333f', -12, -116, '#b98a68') + arm('M46 -158Q62 -124 12 -112', '#1f1c24', 12, -110, '#94694a') }), s)).join('') + g(745, 404, boss(), 1.14), 'A rival drug lord and two guards block your way');

  // --- Weapons, 96 by 60, pointing left ---
  const WEAPONS = {
    colt: p('M8 14L74 14Q80 14 80 20L80 28L8 28Z', '#59626b') + p('M8 14L74 14Q80 14 80 20L8 20Z', '#87929b') + p('M12 28L56 28L54 33L14 33Z', '#434b53') + p('M54 28L80 28L86 52Q86 56 82 56L64 56Z', '#6b4226') + p('M72 28L80 28L86 52Q86 56 82 56L77 56Z', '#4a2c18') + l('M42 33Q41 44 50 44L58 44', '#434b53', 3.5) + l('M50 33L49 40', '#2b3036', 3) + c(70, 42, 3, '#d9b287') + l('M66 17L66 25M70 17L70 25M74 17L74 25', '#434b53', 2) + r(10, 11, 4, 3, '#434b53'),
    revolver: r(4, 14, 44, 9, '#8d99a3', 2) + r(4, 14, 44, 3, '#c2ccd3', 2) + r(10, 23, 34, 5, '#6b757e', 2) + p('M44 12L74 12Q82 14 82 24L80 32L46 32Z', '#76818a') + r(46, 13, 22, 18, '#a9b4bc', 5) + l('M49 18L65 18M49 22L65 22M49 26L65 26', '#5f6971', 2) + p('M72 14L82 6L84 11L79 18Z', '#5f6971') + p('M66 31L81 27Q92 38 91 54Q84 60 76 55Q76 40 66 34Z', '#8a4a26') + p('M78 28L81 27Q92 38 91 54Q88 58 84 57Q88 42 78 28Z', '#5f2f16') + l('M50 32Q50 45 60 44L69 40', '#76818a', 3.5) + l('M59 32L57 40', '#4d565e', 3) + p('M5 14L10 9L12 14Z', '#5f6971'),
    staccato: p('M4 16L80 16L83 21L83 29L4 29Z', '#2f3338') + r(4, 16, 78, 4, '#5a6169') + p('M8 29L58 29L58 38L12 38Z', '#454b52') + r(14, 33, 26, 3, '#2f3338') + p('M56 29L82 29L86 56L66 57Z', '#3b4046') + l('M66 36L80 35M67 41L81 40M68 46L82 45M69 51L83 50', '#5a6169', 2) + r(65, 55, 23, 5, '#22252a', 1.5) + l('M42 38Q42 49 52 48L62 46', '#454b52', 3.5) + l('M53 38L51 45', '#d9b287', 3) + l('M10 21L10 28M14 21L14 28M18 21L18 28M70 21L70 28M74 21L74 28M78 21L78 28', '#17191c', 2) + p('M54 16L54 6Q54 3 57 3L70 3Q73 3 73 6L73 16Z', '#22252a') + r(57, 6, 12, 8, '#7fc0d8', 1.5) + c(63, 10, 1.8, '#f2553a'),
    armor: p('M22 6L36 4Q38 16 48 16Q58 16 60 4L74 6L72 20Q74 28 82 30L80 52Q64 58 48 58Q32 58 16 52L14 30Q22 28 24 20Z', '#3d4a52') + p('M60 4L74 6L72 20Q74 28 82 30L80 52Q66 57 54 58Q64 34 60 4Z', '#2b353b') + r(28, 26, 40, 13, '#56666f', 2) + r(26, 42, 13, 11, '#56666f', 2) + r(42, 42, 13, 11, '#56666f', 2) + r(58, 42, 11, 11, '#4a585f', 2) + l('M28 32L68 32', '#3d4a52', 2),
  };
  const weapon = (id) => `<svg class="weapon" viewBox="0 0 96 64" aria-hidden="true">${WEAPONS[id]}</svg>`;

  const officer = () => person({
    coat: '#2f3f4f', trim: '#ffcb1f', boots: '#15191d', skin: '#d99a6c', skinShade: '#b67a50',
    collar: p('M-26 -186L0 -168L26 -186L20 -196L0 -182L-20 -196Z', '#e9eee6') + p('M-6 -174L6 -174L9 -130L0 -120L-9 -130Z', '#15191d'),
    front: r(-36, -150, 20, 16, '#ffcb1f', 3) + many(3, (i) => c(12, -138 + i * 32, 4, '#ffcb1f')),
    head: p('M-34 -254Q-46 -282 0 -290Q46 -282 34 -254Z', '#25323f') + r(-33, -260, 66, 11, '#15191d', 3) + p('M-34 -250Q0 -238 34 -250L28 -243Q0 -232 -28 -243Z', '#15191d') + c(0, -271, 7, '#ffcb1f'),
    eyes: c(-12, -232, 3.4, '#1c1512') + c(9, -232, 3.4, '#1c1512') + l('M-19 -240L-6 -238M4 -238L16 -241', '#1c1512', 3.5), mouth: l('M-9 -208L9 -208', '#5b2a22', 3),
    prop: arm('M-46 -158Q-88 -150 -96 -176', '#3a4d60', -98, -182, '#d99a6c') + arm('M46 -158Q70 -120 40 -100', '#22303d', 38, -98, '#b67a50'),
  });
  const customs = () => frame(r(0, 0, W, H, '#5a5150') + many(6, (i) => r(i * 160 + 10, 30, 130, 170, i % 2 ? '#f0a35c' : '#f4b470', 4)) + p('M0 200L900 200L900 210L0 210Z', '#3a3335') + g(200, 128, plane(0, 0, 0.42)) +
    r(0, 300, W, 120, '#463e3f') + r(0, 300, W, 5, '#6d6261') + r(330, 14, 250, 54, '#ffcb1f', 6) + `<text x="455" y="50" text-anchor="middle" font-family="Overpass, Arial, sans-serif" font-weight="900" font-size="27" fill="#221f20">Customs</text>` + l('M360 14L360 0M550 14L550 0', '#221f20', 5) +
    r(20, 318, 580, 22, '#221f20', 11) + many(12, (i) => c(40 + i * 49, 329, 7, '#6d6261')) + r(60, 340, 16, 70, '#221f20') + r(530, 340, 16, 70, '#221f20') +
    r(170, 150, 250, 168, '#d9cdb4', 10) + r(330, 150, 90, 168, '#bfb193', 10) + r(196, 176, 198, 142, '#173a34', 6) +
    g(296, 316, r(-74, -92, 148, 90, '#3fae8a', 9) + r(-66, -84, 132, 74, '#1f6b57', 5) + l('M-22 -92Q-22 -110 0 -110Q22 -110 22 -92', '#3fae8a', 7) + g(-60, -78, `<g opacity=".95">${GOODS.oxy}</g>`, 0.95) + g(-14, -62, GOODS.cocaine, 0.95) + g(26, -80, GOODS.meth, 0.95)) +
    c(214, 164, 6, '#f2553a') + c(232, 164, 6, '#ffcb1f') + g(70, 316, r(-34, -64, 68, 62, '#a8703c', 6) + r(-34, -46, 68, 8, '#7a4a1f') + l('M-12 -64Q-12 -78 0 -78Q12 -78 12 -64', '#7a4a1f', 6)) + g(500, 316, r(-36, -56, 72, 54, '#2f7f86', 6) + l('M-12 -56Q-12 -70 0 -70Q12 -70 12 -56', '#225f65', 6)) + g(735, 404, officer(), 1.12), 'A customs officer stops you beside the baggage scanner');

  // --- World map. Shapes come from world.js ---
  const VIEWS = { world: [12, -48, 930, 547], europe: [412, 57, 140, 82.4], africa: [316, 132, 408, 240], asia: [470, 96, 500, 294], americas: [20, 98, 495, 291] };
  function arc(a, b) {
    const [x1, y1] = WORLD.spots[a], [x2, y2] = WORLD.spots[b];
    return `M${x1} ${y1}Q${(x1 + x2) / 2} ${(y1 + y2) / 2 - Math.hypot(x2 - x1, y2 - y1) * 0.22} ${x2} ${y2}`;
  }
  // Labels that would collide in the crowded parts sit to the left or below: [dx, dy, anchor]
  const LABEL = { no: [-9, 2, 'end'], se: [9, 6, 'start'], ua: [0, -12, 'middle'], ro: [0, -12, 'middle'], tr: [-2, 19, 'middle'], ly: [0, 20, 'middle'], co: [-9, 3, 'end'], au: [-9, -2, 'end'], ar: [-9, 0, 'end'], za: [9, 4, 'start'], de: [9, -5, 'start'], nl: [0, -14, 'middle'], gr: [-9, 3, 'end'], gb: [-17, -8, 'end'], fr: [-9, 6, 'end'], ch: [9, 1, 'start'], ca: [6, -9, 'start'], cn: [-9, -4, 'end'], jp: [9, 4, 'start'], kr: [-6, 15, 'middle'], ae: [9, 5, 'start'], vn: [9, 0, 'start'], th: [-9, 5, 'end'] };
  function map(s, sel, view) {
    const v = VIEWS[view], k = v[2] / 560, all = root.BOOT_PLACES;
    const land = (id) => `<path d="${WORLD.lands[id]}" class="land${id === s.at ? ' here' : ''}${id === sel ? ' sel' : ''}" data-act="spot" data-id="${id}"/>`;
    const [px, py] = WORLD.spots[s.at];
    return `<svg id="map" class="${view}" viewBox="${v.join(' ')}" role="group" aria-label="World map. Pick a country to fly to.">
      <path d="${WORLD.rest}" class="rest"/>${all.map((n) => land(n.id)).join('')}
      ${sel ? `<path id="route" d="${arc(s.at, sel)}" fill="none" stroke="#f2553a" stroke-width="${3.4 * k}" stroke-dasharray="${2 * k} ${7 * k}" stroke-linecap="round"/>` : ''}
      ${all.map((n) => {
        const [x, y] = WORLD.spots[n.id], here = n.id === s.at, on = n.id === sel, [dx, dy, an] = LABEL[n.id] || [0, 20, 'middle'];
        const named = view === 'world' ? here || on : n.region === view;
        return `<g class="spot${here ? ' here' : ''}${on ? ' sel' : ''}" data-act="spot" data-id="${n.id}" transform="translate(${x} ${y}) scale(${k})">${view === 'world' ? '' : c(0, 0, 18, 'transparent')}<circle class="dot" r="${view === 'world' ? 5 : 6.5}"/>${named ? `<text x="${dx * 1.2}" y="${dy + 4}" text-anchor="${an}">${n.name.replace('United Arab Emirates', 'UAE').replace('United Kingdom', 'UK').replace('United States', 'USA')}</text>` : ''}</g>`;
      }).join('')}
      <g id="plane" data-k="${k}" transform="translate(${px} ${py}) scale(${k}) rotate(0)" pointer-events="none">${p('M20 0Q18 -4 10 -4L4 -4L-5 -19L-10 -19L-5 -4L-13 -4L-17 -9L-20 -9L-18 0L-20 9L-17 9L-13 4L-5 4L-10 19L-5 19L4 4L10 4Q18 4 20 0Z', '#fff', 'stroke="#221f20" stroke-width="2.5" stroke-linejoin="round"')}</g></svg>`;
  }

  root.Art = { scene, sunset: () => sky_(false), dawn: () => sky_(true), customs, police, rival, weapon, goodIcon, map, W, H,
    kit: { r, c, e, p, l, g, many, noise, sky, cloud, windows, W, H } };
})(self);
