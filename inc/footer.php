<?php if (user()): ?>
    </main>
  </div>
</div>
<?php else: ?>
</div></main>
<?php endif; ?>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/app.js?v=1"></script>
<?php if (!empty($extra_js)) echo $extra_js; ?>
</body>
</html>
<?php $__isi = ob_get_clean(); echo saring_tautan($__isi);
