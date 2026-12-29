    <!-- jQuery library js -->
    <script src="{{ asset('assets/js/lib/jquery-3.7.1.min.js') }}"></script>
    <!-- Apex Chart js -->
    <script src="{{ asset('assets/js/lib/apexcharts.min.js') }}"></script>
    <!-- Data Table js -->
    <script src="{{ asset('assets/js/lib/simple-datatables.min.js') }}"></script>
    <!-- Iconify Font js -->
    <script src="{{ asset('assets/js/lib/iconify-icon.min.js') }}"></script>
    <!-- jQuery UI js -->
    <script src="{{ asset('assets/js/lib/jquery-ui.min.js') }}"></script>
    <!-- Vector Map js -->
    <script src="{{ asset('assets/js/lib/jquery-jvectormap-2.0.5.min.js') }}"></script>
    <script src="{{ asset('assets/js/lib/jquery-jvectormap-world-mill-en.js') }}"></script>
    <!-- Popup js -->
    <script src="{{ asset('assets/js/lib/magnifc-popup.min.js') }}"></script>
    <!-- Slick Slider js -->
    <script src="{{ asset('assets/js/lib/slick.min.js') }}"></script>
    <!-- prism js -->
    <script src="{{ asset('assets/js/lib/prism.js') }}"></script>
    <!-- file upload js -->
    <script src="{{ asset('assets/js/lib/file-upload.js') }}"></script>
    <!-- audio player -->
    <script src="{{ asset('assets/js/lib/audioplayer.js') }}"></script>

    <script src="{{ asset('assets/js/flowbite.min.js') }}"></script>
    <!-- Tom Select js -->
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <!-- main js -->
    <script src="{{ asset('assets/js/app.js') }}"></script>
    <!-- Table Column Visibility Toggle -->
    <script src="{{ asset('assets/js/table-column-toggle.js') }}"></script>
    <!-- Mobile Table Grid Cards -->
    <script src="{{ asset('assets/js/mobile-table-cards.js') }}?v={{ file_exists(public_path('assets/js/mobile-table-cards.js')) ? filemtime(public_path('assets/js/mobile-table-cards.js')) : time() }}"></script>
    <!-- PC Excel AutoFilter for all data tables -->
    <script src="{{ asset('assets/js/excel-table-filter.js') }}?v={{ file_exists(public_path('assets/js/excel-table-filter.js')) ? filemtime(public_path('assets/js/excel-table-filter.js')) : time() }}"></script>

    <?php echo (isset($script) ? $script   : '')?>