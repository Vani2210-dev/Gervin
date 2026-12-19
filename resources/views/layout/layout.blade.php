<!-- meta tags and other links -->
<!DOCTYPE html>
<html lang="en" data-theme="light">

<x-head />

<body class="dark:bg-neutral-800 bg-neutral-100">

    <!-- ..::  header area start ::.. -->
    <x-sidebar />
    <!-- ..::  header area end ::.. -->

    <main class="dashboard-main active">

        <!-- ..::  navbar start ::.. -->
        <x-navbar />
        <!-- ..::  navbar end ::.. -->
        <script>
            (function() {
                if (window.innerWidth >= 1024) {
                    var saved = localStorage.getItem('sidebar-collapsed');
                    if (saved === 'false') {
                        document.querySelector('.sidebar')?.classList.remove('active');
                        document.querySelector('.dashboard-main')?.classList.remove('active');
                        document.querySelector('.sidebar-toggle')?.classList.remove('active');
                    } else if (saved === 'true') {
                        document.querySelector('.sidebar')?.classList.add('active');
                        document.querySelector('.dashboard-main')?.classList.add('active');
                        document.querySelector('.sidebar-toggle')?.classList.add('active');
                    }
                }
            })();
        </script>
        <div class="dashboard-main-body">
            <style>.dashboard-main-body > .-mt-4:first-child { margin-top: 0 !important; }</style>
            @yield('content')
        </div>

    </main>

    <!-- ..::  scripts  start ::.. -->
    <x-script  script='{!! isset($script) ? $script : "" !!}' />
    @stack('scripts')
    <!-- ..::  scripts  end ::.. -->

    {{-- Global Full-Screen Page Transition / Form Submit Loader --}}
    <div id="globalPageLoader" style="display: none; position: fixed; inset: 0; z-index: 99999999; background: rgba(255, 255, 255, 0.72); backdrop-filter: blur(2px); align-items: center; justify-content: center; flex-direction: column; gap: 12px;">
        <div style="width: 48px; height: 48px; border: 4px solid #e2e8f0; border-top-color: #2563eb; border-radius: 9999px; animation: gervinGlobalSpin 0.75s linear infinite;"></div>
        <div style="font-size: 13px; font-weight: 600; color: #1e293b; letter-spacing: 0.01em;">Đang tải dữ liệu...</div>
    </div>
    <style>
        @keyframes gervinGlobalSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
    <script>
        (function () {
            var loaderEl = document.getElementById('globalPageLoader');
            var fallbackTimer = null;

            function isDownloadOrExternalAction(urlStr) {
                if (!urlStr) return true;
                var lower = String(urlStr).toLowerCase();
                if (lower.startsWith('#') || lower.startsWith('javascript:') || lower.startsWith('mailto:') || lower.startsWith('tel:')) {
                    return true;
                }
                return lower.indexOf('/export') !== -1
                    || lower.indexOf('export=') !== -1
                    || lower.indexOf('export_nesting=') !== -1
                    || lower.indexOf('/template') !== -1
                    || lower.indexOf('/print') !== -1
                    || lower.indexOf('/download') !== -1;
            }

            window.showGlobalPageLoader = function () {
                if (!loaderEl) return;
                loaderEl.style.display = 'flex';
                if (fallbackTimer) clearTimeout(fallbackTimer);
                fallbackTimer = setTimeout(function () {
                    window.hideGlobalPageLoader();
                }, 25000);
            };

            window.hideGlobalPageLoader = function () {
                if (fallbackTimer) {
                    clearTimeout(fallbackTimer);
                    fallbackTimer = null;
                }
                if (loaderEl) loaderEl.style.display = 'none';
            };

            document.addEventListener('click', function (e) {
                if (e.defaultPrevented) return;
                if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                if (!link) return;
                if (link.hasAttribute('download') || link.hasAttribute('data-no-loader') || link.closest('.no-page-loader')) return;
                var target = (link.getAttribute('target') || '').toLowerCase();
                if (target && target !== '_self') return;
                var href = link.getAttribute('href') || '';
                if (isDownloadOrExternalAction(href)) return;
                window.showGlobalPageLoader();
            }, false);

            document.addEventListener('submit', function (e) {
                if (e.defaultPrevented) return;
                var form = e.target;
                if (!form || form.hasAttribute('data-no-loader') || form.closest('.no-page-loader')) return;
                var target = (form.getAttribute('target') || '').toLowerCase();
                if (target && target !== '_self') return;
                var action = form.getAttribute('action') || '';
                if (isDownloadOrExternalAction(action)) return;
                window.showGlobalPageLoader();
            }, false);

            // Bắt cả các form gọi programmatically qua onchange="this.form.submit()"
            if (typeof HTMLFormElement !== 'undefined' && HTMLFormElement.prototype && HTMLFormElement.prototype.submit) {
                var origSubmit = HTMLFormElement.prototype.submit;
                HTMLFormElement.prototype.submit = function () {
                    try {
                        var target = (this.getAttribute('target') || '').toLowerCase();
                        var action = this.getAttribute('action') || '';
                        if ((!target || target === '_self') && !this.hasAttribute('data-no-loader') && !isDownloadOrExternalAction(action)) {
                            window.showGlobalPageLoader();
                        }
                    } catch (err) {}
                    return origSubmit.apply(this, arguments);
                };
            }

            window.addEventListener('pageshow', window.hideGlobalPageLoader);
            window.addEventListener('load', window.hideGlobalPageLoader);
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') window.hideGlobalPageLoader();
            });
        })();
    </script>

</body>

</html>