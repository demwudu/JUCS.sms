<?php
// includes/footer.php
?>
    <!-- Footer -->
    <footer class="sticky-footer bg-white mt-auto py-3 border-top">
        <div class="container-fluid text-center">
            <span class="text-muted">&copy; <?= date('Y') ?> School Management System. All rights reserved.</span>
        </div>
    </footer>
    <!-- End of Footer -->

</div>
<!-- End of Content Wrapper -->

</div>
<!-- End of Page Wrapper -->

<!-- Bootstrap core JavaScript Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- jQuery and Select2 initialization -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        if ($.fn.select2) {
            $('.select2').select2({
                theme: 'bootstrap-5'
            });
        }
    });
</script>

</body>
</html>