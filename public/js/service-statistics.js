(() => {
    'use strict';
    const app = document.getElementById('serviceStatistics');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const form = $('svsFilters'), report = $('svsReport'), status = $('svsStatus');
    const presets = JSON.parse(app.dataset.presets);
    const nf = new Intl.NumberFormat('th-TH');
    const df = new Intl.DateTimeFormat('th-TH', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Bangkok'});
    const months = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const colors = {opd: '#2864d9', ipd: '#089b91'};
    let payload = null, controller = null, sequence = 0, printing = false, methodWasOpen = true;
    const esc = value => String(value).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const num = value => nf.format(value);
    const decimal = value => value === null ? '—' : nf.format(Math.round(value * 100) / 100);
    const date = value => df.format(new Date(value + 'T12:00:00+07:00'));
    const ratio = (a, b) => b ? a / b : null;
    const label = (row, grain) => grain === 'month' ? `${months[Number(row.period_start.slice(5, 7)) - 1]} ${Number(row.period_start.slice(0, 4)) + 543}` : (grain === 'quarter' ? `Q${row.q} / ${row.fy_be}` : `ปีงบฯ ${row.fy_be}`);
    const sources = () => $('svsSource').value === 'both' ? ['opd', 'ipd'] : [$('svsSource').value];
    const metric = () => $('svsMetric').value;
    const unit = () => metric() === 'persons' ? 'คน' : 'ครั้ง / รายรับไว้';

    function renderSummary() {
        const d = payload.data, t = d.totals;
        $('svsRange').textContent = `${date(payload.start_date)} – ${date(payload.end_date)}`;
        $('svsSnapshot').textContent = `${num(d.days)} วันปฏิทิน · คำนวณเมื่อ ${new Intl.DateTimeFormat('th-TH', {dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Bangkok'}).format(new Date(payload.generated_at))} น.`;
        const cards = [
            ['opd', 'ผู้ป่วยนอก · ครั้งรับบริการ', t.opd_visits, 'ครั้ง', `${decimal(t.opd_visits / d.days)} ครั้ง / วันปฏิทิน`],
            ['opd', 'ผู้ป่วยนอก · คนไม่ซ้ำ', t.opd_persons, 'คน', `${decimal(ratio(t.opd_visits, t.opd_persons))} ครั้ง / คน ตลอดช่วงที่เลือก`],
            ['ipd', 'ผู้ป่วยใน · รับไว้รักษา', t.ipd_visits, 'รายรับไว้', `${decimal(t.ipd_visits / d.days)} ราย / วันปฏิทิน`],
            ['ipd', 'ผู้ป่วยใน · คนไม่ซ้ำ', t.ipd_persons, 'คน', `${decimal(ratio(t.ipd_visits, t.ipd_persons))} รายรับไว้ / คน ตลอดช่วงที่เลือก`],
        ];
        $('svsKpis').innerHTML = cards.map(([src, title, count, suffix, sub]) => `<div class="svs-kpi svs-${src}"><div class="svs-kpi-label"><span class="svs-dot svs-${src}"></span>${title}</div><div class="svs-kpi-value">${num(count)}<span class="svs-kpi-unit">${suffix}</span></div><div class="svs-kpi-sub">${sub}</div></div>`).join('');
        const complete = d.series.quarter.filter(r => !r.partial);
        const peak = complete.length ? complete.reduce((a, b) => a.combined_visits >= b.combined_visits ? a : b) : null;
        const peakText = peak && peak.combined_visits ? `${label(peak, 'quarter')} · ${num(peak.combined_visits)} ครั้ง` : 'ยังไม่มีช่วงสำหรับเปรียบเทียบ';
        $('svsInsights').innerHTML = `<div class="svs-insight">ผู้รับบริการรวมสองกลุ่ม ไม่ซ้ำทั้งช่วง<strong>${num(t.combined_persons)} คน</strong><small>นับร่วม OPD และ IPD ด้วย HN เดียวกันเพียงครั้งเดียว</small></div><div class="svs-insight">ใช้บริการทั้ง OPD และ IPD<strong>${num(t.overlap_persons)} คน</strong><small>คนที่ปรากฏในทั้งสองกลุ่มภายในช่วงวันที่ที่เลือก</small></div><div class="svs-insight">ไตรมาสที่มีบริการมากที่สุด<strong>${peakText}</strong><small>เปรียบเทียบเฉพาะไตรมาสที่มีข้อมูลครบช่วงวันที่ · รวม OPD/IPD</small></div>`;
        $('svsQuality').hidden = t.missing_hn === 0;
        $('svsQuality').textContent = `พบ ${num(t.missing_hn)} รายการที่ HN ว่างหรือเป็น NULL: จำนวนครั้งยังนับทุกแถว ส่วนจำนวนคนใช้ COUNT(DISTINCT hn) ตาม SQL (ไม่รวม NULL แต่ค่าว่างที่ไม่ใช่ NULL ยังนับตามค่าที่บันทึก) ควรตรวจคุณภาพข้อมูลต้นทาง`;
    }

    function chartSize(rows, grain) {
        const min = grain === 'month' ? rows.length * 46 + 80 : rows.length * 88 + 80;
        return printing ? (grain === 'year' ? 440 : 740) : Math.max(grain === 'year' ? 440 : 700, min);
    }
    function ticks(max) {
        if (!max) return {top: 4, step: 1};
        const raw = max / 4, mag = 10 ** Math.floor(Math.log10(raw));
        const step = Math.max(1, [1, 2, 2.5, 5, 10].map(x => x * mag).find(x => x >= raw));
        return {top: Math.ceil(max / step) * step, step};
    }
    function chart(rows, grain, line = false) {
        const srcs = sources(), m = metric(), width = chartSize(rows, grain);
        const height = printing && grain === 'year' ? 240 : 300, left = 63, right = 22, top = 30, bottom = 57, plotW = width - left - right, plotH = height - top - bottom;
        const max = Math.max(0, ...rows.flatMap(r => srcs.map(s => r[`${s}_${m}`])));
        if (!max) return '<div class="svs-empty-chart">ไม่มีรายการบริการในช่วงเวลานี้</div>';
        const scale = ticks(max);
        const y = v => top + plotH - v / scale.top * plotH;
        const band = plotW / rows.length;
        const x = i => left + band * (i + .5);
        const stride = Math.max(1, Math.ceil(rows.length / (printing ? 10 : (grain === 'month' ? 18 : 20))));
        let svg = `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="${grain === 'month' ? 'แนวโน้มรายเดือน' : grain === 'quarter' ? 'เปรียบเทียบรายไตรมาส' : 'เปรียบเทียบรายปีงบประมาณ'} ${esc(unit())}"><title>จำนวน${m === 'persons' ? 'คนไม่ซ้ำ' : 'ครั้งบริการ'} ${srcs.map(s => s.toUpperCase()).join(' และ ')} รายละเอียดตัวเลขอยู่ในตารางด้านล่าง</title>`;
        for (let tick = 0; tick <= scale.top + scale.step / 10; tick += scale.step) {
            svg += `<line class="svs-gridline" x1="${left}" x2="${width - right}" y1="${y(tick)}" y2="${y(tick)}"/><text x="${left - 10}" y="${y(tick) + 4}" text-anchor="end">${esc(num(tick))}</text>`;
        }
        rows.forEach((r, i) => {
            if (i % stride === 0 || i === rows.length - 1) {
                let text = label(r, grain);
                if (grain === 'month') text = `${months[Number(r.period_start.slice(5, 7)) - 1]} ${String(Number(r.period_start.slice(0, 4)) + 543).slice(-2)}`;
                svg += `<text x="${x(i)}" y="${height - 28}" text-anchor="middle">${esc(text)}${r.partial ? '*' : ''}</text>`;
            }
        });
        srcs.forEach((src, s) => {
            if (line) {
                const path = rows.map((r, i) => `${i ? 'L' : 'M'}${x(i)},${y(r[`${src}_${m}`])}`).join(' ');
                svg += `<path d="${path}" fill="none" stroke="${colors[src]}" stroke-width="2.5" stroke-linejoin="round"/>`;
            }
            rows.forEach((r, i) => {
                const value = r[`${src}_${m}`], title = `${label(r, grain)}${r.partial ? ' (ไม่เต็มช่วง)' : ''} · ${src.toUpperCase()} ${num(value)} ${m === 'persons' ? 'คน' : src === 'ipd' ? 'รายรับไว้' : 'ครั้ง'} · ${date(r.covered_start)} – ${date(r.covered_end)}`;
                if (line) {
                    svg += `<circle cx="${x(i)}" cy="${y(value)}" r="4" fill="${colors[src]}" stroke="white" stroke-width="1.5"/><circle cx="${x(i)}" cy="${y(value)}" r="10" fill="transparent" tabindex="0" aria-label="${esc(title)}"><title>${esc(title)}</title></circle>`;
                } else {
                    const barW = Math.min(27, band * .7 / srcs.length), bx = x(i) - srcs.length * barW / 2 + s * barW;
                    svg += `<rect x="${bx + 1}" y="${y(value)}" width="${Math.max(1, barW - 3)}" height="${Math.max(1, plotH * value / scale.top)}" rx="3" fill="${colors[src]}" opacity="${r.partial ? .55 : 1}" tabindex="0" aria-label="${esc(title)}"><title>${esc(title)}</title></rect>`;
                    if (rows.length <= (printing ? 8 : 12) && value) svg += `<text class="svs-chart-value" x="${bx + barW / 2}" y="${y(value) - 6}" text-anchor="middle">${num(value)}</text>`;
                }
            });
        });
        svg += '</svg>';
        return `<div style="min-width:${printing ? 0 : width}px">${svg}</div><p class="svs-chart-note">${esc(unit())} · * ข้อมูลไม่เต็มช่วง${printing ? ' · ดูตัวเลขครบทุกช่วงเวลาในตาราง' : ' · แตะ / วางเมาส์ที่จุดข้อมูลเพื่อดูตัวเลข · เลื่อนกราฟในแนวนอนเพื่อดูทุกช่วงเวลา'}</p>`;
    }
    function renderDonut() {
        const t = payload.data.totals, total = t.combined_visits;
        const share = total ? t.opd_visits / total : 0, circumference = 2 * Math.PI * 72;
        $('svsDonut').innerHTML = `<div class="svs-donut-wrap"><svg viewBox="0 0 210 210" role="img" aria-label="สัดส่วนจำนวนครั้ง OPD ${total ? decimal(share * 100) : '0'} เปอร์เซ็นต์ IPD ${total ? decimal((1 - share) * 100) : '0'} เปอร์เซ็นต์"><circle cx="105" cy="105" r="72" fill="none" stroke="${total ? colors.ipd : '#edf2f7'}" stroke-width="22"/>${total ? `<circle cx="105" cy="105" r="72" fill="none" stroke="${colors.opd}" stroke-width="22" stroke-dasharray="${share * circumference} ${circumference}" transform="rotate(-90 105 105)"/>` : ''}<text x="105" y="99" text-anchor="middle" fill="#24496d" font-family="inherit" font-size="${String(total).length > 7 ? 22 : 28}" font-weight="800">${num(total)}</text><text x="105" y="123" text-anchor="middle" fill="#8195a6" font-family="inherit" font-size="11">ครั้งบริการรวม</text></svg><div class="svs-donut-legend">${['opd', 'ipd'].map(s => `<div><span class="svs-dot svs-${s}"></span> ${s.toUpperCase()}<strong>${num(t[`${s}_visits`])} <small>${s === 'opd' ? 'ครั้ง' : 'รายรับไว้'}</small></strong><small>${total ? decimal(t[`${s}_visits`] / total * 100) : '—'}${total ? '% ของบริการทั้งหมด' : 'ไม่มีรายการบริการ'}</small></div>`).join('')}</div></div>`;
    }
    function renderCharts() {
        if (!payload) return;
        document.querySelectorAll('[data-legend]').forEach(el => { el.innerHTML = sources().map(s => `<span><i class="svs-dot svs-${s}"></i>${s.toUpperCase()}</span>`).join(''); });
        $('svsQuarterChart').innerHTML = chart(payload.data.series.quarter, 'quarter');
        $('svsMonthChart').innerHTML = chart(payload.data.series.month, 'month', true);
        $('svsYearChart').innerHTML = chart(payload.data.series.year, 'year');
        $('svsPrintMetric').textContent = `กราฟ 01–03: ${$('svsMetric').selectedOptions[0].text} · ${$('svsSource').selectedOptions[0].text}`;
        renderDonut();
    }
    function renderTable() {
        if (!payload) return;
        const grain = $('svsGrain').value, rows = payload.data.series[grain], t = payload.data.totals;
        const cells = r => `<td class="svs-opd-cell">${num(r.opd_persons)}</td><td class="svs-opd-cell">${num(r.opd_visits)}</td><td class="svs-ipd-cell">${num(r.ipd_persons)}</td><td class="svs-ipd-cell">${num(r.ipd_visits)}</td><td>${num(r.combined_persons)}</td>`;
        $('svsTable').innerHTML = `<table><caption class="sr-only">สถิติผู้มารับบริการ ${$('svsGrain').selectedOptions[0].text}</caption><thead><tr><th scope="col">ช่วงเวลา</th><th scope="col">OPD คน</th><th scope="col">OPD ครั้ง</th><th scope="col">IPD คน</th><th scope="col">IPD รายรับไว้</th><th scope="col">คนรวมไม่ซ้ำ</th></tr></thead><tbody>${rows.map(r => `<tr><td>${esc(label(r, grain))}${r.partial ? ' *' : ''}<small>${date(r.covered_start)} – ${date(r.covered_end)}</small></td>${cells(r)}</tr>`).join('')}</tbody><tfoot><tr><td>รวมทั้งช่วงวันที่<small>คนไม่ซ้ำตลอดช่วง ไม่ใช่ผลบวกแถวด้านบน</small></td>${cells(t)}</tr></tfoot></table>`;
    }
    function markPreset() {
        Object.entries(presets).forEach(([key, p]) => app.querySelector(`[data-period="${key}"]`).setAttribute('aria-pressed', String(form.elements.start_date.value === p.start && form.elements.end_date.value === p.end)));
    }
    async function load() {
        if (!form.reportValidity()) {
            $('svsSkeleton').hidden = true;
            status.className = 'svs-status svs-error';
            status.textContent = 'กรุณาเลือกวันที่ให้ครบและไม่เกินวันที่ปัจจุบัน';
            return;
        }
        const start = form.elements.start_date.value, end = form.elements.end_date.value;
        const id = ++sequence;
        if (controller) controller.abort();
        controller = new AbortController();
        payload = null;
        report.hidden = true;
        $('svsPrint').disabled = $('svsCsv').disabled = $('svsExcel').disabled = true;
        $('svsSkeleton').hidden = false;
        app.setAttribute('aria-busy', 'true');
        status.className = 'svs-status';
        status.textContent = 'กำลังอ่านข้อมูลสรุปจากฐานข้อมูล… ช่วงหลายปีอาจใช้เวลาสักครู่';
        markPreset();
        try {
            if (end < start) throw new Error('วันที่สิ้นสุดต้องไม่น้อยกว่าวันที่เริ่มต้น');
            const response = await fetch(`${app.dataset.endpoint}?${new URLSearchParams({start_date: start, end_date: end})}`, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', signal: controller.signal});
            const result = await response.json().catch(() => { throw new Error('ระบบตอบกลับไม่สมบูรณ์ กรุณาลองใหม่'); });
            if (!response.ok || !result.ok) throw new Error(result.message && response.status !== 422 ? result.message : (result.errors ? 'กรุณาตรวจช่วงวันที่: ต้องเป็นวันที่จริง ไม่เกินวันนี้ และเรียงจากวันเริ่มต้นถึงวันสิ้นสุด' : result.message || 'ยังโหลดสถิติไม่ได้ กรุณาลองใหม่'));
            if (id !== sequence) return;
            if (!result.data || !result.data.totals || !result.data.series) throw new Error('ข้อมูลสรุปไม่ครบ กรุณาลองใหม่');
            payload = result;
            renderSummary(); renderCharts(); renderTable();
            report.hidden = false;
            $('svsPrint').disabled = $('svsCsv').disabled = $('svsExcel').disabled = false;
            status.textContent = result.data.totals.combined_visits ? 'แสดงข้อมูลเรียบร้อย · เฉพาะสถิติรวม ไม่มีข้อมูลผู้ป่วยรายบุคคล' : 'ไม่พบรายการบริการในช่วงวันที่ที่เลือก · แสดงค่า 0 จากผลคิวรีที่สำเร็จ';
            const url = new URL(window.location.href);
            url.searchParams.set('start_date', start); url.searchParams.set('end_date', end);
            window.history.replaceState(null, '', url);
        } catch (error) {
            if (id !== sequence || error.name === 'AbortError') return;
            payload = null; report.hidden = true;
            status.className = 'svs-status svs-error';
            status.textContent = error.message || 'ยังโหลดสถิติไม่ได้ กรุณาลองใหม่';
        } finally {
            if (id === sequence) { $('svsSkeleton').hidden = true; app.setAttribute('aria-busy', 'false'); }
        }
    }
    function downloadCsv() {
        if (!payload) return;
        const grain = $('svsGrain').value, t = payload.data.totals;
        const values = r => [r.opd_persons, r.opd_visits, r.ipd_persons, r.ipd_visits, r.combined_persons];
        const rows = [
            ['รายงานสถิติผู้มารับบริการ โรงพยาบาลแม่วงก์'],
            ['วันที่เริ่มต้น', payload.start_date, 'วันที่สิ้นสุด', payload.end_date],
            ['คำนวณเมื่อ', payload.generated_at],
            ['วิธีนับ', 'คนไม่ซ้ำแยกภายในแต่ละช่วง; ยอดคนรวมไม่ใช่ผลบวกแถวรายละเอียด'],
            ['ช่วงเวลา', 'ตั้งแต่', 'ถึง', 'ข้อมูลไม่เต็มช่วง', 'OPD คน', 'OPD ครั้ง', 'IPD คน', 'IPD รายรับไว้', 'คนรวมไม่ซ้ำ'],
            ...payload.data.series[grain].map(r => [label(r, grain), r.covered_start, r.covered_end, r.partial ? 'ใช่' : '', ...values(r)]),
            ['รวมทั้งช่วงวันที่ (คนไม่ซ้ำ)', payload.start_date, payload.end_date, '', ...values(t)],
        ];
        const csv = '\uFEFF' + rows.map(r => r.map(v => '"' + String(v).replace(/"/g, '""') + '"').join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8;'}));
        const a = document.createElement('a'); a.href = url; a.download = `service-statistics_${payload.start_date}_${payload.end_date}_${grain}.csv`;
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    async function downloadExcel() {
        if (!payload) return;
        const current = payload, id = sequence, button = $('svsExcel');
        button.disabled = true; button.textContent = 'กำลังสร้าง Excel…';
        try {
            const response = await fetch(`${app.dataset.export}?${new URLSearchParams({start_date: current.start_date, end_date: current.end_date})}`, {
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin',
            });
            if (!response.ok) {
                const error = await response.json().catch(() => ({}));
                throw new Error(error.message || 'ยังส่งออก Excel ไม่ได้ กรุณาลองใหม่');
            }
            if (!response.headers.get('Content-Type')?.includes('spreadsheetml.sheet')) throw new Error('ไฟล์ Excel ไม่สมบูรณ์ กรุณาลองใหม่');
            const url = URL.createObjectURL(await response.blob());
            const a = document.createElement('a'); a.href = url;
            a.download = `service-statistics_${current.start_date}_${current.end_date}.xlsx`;
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
            if (id === sequence) { status.className = 'svs-status'; status.textContent = 'ส่งออก Excel เรียบร้อย · รวมชีตสรุป รายไตรมาส รายเดือน และรายปีงบประมาณ'; }
        } catch (error) {
            if (id === sequence) { status.className = 'svs-status svs-error'; status.textContent = error.message || 'ยังส่งออก Excel ไม่ได้ กรุณาลองใหม่'; }
        } finally {
            button.textContent = 'Export Excel';
            if (id === sequence) button.disabled = !payload;
        }
    }
    form.addEventListener('submit', e => { e.preventDefault(); load(); });
    app.querySelectorAll('[data-period]').forEach(button => button.addEventListener('click', () => {
        const p = presets[button.dataset.period];
        form.elements.start_date.value = p.start; form.elements.end_date.value = p.end;
        form.elements.start_date.dispatchEvent(new Event('change', {bubbles: true}));
        form.elements.end_date.dispatchEvent(new Event('change', {bubbles: true}));
        load();
    }));
    ['svsMetric', 'svsSource'].forEach(id => $(id).addEventListener('change', renderCharts));
    $('svsGrain').addEventListener('change', renderTable);
    $('svsCsv').addEventListener('click', downloadCsv);
    $('svsExcel').addEventListener('click', downloadExcel);
    $('svsPrint').addEventListener('click', () => { if (payload) window.print(); });
    window.addEventListener('beforeprint', () => {
        if (!printing) methodWasOpen = app.querySelector('.svs-method').open;
        printing = true;
        app.querySelector('.svs-method').open = true;
        renderCharts();
    });
    window.addEventListener('afterprint', () => {
        printing = false;
        app.querySelector('.svs-method').open = methodWasOpen;
        renderCharts();
    });
    const params = new URLSearchParams(location.search);
    ['start_date', 'end_date'].forEach(key => { const value = params.get(key); if (value && /^\d{4}-\d{2}-\d{2}$/.test(value)) form.elements[key].value = value; });
    load();
})();
