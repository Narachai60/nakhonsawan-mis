(() => {
    'use strict';
    document.querySelector('[data-le-print]')?.addEventListener('click', () => window.print());
    document.querySelector('[data-le-sex]')?.addEventListener('change', (event) => {
        document.querySelectorAll('[data-le-table]').forEach((table) => { table.hidden = table.dataset.leTable !== event.target.value; });
    });
    const node = document.getElementById('le-chart-data');
    if (!node) return;
    const data = JSON.parse(node.textContent);
    let trendAge = '0', healthAge = '0';
    const ns = 'http://www.w3.org/2000/svg';
    const colors = { all: '#2865ce', male: '#3193b5', female: '#b36c9f', births: '#249c83', deaths: '#e09947' };
    const num = (v, digits = 0) => Number(v).toLocaleString('th-TH', { maximumFractionDigits: digits });
    function el(type, attrs = {}, text = '') {
        const n = document.createElementNS(ns, type);
        Object.entries(attrs).forEach(([key, value]) => n.setAttribute(key, value));
        if (text !== '') n.textContent = text;
        return n;
    }
    function text(svg, x, y, value, attrs = {}) { svg.append(el('text', { x, y, fill: '#647b91', 'font-size': 11, ...attrs }, value)); }
    function empty(host, message) { const box = document.createElement('div'); box.className = 'le-chart-empty'; box.textContent = message; host.replaceChildren(box); }
    function svgFor(host, height, title) {
        const width = Math.max(260, Math.floor(host.clientWidth));
        const svg = el('svg', { viewBox: `0 0 ${width} ${height}`, role: 'img', 'aria-label': title });
        svg.append(el('title', {}, title)); host.replaceChildren(svg); return { svg, width };
    }
    function legend(host, entries) {
        const box = document.createElement('div'); box.className = 'le-chart-legend';
        entries.forEach(([label, color]) => { const span = document.createElement('span'); const dot = document.createElement('i'); dot.style.background = color; span.append(dot, document.createTextNode(label)); box.append(span); }); host.append(box);
    }
    function trend(host) {
        if (!data.trend.length) return empty(host, 'ยังไม่มีชุดข้อมูลเผยแพร่สำหรับกราฟแนวโน้ม');
        const valueAt = (r, key) => trendAge === '60' ? (r.e60?.[key] ?? null) : r[key];
        const valid = data.trend.flatMap((r) => ['all', 'male', 'female'].map((key) => valueAt(r, key))).filter((v) => v !== null && Number.isFinite(v));
        if (!valid.length) return empty(host, 'ยังไม่มีค่า LE ที่คำนวณได้');
        const ageLabel = trendAge === '60' ? 'จำนวนปีที่คาดว่าจะอยู่ต่อ ณ อายุ 60 ปี' : 'อายุคาดเฉลี่ยเมื่อแรกเกิด';
        const { svg, width } = svgFor(host, 250, `แนวโน้ม${ageLabel} แยกเพศ หน่วยปี`);
        text(svg, 42, 17, ageLabel, { 'font-size': 11 });
        const lo = Math.max(0, Math.floor(Math.min(...valid) / 5) * 5 - 5), hi = Math.ceil(Math.max(...valid) / 5) * 5 + 5;
        const x = (i) => data.trend.length === 1 ? width / 2 : 42 + i * (width - 65) / (data.trend.length - 1);
        const y = (v) => 205 - (v - lo) * 170 / (hi - lo);
        for (let i = 0; i <= 4; i++) { const value = lo + i * (hi - lo) / 4; svg.append(el('line', { x1: 42, x2: width - 20, y1: y(value), y2: y(value), stroke: '#e7edf4' })); text(svg, 34, y(value) + 4, num(value, 1), { 'text-anchor': 'end' }); }
        const step = Math.ceil(data.trend.length / Math.max(2, Math.floor(width / 65)));
        data.trend.forEach((row, i) => { if (i % step === 0 || i === data.trend.length - 1) text(svg, x(i), 230, row.year, { 'text-anchor': 'middle' }); });
        ['all', 'male', 'female'].forEach((key) => {
            let path = '', prior = false;
            data.trend.forEach((row, i) => {
                const v = valueAt(row, key); if (v === null || !Number.isFinite(v)) { prior = false; return; }
                // Missing calendar years form a break instead of implying a continuous time series.
                if (i > 0 && row.year !== data.trend[i - 1].year + 1) prior = false;
                path += `${prior ? 'L' : 'M'}${x(i)},${y(v)} `; prior = true;
                const dot = el('circle', { cx: x(i), cy: y(v), r: 4, fill: colors[key], tabindex: 0 });
                dot.append(el('title', {}, `${row.year} ${ageLabel} ${key === 'all' ? 'รวม' : key === 'male' ? 'ชาย' : 'หญิง'} ${num(v, 2)} ปี`)); svg.append(dot);
            });
            svg.prepend(el('path', { d: path, fill: 'none', stroke: colors[key], 'stroke-width': 2.5 }));
        });
        legend(host, [['รวม', colors.all], ['ชาย', colors.male], ['หญิง', colors.female]]);
    }
    function health(host) {
        if (!data.health) return empty(host, 'ยังไม่มีข้อมูลสถานะสุขภาพสำหรับ HALE');
        const key = healthAge === '60' ? '60' : '0';
        const sexes = [['all', 'รวม'], ['male', 'ชาย'], ['female', 'หญิง']];
        const max = Math.max(...sexes.map(([sex]) => data.health[sex][`e${key}`] ?? 0), 1);
        const { svg, width } = svgFor(host, 235, key === '60' ? 'LE และ HALE ณ อายุ 60 ปี หน่วยปีที่เหลืออยู่' : 'LE และ HALE เมื่อแรกเกิด หน่วยปี');
        text(svg, 48, 12, key === '60' ? 'ปีที่คาดว่าจะอยู่ต่อ ณ อายุ 60 ปี' : 'จำนวนปีเมื่อแรกเกิด', { 'font-size': 11 });
        const scale = (width - 110) / max;
        sexes.forEach(([sex, label], i) => {
            const row = data.health[sex], le = row[`e${key}`], hale = row[`hale${key}`];
            const y = 28 + i * 60; text(svg, 0, y + 17, label, { fill: '#17395d', 'font-weight': 'bold' });
            if (le === null || hale === null) { text(svg, 50, y + 17, 'คำนวณไม่ได้'); return; }
            const bar = el('rect', { x: 48, y, width: le * scale, height: 25, rx: 4, fill: '#e2b877', tabindex: 0 });
            bar.append(el('title', {}, `${label} LE ${num(le, 2)} · HALE ${num(hale, 2)} · ส่วนต่าง ${num(le - hale, 2)} ปี`)); svg.append(bar);
            svg.append(el('rect', { x: 48, y, width: hale * scale, height: 25, rx: 4, fill: '#178f84' }));
            text(svg, 48 + le * scale + 7, y + 17, num(le, 2), { fill: '#17395d' });
            text(svg, 48, y + 43, `HALE ${num(hale, 2)} · ส่วนต่าง ${num(le - hale, 2)} ปี`, { 'font-size': 11 });
        });
        legend(host, [['HALE: ปีเทียบเท่าสุขภาพสมบูรณ์', '#178f84'], ['ส่วนต่าง LE − HALE', '#e2b877']]);
    }
    function bands() { return Object.keys(data.bands).map(Number).sort((a, b) => b - a); }
    function get(age, sex) { return data.rows.find((r) => r.age === age && r.sex === sex); }
    function pyramid(host) {
        if (!data.rows.length || data.rows.some((r) => r.population === null)) return empty(host, 'ยังกรอกข้อมูลประชากรไม่ครบทุกอายุและเพศ');
        const ages = bands(), max = Math.max(...data.rows.map((r) => r.population), 1);
        const { svg, width } = svgFor(host, ages.length * 19 + 25, 'พีระมิดประชากร แยกชายหญิงและช่วงอายุ');
        const center = width / 2 + 22, half = (width - 100) / 2;
        ages.forEach((age, i) => {
            const y = 16 + i * 19; text(svg, 0, y + 11, age === 85 ? '85+' : age === 0 ? '<1' : age === 1 ? '1–4' : `${age}–${age + 4}`);
            ['male', 'female'].forEach((sex) => { const row = get(age, sex); if (!row) return; const barWidth = row.population / max * half; const rect = el('rect', { x: sex === 'male' ? center - barWidth - 2 : center + 2, y, width: barWidth, height: 13, rx: 2, fill: colors[sex], tabindex: 0 }); rect.append(el('title', {}, `${data.bands[age].label} ${sex === 'male' ? 'ชาย' : 'หญิง'} ${num(row.population)} คน`)); svg.append(rect); });
        });
        svg.append(el('line', { x1: center, x2: center, y1: 8, y2: ages.length * 19 + 13, stroke: '#c9d9e9' }));
        text(svg, center - half, ages.length * 19 + 22, num(max), { 'text-anchor': 'middle' }); text(svg, center + half, ages.length * 19 + 22, num(max), { 'text-anchor': 'middle' });
        legend(host, [['ชาย (ซ้าย)', colors.male], ['หญิง (ขวา)', colors.female]]);
    }
    function mortality(host) {
        if (!data.rows.length || data.rows.some((r) => r.population === null || r.deaths === null)) return empty(host, 'ยังกรอกจำนวนตายหรือประชากรไม่ครบ');
        const rate = (r) => r?.population > 0 ? 1000 * r.deaths / r.population : null;
        const max = Math.max(...data.rows.map(rate).filter((v) => v !== null), 1), ages = bands();
        const { svg, width } = svgFor(host, ages.length * 22 + 35, 'อัตราตายจำเพาะอายุ ต่อประชากร 1,000 คน');
        const space = width - 103;
        ages.forEach((age, i) => { const y = 8 + i * 22; text(svg, 0, y + 14, age === 85 ? '85+' : age === 0 ? '<1' : age === 1 ? '1–4' : `${age}–${age + 4}`); ['male', 'female'].forEach((sex, s) => { const v = rate(get(age, sex)); if (v === null) return; const rect = el('rect', { x: 48, y: y + s * 8, width: v / max * space, height: 6, fill: colors[sex], rx: 1, tabindex: 0 }); rect.append(el('title', {}, `${data.bands[age].label} ${sex === 'male' ? 'ชาย' : 'หญิง'} ${num(v, 2)} ต่อพัน`)); svg.append(rect); }); });
        text(svg, 48, ages.length * 22 + 24, '0'); text(svg, width - 48, ages.length * 22 + 24, num(max, 1), { 'text-anchor': 'end' }); legend(host, [['ชาย', colors.male], ['หญิง', colors.female]]);
    }
    function monthly(host) {
        if (data.months.length !== 12 || data.months.some((r) => ['births_male', 'births_female', 'deaths_male', 'deaths_female'].some((k) => r[k] === null))) return empty(host, 'ยังไม่มีรายละเอียดครบ 12 เดือน สามารถเพิ่มในพื้นที่ทำงานได้');
        const { svg, width } = svgFor(host, 245, 'จำนวนเกิดมีชีพและผู้เสียชีวิตรายเดือน');
        const max = Math.max(...data.months.flatMap((r) => [r.births_male + r.births_female, r.deaths_male + r.deaths_female]), 1);
        const cell = (width - 47) / 12, bar = cell * 0.32;
        for (let i = 0; i <= 4; i++) { const y = 205 - i * 45; svg.append(el('line', { x1: 30, x2: width - 10, y1: y, y2: y, stroke: '#e5edf5' })); text(svg, 25, y + 4, num(max * i / 4), { 'text-anchor': 'end' }); }
        data.months.forEach((r, i) => { const x = 33 + i * cell; [['births', r.births_male + r.births_female], ['deaths', r.deaths_male + r.deaths_female]].forEach(([key, v], s) => { const h = v / max * 180; const rect = el('rect', { x: x + s * (bar + 2), y: 205 - h, width: bar, height: h, rx: 2, fill: colors[key], tabindex: 0 }); rect.append(el('title', {}, `เดือน ${r.month} ${key === 'births' ? 'เกิด' : 'ตาย'} ${num(v)} คน`)); svg.append(rect); }); text(svg, x + bar, 226, r.month, { 'text-anchor': 'middle' }); }); legend(host, [['เกิดมีชีพ', colors.births], ['เสียชีวิต', colors.deaths]]);
    }
    const renderers = { trend, pyramid, mortality, monthly, health };
    document.querySelector('[data-le-trend-age]')?.addEventListener('change', (event) => {
        trendAge = event.target.value; document.querySelectorAll('[data-le-chart="trend"]').forEach(trend);
    });
    document.querySelector('[data-le-health-age]')?.addEventListener('change', (event) => {
        healthAge = event.target.value; document.querySelectorAll('[data-le-chart="health"]').forEach(health);
    });
    document.querySelectorAll('[data-le-chart]').forEach((host) => {
        let priorWidth = -1;
        const render = () => { const width = Math.floor(host.clientWidth); if (width === priorWidth) return; priorWidth = width; renderers[host.dataset.leChart](host); };
        render(); if (typeof ResizeObserver !== 'undefined') new ResizeObserver(render).observe(host);
    });
})();
