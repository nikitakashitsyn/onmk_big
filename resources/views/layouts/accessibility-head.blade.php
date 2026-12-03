<script>
    (function () {
        var allowedSizes = ['100%', '125%', '150%'];
        try {
            var savedSize = localStorage.getItem('acc-font-size');
            if (savedSize && allowedSizes.indexOf(savedSize) !== -1) {
                document.documentElement.style.fontSize = savedSize;
            }
            if (localStorage.getItem('acc-contrast') === 'true') {
                document.documentElement.classList.add('acc-high-contrast');
            }
        } catch (e) {}
    })();
</script>
