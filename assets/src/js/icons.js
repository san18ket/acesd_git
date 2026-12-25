const LUCIDE_ICONS = {
  "map-pin": [["path", { "d": "M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0", "key": "1r0f0z" }], ["circle", { "cx": "12", "cy": "10", "r": "3", "key": "ilqhr7" }]],
  "laptop": [["path", { "d": "M18 5a2 2 0 0 1 2 2v8.526a2 2 0 0 0 .212.897l1.068 2.127a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45l1.068-2.127A2 2 0 0 0 4 15.526V7a2 2 0 0 1 2-2z", "key": "1pdavp" }], ["path", { "d": "M20.054 15.987H3.946", "key": "14rxg9" }]],
  "shield-check": [["path", { "d": "M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z", "key": "oel41y" }], ["path", { "d": "m9 12 2 2 4-4", "key": "dzmm74" }]],
  "badge-check": [["path", { "d": "M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76", "key": "18242g" }], ["path", { "d": "m16 9-5.5 5.5L8 12", "key": "xofnsj" }]],
  "check-circle-2": [["circle", { "cx": "12", "cy": "12", "r": "10", "key": "1mglay" }], ["path", { "d": "m16 9-5.5 5.5L8 12", "key": "xofnsj" }]],
  "code-2": [["path", { "d": "m18 16 4-4-4-4", "key": "1inbqp" }], ["path", { "d": "m6 8-4 4 4 4", "key": "15zrgr" }], ["path", { "d": "m14.5 4-5 16", "key": "e7oirm" }]],
  "award": [["path", { "d": "m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526", "key": "1yiouv" }], ["circle", { "cx": "12", "cy": "8", "r": "6", "key": "1vp47v" }]],
  "arrow-right": [["path", { "d": "M5 12h14", "key": "1ays0h" }], ["path", { "d": "m12 5 7 7-7 7", "key": "xquz4c" }]],
  "menu": [["path", { "d": "M4 5h16", "key": "1tepv9" }], ["path", { "d": "M4 12h16", "key": "1lakjw" }], ["path", { "d": "M4 19h16", "key": "1djgab" }]],
  "play": [["path", { "d": "M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z", "key": "10ikf1" }]],
  "users": [["path", { "d": "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2", "key": "1yyitq" }], ["path", { "d": "M16 3.128a4 4 0 0 1 0 7.744", "key": "16gr8j" }], ["path", { "d": "M22 21v-2a4 4 0 0 0-3-3.87", "key": "kshegd" }], ["circle", { "cx": "9", "cy": "7", "r": "4", "key": "nufk8" }]],
  "star": [["path", { "d": "M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.12 2.12 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.12 2.12 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.12 2.12 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.12 2.12 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.12 2.12 0 0 0 1.597-1.16z", "key": "1ijqcx" }]],
  "mouse-pointer-2": [["path", { "d": "M13.97 15.76a3 3 0 0 1 1.8-1.8l5.71-2.08a1 1 0 0 0-.1-1.8l-17-7a1 1 0 0 0-1.3 1.3l7 17a1 1 0 0 0 1.86-.04z", "key": "ptkub" }]],
  "book-open": [["path", { "d": "M12 5v16", "key": "1f6ucr" }], ["path", { "d": "M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z", "key": "1hjely" }]],
  "search": [["path", { "d": "m21 21-4.34-4.34", "key": "14j7rj" }], ["circle", { "cx": "11", "cy": "11", "r": "8", "key": "4ej97u" }]],
  "chevron-left": [["path", { "d": "m15 18-6-6 6-6", "key": "1wnfg3" }]],
  "chevron-right": [["path", { "d": "m9 18 6-6-6-6", "key": "mthhwq" }]],
  "clock": [["circle", { "cx": "12", "cy": "12", "r": "10", "key": "1mglay" }], ["path", { "d": "M12 6v6l4 2", "key": "mmk7yg" }]],
  "file-badge": [["path", { "d": "M13 22h5a2 2 0 0 0 2-2V8a2.4 2.4 0 0 0-.706-1.706l-3.588-3.588A2.4 2.4 0 0 0 14 2H6a2 2 0 0 0-2 2v3.3", "key": "cvl1xm" }], ["path", { "d": "M14 2v5a1 1 0 0 0 1 1h5", "key": "wfsgrz" }], ["path", { "d": "m7.69 16.479 1.29 4.88a.5.5 0 0 1-.698.591l-1.843-.849a1 1 0 0 0-.879.001l-1.846.85a.5.5 0 0 1-.692-.593l1.29-4.88", "key": "1ff7gj" }], ["circle", { "cx": "6", "cy": "14", "r": "3", "key": "a1xfv6" }]],
  "sparkles": [["path", { "d": "M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z", "key": "1s2grr" }], ["path", { "d": "M20 2v4", "key": "1rf3ol" }], ["path", { "d": "M22 4h-4", "key": "gwowj6" }], ["circle", { "cx": "4", "cy": "20", "r": "2", "key": "6kqj1y" }]],
  "eye": [["path", { "d": "M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0", "key": "1nclc0" }], ["circle", { "cx": "12", "cy": "12", "r": "3", "key": "1v7zrd" }]],
  "eye-off": [["path", { "d": "M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49", "key": "ct8e1f" }], ["path", { "d": "M14.084 14.158a3 3 0 0 1-4.242-4.242", "key": "151rxh" }], ["path", { "d": "M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143", "key": "13bj9a" }], ["path", { "d": "m2 2 20 20", "key": "1ooewy" }]],
  "log-out": [["path", { "d": "m16 17 5-5-5-5", "key": "1bji2h" }], ["path", { "d": "M21 12H9", "key": "dn1m92" }], ["path", { "d": "M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4", "key": "1uf3rs" }]],
  "globe": [["circle", { "cx": "12", "cy": "12", "r": "10", "key": "1mglay" }], ["path", { "d": "M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20", "key": "13o1zl" }], ["path", { "d": "M2 12h20", "key": "9i4pu4" }]],
  "graduation-cap": [["path", { "d": "M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z", "key": "j76jl0" }], ["path", { "d": "M22 10v6", "key": "1lu8f3" }], ["path", { "d": "M6 12.5V16a6 3 0 0 0 12 0v-3.5", "key": "1r8lef" }]],
  "mail": [["path", { "d": "m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7", "key": "132q7q" }], ["rect", { "x": "2", "y": "4", "width": "20", "height": "16", "rx": "2", "key": "izxlao" }]],
  "arrow-up": [["path", { "d": "m5 12 7-7 7 7", "key": "hav0vg" }], ["path", { "d": "M12 19V5", "key": "x0mq9r" }]],
  "x": [["path", { "d": "M18 6 6 18", "key": "1bl5f8" }], ["path", { "d": "m6 6 12 12", "key": "d8bk6v" }]],
  "user": [["path", { "d": "M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2", "key": "975kel" }], ["circle", { "cx": "12", "cy": "7", "r": "4", "key": "17ys0d" }]],
  "lock": [["rect", { "width": "18", "height": "11", "x": "3", "y": "11", "rx": "2", "ry": "2", "key": "1w4ew1" }], ["path", { "d": "M7 11V7a5 5 0 0 1 10 0v4", "key": "fwvmzm" }]],
  "log-in": [["path", { "d": "m10 17 5-5-5-5", "key": "1bsop3" }], ["path", { "d": "M15 12H3", "key": "6jk70r" }], ["path", { "d": "M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4", "key": "u53s6r" }]],
  "arrow-left": [["path", { "d": "m12 19-7-7 7-7", "key": "1l729n" }], ["path", { "d": "M19 12H5", "key": "x3x0zl" }]],
  "chevron-down": [["path", { "d": "m6 9 6 6 6-6", "key": "qrunsl" }]],
  "download": [["path", { "d": "M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4", "key": "ih7n3h" }], ["polyline", { "points": "7 10 12 15 17 10", "key": "2ggqvy" }], ["line", { "x1": "12", "x2": "12", "y1": "15", "y2": "3", "key": "1vk2je" }]],
  "file-text": [["path", { "d": "M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z", "key": "1rqfz7" }], ["path", { "d": "M14 2v4a2 2 0 0 0 2 2h4", "key": "tnqrlb" }], ["path", { "d": "M10 9H8", "key": "b1mrlr" }], ["path", { "d": "M16 13H8", "key": "t4e002" }], ["path", { "d": "M16 17H8", "key": "z1uh3a" }]],
  "alert-circle": [["circle", { "cx": "12", "cy": "12", "r": "10", "key": "1mglay" }], ["line", { "x1": "12", "x2": "12", "y1": "8", "y2": "12", "key": "1pkeuh" }], ["line", { "x1": "12", "x2": "12.01", "y1": "16", "y2": "16", "key": "4dfq90" }]],
  "calendar": [["path", { "d": "M8 2v4", "key": "1cmpym" }], ["path", { "d": "M16 2v4", "key": "4m81vk" }], ["rect", { "width": "18", "height": "18", "x": "3", "y": "4", "rx": "2", "key": "1hopcy" }], ["path", { "d": "M3 10h18", "key": "8toen8" }]],
  "phone": [["path", { "d": "M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384", "key": "9njp5v" }]],
  "building-2": [["path", { "d": "M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z", "key": "1jfh8a" }], ["path", { "d": "M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2", "key": "i9z2i6" }], ["path", { "d": "M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2", "key": "17q6b8" }], ["path", { "d": "M10 6h4", "key": "1it30g" }], ["path", { "d": "M10 10h4", "key": "t1v7a2" }], ["path", { "d": "M10 14h4", "key": "17w71w" }], ["path", { "d": "M10 18h4", "key": "12g8s0" }]],
  "user-plus": [["path", { "d": "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" }], ["circle", { "cx": "9", "cy": "7", "r": "4" }], ["line", { "x1": "19", "x2": "19", "y1": "8", "y2": "14" }], ["line", { "x1": "22", "x2": "16", "y1": "11", "y2": "11" }]],
  "layout-dashboard": [["rect", { "width": "7", "height": "9", "x": "3", "y": "3", "rx": "1" }], ["rect", { "width": "7", "height": "5", "x": "14", "y": "3", "rx": "1" }], ["rect", { "width": "7", "height": "9", "x": "14", "y": "12", "rx": "1" }], ["rect", { "width": "7", "height": "5", "x": "3", "y": "16", "rx": "1" }]],
  "check": [["path", { "d": "M20 6 9 17l-5-5" }]],
  "copy": [["rect", { "width": "14", "height": "14", "x": "8", "y": "8", "rx": "2", "ry": "2" }], ["path", { "d": "M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" }]],
  "x-circle": [["circle", { "cx": "12", "cy": "12", "r": "10" }], ["path", { "d": "m15 9-6 6" }], ["path", { "d": "m9 9 6 6" }]],
  "ban": [["circle", { "cx": "12", "cy": "12", "r": "10" }], ["path", { "d": "m4.9 4.9 14.2 14.2" }]],
  "alert-triangle": [["path", { "d": "m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" }], ["path", { "d": "M12 9v4" }], ["path", { "d": "M12 17h.01" }]],
  "sun": [["circle", { "cx": "12", "cy": "12", "r": "4" }], ["path", { "d": "M12 2v2" }], ["path", { "d": "M12 20v2" }], ["path", { "d": "m4.93 4.93 1.41 1.41" }], ["path", { "d": "m17.66 17.66 1.41 1.41" }], ["path", { "d": "M2 12h2" }], ["path", { "d": "M20 12h2" }], ["path", { "d": "m6.34 17.66-1.41 1.41" }], ["path", { "d": "m19.07 4.93-1.41 1.41" }]],
  "moon": [["path", { "d": "M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" }]],
  "radar": [["circle", { "cx": "12", "cy": "12", "r": "9" }], ["circle", { "cx": "12", "cy": "12", "r": "5" }], ["circle", { "cx": "12", "cy": "12", "r": "1.5" }], ["path", { "d": "m12 12 6.5-6.5" }]],
  "hash": [["line", { "x1": "4", "x2": "20", "y1": "9", "y2": "9" }], ["line", { "x1": "4", "x2": "20", "y1": "15", "y2": "15" }], ["line", { "x1": "10", "x2": "8", "y1": "3", "y2": "21" }], ["line", { "x1": "16", "x2": "14", "y1": "3", "y2": "21" }]],
  "home": [["path", { "d": "m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" }], ["polyline", { "points": "9 22 9 12 15 12 15 22" }]],
  "user-circle-2": [["path", { "d": "M18 20a6 6 0 0 0-12 0" }], ["circle", { "cx": "12", "cy": "10", "r": "4" }], ["circle", { "cx": "12", "cy": "12", "r": "10" }]],
  "search-x": [["path", { "d": "m13.5 8.5-5 5" }], ["path", { "d": "m8.5 8.5 5 5" }], ["circle", { "cx": "11", "cy": "11", "r": "8" }], ["path", { "d": "m21 21-4.3-4.3" }]],
  "rotate-ccw": [["path", { "d": "M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" }], ["path", { "d": "M3 3v5h5" }]],
  "refresh-cw": [["path", { "d": "M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" }], ["path", { "d": "M21 3v5h-5" }], ["path", { "d": "M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" }], ["path", { "d": "M8 16H3v5" }]],
  "server-crash": [["rect", { "width": "20", "height": "8", "x": "2", "y": "2", "rx": "2" }], ["rect", { "width": "20", "height": "8", "x": "2", "y": "14", "rx": "2" }], ["line", { "x1": "6", "x2": "6.01", "y1": "6", "y2": "6" }], ["line", { "x1": "6", "x2": "6.01", "y1": "18", "y2": "18" }]],
  "timer": [["line", { "x1": "10", "x2": "14", "y1": "2", "y2": "2" }], ["line", { "x1": "12", "x2": "15", "y1": "14", "y2": "11" }], ["circle", { "cx": "12", "cy": "14", "r": "8" }]],
  "shield-alert": [["path", { "d": "M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" }], ["path", { "d": "M12 8v4" }], ["path", { "d": "M12 16h.01" }]],
  "git-commit-horizontal": [["circle", { "cx": "12", "cy": "12", "r": "3" }], ["line", { "x1": "3", "x2": "9", "y1": "12", "y2": "12" }], ["line", { "x1": "15", "x2": "21", "y1": "12", "y2": "12" }]]
};

export function createIcons(root = document) {
  root.querySelectorAll('[data-lucide]').forEach((el) => {
    const name = el.getAttribute('data-lucide');
    const nodes = LUCIDE_ICONS[name];
    if (!nodes) return;
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    if (el.className) svg.setAttribute('class', el.className);
    for (const [tag, attrs] of nodes) {
      const child = document.createElementNS('http://www.w3.org/2000/svg', tag);
      for (const [k, v] of Object.entries(attrs)) {
        if (k !== 'key') child.setAttribute(k, String(v));
      }
      svg.appendChild(child);
    }
    el.replaceWith(svg);
  });
}

if (typeof window !== 'undefined') {
  window.lucide = { icons: LUCIDE_ICONS, createIcons };
}
