(function (window) {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var NODE_W = 214;
    var NODE_H = 128;

    function escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toNum(v) {
        var n = Number(v);
        return Number.isFinite(n) ? n : null;
    }

    function fmtNum(v, digits) {
        var n = toNum(v);
        if (n === null) {
            return '—';
        }
        var d = typeof digits === 'number' ? digits : 1;
        return n.toLocaleString('th-TH', {
            minimumFractionDigits: 0,
            maximumFractionDigits: d
        });
    }

    function fmtInt(v) {
        var n = toNum(v);
        if (n === null) {
            return '0';
        }
        return Math.round(n).toLocaleString('th-TH');
    }

    function severityColor(sev) {
        if (sev === 'critical') return '#ef4444';
        if (sev === 'warn') return '#f59e0b';
        if (sev === 'ok') return '#10b981';
        return '#64748b';
    }

    function severityClass(sev) {
        if (sev === 'critical' || sev === 'warn' || sev === 'ok') {
            return 'sev-' + sev;
        }
        return 'sev-neutral';
    }

    function severityLabelTh(sev) {
        if (sev === 'critical') return 'คอขวดวิกฤต';
        if (sev === 'warn') return 'เฝ้าระวัง';
        if (sev === 'ok') return 'ปกติตามเกณฑ์';
        return 'ข้อมูลอ้างอิง';
    }

    function QueueFlowMindMap(viewportEl, options) {
        this.viewportEl = viewportEl;
        this.options = options || {};
        this.tooltipEl = this.options.tooltipEl || null;
        this.zoomDisplayEl = this.options.zoomDisplayEl || null;

        this.metricMode = 'mean'; // 'mean' | 'median' | 'p90'
        this.searchQuery = '';
        this.nodes = [];
        this.edges = [];
        this.nodeMap = {};
        this.positions = {};
        this.stageBounds = { width: 1800, height: 820 };

        this.scale = 1;
        this.tx = 24;
        this.ty = 24;
        this.minScale = 0.32;
        this.maxScale = 2.2;

        this.selection = null; // { type: 'node'|'edge', id: string }

        this._dragging = false;
        this._dragMoved = false;
        this._dragStartX = 0;
        this._dragStartY = 0;
        this._dragOriginTx = 0;
        this._dragOriginTy = 0;
        this._pinchDist = 0;
        this._pinchScale = 1;

        this._initDom();
        this._bindEvents();
    }

    QueueFlowMindMap.prototype._initDom = function () {
        this.viewportEl.innerHTML = '';
        this.viewportEl.setAttribute('tabindex', '0');

        this.stageEl = document.createElement('div');
        this.stageEl.className = 'qf-mm-stage';

        this.svgEl = document.createElementNS(SVG_NS, 'svg');
        this.svgEl.setAttribute('class', 'qf-mm-svg');

        this.edgePillLayer = document.createElement('div');
        this.edgePillLayer.className = 'qf-mm-edge-layer';

        this.nodeLayer = document.createElement('div');
        this.nodeLayer.className = 'qf-mm-node-layer';

        this.stageEl.appendChild(this.svgEl);
        this.stageEl.appendChild(this.edgePillLayer);
        this.stageEl.appendChild(this.nodeLayer);

        this.emptyEl = document.createElement('div');
        this.emptyEl.className = 'qf-mm-empty';
        this.emptyEl.style.display = 'none';
        this.emptyEl.innerHTML =
            '<i class="fas fa-project-diagram"></i>' +
            '<div>ไม่พบข้อมูลเส้นทางผู้ป่วยในช่วงวันที่และเงื่อนไขที่เลือก</div>';

        this.hintEl = document.createElement('div');
        this.hintEl.className = 'qf-mm-hint';
        this.hintEl.innerHTML =
            '<i class="fas fa-hand-pointer"></i> ลากเพื่อเลื่อน • เลื่อนลูกกลิ้งเพื่อซูม • คลิกจุดหรือเส้นทางเพื่อดูรายละเอียด';

        this.viewportEl.appendChild(this.stageEl);
        this.viewportEl.appendChild(this.emptyEl);
        this.viewportEl.appendChild(this.hintEl);
    };

    QueueFlowMindMap.prototype._bindEvents = function () {
        var self = this;

        // Mouse wheel zoom anchored at cursor
        this._onWheel = function (e) {
            e.preventDefault();
            var rect = self.viewportEl.getBoundingClientRect();
            var cx = e.clientX - rect.left;
            var cy = e.clientY - rect.top;
            var factor = e.deltaY < 0 ? 1.12 : 0.89;
            self._zoomAt(cx, cy, self.scale * factor);
        };
        this.viewportEl.addEventListener('wheel', this._onWheel, { passive: false });

        // Mouse pan
        this._onMouseDown = function (e) {
            if (e.button !== 0) return;
            if (e.target.closest('.qf-mm-node') || e.target.closest('.qf-mm-edge-pill')) {
                return;
            }
            self._dragging = true;
            self._dragMoved = false;
            self._dragStartX = e.clientX;
            self._dragStartY = e.clientY;
            self._dragOriginTx = self.tx;
            self._dragOriginTy = self.ty;
            self.viewportEl.classList.add('is-dragging');
        };

        this._onMouseMove = function (e) {
            if (!self._dragging) return;
            var dx = e.clientX - self._dragStartX;
            var dy = e.clientY - self._dragStartY;
            if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
                self._dragMoved = true;
            }
            self.tx = self._dragOriginTx + dx;
            self.ty = self._dragOriginTy + dy;
            self._applyTransform();
        };

        this._onMouseUp = function (e) {
            if (!self._dragging) return;
            self._dragging = false;
            self.viewportEl.classList.remove('is-dragging');
            if (!self._dragMoved && !e.target.closest('.qf-mm-node') &&
                !e.target.closest('.qf-mm-edge-pill') && !e.target.closest('.qf-mm-edge-hit')) {
                self.clearSelection();
            }
        };

        this.viewportEl.addEventListener('mousedown', this._onMouseDown);
        window.addEventListener('mousemove', this._onMouseMove);
        window.addEventListener('mouseup', this._onMouseUp);

        // Touch drag & pinch zoom
        this._onTouchStart = function (e) {
            if (e.touches.length === 1) {
                if (e.target.closest('.qf-mm-node') || e.target.closest('.qf-mm-edge-pill')) {
                    return;
                }
                self._dragging = true;
                self._dragMoved = false;
                self._dragStartX = e.touches[0].clientX;
                self._dragStartY = e.touches[0].clientY;
                self._dragOriginTx = self.tx;
                self._dragOriginTy = self.ty;
            } else if (e.touches.length === 2) {
                self._dragging = false;
                var dx = e.touches[0].clientX - e.touches[1].clientX;
                var dy = e.touches[0].clientY - e.touches[1].clientY;
                self._pinchDist = Math.hypot(dx, dy);
                self._pinchScale = self.scale;
            }
        };

        this._onTouchMove = function (e) {
            if (e.touches.length === 1 && self._dragging) {
                e.preventDefault();
                var dx = e.touches[0].clientX - self._dragStartX;
                var dy = e.touches[0].clientY - self._dragStartY;
                if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
                    self._dragMoved = true;
                }
                self.tx = self._dragOriginTx + dx;
                self.ty = self._dragOriginTy + dy;
                self._applyTransform();
            } else if (e.touches.length === 2 && self._pinchDist > 0) {
                e.preventDefault();
                var dx2 = e.touches[0].clientX - e.touches[1].clientX;
                var dy2 = e.touches[0].clientY - e.touches[1].clientY;
                var dist = Math.hypot(dx2, dy2);
                var rect = self.viewportEl.getBoundingClientRect();
                var cx = ((e.touches[0].clientX + e.touches[1].clientX) / 2) - rect.left;
                var cy = ((e.touches[0].clientY + e.touches[1].clientY) / 2) - rect.top;
                self._zoomAt(cx, cy, self._pinchScale * (dist / self._pinchDist));
            }
        };

        this._onTouchEnd = function () {
            self._dragging = false;
            self._pinchDist = 0;
        };

        this.viewportEl.addEventListener('touchstart', this._onTouchStart, { passive: true });
        this.viewportEl.addEventListener('touchmove', this._onTouchMove, { passive: false });
        this.viewportEl.addEventListener('touchend', this._onTouchEnd);

        // Keyboard shortcuts when viewport is focused
        this._onKeyDown = function (e) {
            if (document.activeElement !== self.viewportEl) return;
            if (e.key === '+' || e.key === '=') {
                e.preventDefault();
                self.zoomIn();
            } else if (e.key === '-' || e.key === '_') {
                e.preventDefault();
                self.zoomOut();
            } else if (e.key === '0') {
                e.preventDefault();
                self.fitToView();
            } else if (e.key === 'Escape') {
                self.clearSelection();
            }
        };
        this.viewportEl.addEventListener('keydown', this._onKeyDown);
    };

    QueueFlowMindMap.prototype.destroy = function () {
        this.viewportEl.removeEventListener('wheel', this._onWheel);
        this.viewportEl.removeEventListener('mousedown', this._onMouseDown);
        window.removeEventListener('mousemove', this._onMouseMove);
        window.removeEventListener('mouseup', this._onMouseUp);
        this.viewportEl.removeEventListener('touchstart', this._onTouchStart);
        this.viewportEl.removeEventListener('touchmove', this._onTouchMove);
        this.viewportEl.removeEventListener('touchend', this._onTouchEnd);
        this.viewportEl.removeEventListener('keydown', this._onKeyDown);
    };

    QueueFlowMindMap.prototype.setData = function (mindmapData, preserveView) {
        var data = mindmapData || {};
        this.nodes = Array.isArray(data.nodes) ? data.nodes.slice() : [];
        this.edges = Array.isArray(data.edges) ? data.edges.slice() : [];

        this.nodeMap = {};
        for (var i = 0; i < this.nodes.length; i++) {
            this.nodeMap[this.nodes[i].id] = this.nodes[i];
        }

        if (this.nodes.length === 0) {
            this.stageEl.style.display = 'none';
            this.hintEl.style.display = 'none';
            this.emptyEl.style.display = 'flex';
            this.selection = null;
            return;
        }

        this.stageEl.style.display = 'block';
        this.hintEl.style.display = 'block';
        this.emptyEl.style.display = 'none';

        this._computeLayout();
        this._render();

        if (this.selection) {
            if (this.selection.type === 'node' && !this.nodeMap[this.selection.id]) {
                this.selection = null;
            } else if (this.selection.type === 'edge' && !this._findEdge(this.selection.id)) {
                this.selection = null;
            }
        }

        this._applyVisualStates();

        if (!preserveView) {
            var self = this;
            requestAnimationFrame(function () {
                self.fitToView();
            });
        }
    };

    QueueFlowMindMap.prototype.setMetricMode = function (mode) {
        if (mode !== 'mean' && mode !== 'median' && mode !== 'p90') {
            mode = 'mean';
        }
        this.metricMode = mode;
        if (this.nodes.length > 0) {
            this._render();
            this._applyVisualStates();
        }
    };

    QueueFlowMindMap.prototype.highlightSearch = function (query) {
        this.searchQuery = String(query || '').trim().toLowerCase();
        this._applyVisualStates();
    };

    QueueFlowMindMap.prototype.zoomIn = function () {
        var rect = this.viewportEl.getBoundingClientRect();
        this._zoomAt(rect.width / 2, rect.height / 2, this.scale * 1.18);
    };

    QueueFlowMindMap.prototype.zoomOut = function () {
        var rect = this.viewportEl.getBoundingClientRect();
        this._zoomAt(rect.width / 2, rect.height / 2, this.scale * 0.84);
    };

    QueueFlowMindMap.prototype.resetZoom = function () {
        var rect = this.viewportEl.getBoundingClientRect();
        this._zoomAt(rect.width / 2, rect.height / 2, 1);
    };

    QueueFlowMindMap.prototype.fitToView = function () {
        if (this.nodes.length === 0) return;
        var rect = this.viewportEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;

        var pad = 42;
        var contentW = Math.max(400, this.stageBounds.width);
        var contentH = Math.max(300, this.stageBounds.height);

        var scaleX = (rect.width - pad * 2) / contentW;
        var scaleY = (rect.height - pad * 2) / contentH;
        var fitScale = Math.min(scaleX, scaleY, 1.05);
        fitScale = Math.max(this.minScale, Math.min(this.maxScale, fitScale));

        this.scale = fitScale;
        this.tx = Math.round((rect.width - contentW * fitScale) / 2);
        this.ty = Math.round((rect.height - contentH * fitScale) / 2);
        this._applyTransform();
    };

    QueueFlowMindMap.prototype.clearSelection = function () {
        var hadSelection = !!this.selection;
        this.selection = null;
        this._applyVisualStates();
        if (hadSelection && typeof this.options.onSelect === 'function') {
            this.options.onSelect(null);
        }
    };

    QueueFlowMindMap.prototype._zoomAt = function (cx, cy, nextScale) {
        var clamped = Math.max(this.minScale, Math.min(this.maxScale, nextScale));
        var ratio = clamped / this.scale;
        this.tx = cx - (cx - this.tx) * ratio;
        this.ty = cy - (cy - this.ty) * ratio;
        this.scale = clamped;
        this._applyTransform();
    };

    QueueFlowMindMap.prototype._applyTransform = function () {
        this.stageEl.style.transform =
            'translate(' + this.tx.toFixed(1) + 'px, ' + this.ty.toFixed(1) + 'px) scale(' + this.scale.toFixed(4) + ')';
        if (this.zoomDisplayEl) {
            this.zoomDisplayEl.textContent = Math.round(this.scale * 100) + '%';
        }
    };

    QueueFlowMindMap.prototype._computeLayout = function () {
        var roots = [];
        var spine = [];
        var ancillary = [];
        var oneStop = [];

        for (var i = 0; i < this.nodes.length; i++) {
            var n = this.nodes[i];
            var lane = n.lane || 'one_stop';
            if (lane === 'root') roots.push(n);
            else if (lane === 'opd_spine') spine.push(n);
            else if (lane === 'ancillary') ancillary.push(n);
            else oneStop.push(n);
        }

        function byOrder(a, b) {
            return (Number(a.order) || 999) - (Number(b.order) || 999);
        }

        roots.sort(byOrder);
        spine.sort(byOrder);
        ancillary.sort(byOrder);
        oneStop.sort(function (a, b) {
            var orderDiff = (Number(a.order) || 999) - (Number(b.order) || 999);
            if (orderDiff !== 0) return orderDiff;
            return (Number(b.visit_count) || 0) - (Number(a.visit_count) || 0);
        });

        this.positions = {};
        var hasAncillary = ancillary.length > 0;
        var spineY = hasAncillary ? 250 : 90;
        var stepX = 278;
        var startX = 44;

        // 1. Root lane (leftmost)
        for (var r = 0; r < roots.length; r++) {
            this.positions[roots[r].id] = {
                x: startX,
                y: spineY + r * (NODE_H + 36)
            };
        }

        // 2. Main OPD Spine (left-to-right next to root)
        var spineStartX = roots.length > 0 ? startX + stepX : startX;
        for (var s = 0; s < spine.length; s++) {
            this.positions[spine[s].id] = {
                x: spineStartX + s * stepX,
                y: spineY
            };
        }

        // 3. Ancillary lane (above spine, anchored near screen & doctor)
        if (hasAncillary) {
            var anchorX = spineStartX + stepX * 1.5;
            if (this.positions.screen && this.positions.doctor) {
                anchorX = (this.positions.screen.x + this.positions.doctor.x) / 2;
            } else if (this.positions.screen) {
                anchorX = this.positions.screen.x + stepX * 0.5;
            }
            var totalAncW = (ancillary.length - 1) * stepX;
            var ancStartX = Math.max(spineStartX, anchorX - totalAncW / 2);
            for (var a = 0; a < ancillary.length; a++) {
                this.positions[ancillary[a].id] = {
                    x: ancStartX + a * stepX,
                    y: 44
                };
            }
        }

        // 4. Lower One-Stop & Specialized Clinics Lane
        var oneStopStartY = spineY + NODE_H + 115;
        var colsPerRow = Math.max(5, Math.min(6, spine.length || 5));
        var osStepX = 256;
        var osStepY = NODE_H + 54;
        for (var o = 0; o < oneStop.length; o++) {
            var row = Math.floor(o / colsPerRow);
            var col = o % colsPerRow;
            this.positions[oneStop[o].id] = {
                x: spineStartX + col * osStepX,
                y: oneStopStartY + row * osStepY
            };
        }

        // Compute bounding box & lane bands
        var maxX = 0;
        var maxY = 0;
        var keys = Object.keys(this.positions);
        for (var k = 0; k < keys.length; k++) {
            var p = this.positions[keys[k]];
            if (p.x + NODE_W > maxX) maxX = p.x + NODE_W;
            if (p.y + NODE_H > maxY) maxY = p.y + NODE_H;
        }

        this.laneMeta = {
            hasAncillary: hasAncillary,
            spineY: spineY,
            spineStartX: spineStartX,
            spineEndX: spine.length > 0 ? spineStartX + (spine.length - 1) * stepX + NODE_W : maxX,
            hasOneStop: oneStop.length > 0,
            oneStopStartY: oneStopStartY,
            oneStopEndY: oneStop.length > 0
                ? oneStopStartY + Math.floor((oneStop.length - 1) / colsPerRow) * osStepY + NODE_H
                : oneStopStartY,
            oneStopEndX: oneStop.length > 0
                ? spineStartX + Math.min(oneStop.length - 1, colsPerRow - 1) * osStepX + NODE_W
                : spineStartX + NODE_W
        };

        this.stageBounds = {
            width: Math.max(maxX + 60, 900),
            height: Math.max(maxY + 60, 500)
        };
    };

    QueueFlowMindMap.prototype._getNodeMetricVal = function (node, kind) {
        if (kind === 'wait') {
            if (this.metricMode === 'median') return node.median_wait_in_min;
            if (this.metricMode === 'p90') return node.p90_wait_in_min;
            return node.avg_wait_in_min;
        }
        if (this.metricMode === 'median') return node.median_service_min;
        if (this.metricMode === 'p90') return node.p90_service_min;
        return node.avg_service_min;
    };

    QueueFlowMindMap.prototype._getEdgeMetricVal = function (edge) {
        if (this.metricMode === 'median') return edge.median_wait_min;
        if (this.metricMode === 'p90') return edge.p90_wait_min;
        return edge.avg_wait_min;
    };

    QueueFlowMindMap.prototype._metricModeShort = function () {
        if (this.metricMode === 'median') return 'Med';
        if (this.metricMode === 'p90') return 'P90';
        return 'เฉลี่ย';
    };

    QueueFlowMindMap.prototype._render = function () {
        var self = this;
        this.stageEl.style.width = this.stageBounds.width + 'px';
        this.stageEl.style.height = this.stageBounds.height + 'px';

        this.svgEl.setAttribute('width', String(this.stageBounds.width));
        this.svgEl.setAttribute('height', String(this.stageBounds.height));
        this.svgEl.setAttribute('viewBox', '0 0 ' + this.stageBounds.width + ' ' + this.stageBounds.height);
        this.svgEl.innerHTML = '';
        this.edgePillLayer.innerHTML = '';
        this.nodeLayer.innerHTML = '';

        // SVG defs: arrowheads per severity
        var defs = document.createElementNS(SVG_NS, 'defs');
        var markerDefs = [
            { id: 'qf-arrow-ok', color: '#10b981' },
            { id: 'qf-arrow-warn', color: '#f59e0b' },
            { id: 'qf-arrow-critical', color: '#ef4444' },
            { id: 'qf-arrow-neutral', color: '#64748b' }
        ];
        for (var m = 0; m < markerDefs.length; m++) {
            var marker = document.createElementNS(SVG_NS, 'marker');
            marker.setAttribute('id', markerDefs[m].id);
            marker.setAttribute('viewBox', '0 0 10 10');
            marker.setAttribute('refX', '8.5');
            marker.setAttribute('refY', '5');
            marker.setAttribute('markerWidth', '7');
            marker.setAttribute('markerHeight', '7');
            marker.setAttribute('orient', 'auto-start-reverse');
            var poly = document.createElementNS(SVG_NS, 'path');
            poly.setAttribute('d', 'M 0 1.2 L 9 5 L 0 8.8 z');
            poly.setAttribute('fill', markerDefs[m].color);
            marker.appendChild(poly);
            defs.appendChild(marker);
        }
        this.svgEl.appendChild(defs);

        // Background lane bands for clear visual hierarchy
        this._renderLaneBands();

        // Detect bidirectional edge pairs to offset curves cleanly
        var pairCounts = {};
        var maxEdgeCount = 1;
        for (var e = 0; e < this.edges.length; e++) {
            var ed = this.edges[e];
            var pairKey = ed.from < ed.to ? ed.from + '::' + ed.to : ed.to + '::' + ed.from;
            pairCounts[pairKey] = (pairCounts[pairKey] || 0) + 1;
            var tc = Number(ed.transition_count) || 0;
            if (tc > maxEdgeCount) maxEdgeCount = tc;
        }

        // Render edges
        var edgeGroup = document.createElementNS(SVG_NS, 'g');
        this.svgEl.appendChild(edgeGroup);

        for (var ei = 0; ei < this.edges.length; ei++) {
            var edge = this.edges[ei];
            var pFrom = this.positions[edge.from];
            var pTo = this.positions[edge.to];
            if (!pFrom || !pTo) continue;

            var pk = edge.from < edge.to ? edge.from + '::' + edge.to : edge.to + '::' + edge.from;
            var isBi = pairCounts[pk] > 1;
            var biDir = isBi ? (edge.from < edge.to ? -1 : 1) : 0;

            var geom = this._computeEdgeCurve(pFrom, pTo, biDir);
            var sev = edge.severity || 'neutral';
            var color = severityColor(sev);
            var ratio = Math.sqrt((Number(edge.transition_count) || 1) / maxEdgeCount);
            var strokeW = 2.2 + ratio * 4.8;

            var pathEl = document.createElementNS(SVG_NS, 'path');
            pathEl.setAttribute('d', geom.d);
            pathEl.setAttribute('class', 'qf-mm-edge-path ' + severityClass(sev));
            pathEl.setAttribute('data-edge-id', edge.id);
            pathEl.setAttribute('stroke', color);
            pathEl.setAttribute('stroke-width', strokeW.toFixed(2));
            pathEl.setAttribute('marker-end', 'url(#qf-arrow-' + (sev === 'ok' || sev === 'warn' || sev === 'critical' ? sev : 'neutral') + ')');

            var hitEl = document.createElementNS(SVG_NS, 'path');
            hitEl.setAttribute('d', geom.d);
            hitEl.setAttribute('class', 'qf-mm-edge-hit');
            hitEl.setAttribute('data-edge-id', edge.id);

            (function (edgeObj) {
                var onClick = function (ev) {
                    ev.stopPropagation();
                    self._selectEdge(edgeObj.id);
                };
                var onEnter = function (ev) {
                    self._showEdgeTooltip(edgeObj, ev);
                };
                var onMove = function (ev) {
                    self._positionTooltip(ev);
                };
                var onLeave = function () {
                    self._hideTooltip();
                };

                pathEl.addEventListener('click', onClick);
                hitEl.addEventListener('click', onClick);
                hitEl.addEventListener('mouseenter', onEnter);
                hitEl.addEventListener('mousemove', onMove);
                hitEl.addEventListener('mouseleave', onLeave);

                // Edge centered badge pill
                var pill = document.createElement('div');
                pill.className = 'qf-mm-edge-pill ' + severityClass(edgeObj.severity);
                pill.setAttribute('data-edge-id', edgeObj.id);
                pill.style.left = geom.midX.toFixed(1) + 'px';
                pill.style.top = geom.midY.toFixed(1) + 'px';

                var waitVal = self._getEdgeMetricVal(edgeObj);
                pill.innerHTML =
                    'รอ ' + escapeHtml(fmtNum(waitVal, 1)) + ' น. • ' +
                    escapeHtml(fmtInt(edgeObj.transition_count)) + ' คน';

                pill.addEventListener('click', onClick);
                pill.addEventListener('mouseenter', onEnter);
                pill.addEventListener('mousemove', onMove);
                pill.addEventListener('mouseleave', onLeave);

                self.edgePillLayer.appendChild(pill);
            })(edge);

            edgeGroup.appendChild(pathEl);
            edgeGroup.appendChild(hitEl);
        }

        // Render nodes
        var modeLbl = this._metricModeShort();
        for (var ni = 0; ni < this.nodes.length; ni++) {
            var node = this.nodes[ni];
            var pos = this.positions[node.id];
            if (!pos) continue;

            var card = document.createElement('div');
            var laneCls = 'lane-' + (node.lane || 'one_stop');
            card.className = 'qf-mm-node ' + laneCls + ' ' + severityClass(node.severity);
            card.setAttribute('data-node-id', node.id);
            card.style.left = pos.x + 'px';
            card.style.top = pos.y + 'px';

            var isRoot = node.lane === 'root';
            var svcVal = this._getNodeMetricVal(node, 'service');
            var waitValNode = this._getNodeMetricVal(node, 'wait');
            var peakTxt = node.peak_slot ? ('พีค ' + node.peak_slot) : '—';

            var metricsHtml = isRoot
                ? '<div class="qf-mm-node-metrics">' +
                      '<div><div class="qf-mm-node-metric-lbl">จำนวน Visit</div>' +
                      '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtInt(node.visit_count)) + '</div></div>' +
                      '<div><div class="qf-mm-node-metric-lbl">เวลารวมเฉลี่ย</div>' +
                      '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtNum(node.avg_total_visit_min, 1)) + ' น.</div></div>' +
                  '</div>'
                : '<div class="qf-mm-node-metrics">' +
                      '<div><div class="qf-mm-node-metric-lbl">บริการ (' + escapeHtml(modeLbl) + ')</div>' +
                      '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtNum(svcVal, 1)) + ' น.</div></div>' +
                      '<div><div class="qf-mm-node-metric-lbl">รอเข้าจุด (' + escapeHtml(modeLbl) + ')</div>' +
                      '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtNum(waitValNode, 1)) + ' น.</div></div>' +
                  '</div>';

            var subText = node.sublabel || '';
            var codePill = node.code ? '<span class="qf-mm-code-pill">' + escapeHtml(node.code) + '</span>' : '';
            var shareStr = toNum(node.share_pct) !== null ? (fmtNum(node.share_pct, 1) + '%') : '';

            card.innerHTML =
                '<div class="qf-mm-node-head">' +
                    '<div class="qf-mm-node-title">' + escapeHtml(node.label) + '</div>' +
                    codePill +
                '</div>' +
                '<div class="qf-mm-node-sub" title="' + escapeHtml(subText) + '">' + escapeHtml(subText || '\u00A0') + '</div>' +
                metricsHtml +
                '<div class="qf-mm-node-foot">' +
                    '<span><i class="fas fa-users" style="font-size:10px;margin-right:4px;"></i>' +
                    escapeHtml(fmtInt(node.visit_count)) + (shareStr ? ' (' + escapeHtml(shareStr) + ')' : '') + '</span>' +
                    '<span>' + escapeHtml(peakTxt) + '</span>' +
                '</div>';

            (function (nodeObj) {
                card.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    self._selectNode(nodeObj.id);
                });
                card.addEventListener('mouseenter', function (ev) {
                    self._showNodeTooltip(nodeObj, ev);
                });
                card.addEventListener('mousemove', function (ev) {
                    self._positionTooltip(ev);
                });
                card.addEventListener('mouseleave', function () {
                    self._hideTooltip();
                });
            })(node);

            this.nodeLayer.appendChild(card);
        }
    };

    QueueFlowMindMap.prototype._renderLaneBands = function () {
        var lm = this.laneMeta;
        if (!lm) return;

        var bandGroup = document.createElementNS(SVG_NS, 'g');

        // OPD Spine subtle guide band
        var spineBand = document.createElementNS(SVG_NS, 'rect');
        spineBand.setAttribute('class', 'qf-mm-lane-band');
        spineBand.setAttribute('x', String(lm.spineStartX - 18));
        spineBand.setAttribute('y', String(lm.spineY - 28));
        spineBand.setAttribute('width', String(Math.max(300, lm.spineEndX - lm.spineStartX + 36)));
        spineBand.setAttribute('height', String(NODE_H + 46));
        bandGroup.appendChild(spineBand);

        var spineLbl = document.createElementNS(SVG_NS, 'text');
        spineLbl.setAttribute('class', 'qf-mm-lane-label');
        spineLbl.setAttribute('x', String(lm.spineStartX - 6));
        spineLbl.setAttribute('y', String(lm.spineY - 10));
        spineLbl.textContent = 'เส้นทางหลักผู้ป่วยนอก (Main OPD Spine)';
        bandGroup.appendChild(spineLbl);

        // One-Stop & Specialized Clinics Lane
        if (lm.hasOneStop) {
            var osBand = document.createElementNS(SVG_NS, 'rect');
            osBand.setAttribute('class', 'qf-mm-lane-band qf-mm-lane-band-onestop');
            osBand.setAttribute('x', String(lm.spineStartX - 18));
            osBand.setAttribute('y', String(lm.oneStopStartY - 32));
            osBand.setAttribute('width', String(Math.max(320, lm.oneStopEndX - lm.spineStartX + 36)));
            osBand.setAttribute('height', String(lm.oneStopEndY - lm.oneStopStartY + 50));
            bandGroup.appendChild(osBand);

            var osLbl = document.createElementNS(SVG_NS, 'text');
            osLbl.setAttribute('class', 'qf-mm-lane-label');
            osLbl.setAttribute('x', String(lm.spineStartX - 6));
            osLbl.setAttribute('y', String(lm.oneStopStartY - 12));
            osLbl.textContent = 'จุดบริการ One-Stop และคลินิกเฉพาะทาง (Dynamic จากข้อมูลจริง)';
            bandGroup.appendChild(osLbl);
        }

        this.svgEl.appendChild(bandGroup);
    };

    QueueFlowMindMap.prototype._computeEdgeCurve = function (pFrom, pTo, biDir) {
        var fromCx = pFrom.x + NODE_W / 2;
        var fromCy = pFrom.y + NODE_H / 2;
        var toCx = pTo.x + NODE_W / 2;
        var toCy = pTo.y + NODE_H / 2;
        var dx = toCx - fromCx;
        var dy = toCy - fromCy;

        var x1, y1, x2, y2, cx1, cy1, cx2, cy2;

        if (Math.abs(dy) > Math.abs(dx) * 0.85) {
            // Predominantly vertical branch (e.g., to Lab above or One-Stop below)
            var goingDown = dy > 0;
            x1 = fromCx + biDir * 24;
            y1 = goingDown ? (pFrom.y + NODE_H) : pFrom.y;
            x2 = toCx + biDir * 24;
            y2 = goingDown ? pTo.y : (pTo.y + NODE_H);
            var ctrlY = Math.max(48, Math.abs(y2 - y1) * 0.45);
            cx1 = x1;
            cy1 = goingDown ? y1 + ctrlY : y1 - ctrlY;
            cx2 = x2;
            cy2 = goingDown ? y2 - ctrlY : y2 + ctrlY;
        } else if (dx >= 0) {
            // Left-to-right flow
            var yOff = biDir * 20;
            x1 = pFrom.x + NODE_W;
            y1 = fromCy + yOff;
            x2 = pTo.x;
            y2 = toCy + yOff;
            var span = Math.max(55, Math.abs(x2 - x1) * 0.45);
            cx1 = x1 + span;
            cy1 = y1 + biDir * 22;
            cx2 = x2 - span;
            cy2 = y2 + biDir * 22;
        } else {
            // Right-to-left (reverse / return flow, e.g., Pharmacy -> Finance or Lab return)
            var yOffRev = (biDir || 1) * 24;
            x1 = pFrom.x;
            y1 = fromCy + yOffRev;
            x2 = pTo.x + NODE_W;
            y2 = toCy + yOffRev;
            var spanRev = Math.max(55, Math.abs(x1 - x2) * 0.45);
            cx1 = x1 - spanRev;
            cy1 = y1 + yOffRev * 1.4;
            cx2 = x2 + spanRev;
            cy2 = y2 + yOffRev * 1.4;
        }

        // Cubic Bezier midpoint at t = 0.5
        var midX = 0.125 * x1 + 0.375 * cx1 + 0.375 * cx2 + 0.125 * x2;
        var midY = 0.125 * y1 + 0.375 * cy1 + 0.375 * cy2 + 0.125 * y2;

        return {
            d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) +
                ', ' + cx2.toFixed(1) + ' ' + cy2.toFixed(1) +
                ', ' + x2.toFixed(1) + ' ' + y2.toFixed(1),
            midX: midX,
            midY: midY
        };
    };

    QueueFlowMindMap.prototype._findEdge = function (edgeId) {
        for (var i = 0; i < this.edges.length; i++) {
            if (this.edges[i].id === edgeId) return this.edges[i];
        }
        return null;
    };

    QueueFlowMindMap.prototype._selectNode = function (nodeId) {
        var node = this.nodeMap[nodeId];
        if (!node) return;
        this.selection = { type: 'node', id: nodeId };
        this._applyVisualStates();

        if (typeof this.options.onSelect === 'function') {
            var incoming = [];
            var outgoing = [];
            for (var i = 0; i < this.edges.length; i++) {
                var e = this.edges[i];
                if (e.to === nodeId) incoming.push(e);
                if (e.from === nodeId) outgoing.push(e);
            }
            this.options.onSelect({
                type: 'node',
                node: node,
                incomingEdges: incoming,
                outgoingEdges: outgoing
            });
        }
    };

    QueueFlowMindMap.prototype._selectEdge = function (edgeId) {
        var edge = this._findEdge(edgeId);
        if (!edge) return;
        this.selection = { type: 'edge', id: edgeId };
        this._applyVisualStates();

        if (typeof this.options.onSelect === 'function') {
            this.options.onSelect({
                type: 'edge',
                edge: edge,
                fromNode: this.nodeMap[edge.from] || null,
                toNode: this.nodeMap[edge.to] || null
            });
        }
    };

    QueueFlowMindMap.prototype._applyVisualStates = function () {
        var activeNodeIds = {};
        var connectedNodeIds = {};
        var activeEdgeIds = {};
        var hasSelection = !!this.selection;

        if (this.selection) {
            if (this.selection.type === 'node') {
                var nid = this.selection.id;
                activeNodeIds[nid] = true;
                for (var i = 0; i < this.edges.length; i++) {
                    var ed = this.edges[i];
                    if (ed.from === nid || ed.to === nid) {
                        activeEdgeIds[ed.id] = true;
                        connectedNodeIds[ed.from] = true;
                        connectedNodeIds[ed.to] = true;
                    }
                }
            } else if (this.selection.type === 'edge') {
                var edgeObj = this._findEdge(this.selection.id);
                if (edgeObj) {
                    activeEdgeIds[edgeObj.id] = true;
                    connectedNodeIds[edgeObj.from] = true;
                    connectedNodeIds[edgeObj.to] = true;
                }
            }
        }

        // Search highlight set
        var q = this.searchQuery;
        var searchHits = {};
        var hasSearch = q.length > 0;
        if (hasSearch) {
            for (var n = 0; n < this.nodes.length; n++) {
                var node = this.nodes[n];
                var hay = [
                    node.label || '',
                    node.sublabel || '',
                    node.code || '',
                    Array.isArray(node.depcodes) ? node.depcodes.join(' ') : ''
                ].join(' ').toLowerCase();
                if (Array.isArray(node.sub_items)) {
                    for (var si = 0; si < node.sub_items.length; si++) {
                        hay += ' ' + String(node.sub_items[si].depcode || '') + ' ' +
                            String(node.sub_items[si].name || '') + ' ' +
                            String(node.sub_items[si].type_label || '');
                    }
                    hay = hay.toLowerCase();
                }
                if (hay.indexOf(q) !== -1) {
                    searchHits[node.id] = true;
                }
            }
        }

        // Update node cards
        var nodeEls = this.nodeLayer.querySelectorAll('.qf-mm-node');
        for (var k = 0; k < nodeEls.length; k++) {
            var el = nodeEls[k];
            var id = el.getAttribute('data-node-id');
            el.classList.toggle('is-active', !!activeNodeIds[id]);
            el.classList.toggle('is-connected', !activeNodeIds[id] && !!connectedNodeIds[id]);
            el.classList.toggle('is-search-hit', !!searchHits[id]);

            var shouldDim = false;
            if (hasSelection && !activeNodeIds[id] && !connectedNodeIds[id]) {
                shouldDim = true;
            } else if (!hasSelection && hasSearch && !searchHits[id]) {
                shouldDim = true;
            }
            el.classList.toggle('is-dimmed', shouldDim);
        }

        // Update SVG edges & edge pills
        var edgeEls = this.svgEl.querySelectorAll('.qf-mm-edge-path');
        for (var j = 0; j < edgeEls.length; j++) {
            var ep = edgeEls[j];
            var eid = ep.getAttribute('data-edge-id');
            var isAct = !!activeEdgeIds[eid];
            ep.classList.toggle('is-active', isAct);
            ep.classList.toggle('is-dimmed', hasSelection && !isAct);
        }

        var pillEls = this.edgePillLayer.querySelectorAll('.qf-mm-edge-pill');
        for (var p = 0; p < pillEls.length; p++) {
            var pe = pillEls[p];
            var peid = pe.getAttribute('data-edge-id');
            var isPillAct = !!activeEdgeIds[peid];
            pe.classList.toggle('is-active', isPillAct);
            pe.classList.toggle('is-dimmed', hasSelection && !isPillAct);
        }
    };

    QueueFlowMindMap.prototype._showNodeTooltip = function (node, ev) {
        if (!this.tooltipEl) return;
        var html =
            '<div class="qf-tooltip-title">' +
                escapeHtml(node.label) +
                (node.code ? ' <span style="opacity:.75;font-weight:600;">(' + escapeHtml(node.code) + ')</span>' : '') +
            '</div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">จำนวนผู้รับบริการ</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtInt(node.visit_count)) + ' Visit (' + escapeHtml(fmtNum(node.share_pct, 1)) + '%)</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">เวลาบริการ (Mean / Med / P90)</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtNum(node.avg_service_min, 1)) + ' / ' +
                escapeHtml(fmtNum(node.median_service_min, 1)) + ' / ' + escapeHtml(fmtNum(node.p90_service_min, 1)) + ' น.</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">รอเข้าจุด (Mean / Med / P90)</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtNum(node.avg_wait_in_min, 1)) + ' / ' +
                escapeHtml(fmtNum(node.median_wait_in_min, 1)) + ' / ' + escapeHtml(fmtNum(node.p90_wait_in_min, 1)) + ' น.</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">ช่วงเวลาหนาแน่นสุด</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(node.peak_slot || '—') + '</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">สถานะ SLA</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(severityLabelTh(node.severity)) + '</span></div>';

        this.tooltipEl.innerHTML = html;
        this.tooltipEl.classList.add('is-show');
        this._positionTooltip(ev);
    };

    QueueFlowMindMap.prototype._showEdgeTooltip = function (edge, ev) {
        if (!this.tooltipEl) return;
        var fromLabel = this.nodeMap[edge.from] ? this.nodeMap[edge.from].label : edge.from;
        var toLabel = this.nodeMap[edge.to] ? this.nodeMap[edge.to].label : edge.to;

        var html =
            '<div class="qf-tooltip-title">' +
                escapeHtml(fromLabel) + ' → ' + escapeHtml(toLabel) +
            '</div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">จำนวนการส่งต่อ</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtInt(edge.transition_count)) + ' คน (' + escapeHtml(fmtNum(edge.share_pct, 1)) + '%)</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">รอเฉลี่ย (Mean)</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtNum(edge.avg_wait_min, 1)) + ' นาที</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">มัธยฐาน (Median)</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtNum(edge.median_wait_min, 1)) + ' นาที</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">เปอร์เซ็นไทล์ที่ 90 (P90)</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(fmtNum(edge.p90_wait_min, 1)) + ' นาที</span></div>' +
            '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">ระดับคอขวด</span>' +
                '<span class="qf-tooltip-val">' + escapeHtml(severityLabelTh(edge.severity)) + '</span></div>';

        this.tooltipEl.innerHTML = html;
        this.tooltipEl.classList.add('is-show');
        this._positionTooltip(ev);
    };

    QueueFlowMindMap.prototype._positionTooltip = function (ev) {
        if (!this.tooltipEl) return;
        var pad = 14;
        var rect = this.tooltipEl.getBoundingClientRect();
        var left = ev.clientX + pad;
        var top = ev.clientY + pad;

        if (left + rect.width > window.innerWidth - 10) {
            left = ev.clientX - rect.width - pad;
        }
        if (top + rect.height > window.innerHeight - 10) {
            top = ev.clientY - rect.height - pad;
        }
        this.tooltipEl.style.left = Math.max(8, left) + 'px';
        this.tooltipEl.style.top = Math.max(8, top) + 'px';
    };

    QueueFlowMindMap.prototype._hideTooltip = function () {
        if (this.tooltipEl) {
            this.tooltipEl.classList.remove('is-show');
        }
    };

    window.QueueFlowMindMap = QueueFlowMindMap;
})(window);
