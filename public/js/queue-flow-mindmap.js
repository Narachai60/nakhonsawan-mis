(function (window) {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var TREE_NODE_W = 210;
    var TREE_NODE_H = 140;
    var TREE_ROOT_W = 228;
    var TREE_ROOT_H = 176;
    var TREE_GOAL_W = 228;
    var TREE_GOAL_H = 176;

    var FLOW_NODE_W = 214;
    var FLOW_NODE_H = 128;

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
        if (sev === 'critical') return 'เกินเกณฑ์ / คอขวด';
        if (sev === 'warn') return 'เฝ้าระวัง';
        if (sev === 'ok') return 'ปกติตามเกณฑ์';
        return 'ข้อมูลอ้างอิง';
    }

    function QueueFlowMindMap(viewportEl, options) {
        this.viewportEl = viewportEl;
        this.options = options || {};
        this.tooltipEl = this.options.tooltipEl || null;
        this.zoomDisplayEl = this.options.zoomDisplayEl || null;

        this.layoutMode = 'tree'; // 'tree' (easy Mind-Map) | 'flow' (full transition graph)
        this.metricMode = 'mean'; // 'mean' | 'median' | 'p90'
        this.expandSubItems = true; // default ON: show all sub-items expanded on Mind-Map
        this.searchQuery = '';
        this.nodes = [];
        this.edges = [];
        this.summary = {};
        this.labDetail = {};
        this.sla = {};
        this.targetMin = 120;

        this.nodeMap = {};
        this.edgeLookup = {};
        this.positions = {};
        this.stageBounds = { width: 1460, height: 760 };
        this.renderedEdges = [];
        this.renderedNodes = [];

        this.scale = 1;
        this.tx = 20;
        this.ty = 20;
        this.minScale = 0.35;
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
            '<i class="fas fa-sitemap"></i>' +
            '<div>ไม่พบข้อมูลเส้นทางผู้ป่วยในช่วงวันที่และเงื่อนไขที่เลือก</div>';

        this.hintEl = document.createElement('div');
        this.hintEl.className = 'qf-mm-hint';
        this.hintEl.innerHTML =
            '<i class="fas fa-hand-pointer"></i> คลิกการ์ดจุดบริการเพื่อดูรายละเอียด/เส้นทางย่อย • ลากเพื่อเลื่อน • เลื่อนลูกกลิ้งเพื่อซูม';

        this.viewportEl.appendChild(this.stageEl);
        this.viewportEl.appendChild(this.emptyEl);
        this.viewportEl.appendChild(this.hintEl);
    };

    QueueFlowMindMap.prototype._bindEvents = function () {
        var self = this;

        this._onWheel = function (e) {
            e.preventDefault();
            var rect = self.viewportEl.getBoundingClientRect();
            var cx = e.clientX - rect.left;
            var cy = e.clientY - rect.top;
            var factor = e.deltaY < 0 ? 1.12 : 0.89;
            self._zoomAt(cx, cy, self.scale * factor);
        };
        this.viewportEl.addEventListener('wheel', this._onWheel, { passive: false });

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

    QueueFlowMindMap.prototype.setData = function (mindmapData, preserveView, context) {
        var data = mindmapData || {};
        this.nodes = Array.isArray(data.nodes) ? data.nodes.slice() : [];
        this.edges = Array.isArray(data.edges) ? data.edges.slice() : [];

        if (context && typeof context === 'object') {
            this.summary = context.summary || {};
            this.labDetail = context.labDetail || {};
            this.sla = context.sla || {};
        }
        this.targetMin = toNum(this.summary.target_total_min) ||
            (this.sla.total_visit && (toNum(this.sla.total_visit.target) || toNum(this.sla.total_visit.warn))) ||
            120;

        this.nodeMap = {};
        for (var i = 0; i < this.nodes.length; i++) {
            this.nodeMap[this.nodes[i].id] = this.nodes[i];
        }
        this.edgeLookup = {};
        for (var e = 0; e < this.edges.length; e++) {
            var ed = this.edges[e];
            this.edgeLookup[ed.from + '->' + ed.to] = ed;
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

        this._rebuild();

        if (!preserveView) {
            var self = this;
            requestAnimationFrame(function () {
                self.fitToView();
            });
        }
    };

    QueueFlowMindMap.prototype.setLayoutMode = function (mode) {
        var next = mode === 'flow' ? 'flow' : 'tree';
        if (this.layoutMode === next) return;
        this.layoutMode = next;
        this.selection = null;
        if (typeof this.options.onSelect === 'function') {
            this.options.onSelect(null);
        }
        if (this.nodes.length > 0) {
            this._rebuild();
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
            this._rebuild();
        }
    };

    QueueFlowMindMap.prototype.setExpandSubItems = function (expand) {
        var next = !!expand;
        if (this.expandSubItems === next) return;
        this.expandSubItems = next;
        if (this.nodes.length > 0 && this.layoutMode === 'tree') {
            this._rebuild();
            var self = this;
            requestAnimationFrame(function () {
                self.fitToView();
            });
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
        if (this.renderedNodes.length === 0) return;
        var rect = this.viewportEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;

        var pad = 28;
        var contentW = Math.max(400, this.stageBounds.width);
        var contentH = Math.max(300, this.stageBounds.height);

        var scaleX = (rect.width - pad * 2) / contentW;
        var scaleY = (rect.height - pad * 2) / contentH;
        var fitScale = Math.min(scaleX, scaleY, 1.0);
        // In Tree mode, frame the pure OPD Mind-Map cleanly, centered and readable
        if (this.layoutMode === 'tree') {
            fitScale = Math.min(scaleX, scaleY, 1.05);
            fitScale = Math.max(0.55, Math.min(1.05, fitScale));
        } else {
            fitScale = Math.max(this.minScale, Math.min(this.maxScale, fitScale));
        }

        this.scale = fitScale;
        this.tx = Math.max(16, Math.round((rect.width - contentW * fitScale) / 2));
        this.ty = contentH * fitScale < rect.height
            ? Math.round((rect.height - contentH * fitScale) / 2)
            : 18;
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

    QueueFlowMindMap.prototype._rebuild = function () {
        if (this.layoutMode === 'tree') {
            this._buildTreeMindMap();
        } else {
            this._buildFlowGraph();
        }

        if (this.selection) {
            if (this.selection.type === 'node' && !this._findRenderedNode(this.selection.id)) {
                this.selection = null;
            } else if (this.selection.type === 'edge' && !this._findRenderedEdge(this.selection.id)) {
                this.selection = null;
            }
        }
        this._applyVisualStates();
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

    QueueFlowMindMap.prototype._findTransitionBetween = function (fromId, toId) {
        return this.edgeLookup[fromId + '->' + toId] || null;
    };

    QueueFlowMindMap.prototype._bestIncomingEdge = function (nodeId, preferredFromIds) {
        var i;
        if (Array.isArray(preferredFromIds)) {
            for (i = 0; i < preferredFromIds.length; i++) {
                var direct = this._findTransitionBetween(preferredFromIds[i], nodeId);
                if (direct && (toNum(direct.transition_count) || 0) > 0) {
                    return direct;
                }
            }
        }
        var best = null;
        for (i = 0; i < this.edges.length; i++) {
            var ed = this.edges[i];
            if (ed.to === nodeId) {
                if (!best || (toNum(ed.transition_count) || 0) > (toNum(best.transition_count) || 0)) {
                    best = ed;
                }
            }
        }
        return best;
    };

    QueueFlowMindMap.prototype._makeGoalNode = function () {
        var s = this.summary || {};
        var avgTot = toNum(s.avg_total_min) || 0;
        var medTot = toNum(s.median_total_min) || 0;
        var p90Tot = toNum(s.p90_total_min) || 0;
        var passPct = toNum(s.within_120_pct);
        var overCount = toNum(s.over_120_count) || 0;
        var totalVisits = toNum(s.visit_count) || 0;
        var sev = avgTot <= 90 ? 'ok' : (avgTot <= this.targetMin ? 'warn' : 'critical');

        return {
            id: 'goal_home',
            code: '≤' + this.targetMin + ' น.',
            label: 'กลับบ้าน / เสร็จสิ้น',
            sublabel: 'เป้าหมายทั้งระบบ ≤ ' + this.targetMin + ' นาที',
            lane: 'goal',
            visit_count: totalVisits,
            share_pct: passPct !== null ? passPct : 100,
            avg_service_min: avgTot,
            median_service_min: medTot,
            p90_service_min: p90Tot,
            avg_wait_in_min: avgTot,
            median_wait_in_min: medTot,
            p90_wait_in_min: p90Tot,
            avg_total_visit_min: avgTot,
            within_120_pct: passPct,
            over_120_count: overCount,
            peak_slot: (s.peak_slot && s.peak_slot.slot) ? s.peak_slot.slot : '—',
            severity: sev,
            depcodes: [],
            sub_items: [],
            isVirtualGoal: true
        };
    };

    /* =========================================================================
     * MODE 1 (DEFAULT): EASY-TO-READ STRUCTURED OPD MIND-MAP TREE
     * Pure OPD journey: numbered OPD spine + clean Lab branch + 120-min Goal
     * (One-Stop nodes are intentionally excluded).
     * ========================================================================= */
    QueueFlowMindMap.prototype._buildTreeMindMap = function () {
        var rootNode = this.nodeMap.open_visit || null;
        if (!rootNode) {
            for (var rIdx = 0; rIdx < this.nodes.length; rIdx++) {
                if (this.nodes[rIdx].lane !== 'one_stop') {
                    rootNode = this.nodes[rIdx];
                    break;
                }
            }
        }
        if (!rootNode) {
            this.positions = {};
            this.renderedNodes = [];
            this.renderedEdges = [];
            this._renderStage();
            return;
        }
        var newVisitNode = (this.nodeMap.new_visit && this.nodeMap.new_visit.lane !== 'one_stop') ? this.nodeMap.new_visit : null;
        var screenNode = (this.nodeMap.screen && this.nodeMap.screen.lane !== 'one_stop') ? this.nodeMap.screen : null;
        var labNode = (this.nodeMap.lab && this.nodeMap.lab.lane !== 'one_stop') ? this.nodeMap.lab : null;
        var doctorNode = (this.nodeMap.doctor && this.nodeMap.doctor.lane !== 'one_stop') ? this.nodeMap.doctor : null;
        var postDocNode = (this.nodeMap.post_doctor && this.nodeMap.post_doctor.lane !== 'one_stop') ? this.nodeMap.post_doctor : null;
        var financeNode = (this.nodeMap.finance && this.nodeMap.finance.lane !== 'one_stop') ? this.nodeMap.finance : null;
        var pharmacyNode = (this.nodeMap.pharmacy && this.nodeMap.pharmacy.lane !== 'one_stop') ? this.nodeMap.pharmacy : null;
        var goalNode = this._makeGoalNode();

        this.positions = {};
        this.renderedNodes = [];
        this.renderedEdges = [];

        var padX = 28;
        var hasLab = !!labNode && (toNum(labNode.visit_count) || 0) > 0;
        var spineTopY = hasLab ? 236 : 84;

        // Place Root Hub on the far left
        var rootX = padX;
        var rootY = spineTopY - 18;
        this.positions[rootNode.id] = { x: rootX, y: rootY, w: TREE_ROOT_W, h: TREE_ROOT_H };
        this.renderedNodes.push(Object.assign({ _stepNo: 'เริ่ม', _cardKind: 'root' }, rootNode));

        // Build clean OPD spine columns (compact: stack finance & pharmacy in 1 column!)
        var colGap = 94; // generous dedicated gap for unobstructed waiting pill!
        var curX = rootX + TREE_ROOT_W + colGap;

        // Optional step 1: ทำบัตร (006) — only show in spine if it has visits
        var spinePrevId = rootNode.id;
        var stepCounter = 1;

        if (newVisitNode && (toNum(newVisitNode.visit_count) || 0) > 0) {
            this.positions[newVisitNode.id] = { x: curX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, newVisitNode));
            this._pushTreeEdge(rootNode.id, newVisitNode.id, 'เปิด Visit → ทำบัตร', this._findTransitionBetween(rootNode.id, newVisitNode.id), newVisitNode);
            spinePrevId = newVisitNode.id;
            curX += TREE_NODE_W + colGap;
        }

        if (screenNode) {
            this.positions[screenNode.id] = { x: curX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, screenNode));
            var scrEdge = this._bestIncomingEdge(screenNode.id, [spinePrevId, rootNode.id]);
            this._pushTreeEdge(spinePrevId, screenNode.id, 'รอซักประวัติ', scrEdge, screenNode);
            spinePrevId = screenNode.id;
            curX += TREE_NODE_W + colGap;
        }

        if (doctorNode) {
            this.positions[doctorNode.id] = { x: curX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, doctorNode));
            var docEdge = this._bestIncomingEdge(doctorNode.id, [spinePrevId, 'screen', rootNode.id]);
            this._pushTreeEdge(spinePrevId, doctorNode.id, 'รอเข้าห้องแพทย์', docEdge, doctorNode);
            spinePrevId = doctorNode.id;
            curX += TREE_NODE_W + colGap;
        }

        // Place Lab neatly ABOVE the screen -> doctor span (zero crossing!)
        if (hasLab) {
            var labW = 268;
            var labH = 128;
            var labAnchorX = this.positions.screen && this.positions.doctor
                ? Math.round((this.positions.screen.x + this.positions.doctor.x + TREE_NODE_W - labW) / 2)
                : (this.positions.screen ? this.positions.screen.x : (rootX + TREE_ROOT_W + colGap));
            this.positions[labNode.id] = { x: labAnchorX, y: 52, w: labW, h: labH };
            this.renderedNodes.push(Object.assign({ _stepNo: 'LAB', _cardKind: 'lab' }, labNode));

            if (screenNode) {
                var toLab = this._findTransitionBetween(screenNode.id, labNode.id);
                this._pushTreeEdge(screenNode.id, labNode.id, 'ส่งตรวจแลป', toLab, labNode, { curveKind: 'lab_up' });
            }
            if (doctorNode) {
                var fromLab = this._findTransitionBetween(labNode.id, doctorNode.id);
                this._pushTreeEdge(labNode.id, doctorNode.id, 'ผลแลปออก → พบแพทย์', fromLab, doctorNode, { curveKind: 'lab_down' });
            }
        }

        if (postDocNode && (toNum(postDocNode.visit_count) || 0) > 0) {
            this.positions[postDocNode.id] = { x: curX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, postDocNode));
            var pdEdge = this._bestIncomingEdge(postDocNode.id, [spinePrevId, 'doctor']);
            this._pushTreeEdge(spinePrevId, postDocNode.id, 'หลังพบแพทย์', pdEdge, postDocNode);
            spinePrevId = postDocNode.id;
            curX += TREE_NODE_W + colGap;
        }

        // Parallel Closing Column: Finance (top) + Pharmacy (bottom) cleanly stacked!
        var hasFin = !!financeNode && (toNum(financeNode.visit_count) || 0) > 0;
        var hasRx = !!pharmacyNode && (toNum(pharmacyNode.visit_count) || 0) > 0;
        var closingX = curX;
        var closingBottomY = spineTopY + TREE_NODE_H;

        if (hasFin && hasRx) {
            var finY = Math.max(52, spineTopY - 80);
            var rxY = finY + TREE_NODE_H + 22;
            this.positions[financeNode.id] = { x: closingX, y: finY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter + 'A', _cardKind: 'spine' }, financeNode));
            this._pushTreeEdge(spinePrevId, financeNode.id, 'รอจ่ายเงิน', this._bestIncomingEdge(financeNode.id, [spinePrevId, 'post_doctor', 'doctor']), financeNode, { curveKind: 'split_top' });

            this.positions[pharmacyNode.id] = { x: closingX, y: rxY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter + 'B', _cardKind: 'spine' }, pharmacyNode));
            this._pushTreeEdge(spinePrevId, pharmacyNode.id, 'รอรับยา', this._bestIncomingEdge(pharmacyNode.id, [spinePrevId, 'post_doctor', 'doctor', 'finance']), pharmacyNode, { curveKind: 'split_bottom' });

            closingBottomY = rxY + TREE_NODE_H;
            curX += TREE_NODE_W + colGap;
        } else if (hasFin) {
            this.positions[financeNode.id] = { x: closingX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, financeNode));
            this._pushTreeEdge(spinePrevId, financeNode.id, 'รอจ่ายเงิน', this._bestIncomingEdge(financeNode.id, [spinePrevId, 'doctor']), financeNode);
            curX += TREE_NODE_W + colGap;
        } else if (hasRx) {
            this.positions[pharmacyNode.id] = { x: closingX, y: spineTopY, w: TREE_NODE_W, h: TREE_NODE_H };
            this.renderedNodes.push(Object.assign({ _stepNo: stepCounter++, _cardKind: 'spine' }, pharmacyNode));
            this._pushTreeEdge(spinePrevId, pharmacyNode.id, 'รอรับยา', this._bestIncomingEdge(pharmacyNode.id, [spinePrevId, 'doctor']), pharmacyNode);
            curX += TREE_NODE_W + colGap;
        }

        // Terminal Goal Node: กลับบ้าน / เสร็จสิ้น (≤ 120 นาที)
        var goalX = curX;
        var goalY = spineTopY - 18;
        this.positions[goalNode.id] = { x: goalX, y: goalY, w: TREE_GOAL_W, h: TREE_GOAL_H };
        this.renderedNodes.push(Object.assign({ _stepNo: 'เป้า', _cardKind: 'goal' }, goalNode));

        if (hasFin && hasRx) {
            this._pushTreeEdge(financeNode.id, goalNode.id, 'เสร็จสิ้น', null, null, { curveKind: 'join_top', hidePill: true, severity: goalNode.severity });
            this._pushTreeEdge(pharmacyNode.id, goalNode.id, 'รับยากลับบ้าน', null, null, { curveKind: 'join_bottom', hidePill: true, severity: goalNode.severity });
        } else if (hasFin) {
            this._pushTreeEdge(financeNode.id, goalNode.id, 'กลับบ้าน', null, null, { hidePill: true, severity: goalNode.severity });
        } else if (hasRx) {
            this._pushTreeEdge(pharmacyNode.id, goalNode.id, 'กลับบ้าน', null, null, { hidePill: true, severity: goalNode.severity });
        } else if (spinePrevId !== rootNode.id) {
            this._pushTreeEdge(spinePrevId, goalNode.id, 'กลับบ้าน', null, null, { hidePill: true, severity: goalNode.severity });
        }

        // Expand sub-items directly below their parent spine nodes as crisp Mind-Map child branches
        if (this.expandSubItems) {
            var expandParents = [newVisitNode, screenNode, doctorNode, postDocNode, pharmacyNode];
            if (hasFin && !hasRx) {
                expandParents.push(financeNode);
            }
            var subH = 86;
            var subGapY = 10;
            var subOffsetX = 16;
            var subW = TREE_NODE_W - subOffsetX;

            for (var ep = 0; ep < expandParents.length; ep++) {
                var pNode = expandParents[ep];
                if (!pNode || !this.positions[pNode.id]) continue;
                var subItems = Array.isArray(pNode.sub_items) ? pNode.sub_items : [];
                // Always expand if >=2 sub-items, or for pharmacy/screen if >=1 sub-item
                if (subItems.length < 2 && !(pNode.id === 'pharmacy' && subItems.length >= 1)) {
                    continue;
                }
                var parentPos = this.positions[pNode.id];
                var baseSubY = parentPos.y + parentPos.h + 18;
                var waitOk = (this.sla && this.sla.wait_between_points && toNum(this.sla.wait_between_points.ok)) || 15;
                var waitWarn = (this.sla && this.sla.wait_between_points && toNum(this.sla.wait_between_points.warn)) || 30;

                for (var si = 0; si < subItems.length; si++) {
                    var sub = subItems[si];
                    var subId = pNode.id + '__sub_' + si;
                    var sx = parentPos.x + subOffsetX;
                    var sy = baseSubY + si * (subH + subGapY);
                    var subWait = toNum(sub.avg_wait_in_min);
                    var subSev = subWait === null ? 'neutral' : (subWait <= waitOk ? 'ok' : (subWait <= waitWarn ? 'warn' : 'critical'));

                    var subTitle = sub.name || sub.type_label || sub.depcode || 'จุดย่อย';
                    var subTypeLabel = sub.type_label || '';
                    if (pNode.id === 'pharmacy' && sub.type_label) {
                        subTitle = sub.type_label;
                        subTypeLabel = '';
                    } else if (pNode.id === 'doctor' && String(sub.type_code || '').toUpperCase() === 'OPD-SCREEN') {
                        subTypeLabel = 'เปิดหน้าซักประวัติในห้องตรวจ';
                    }

                    this.positions[subId] = { x: sx, y: sy, w: subW, h: subH };
                    this.renderedNodes.push({
                        id: subId,
                        _parentId: pNode.id,
                        _cardKind: 'subitem',
                        lane: 'subitem',
                        code: sub.depcode || '',
                        label: subTitle,
                        sublabel: subTypeLabel,
                        visit_count: toNum(sub.visit_count) || 0,
                        share_pct: pNode.visit_count > 0 ? Math.round(((toNum(sub.visit_count) || 0) * 1000) / pNode.visit_count) / 10 : 0,
                        avg_service_min: toNum(sub.avg_service_min),
                        median_service_min: toNum(sub.median_service_min),
                        p90_service_min: toNum(sub.p90_service_min),
                        avg_wait_in_min: subWait,
                        median_wait_in_min: toNum(sub.median_wait_in_min),
                        p90_wait_in_min: toNum(sub.p90_wait_in_min),
                        avg_total_visit_min: toNum(pNode.avg_total_visit_min),
                        peak_slot: pNode.peak_slot || '—',
                        severity: subSev,
                        depcodes: sub.depcode ? [sub.depcode] : [],
                        sub_items: []
                    });

                    this.renderedEdges.push({
                        id: pNode.id + '->' + subId,
                        from: pNode.id,
                        to: subId,
                        label: subTitle,
                        transition_count: toNum(sub.visit_count) || 0,
                        share_pct: 0,
                        avg_wait_min: subWait,
                        median_wait_min: toNum(sub.median_wait_in_min),
                        p90_wait_min: toNum(sub.p90_wait_in_min),
                        severity: subSev,
                        _curveKind: 'sub_branch',
                        _hidePill: true,
                        _realEdge: null
                    });
                }
            }
        }

        var opdAreaRightX = goalX + TREE_GOAL_W;
        var opdMaxY = Math.max(closingBottomY, goalY + TREE_GOAL_H, rootY + TREE_ROOT_H);
        for (var k in this.positions) {
            if (!Object.prototype.hasOwnProperty.call(this.positions, k)) continue;
            var p = this.positions[k];
            if (p.y + p.h > opdMaxY) opdMaxY = p.y + p.h;
        }

        var opdBandTop = hasLab ? 20 : Math.max(20, Math.min(rootY, spineTopY) - 38);
        var opdBandH = opdMaxY - opdBandTop + 22;

        // Optional compact One-Stop summary row below ONLY when lane === 'one_stop' nodes arrive
        var oneStopNodes = [];
        for (var oi = 0; oi < this.nodes.length; oi++) {
            var on = this.nodes[oi];
            if (on && on.lane === 'one_stop' && (toNum(on.visit_count) || 0) > 0) {
                oneStopNodes.push(on);
            }
        }
        oneStopNodes.sort(function (a, b) {
            return (toNum(b.visit_count) || 0) - (toNum(a.visit_count) || 0);
        });

        var oneStopMeta = null;
        if (oneStopNodes.length > 0) {
            var osCardW = 224;
            var osCardH = 128;
            var osGapX = 18;
            var osGapY = 18;
            var osBandX = rootX + TREE_ROOT_W + 46;
            var osBandY = opdBandTop + opdBandH + 26;
            var osStartX = osBandX + 18;
            var osStartY = osBandY + 38;
            var availW = Math.max(opdAreaRightX - osStartX, osCardW * 4 + osGapX * 3);
            var perRow = Math.max(3, Math.floor((availW + osGapX) / (osCardW + osGapX)));

            var osMaxRight = osBandX + 300;
            var osMaxBottom = osStartY + osCardH;
            for (var idx = 0; idx < oneStopNodes.length; idx++) {
                var osNode = oneStopNodes[idx];
                var col = idx % perRow;
                var row = Math.floor(idx / perRow);
                var ox = osStartX + col * (osCardW + osGapX);
                var oy = osStartY + row * (osCardH + osGapY);
                this.positions[osNode.id] = { x: ox, y: oy, w: osCardW, h: osCardH };
                this.renderedNodes.push(Object.assign({ _cardKind: 'onestop' }, osNode));
                if (ox + osCardW > osMaxRight) osMaxRight = ox + osCardW;
                if (oy + osCardH > osMaxBottom) osMaxBottom = oy + osCardH;
            }

            // Connect root to the first One-Stop card cleanly
            this._pushTreeEdge(rootNode.id, oneStopNodes[0].id, 'One-Stop', null, oneStopNodes[0], {
                curveKind: 'trunk_branch',
                hidePill: true,
                severity: 'neutral'
            });

            oneStopMeta = {
                x: osBandX,
                y: osBandY,
                w: Math.max(opdAreaRightX - osBandX + 22, osMaxRight - osBandX + 20),
                h: osMaxBottom - osBandY + 20,
                count: oneStopNodes.length
            };
        }

        var maxX = opdAreaRightX;
        var maxY = opdMaxY;
        for (var pk in this.positions) {
            if (!Object.prototype.hasOwnProperty.call(this.positions, pk)) continue;
            var pp = this.positions[pk];
            if (pp.x + pp.w > maxX) maxX = pp.x + pp.w;
            if (pp.y + pp.h > maxY) maxY = pp.y + pp.h;
        }
        if (oneStopMeta) {
            if (oneStopMeta.x + oneStopMeta.w > maxX) maxX = oneStopMeta.x + oneStopMeta.w;
            if (oneStopMeta.y + oneStopMeta.h > maxY) maxY = oneStopMeta.y + oneStopMeta.h;
        }

        this.laneMeta = {
            mode: 'tree',
            rootX: rootX,
            rootY: rootY,
            opdX: rootX + TREE_ROOT_W + 46,
            opdY: opdBandTop,
            opdW: opdAreaRightX - (rootX + TREE_ROOT_W + 46) + 22,
            opdH: opdBandH,
            oneStop: oneStopMeta
        };

        this.stageBounds = {
            width: Math.max(maxX + 40, 1060),
            height: Math.max(maxY + 34, 400)
        };

        this._renderStage();
    };

    QueueFlowMindMap.prototype._pushTreeEdge = function (fromId, toId, fallbackLabel, realEdge, targetNode, extra) {
        var opts = extra || {};
        var avgWait = realEdge ? toNum(realEdge.avg_wait_min) : (targetNode ? toNum(targetNode.avg_wait_in_min) : null);
        var medWait = realEdge ? toNum(realEdge.median_wait_min) : (targetNode ? toNum(targetNode.median_wait_in_min) : null);
        var p90Wait = realEdge ? toNum(realEdge.p90_wait_min) : (targetNode ? toNum(targetNode.p90_wait_in_min) : null);
        var cnt = realEdge ? (toNum(realEdge.transition_count) || 0) : (targetNode ? (toNum(targetNode.visit_count) || 0) : 0);
        var sev = opts.severity || (realEdge && realEdge.severity) || (targetNode && targetNode.severity) || 'neutral';

        this.renderedEdges.push({
            id: fromId + '->' + toId,
            from: fromId,
            to: toId,
            label: (realEdge && realEdge.label) || fallbackLabel,
            transition_count: cnt,
            share_pct: realEdge ? realEdge.share_pct : (targetNode ? targetNode.share_pct : 0),
            avg_wait_min: avgWait,
            median_wait_min: medWait,
            p90_wait_min: p90Wait,
            severity: sev,
            _curveKind: opts.curveKind || 'straight',
            _hidePill: !!opts.hidePill,
            _realEdge: realEdge || null
        });
    };

    /* =========================================================================
     * MODE 2: CLEANED-UP OPD TRANSITION FLOW GRAPH
     * Pure OPD nodes only (omits one_stop lane), filters low-volume noise.
     * ========================================================================= */
    QueueFlowMindMap.prototype._buildFlowGraph = function () {
        var roots = [];
        var spine = [];
        var ancillary = [];

        for (var i = 0; i < this.nodes.length; i++) {
            var n = this.nodes[i];
            var lane = n.lane || '';
            if (lane === 'one_stop') continue;
            if (lane === 'root') roots.push(n);
            else if (lane === 'opd_spine') spine.push(n);
            else if (lane === 'ancillary') ancillary.push(n);
        }

        function byOrder(a, b) {
            return (Number(a.order) || 999) - (Number(b.order) || 999);
        }

        roots.sort(byOrder);
        spine.sort(byOrder);
        ancillary.sort(byOrder);

        this.positions = {};
        this.renderedNodes = [];
        this.renderedEdges = [];

        var hasAncillary = ancillary.length > 0;
        var spineY = hasAncillary ? 240 : 88;
        var stepX = 286;
        var startX = 40;

        for (var r = 0; r < roots.length; r++) {
            this.positions[roots[r].id] = { x: startX, y: spineY + r * (FLOW_NODE_H + 36), w: FLOW_NODE_W, h: FLOW_NODE_H };
            this.renderedNodes.push(Object.assign({ _cardKind: 'flow' }, roots[r]));
        }

        var spineStartX = roots.length > 0 ? startX + stepX : startX;
        for (var s = 0; s < spine.length; s++) {
            this.positions[spine[s].id] = { x: spineStartX + s * stepX, y: spineY, w: FLOW_NODE_W, h: FLOW_NODE_H };
            this.renderedNodes.push(Object.assign({ _cardKind: 'flow' }, spine[s]));
        }

        if (hasAncillary) {
            var anchorX = this.positions.screen && this.positions.doctor
                ? (this.positions.screen.x + this.positions.doctor.x) / 2
                : spineStartX + stepX;
            var ancStartX = Math.max(spineStartX, anchorX - ((ancillary.length - 1) * stepX) / 2);
            for (var a = 0; a < ancillary.length; a++) {
                this.positions[ancillary[a].id] = { x: ancStartX + a * stepX, y: 42, w: FLOW_NODE_W, h: FLOW_NODE_H };
                this.renderedNodes.push(Object.assign({ _cardKind: 'flow' }, ancillary[a]));
            }
        }

        // Keep meaningful edges (filter out tiny 1-2 visit noise unless total edges <= 12)
        var sortedEdges = this.edges.slice().sort(function (a, b) {
            return (toNum(b.transition_count) || 0) - (toNum(a.transition_count) || 0);
        });
        var minCount = sortedEdges.length > 14 ? 3 : 1;
        var pillRank = 0;
        for (var ei = 0; ei < sortedEdges.length; ei++) {
            var ed = sortedEdges[ei];
            if (!this.positions[ed.from] || !this.positions[ed.to]) continue;
            if ((toNum(ed.transition_count) || 0) < minCount) continue;
            pillRank++;
            this.renderedEdges.push(Object.assign({
                _curveKind: 'flow',
                _hidePill: pillRank > 10 // show pills for top 10 edges only so they never pile up!
            }, ed));
        }

        var maxX = 0;
        var maxY = 0;
        for (var k in this.positions) {
            if (!Object.prototype.hasOwnProperty.call(this.positions, k)) continue;
            var p = this.positions[k];
            if (p.x + p.w > maxX) maxX = p.x + p.w;
            if (p.y + p.h > maxY) maxY = p.y + p.h;
        }

        this.laneMeta = {
            mode: 'flow',
            spineStartX: spineStartX,
            spineY: spineY,
            spineEndX: spine.length > 0 ? spineStartX + (spine.length - 1) * stepX + FLOW_NODE_W : maxX
        };

        this.stageBounds = {
            width: Math.max(maxX + 60, 960),
            height: Math.max(maxY + 54, 380)
        };

        this._renderStage();
    };

    /* =========================================================================
     * RENDERING (SHARED FOR BOTH MODES)
     * ========================================================================= */
    QueueFlowMindMap.prototype._renderStage = function () {
        var self = this;
        this.stageEl.style.width = this.stageBounds.width + 'px';
        this.stageEl.style.height = this.stageBounds.height + 'px';

        this.svgEl.setAttribute('width', String(this.stageBounds.width));
        this.svgEl.setAttribute('height', String(this.stageBounds.height));
        this.svgEl.setAttribute('viewBox', '0 0 ' + this.stageBounds.width + ' ' + this.stageBounds.height);
        this.svgEl.innerHTML = '';
        this.edgePillLayer.innerHTML = '';
        this.nodeLayer.innerHTML = '';

        // SVG Arrowhead markers
        var defs = document.createElementNS(SVG_NS, 'defs');
        var markerDefs = [
            { id: 'qf-arrow-ok', color: '#10b981' },
            { id: 'qf-arrow-warn', color: '#f59e0b' },
            { id: 'qf-arrow-critical', color: '#ef4444' },
            { id: 'qf-arrow-neutral', color: '#64748b' },
            { id: 'qf-arrow-trunk', color: '#3b82f6' }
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

        this._renderLaneBands();

        // Detect bidirectional pairs for Flow mode
        var pairCounts = {};
        var maxEdgeCount = 1;
        for (var e = 0; e < this.renderedEdges.length; e++) {
            var ed = this.renderedEdges[e];
            var pairKey = ed.from < ed.to ? ed.from + '::' + ed.to : ed.to + '::' + ed.from;
            pairCounts[pairKey] = (pairCounts[pairKey] || 0) + 1;
            var tc = toNum(ed.transition_count) || 0;
            if (tc > maxEdgeCount) maxEdgeCount = tc;
        }

        // Render edges
        var edgeGroup = document.createElementNS(SVG_NS, 'g');
        this.svgEl.appendChild(edgeGroup);

        for (var ei = 0; ei < this.renderedEdges.length; ei++) {
            var edge = this.renderedEdges[ei];
            var pFrom = this.positions[edge.from];
            var pTo = this.positions[edge.to];
            if (!pFrom || !pTo) continue;

            var pk = edge.from < edge.to ? edge.from + '::' + edge.to : edge.to + '::' + edge.from;
            var isBi = this.layoutMode === 'flow' && pairCounts[pk] > 1;
            var biDir = isBi ? (edge.from < edge.to ? -1 : 1) : 0;

            var geom = this._computeEdgeGeom(pFrom, pTo, edge._curveKind, biDir);
            var sev = edge.severity || 'neutral';
            var isTrunk = edge._curveKind === 'trunk_branch';
            var isSubBranch = edge._curveKind === 'sub_branch';
            var color = isSubBranch ? '#94a3b8' : (isTrunk ? '#3b82f6' : severityColor(sev));
            var ratio = Math.sqrt((toNum(edge.transition_count) || 1) / maxEdgeCount);
            var strokeW = isSubBranch ? 1.8 : (isTrunk ? 2.6 : (this.layoutMode === 'tree' ? (2.6 + ratio * 3.2) : (2.0 + ratio * 4.2)));

            var pathEl = document.createElementNS(SVG_NS, 'path');
            pathEl.setAttribute('d', geom.d);
            pathEl.setAttribute('class', 'qf-mm-edge-path ' + severityClass(sev) + (isTrunk ? ' is-trunk' : '') + (isSubBranch ? ' is-subbranch' : ''));
            pathEl.setAttribute('data-edge-id', edge.id);
            pathEl.setAttribute('stroke', color);
            pathEl.setAttribute('stroke-width', strokeW.toFixed(2));
            if (edge._curveKind === 'lab_up' || edge._curveKind === 'lab_down') {
                pathEl.setAttribute('stroke-dasharray', '7 4');
            }
            if (!isSubBranch) {
                pathEl.setAttribute('marker-end', 'url(#qf-arrow-' + (isTrunk ? 'trunk' : (sev === 'ok' || sev === 'warn' || sev === 'critical' ? sev : 'neutral')) + ')');
            }

            var hitEl = document.createElementNS(SVG_NS, 'path');
            hitEl.setAttribute('d', geom.d);
            hitEl.setAttribute('class', 'qf-mm-edge-hit');
            hitEl.setAttribute('data-edge-id', edge.id);

            (function (edgeObj, gObj) {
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

                if (!edgeObj._hidePill) {
                    var pill = document.createElement('div');
                    pill.className = 'qf-mm-edge-pill ' + severityClass(edgeObj.severity);
                    pill.setAttribute('data-edge-id', edgeObj.id);
                    pill.style.left = gObj.midX.toFixed(1) + 'px';
                    pill.style.top = gObj.midY.toFixed(1) + 'px';

                    var waitVal = self._getEdgeMetricVal(edgeObj);
                    var isParallel = waitVal !== null && waitVal < 0;
                    if (isParallel) {
                        pill.classList.add('is-parallel');
                    }
                    var waitStr = isParallel
                        ? 'ทำคู่ขนาน'
                        : (waitVal !== null ? ('รอ ' + fmtNum(waitVal, 1) + ' น.') : (edgeObj.label || 'เชื่อมต่อ'));
                    pill.innerHTML =
                        '<span class="qf-mm-pill-main">' + escapeHtml(waitStr) + '</span>' +
                        (edgeObj.transition_count > 0
                            ? '<span class="qf-mm-pill-cnt">' + escapeHtml(fmtInt(edgeObj.transition_count)) + ' คน</span>'
                            : '');

                    pill.addEventListener('click', onClick);
                    pill.addEventListener('mouseenter', onEnter);
                    pill.addEventListener('mousemove', onMove);
                    pill.addEventListener('mouseleave', onLeave);

                    self.edgePillLayer.appendChild(pill);
                }
            })(edge, geom);

            edgeGroup.appendChild(pathEl);
            edgeGroup.appendChild(hitEl);
        }

        // Render nodes
        for (var ni = 0; ni < this.renderedNodes.length; ni++) {
            var node = this.renderedNodes[ni];
            var pos = this.positions[node.id];
            if (!pos) continue;

            var card = this._createNodeCard(node, pos);
            this.nodeLayer.appendChild(card);
        }
    };

    QueueFlowMindMap.prototype._createNodeCard = function (node, pos) {
        var self = this;
        var card = document.createElement('div');
        var kind = node._cardKind || 'flow';
        var laneCls = 'lane-' + (node.lane || 'one_stop');
        card.className = 'qf-mm-node ' + laneCls + ' kind-' + kind + ' ' + severityClass(node.severity);
        card.setAttribute('data-node-id', node.id);
        card.style.left = pos.x + 'px';
        card.style.top = pos.y + 'px';
        card.style.width = pos.w + 'px';
        card.style.minHeight = pos.h + 'px';

        var modeLbl = this._metricModeShort();
        var svcVal = this._getNodeMetricVal(node, 'service');
        var waitVal = this._getNodeMetricVal(node, 'wait');
        var totalVal = toNum(node.avg_total_visit_min);

        if (kind === 'root') {
            var avgT = toNum(this.summary.avg_total_min) || totalVal || 0;
            var passPct = toNum(this.summary.within_120_pct);
            var passOk = avgT <= this.targetMin;
            card.innerHTML =
                '<div class="qf-mm-root-kicker"><i class="fas fa-play-circle"></i> จุดเริ่มต้นผู้ป่วยนอก (OPD)</div>' +
                '<div class="qf-mm-node-title qf-mm-root-title">' + escapeHtml(node.label || 'เปิด Visit') + '</div>' +
                '<div class="qf-mm-root-big">' + escapeHtml(fmtInt(node.visit_count)) + ' <span>Visit</span></div>' +
                '<div class="qf-mm-root-stats">' +
                    '<div><span>เฉลี่ยกลับบ้าน</span><strong>' + escapeHtml(fmtNum(avgT, 1)) + ' น.</strong></div>' +
                    '<div><span>ผ่าน ≤' + escapeHtml(String(this.targetMin)) + ' น.</span><strong class="' + (passOk ? 'is-ok' : 'is-crit') + '">' +
                        escapeHtml(passPct !== null ? (fmtNum(passPct, 1) + '%') : '—') + '</strong></div>' +
                '</div>';
        } else if (kind === 'goal') {
            var gAvg = toNum(this.summary.avg_total_min) || 0;
            var gPass = toNum(this.summary.within_120_pct);
            var gOver = toNum(this.summary.over_120_count) || 0;
            var gDiff = gAvg - this.targetMin;
            var gPassed = gAvg <= this.targetMin;
            card.innerHTML =
                '<div class="qf-mm-goal-kicker"><i class="fas fa-flag-checkered"></i> เป้าหมาย ≤ ' + escapeHtml(String(this.targetMin)) + ' นาที</div>' +
                '<div class="qf-mm-node-title qf-mm-goal-title">กลับบ้าน / เสร็จสิ้น</div>' +
                '<div class="qf-mm-goal-big ' + (gPassed ? 'is-ok' : 'is-crit') + '">' +
                    escapeHtml(fmtNum(gAvg, 1)) + ' <span>นาทีเฉลี่ย</span>' +
                '</div>' +
                '<div class="qf-mm-goal-diff ' + (gPassed ? 'is-ok' : 'is-crit') + '">' +
                    (gPassed
                        ? ('✓ ต่ำกว่าเป้า ' + escapeHtml(fmtNum(Math.abs(gDiff), 1)) + ' น.')
                        : ('✕ เกินเป้า +' + escapeHtml(fmtNum(gDiff, 1)) + ' น.')) +
                '</div>' +
                '<div class="qf-mm-goal-foot">' +
                    '<span>ผ่าน: <strong>' + escapeHtml(gPass !== null ? (fmtNum(gPass, 1) + '%') : '—') + '</strong></span>' +
                    '<span>เกินเป้า: <strong>' + escapeHtml(fmtInt(gOver)) + ' ราย</strong></span>' +
                '</div>';
        } else if (kind === 'lab') {
            var ld = this.labDetail || {};
            var lRec = ld.wait_receive ? toNum(ld.wait_receive.avg_min) : null;
            var lProc = ld.process_report ? toNum(ld.process_report.avg_min) : null;
            var lTot = ld.total_turnaround ? toNum(ld.total_turnaround.avg_min) : svcVal;
            card.innerHTML =
                '<div class="qf-mm-node-head">' +
                    '<span class="qf-mm-step-badge is-lab"><i class="fas fa-flask"></i> LAB</span>' +
                    '<div class="qf-mm-node-title">' + escapeHtml(node.label) + '</div>' +
                    '<span class="qf-mm-code-pill">' + escapeHtml(fmtInt(node.visit_count)) + ' คน</span>' +
                '</div>' +
                '<div class="qf-mm-lab-steps">' +
                    '<div><span>รอเจาะ/รับ</span><strong>' + escapeHtml(fmtNum(lRec, 1)) + ' น.</strong></div>' +
                    '<div class="qf-mm-lab-arrow">→</div>' +
                    '<div><span>ตรวจ/ออกผล</span><strong>' + escapeHtml(fmtNum(lProc, 1)) + ' น.</strong></div>' +
                    '<div class="qf-mm-lab-arrow">=</div>' +
                    '<div class="is-total"><span>รวมแลป</span><strong>' + escapeHtml(fmtNum(lTot, 1)) + ' น.</strong></div>' +
                '</div>' +
                '<div class="qf-mm-node-foot">' +
                    '<span>สัดส่วนมีแลป ' + escapeHtml(fmtNum(node.share_pct, 1)) + '%</span>' +
                    '<span>คลิกดูรายละเอียด <i class="fas fa-chevron-right"></i></span>' +
                '</div>';
        } else if (kind === 'onestop') {
            var overTarget = totalVal !== null && totalVal > this.targetMin;
            var targetBadgeHtml = totalVal !== null
                ? (overTarget
                    ? '<span class="qf-mm-target-chip is-crit">เกินเป้า ' + escapeHtml(String(this.targetMin)) + ' น.</span>'
                    : '<span class="qf-mm-target-chip is-ok">ผ่าน ≤' + escapeHtml(String(this.targetMin)) + ' น.</span>')
                : '';

            card.innerHTML =
                '<div class="qf-mm-node-head">' +
                    '<div class="qf-mm-node-title">' + escapeHtml(node.label) + '</div>' +
                    '<span class="qf-mm-code-pill">' + escapeHtml(node.code || '') + '</span>' +
                '</div>' +
                '<div class="qf-mm-onestop-grid">' +
                    '<div><span>รอเข้าจุด</span><strong>' + escapeHtml(fmtNum(waitVal, 1)) + ' น.</strong></div>' +
                    '<div><span>เวลาบริการ</span><strong>' + escapeHtml(fmtNum(svcVal, 1)) + ' น.</strong></div>' +
                    '<div class="' + (overTarget ? 'is-crit' : 'is-ok') + '"><span>รวมกลับบ้าน</span><strong>' + escapeHtml(fmtNum(totalVal, 1)) + ' น.</strong></div>' +
                '</div>' +
                '<div class="qf-mm-node-foot">' +
                    '<span><i class="fas fa-users" style="font-size:10px;margin-right:4px;"></i>' + escapeHtml(fmtInt(node.visit_count)) + ' คน (' + escapeHtml(fmtNum(node.share_pct, 1)) + '%)</span>' +
                    targetBadgeHtml +
                '</div>';
        } else if (kind === 'subitem') {
            var waitCls = node.severity === 'critical' ? 'is-crit' : (node.severity === 'warn' ? 'is-warn' : 'is-ok');
            var typeTagHtml = (node.sublabel && node.sublabel !== node.label)
                ? '<div class="qf-mm-sub-type" title="' + escapeHtml(node.sublabel) + '">' + escapeHtml(node.sublabel) + '</div>'
                : '';
            card.innerHTML =
                '<div class="qf-mm-sub-head">' +
                    '<div class="qf-mm-sub-title" title="' + escapeHtml(node.label) + '">' + escapeHtml(node.label) + '</div>' +
                    '<span class="qf-mm-sub-cnt">' + escapeHtml(fmtInt(node.visit_count)) + ' ราย</span>' +
                '</div>' +
                typeTagHtml +
                '<div class="qf-mm-sub-metrics">' +
                    '<span class="qf-mm-sub-wait ' + waitCls + '">รอ ' + escapeHtml(fmtNum(waitVal, 1)) + ' น.</span>' +
                    '<span class="qf-mm-sub-svc">บริการ <strong>' + escapeHtml(fmtNum(svcVal, 1)) + ' น.</strong></span>' +
                '</div>';
        } else {
            // Spine card or Flow card
            var stepBadge = node._stepNo
                ? '<span class="qf-mm-step-badge">' + escapeHtml(String(node._stepNo)) + '</span>'
                : '';
            var subCount = Array.isArray(node.sub_items) ? node.sub_items.length : 0;
            var subHint = subCount > 1
                ? ('มี ' + subCount + ' จุดย่อย (คลิกดู)')
                : (node.sublabel || '');

            card.innerHTML =
                '<div class="qf-mm-node-head">' +
                    stepBadge +
                    '<div class="qf-mm-node-title">' + escapeHtml(node.label) + '</div>' +
                    (node.code ? '<span class="qf-mm-code-pill">' + escapeHtml(node.code) + '</span>' : '') +
                '</div>' +
                '<div class="qf-mm-node-sub" title="' + escapeHtml(subHint) + '">' + escapeHtml(subHint || '\u00A0') + '</div>' +
                '<div class="qf-mm-node-metrics">' +
                    '<div><div class="qf-mm-node-metric-lbl">บริการ (' + escapeHtml(modeLbl) + ')</div>' +
                    '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtNum(svcVal, 1)) + ' น.</div></div>' +
                    '<div><div class="qf-mm-node-metric-lbl">รอเข้าจุด (' + escapeHtml(modeLbl) + ')</div>' +
                    '<div class="qf-mm-node-metric-val">' + escapeHtml(fmtNum(waitVal, 1)) + ' น.</div></div>' +
                '</div>' +
                '<div class="qf-mm-node-foot">' +
                    '<span><i class="fas fa-users" style="font-size:10px;margin-right:4px;"></i>' +
                        escapeHtml(fmtInt(node.visit_count)) + ' (' + escapeHtml(fmtNum(node.share_pct, 1)) + '%)</span>' +
                    '<span>พีค ' + escapeHtml(node.peak_slot || '—') + '</span>' +
                '</div>';
        }

        card.addEventListener('click', function (ev) {
            ev.stopPropagation();
            self._selectNode(node._parentId || node.id);
        });
        card.addEventListener('mouseenter', function (ev) {
            self._showNodeTooltip(node, ev);
        });
        card.addEventListener('mousemove', function (ev) {
            self._positionTooltip(ev);
        });
        card.addEventListener('mouseleave', function () {
            self._hideTooltip();
        });

        return card;
    };

    QueueFlowMindMap.prototype._renderLaneBands = function () {
        var lm = this.laneMeta;
        if (!lm) return;

        var bandGroup = document.createElementNS(SVG_NS, 'g');

        if (lm.mode === 'tree') {
            var opdBand = document.createElementNS(SVG_NS, 'rect');
            opdBand.setAttribute('class', 'qf-mm-lane-band');
            opdBand.setAttribute('x', String(lm.opdX));
            opdBand.setAttribute('y', String(lm.opdY));
            opdBand.setAttribute('width', String(Math.max(300, lm.opdW)));
            opdBand.setAttribute('height', String(Math.max(200, lm.opdH)));
            bandGroup.appendChild(opdBand);

            var opdLbl = document.createElementNS(SVG_NS, 'text');
            opdLbl.setAttribute('class', 'qf-mm-lane-label');
            opdLbl.setAttribute('x', String(lm.opdX + 16));
            opdLbl.setAttribute('y', String(lm.opdY + 22));
            opdLbl.textContent = lm.oneStop
                ? ('เส้นทางผู้ป่วยนอก (OPD ตั้งแต่เริ่มกิจกรรม → กลับบ้าน เป้าหมาย ≤ ' + this.targetMin + ' นาที)')
                : ('เส้นทางผู้ป่วยนอก (OPD ตั้งแต่เริ่มกิจกรรม → กลับบ้าน เป้าหมาย ≤ ' + this.targetMin + ' นาที • ไม่รวม One-Stop)');
            bandGroup.appendChild(opdLbl);

            if (lm.oneStop) {
                var osBand = document.createElementNS(SVG_NS, 'rect');
                osBand.setAttribute('class', 'qf-mm-lane-band');
                osBand.setAttribute('x', String(lm.oneStop.x));
                osBand.setAttribute('y', String(lm.oneStop.y));
                osBand.setAttribute('width', String(Math.max(300, lm.oneStop.w)));
                osBand.setAttribute('height', String(Math.max(150, lm.oneStop.h)));
                bandGroup.appendChild(osBand);

                var osLbl = document.createElementNS(SVG_NS, 'text');
                osLbl.setAttribute('class', 'qf-mm-lane-label');
                osLbl.setAttribute('x', String(lm.oneStop.x + 16));
                osLbl.setAttribute('y', String(lm.oneStop.y + 22));
                osLbl.textContent = 'จุดบริการ One-Stop Service (แสดงเมื่อปิดตัวกรองตัด One-Stop • ' + lm.oneStop.count + ' จุดบริการ)';
                bandGroup.appendChild(osLbl);
            }
        } else {
            var spineBand = document.createElementNS(SVG_NS, 'rect');
            spineBand.setAttribute('class', 'qf-mm-lane-band');
            spineBand.setAttribute('x', String(lm.spineStartX - 18));
            spineBand.setAttribute('y', String(lm.spineY - 28));
            spineBand.setAttribute('width', String(Math.max(300, lm.spineEndX - lm.spineStartX + 36)));
            spineBand.setAttribute('height', String(FLOW_NODE_H + 46));
            bandGroup.appendChild(spineBand);

            var spineLbl = document.createElementNS(SVG_NS, 'text');
            spineLbl.setAttribute('class', 'qf-mm-lane-label');
            spineLbl.setAttribute('x', String(lm.spineStartX - 6));
            spineLbl.setAttribute('y', String(lm.spineY - 10));
            spineLbl.textContent = 'เส้นทางผู้ป่วยนอก (Main OPD Spine — ไม่รวม One-Stop • แสดงเฉพาะเส้นทาง ≥ 3 คน)';
            bandGroup.appendChild(spineLbl);
        }

        this.svgEl.appendChild(bandGroup);
    };

    QueueFlowMindMap.prototype._computeEdgeGeom = function (pFrom, pTo, curveKind, biDir) {
        var x1, y1, x2, y2, cx1, cy1, cx2, cy2, midX, midY;

        if (curveKind === 'lab_up') {
            x1 = pFrom.x + pFrom.w * 0.55;
            y1 = pFrom.y;
            x2 = pTo.x;
            y2 = pTo.y + pTo.h * 0.52;
            cx1 = x1;
            cy1 = y2;
            cx2 = x2 - 44;
            cy2 = y2;
            midX = x1 - 46;
            midY = (y1 + y2) / 2;
            return {
                d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                    ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) + ', ' +
                    cx2.toFixed(1) + ' ' + cy2.toFixed(1) + ', ' +
                    x2.toFixed(1) + ' ' + y2.toFixed(1),
                midX: midX,
                midY: midY
            };
        }

        if (curveKind === 'lab_down') {
            x1 = pFrom.x + pFrom.w;
            y1 = pFrom.y + pFrom.h * 0.52;
            x2 = pTo.x + pTo.w * 0.45;
            y2 = pTo.y;
            cx1 = x2;
            cy1 = y1;
            cx2 = x2;
            cy2 = y2 - 36;
            midX = x2 + 46;
            midY = (y1 + y2) / 2;
            return {
                d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                    ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) + ', ' +
                    cx2.toFixed(1) + ' ' + cy2.toFixed(1) + ', ' +
                    x2.toFixed(1) + ' ' + y2.toFixed(1),
                midX: midX,
                midY: midY
            };
        }

        if (curveKind === 'sub_branch') {
            x1 = pFrom.x + 8;
            y1 = pFrom.y + pFrom.h;
            x2 = pTo.x;
            y2 = pTo.y + pTo.h * 0.5;
            return {
                d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                    ' L ' + x1.toFixed(1) + ' ' + (y2 - 8).toFixed(1) +
                    ' Q ' + x1.toFixed(1) + ' ' + y2.toFixed(1) + ', ' +
                    x2.toFixed(1) + ' ' + y2.toFixed(1),
                midX: x1,
                midY: y2
            };
        }

        if (curveKind === 'trunk_branch') {
            x1 = pFrom.x + pFrom.w * 0.5;
            y1 = pFrom.y + pFrom.h;
            x2 = pTo.x;
            y2 = pTo.y + pTo.h * 0.5;
            cx1 = x1;
            cy1 = y2;
            cx2 = x2 - 48;
            cy2 = y2;
            return {
                d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                    ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) + ', ' +
                    cx2.toFixed(1) + ' ' + cy2.toFixed(1) + ', ' +
                    x2.toFixed(1) + ' ' + y2.toFixed(1),
                midX: (x1 + x2) / 2,
                midY: y2
            };
        }

        if (curveKind === 'straight' || curveKind === 'split_top' || curveKind === 'split_bottom' ||
            curveKind === 'join_top' || curveKind === 'join_bottom') {
            x1 = pFrom.x + pFrom.w;
            y1 = pFrom.y + pFrom.h * 0.5;
            x2 = pTo.x;
            y2 = pTo.y + pTo.h * 0.5;
            var spanX = Math.max(32, (x2 - x1) * 0.5);
            cx1 = x1 + spanX;
            cy1 = y1;
            cx2 = x2 - spanX;
            cy2 = y2;
            midX = (x1 + x2) / 2;
            midY = (y1 + y2) / 2;
            if (curveKind === 'split_top') midY -= 12;
            if (curveKind === 'split_bottom') midY += 12;
            return {
                d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                    ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) + ', ' +
                    cx2.toFixed(1) + ' ' + cy2.toFixed(1) + ', ' +
                    x2.toFixed(1) + ' ' + y2.toFixed(1),
                midX: midX,
                midY: midY
            };
        }

        // General Flow Graph Bezier
        var fromCx = pFrom.x + pFrom.w / 2;
        var fromCy = pFrom.y + pFrom.h / 2;
        var toCx = pTo.x + pTo.w / 2;
        var toCy = pTo.y + pTo.h / 2;
        var dx = toCx - fromCx;
        var dy = toCy - fromCy;

        if (Math.abs(dy) < 28 && dx > 0) {
            x1 = pFrom.x + pFrom.w;
            y1 = fromCy + biDir * 14;
            x2 = pTo.x;
            y2 = toCy + biDir * 14;
            var isLongJump = dx > (FLOW_NODE_W + 120);
            var arch = isLongJump ? -Math.min(115, 42 + dx * 0.08) : (biDir * 28);
            cx1 = x1 + (x2 - x1) * 0.35;
            cy1 = y1 + arch;
            cx2 = x1 + (x2 - x1) * 0.65;
            cy2 = y2 + arch;
        } else if (Math.abs(dy) < 28 && dx < 0) {
            x1 = pFrom.x;
            y1 = fromCy + (biDir !== 0 ? biDir * 16 : 22);
            x2 = pTo.x + pTo.w;
            y2 = toCy + (biDir !== 0 ? biDir * 16 : 22);
            var lowArch = Math.min(110, 48 + Math.abs(dx) * 0.06);
            cx1 = x1 + (x2 - x1) * 0.35;
            cy1 = y1 + lowArch;
            cx2 = x1 + (x2 - x1) * 0.65;
            cy2 = y2 + lowArch;
        } else if (dy > 0) {
            x1 = fromCx + (dx >= 0 ? 18 : -18) + biDir * 12;
            y1 = pFrom.y + pFrom.h;
            x2 = toCx - (dx >= 0 ? 18 : -18) + biDir * 12;
            y2 = pTo.y;
            cx1 = x1;
            cy1 = y1 + Math.max(46, dy * 0.45);
            cx2 = x2;
            cy2 = y2 - Math.max(46, dy * 0.45);
        } else {
            x1 = fromCx + (dx >= 0 ? 18 : -18) + biDir * 12;
            y1 = pFrom.y;
            x2 = toCx - (dx >= 0 ? 18 : -18) + biDir * 12;
            y2 = pTo.y + pTo.h;
            cx1 = x1;
            cy1 = y1 - Math.max(46, Math.abs(dy) * 0.45);
            cx2 = x2;
            cy2 = y2 + Math.max(46, Math.abs(dy) * 0.45);
        }

        midX = 0.125 * x1 + 0.375 * cx1 + 0.375 * cx2 + 0.125 * x2;
        midY = 0.125 * y1 + 0.375 * cy1 + 0.375 * cy2 + 0.125 * y2;

        return {
            d: 'M ' + x1.toFixed(1) + ' ' + y1.toFixed(1) +
                ' C ' + cx1.toFixed(1) + ' ' + cy1.toFixed(1) + ', ' +
                cx2.toFixed(1) + ' ' + cy2.toFixed(1) + ', ' +
                x2.toFixed(1) + ' ' + y2.toFixed(1),
            midX: midX,
            midY: midY
        };
    };

    QueueFlowMindMap.prototype._findRenderedNode = function (id) {
        for (var i = 0; i < this.renderedNodes.length; i++) {
            if (this.renderedNodes[i].id === id) return this.renderedNodes[i];
        }
        return null;
    };

    QueueFlowMindMap.prototype._findRenderedEdge = function (id) {
        for (var i = 0; i < this.renderedEdges.length; i++) {
            if (this.renderedEdges[i].id === id) return this.renderedEdges[i];
        }
        return null;
    };

    QueueFlowMindMap.prototype._selectNode = function (nodeId) {
        var node = this._findRenderedNode(nodeId) || this.nodeMap[nodeId];
        if (!node) return;
        this.selection = { type: 'node', id: nodeId };
        this._applyVisualStates();

        if (typeof this.options.onSelect === 'function') {
            var incoming = [];
            var outgoing = [];
            // Always surface ALL real transitions in the Inspector Drawer!
            for (var i = 0; i < this.edges.length; i++) {
                if (this.edges[i].to === nodeId) incoming.push(this.edges[i]);
                if (this.edges[i].from === nodeId) outgoing.push(this.edges[i]);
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
        var edge = this._findRenderedEdge(edgeId);
        if (!edge) return;
        this.selection = { type: 'edge', id: edgeId };
        this._applyVisualStates();

        if (typeof this.options.onSelect === 'function') {
            this.options.onSelect({
                type: 'edge',
                edge: edge._realEdge || edge,
                fromNode: this._findRenderedNode(edge.from) || this.nodeMap[edge.from] || null,
                toNode: this._findRenderedNode(edge.to) || this.nodeMap[edge.to] || null
            });
        }
    };

    QueueFlowMindMap.prototype._applyVisualStates = function () {
        var q = this.searchQuery;
        var sel = this.selection;

        var activeNodeIds = {};
        var activeEdgeIds = {};
        var hasHighlight = false;

        if (sel) {
            hasHighlight = true;
            if (sel.type === 'node') {
                activeNodeIds[sel.id] = true;
                for (var i = 0; i < this.renderedEdges.length; i++) {
                    var e = this.renderedEdges[i];
                    if (e.from === sel.id || e.to === sel.id) {
                        activeEdgeIds[e.id] = true;
                        activeNodeIds[e.from] = true;
                        activeNodeIds[e.to] = true;
                    }
                }
            } else if (sel.type === 'edge') {
                var ed = this._findRenderedEdge(sel.id);
                if (ed) {
                    activeEdgeIds[ed.id] = true;
                    activeNodeIds[ed.from] = true;
                    activeNodeIds[ed.to] = true;
                }
            }
        }

        var searchMatchIds = {};
        if (q) {
            for (var ni = 0; ni < this.renderedNodes.length; ni++) {
                var nd = this.renderedNodes[ni];
                var hay = [nd.label || '', nd.sublabel || '', nd.code || '', nd.id || ''].join(' ').toLowerCase();
                if (Array.isArray(nd.depcodes)) {
                    hay += ' ' + nd.depcodes.join(' ').toLowerCase();
                }
                if (Array.isArray(nd.sub_items)) {
                    for (var si = 0; si < nd.sub_items.length; si++) {
                        hay += ' ' + String(nd.sub_items[si].name || '').toLowerCase() +
                            ' ' + String(nd.sub_items[si].depcode || '').toLowerCase();
                    }
                }
                if (hay.indexOf(q) !== -1) {
                    searchMatchIds[nd.id] = true;
                }
            }
        }

        var nodeEls = this.nodeLayer.querySelectorAll('.qf-mm-node');
        for (var nIdx = 0; nIdx < nodeEls.length; nIdx++) {
            var el = nodeEls[nIdx];
            var nid = el.getAttribute('data-node-id');
            var isSel = sel && sel.type === 'node' && sel.id === nid;
            var isMatch = q ? !!searchMatchIds[nid] : false;
            var isDimmed = (hasHighlight && !activeNodeIds[nid]) || (q && !isMatch && !hasHighlight);

            el.classList.toggle('is-selected', !!isSel);
            el.classList.toggle('is-search-match', !!isMatch);
            el.classList.toggle('is-dimmed', !!isDimmed);
        }

        var pathEls = this.svgEl.querySelectorAll('.qf-mm-edge-path');
        for (var pIdx = 0; pIdx < pathEls.length; pIdx++) {
            var pel = pathEls[pIdx];
            var eid = pel.getAttribute('data-edge-id');
            var isAct = !!activeEdgeIds[eid];
            pel.classList.toggle('is-active', isAct);
            pel.classList.toggle('is-dimmed', hasHighlight && !isAct);
        }

        var pillEls = this.edgePillLayer.querySelectorAll('.qf-mm-edge-pill');
        for (var plIdx = 0; plIdx < pillEls.length; plIdx++) {
            var pillEl = pillEls[plIdx];
            var peid = pillEl.getAttribute('data-edge-id');
            var isPAct = !!activeEdgeIds[peid];
            pillEl.classList.toggle('is-active', isPAct);
            pillEl.classList.toggle('is-dimmed', hasHighlight && !isPAct);
        }
    };

    QueueFlowMindMap.prototype._showNodeTooltip = function (node, ev) {
        if (!this.tooltipEl) return;
        var html =
            '<div class="qf-tt-title">' + escapeHtml(node.label) +
            (node.code ? ' (' + escapeHtml(node.code) + ')' : '') + '</div>';

        if (node.isVirtualGoal) {
            html +=
                '<div class="qf-tt-row"><span>เกณฑ์เป้าหมายทั้งระบบ</span><strong>≤ ' + escapeHtml(String(this.targetMin)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>เวลารวมเฉลี่ย (Mean)</span><strong>' + escapeHtml(fmtNum(this.summary.avg_total_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>มัธยฐาน (Median) / P90</span><strong>' + escapeHtml(fmtNum(this.summary.median_total_min, 1)) + ' / ' + escapeHtml(fmtNum(this.summary.p90_total_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>ผ่านเกณฑ์ ≤ ' + escapeHtml(String(this.targetMin)) + ' น.</span><strong>' + escapeHtml(fmtNum(this.summary.within_120_pct, 1)) + '%</strong></div>' +
                '<div class="qf-tt-row"><span>เกินเกณฑ์ &gt; ' + escapeHtml(String(this.targetMin)) + ' น.</span><strong>' + escapeHtml(fmtInt(this.summary.over_120_count)) + ' ราย</strong></div>';
        } else if (node._cardKind === 'subitem') {
            html +=
                '<div class="qf-tt-row"><span>จำนวน Visit</span><strong>' + escapeHtml(fmtInt(node.visit_count)) + ' ราย</strong></div>' +
                '<div class="qf-tt-row"><span>เวลารอเข้าจุด (เฉลี่ย)</span><strong>' + escapeHtml(fmtNum(node.avg_wait_in_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>เวลาให้บริการ (เฉลี่ย)</span><strong>' + escapeHtml(fmtNum(node.avg_service_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>สถานะ</span><strong>' + escapeHtml(severityLabelTh(node.severity)) + '</strong></div>';
        } else {
            html +=
                '<div class="qf-tt-row"><span>จำนวน Visit</span><strong>' + escapeHtml(fmtInt(node.visit_count)) + ' (' + escapeHtml(fmtNum(node.share_pct, 1)) + '%)</strong></div>' +
                '<div class="qf-tt-row"><span>บริการ Mean / Med / P90</span><strong>' +
                    escapeHtml(fmtNum(node.avg_service_min, 1)) + ' / ' +
                    escapeHtml(fmtNum(node.median_service_min, 1)) + ' / ' +
                    escapeHtml(fmtNum(node.p90_service_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>รอเข้าจุด Mean / Med / P90</span><strong>' +
                    escapeHtml(fmtNum(node.avg_wait_in_min, 1)) + ' / ' +
                    escapeHtml(fmtNum(node.median_wait_in_min, 1)) + ' / ' +
                    escapeHtml(fmtNum(node.p90_wait_in_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>เวลารวมทั้ง Visit เฉลี่ย</span><strong>' + escapeHtml(fmtNum(node.avg_total_visit_min, 1)) + ' น.</strong></div>' +
                '<div class="qf-tt-row"><span>ช่วงพีค / สถานะ</span><strong>' + escapeHtml(node.peak_slot || '—') + ' • ' + escapeHtml(severityLabelTh(node.severity)) + '</strong></div>';
        }

        this.tooltipEl.innerHTML = html;
        this.tooltipEl.classList.add('is-show');
        this._positionTooltip(ev);
    };

    QueueFlowMindMap.prototype._showEdgeTooltip = function (edge, ev) {
        if (!this.tooltipEl) return;
        var fromN = this._findRenderedNode(edge.from) || this.nodeMap[edge.from];
        var toN = this._findRenderedNode(edge.to) || this.nodeMap[edge.to];
        var title = (fromN ? fromN.label : edge.from) + ' → ' + (toN ? toN.label : edge.to);

        var avgVal = toNum(edge.avg_wait_min);
        var parallelNote = (avgVal !== null && avgVal < 0)
            ? '<div class="qf-tt-row"><span>หมายเหตุ</span><strong>ทำคู่ขนาน/เวลาซ้อนทับกัน (เฉลี่ย ' + escapeHtml(fmtNum(avgVal, 1)) + ' น.)</strong></div>'
            : '';

        this.tooltipEl.innerHTML =
            '<div class="qf-tt-title">' + escapeHtml(title) + '</div>' +
            '<div class="qf-tt-row"><span>จำนวนผ่านเส้นทาง</span><strong>' + escapeHtml(fmtInt(edge.transition_count)) + ' คน (' + escapeHtml(fmtNum(edge.share_pct, 1)) + '%)</strong></div>' +
            '<div class="qf-tt-row"><span>รอเฉลี่ย (Mean)</span><strong>' + escapeHtml(fmtNum(edge.avg_wait_min, 1)) + ' นาที</strong></div>' +
            '<div class="qf-tt-row"><span>มัธยฐาน (Median)</span><strong>' + escapeHtml(fmtNum(edge.median_wait_min, 1)) + ' นาที</strong></div>' +
            '<div class="qf-tt-row"><span>P90</span><strong>' + escapeHtml(fmtNum(edge.p90_wait_min, 1)) + ' นาที</strong></div>' +
            parallelNote +
            '<div class="qf-tt-row"><span>ระดับคอขวด</span><strong>' + escapeHtml(severityLabelTh(edge.severity)) + '</strong></div>';

        this.tooltipEl.classList.add('is-show');
        this._positionTooltip(ev);
    };

    QueueFlowMindMap.prototype._positionTooltip = function (ev) {
        if (!this.tooltipEl || !ev) return;
        var pad = 14;
        var rect = this.tooltipEl.getBoundingClientRect();
        var x = ev.clientX + pad;
        var y = ev.clientY + pad;
        if (x + rect.width > window.innerWidth - 10) {
            x = Math.max(10, ev.clientX - rect.width - pad);
        }
        if (y + rect.height > window.innerHeight - 10) {
            y = Math.max(10, ev.clientY - rect.height - pad);
        }
        this.tooltipEl.style.left = x + 'px';
        this.tooltipEl.style.top = y + 'px';
    };

    QueueFlowMindMap.prototype._hideTooltip = function () {
        if (this.tooltipEl) {
            this.tooltipEl.classList.remove('is-show');
        }
    };

    window.QueueFlowMindMap = QueueFlowMindMap;
})(window);
