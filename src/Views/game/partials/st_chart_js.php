<script>
(function () {
    // Fadenkreuz + Tooltip (Maus, Touch, Pfeiltasten)
    document.querySelectorAll('.st-chart').forEach(function (box) {
        var pts = JSON.parse(box.dataset.points || '[]');
        if (!pts.length) return;
        var svg = box.querySelector('svg'), cross = box.querySelector('.st-cross'),
            dot = box.querySelector('.st-hover'), tip = box.querySelector('.st-tip'),
            W = +box.dataset.w, cur = -1;
        function show(i) {
            cur = Math.max(0, Math.min(pts.length - 1, i));
            var p = pts[cur];
            cross.setAttribute('x1', p.x); cross.setAttribute('x2', p.x); cross.setAttribute('visibility', 'visible');
            dot.setAttribute('cx', p.x); dot.setAttribute('cy', p.y); dot.setAttribute('visibility', 'visible');
            tip.querySelector('b').textContent = p.v;
            tip.querySelector('small').textContent = p.l;
            tip.hidden = false;
            var r = svg.getBoundingClientRect(), px = p.x / W * r.width;
            tip.style.left = Math.min(Math.max(px, 60), r.width - 60) + 'px';
        }
        function hide() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); tip.hidden = true; cur = -1; }
        function nearest(clientX) {
            var r = svg.getBoundingClientRect(), x = (clientX - r.left) / r.width * W, best = 0;
            pts.forEach(function (p, i) { if (Math.abs(p.x - x) < Math.abs(pts[best].x - x)) best = i; });
            return best;
        }
        box.addEventListener('pointermove', function (e) { show(nearest(e.clientX)); });
        box.addEventListener('pointerleave', hide);
        box.addEventListener('blur', hide);
        box.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
                e.preventDefault();
                show(cur < 0 ? pts.length - 1 : cur + (e.key === 'ArrowRight' ? 1 : -1));
            } else if (e.key === 'Escape') hide();
        });
    });
})();
</script>
