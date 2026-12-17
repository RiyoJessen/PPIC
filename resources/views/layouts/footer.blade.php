        </main>
    </div>
</div>

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom JS -->
<script src="/js/app.js"></script>
<script>
(function () {
    var y = window.__ppicPendingScrollY;
    if (typeof y === 'number' && y > 0) {
        void document.body.offsetHeight;
        window.scrollTo({ top: y, left: 0, behavior: 'instant' });
    }
})();
</script>
<span id="appRenderReady" hidden></span>
</body>
</html>
