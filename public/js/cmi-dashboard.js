(() => {
    'use strict';
    const app = document.getElementById('cmiApp');
    if (!app) return;
    const $ = id => document.getElementById(id), form = $('cmiFilter'), status = $('cmiStatus');
    const esc = v => String(v).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const n = (value, precision = 0) => value === null || value === undefined ? '—' : new Intl.NumberFormat('th-TH', {minimumFractionDigits: precision, maximumFractionDigits: precision}).format(value);
    const dt = value => value ? new Intl.DateTimeFormat('th-TH', {dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Bangkok'}).format(new Date(value)) + ' น.' : 'ต้นทางไม่ระบุ';
    const date = value => new Intl.DateTimeFormat('th-TH', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Bangkok'}).format(new Date(value + 'T12:00:00+07:00'));
    const monthNames = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const fields = {submitted: ['จำนวนส่ง', 'ราย', 0], calculated: ['จำนวนคำนวณ', 'ราย', 0], bed_days: ['วันนอนรวม', 'วัน', 0], occupancy: ['อัตราครองเตียง', '%', 2], adjrw: ['Total AdjRW', 'AdjRW', 2]};
    let payload = null, sequence = 0, abort = null, printing = false, methodWasOpen = true;

    function fiscalMonths() {
        const byKey = new Map(payload.data.months.map(m => [m.key, m]));
        return Array.from({length: 12}, (_, i) => {
            const month = (i + 9) % 12 + 1, year = payload.data.fiscal_year - 543 - (month >= 10 ? 1 : 0);
            const key = `${year}-${String(month).padStart(2, '0')}`;
            return {...(byKey.get(key) || {}), key, label: `${monthNames[month - 1]} ${String(year + 543).slice(-2)}`, periodLabel: `${monthNames[month - 1]} ${year + 543}`, available: byKey.has(key)};
        });
    }
    function renderSummary() {
        const d = payload.data, t = d.totals;
        $('cmiPeriod').textContent = `ปีงบประมาณ ${d.fiscal_year}`;
        $('cmiHospital').textContent = `${d.hospital.name} (${d.hospital.code}) · ระดับ ${d.hospital.level} · ${n(d.hospital.beds)} เตียงตาม CMI`;
        $('cmiGrouper').textContent = d.source.grouper_version ? `DRG Grouper ${d.source.grouper_version}` : 'DRG Grouper: ต้นทางไม่ระบุ';
        $('cmiCoverage').textContent = `${date(d.period_start)} – ${date(d.period_end)} · มีรายงาน ${n(d.months.length)}/12 เดือน`;
        $('cmiSourceDate').textContent = d.source.latest_submission_label || 'ต้นทางยังไม่ระบุ';
        $('cmiFetched').textContent = `MIS อ่านล่าสุด ${dt(d.source.fetched_at)}`;
        const stale = payload.freshness.state === 'stale';
        $('cmiStale').hidden = !stale;
        $('cmiStale').textContent = `ยังอัปเดตจาก CMI ไม่สำเร็จ ขณะนี้แสดงสำเนาที่อ่านสำเร็จเมื่อ ${dt(d.source.fetched_at)} ข้อมูลนี้ยังไม่ได้ยืนยันกับต้นทางรอบล่าสุด กรุณาลองใหม่ภายหลัง`;
        $('cmiEmpty').hidden = d.has_data;
        $('cmiDataArea').hidden = !d.has_data;
        if (!d.has_data) return;
        const comparison = t.cmi === null || t.target === null ? '' : `<span class="cmi-badge ${t.cmi < t.target ? 'cmi-below' : ''}">${t.cmi >= t.target ? 'ถึงเกณฑ์' : 'ต่ำกว่าเกณฑ์'}</span>`;
        const cards = [
            ['CMI สะสม', n(t.cmi, 4), '', `เกณฑ์ ${n(t.target, 4)} ${comparison}`],
            ['Total AdjRW', n(t.adjrw, 2), '', 'ยอดรวมจากรายงาน CMI@MoPH'],
            ['จำนวนคำนวณ', n(t.calculated), 'ราย', `จำนวนส่ง ${n(t.submitted)} ราย`],
            ['อัตราครองเตียง', n(t.occupancy, 2), '%', `อ้างอิงจำนวนเตียงต้นทาง ${n(d.hospital.beds)} เตียง`],
        ];
        $('cmiKpis').innerHTML = cards.map(([title, value, unit, note]) => `<div class="cmi-kpi"><div class="cmi-kpi-label">${title}</div><div class="cmi-kpi-value">${value}<span class="cmi-kpi-unit">${unit}</span></div><div class="cmi-kpi-note">${note}</div></div>`).join('');
        const latest = d.months[d.months.length - 1];
        const margin = t.cmi === null || t.target === null ? '—' : `${t.cmi - t.target >= 0 ? '+' : ''}${n(t.cmi - t.target, 4)}`;
        $('cmiInsights').innerHTML = `<div class="cmi-insight">วันนอนรวม<strong>${n(t.bed_days)} วัน</strong><small>สะสมเฉพาะเดือนที่ต้นทางมีรายงาน</small></div><div class="cmi-insight">CMI เทียบเกณฑ์<strong>${margin}</strong><small>ผลต่าง CMI สะสม − เกณฑ์จากต้นทาง</small></div><div class="cmi-insight">เดือนล่าสุดที่มีรายงาน<strong>${esc(latest.label)}</strong><small>วันที่ส่งล่าสุดอาจเป็นการส่งแก้ไขเดือนก่อนหน้า</small></div>`;
    }
    function scale(max) {
        if (!max) return {top: 1, step: .25};
        const raw = max / 4, magnitude = 10 ** Math.floor(Math.log10(raw));
        const step = [1, 2, 2.5, 5, 10].map(x => x * magnitude).find(x => x >= raw);
        return {top: Math.ceil(max / step) * step, step};
    }
    function renderChart(isCmi) {
        const rows = fiscalMonths(), metric = $('cmiVolumeMetric').value, field = isCmi ? 'cmi' : metric;
        const width = printing ? 740 : 1000, height = 285, left = 65, right = 24, top = 33, bottom = 48;
        const plotW = width - left - right, plotH = height - top - bottom, band = plotW / 12;
        const values = rows.flatMap(r => r.available ? (isCmi ? [r.cmi, r.target] : [r[field]]) : []).filter(v => v !== null && v !== undefined);
        const bounds = scale(Math.max(0, ...values)), y = v => top + plotH - v / bounds.top * plotH, x = i => left + band * (i + .5);
        let svg = `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="${isCmi ? 'กราฟ CMI เทียบเกณฑ์' : esc(fields[metric][0])} รายเดือน ปีงบประมาณ ${payload.data.fiscal_year}"><title>มีรายงาน ${payload.data.months.length} เดือน เดือนที่ไม่มีรายงานแสดงเป็นขีด รายละเอียดทุกตัวเลขอยู่ในตาราง</title>`;
        for (let tick = 0; tick <= bounds.top + bounds.step / 10; tick += bounds.step) svg += `<line class="cmi-grid" x1="${left}" x2="${width - right}" y1="${y(tick)}" y2="${y(tick)}"/><text x="${left - 10}" y="${y(tick) + 4}" text-anchor="end">${n(tick, isCmi ? 2 : (bounds.step < 1 ? 2 : 0))}</text>`;
        rows.forEach((r, i) => {
            svg += `<text x="${x(i)}" y="${height - 16}" text-anchor="middle">${esc(r.label)}</text>`;
            if (!r.available || r[field] === null) svg += `<text x="${x(i)}" y="${y(0) - 10}" text-anchor="middle">—</text>`;
        });
        if (isCmi) {
            ['target', 'cmi'].forEach(f => {
                let path = '', continuous = false;
                rows.forEach((r, i) => {
                    if (!r.available || r[f] === null) { continuous = false; return; }
                    path += `${continuous ? 'L' : 'M'}${x(i)},${y(r[f])} `; continuous = true;
                });
                const color = f === 'cmi' ? '#2864d9' : '#d69a32';
                svg += `<path d="${path}" fill="none" stroke="${color}" stroke-width="2.5" ${f === 'target' ? 'stroke-dasharray="5 4"' : ''}/>`;
                rows.forEach((r, i) => {
                    if (!r.available || r[f] === null) return;
                    const text = `${r.periodLabel} · ${f === 'cmi' ? 'CMI' : 'เกณฑ์'} ${n(r[f], 4)}`;
                    svg += `<circle cx="${x(i)}" cy="${y(r[f])}" r="${f === 'cmi' ? 5 : 4}" fill="${color}" stroke="white" stroke-width="2"/><circle cx="${x(i)}" cy="${y(r[f])}" r="10" fill="transparent" tabindex="0" aria-label="${esc(text)}"><title>${esc(text)}</title></circle>`;
                    if (f === 'cmi') svg += `<text class="cmi-svg-value" x="${x(i)}" y="${y(r[f]) - 12}" text-anchor="middle">${n(r[f], 4)}</text>`;
                });
            });
        } else {
            rows.forEach((r, i) => {
                if (!r.available || r[field] === null) return;
                const value = r[field], title = `${r.periodLabel} · ${fields[metric][0]} ${n(value, fields[metric][2])} ${fields[metric][1]}`;
                svg += `<rect x="${x(i) - 18}" y="${y(value)}" width="36" height="${value / bounds.top * plotH}" rx="4" fill="#078e88" tabindex="0" aria-label="${esc(title)}"><title>${esc(title)}</title></rect><text class="cmi-svg-value" x="${x(i)}" y="${y(value) - 8}" text-anchor="middle">${n(value, fields[metric][2])}</text>`;
            });
        }
        svg += '</svg>';
        return `<div style="min-width:${printing ? 0 : width}px">${svg}</div><p class="cmi-chart-note">${isCmi ? 'CMI / เกณฑ์' : esc(fields[metric][1])} · — ไม่มีรายงาน ${printing ? '' : '· แตะ / วางเมาส์ที่จุดข้อมูลเพื่อดูตัวเลข · เลื่อนกราฟเพื่อดูทุกเดือน'}</p>`;
    }
    function renderProcedures() {
        const t = payload.data.totals, total = t.or_count + t.non_or_count;
        const share = total ? t.or_count / total : 0, circumference = 2 * Math.PI * 67;
        $('cmiProcedures').innerHTML = `<div class="cmi-donut"><svg viewBox="0 0 195 195" role="img" aria-label="OR ${n(t.or_count)} ราย Non-OR ${n(t.non_or_count)} ราย"><circle cx="97.5" cy="97.5" r="67" fill="none" stroke="${total ? '#2864d9' : '#eaf0f6'}" stroke-width="20"/>${total ? `<circle cx="97.5" cy="97.5" r="67" fill="none" stroke="#078e88" stroke-width="20" stroke-dasharray="${share * circumference} ${circumference}" transform="rotate(-90 97.5 97.5)"/>` : ''}<text x="97.5" y="96" text-anchor="middle" fill="#2e567b" font-family="inherit" font-size="28" font-weight="800">${n(total)}</text><text x="97.5" y="117" text-anchor="middle" fill="#879bae" font-family="inherit" font-size="10">รายในกลุ่มหัตถการ</text></svg><div class="cmi-donut-info"><div><i class="cmi-dot cmi-teal"></i> OR Procedure<strong>${n(t.or_count)} ราย</strong><small>CMI ${n(t.or_cmi, 2)} · ${total ? n(share * 100, 2) + '%' : '—'}</small></div><div><i class="cmi-dot"></i> Non-OR Procedure<strong>${n(t.non_or_count)} ราย</strong><small>CMI ${n(t.non_or_cmi, 2)} · ${total ? n((1 - share) * 100, 2) + '%' : '—'}</small></div></div></div>`;
        $('cmiQuality').innerHTML = [['จำนวนส่ง', t.submitted], ['จำนวนคำนวณ', t.calculated], ['Isolate + HRC', t.isolate_hrc], ['Ungroupable', t.ungroupable], ['Err=0 และ RW=0', t.zero_rw]].map(([label, value]) => `<div class="cmi-quality-row"><span>${label}</span><strong>${n(value)}<small>ราย</small></strong></div>`).join('') + '<p class="cmi-quality-note">หมวดข้อมูลตามรายงานต้นทาง ไม่ควรนำทุกแถวมาบวกเป็นยอดผู้ป่วยรวม</p>';
    }
    function renderCharts() {
        if (!payload?.data.has_data) return;
        $('cmiTrend').innerHTML = renderChart(true);
        $('cmiVolume').innerHTML = renderChart(false);
        $('cmiVolumeDescription').textContent = `${fields[$('cmiVolumeMetric').value][0]} รายเดือน · หน่วย ${fields[$('cmiVolumeMetric').value][1]}`;
        renderProcedures();
    }
    function renderTable() {
        if (!payload?.data.has_data) return;
        const columns = $('cmiTableMode').value === 'main'
            ? [['submitted', 'ส่ง (ราย)', 0], ['calculated', 'คำนวณ (ราย)', 0], ['bed_days', 'วันนอน', 0], ['occupancy', 'ครองเตียง %', 2], ['adjrw', 'Total AdjRW', 2], ['cmi', 'CMI', 4], ['target', 'เกณฑ์', 2]]
            : [['isolate_hrc', 'Isolate + HRC', 0], ['ungroupable', 'Ungroupable', 0], ['zero_rw', 'Err=0 / RW=0', 0], ['or_count', 'OR ราย', 0], ['or_cmi', 'OR CMI', 2], ['non_or_count', 'Non-OR ราย', 0], ['non_or_cmi', 'Non-OR CMI', 2]];
        const cells = r => columns.map(([key,, precision]) => `<td class="${key === 'cmi' ? 'cmi-emphasis' : ''}">${n(r[key], precision)}</td>`).join('');
        $('cmiTable').innerHTML = `<table><caption>รายละเอียด CMI ปีงบประมาณ ${payload.data.fiscal_year}</caption><thead><tr><th scope="col">เดือน</th>${columns.map(([, title]) => `<th scope="col">${title}</th>`).join('')}<th scope="col">วันที่ส่งข้อมูล</th></tr></thead><tbody>${payload.data.months.map(r => `<tr><td>${esc(r.label)}</td>${cells(r)}<td>${esc(r.submitted_label || 'ต้นทางไม่ระบุ')}</td></tr>`).join('')}</tbody><tfoot><tr><td>รวมจากต้นทาง</td>${cells(payload.data.totals)}<td>มีรายงาน ${payload.data.months.length} เดือน</td></tr></tfoot></table>`;
    }
    async function load() {
        const id = ++sequence;
        if (abort) abort.abort();
        abort = new AbortController(); payload = null;
        $('cmiReport').hidden = true; $('cmiSkeleton').hidden = false;
        $('cmiPrint').disabled = $('cmiCsv').disabled = true;
        app.setAttribute('aria-busy', 'true'); status.className = 'cmi-status';
        status.textContent = 'กำลังอ่านรายงาน CMI… หากยังไม่มีสำเนา อาจใช้เวลาสักครู่ในการเชื่อมต่อต้นทาง';
        try {
            const response = await fetch(`${app.dataset.endpoint}?${new URLSearchParams({year: form.elements.year.value})}`, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', signal: abort.signal});
            const result = await response.json().catch(() => { throw new Error('ระบบตอบกลับไม่สมบูรณ์ กรุณาลองใหม่'); });
            if (!response.ok || !result.ok) throw new Error(response.status === 422 ? 'กรุณาเลือกปีงบประมาณที่อยู่ในรายการ' : result.message || 'ยังอ่านข้อมูล CMI ไม่ได้');
            if (id !== sequence) return;
            if (!result.data || result.data.schema_version !== 1 || !Array.isArray(result.data.months)) throw new Error('ข้อมูลรายงานไม่ครบ กรุณาลองใหม่');
            payload = result; renderSummary(); renderCharts(); renderTable();
            $('cmiReport').hidden = false; $('cmiPrint').disabled = false; $('cmiCsv').disabled = !result.data.has_data;
            status.textContent = result.freshness.state === 'stale' ? 'แสดงสำเนาล่าสุดพร้อมคำเตือน · ยังอัปเดตจากต้นทางไม่สำเร็จ' : result.data.has_data ? 'แสดงข้อมูลจาก CMI@MoPH เรียบร้อย · ไม่มีข้อมูลผู้ป่วยรายบุคคล' : 'ต้นทางยังไม่มีรายงานสำหรับปีที่เลือก';
            const url = new URL(location.href); url.searchParams.set('year', result.data.fiscal_year); history.replaceState(null, '', url);
        } catch (error) {
            if (id !== sequence || error.name === 'AbortError') return;
            payload = null; $('cmiReport').hidden = true;
            status.className = 'cmi-status cmi-error'; status.textContent = error.message || 'ยังอ่านรายงาน CMI ไม่ได้';
        } finally {
            if (id === sequence) { $('cmiSkeleton').hidden = true; app.setAttribute('aria-busy', 'false'); }
        }
    }
    function exportCsv() {
        if (!payload?.data.has_data) return;
        const d = payload.data, columns = ['submitted', 'isolate_hrc', 'ungroupable', 'zero_rw', 'calculated', 'bed_days', 'occupancy', 'adjrw', 'cmi', 'target', 'or_count', 'or_cmi', 'non_or_count', 'non_or_cmi'];
        const rows = [[`CMI ${d.hospital.name} (${d.hospital.code})`, 'ปีงบประมาณ', d.fiscal_year], ['แหล่งข้อมูล', d.source.url], ['MIS อ่านเมื่อ', d.source.fetched_at], ['สถานะสำเนา', payload.freshness.state],
            ['เดือน', 'จำนวนส่ง', 'Isolate + HRC', 'Ungroupable', 'Err=0 และ RW=0', 'จำนวนคำนวณ', 'วันนอนรวม', 'อัตราครองเตียง %', 'Total AdjRW', 'CMI', 'เกณฑ์', 'OR ราย', 'OR CMI', 'Non-OR ราย', 'Non-OR CMI', 'วันที่ส่งข้อมูล'],
            ...d.months.map(r => [r.label, ...columns.map(c => r[c] ?? ''), r.submitted_label]), ['รวมจากต้นทาง', ...columns.map(c => d.totals[c] ?? ''), '']];
        const csv = '\uFEFF' + rows.map(r => r.map(value => '"' + String(value ?? '').replace(/"/g, '""') + '"').join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8;'}));
        const a = document.createElement('a'); a.href = url; a.download = `CMI_${d.hospital.code}_${d.fiscal_year}.csv`;
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    form.addEventListener('submit', e => { e.preventDefault(); load(); });
    $('cmiVolumeMetric').addEventListener('change', renderCharts);
    $('cmiTableMode').addEventListener('change', renderTable);
    $('cmiCsv').addEventListener('click', exportCsv);
    $('cmiPrint').addEventListener('click', () => { if (payload) window.print(); });
    window.addEventListener('beforeprint', () => { if (!printing) methodWasOpen = app.querySelector('.cmi-method').open; printing = true; app.querySelector('.cmi-method').open = true; renderCharts(); });
    window.addEventListener('afterprint', () => { printing = false; app.querySelector('.cmi-method').open = methodWasOpen; renderCharts(); });
    const year = new URLSearchParams(location.search).get('year');
    if (year !== null) form.elements.year.value = year;
    load();
})();
