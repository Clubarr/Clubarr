    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var account = @json($accountTheme);
            var system = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            function mode(scope, key) {
                var saved = account && account[scope];
                if (saved === 'dark' || saved === 'light') return saved;
                try { saved = localStorage.getItem(key); } catch (e) {}
                return saved === 'dark' || saved === 'light' ? saved : system;
            }
            document.documentElement.dataset.cxTheme = mode('admin', 'cx-theme');
            document.documentElement.dataset.mxTheme = mode('member', 'mx-theme');
        })();
    </script>
