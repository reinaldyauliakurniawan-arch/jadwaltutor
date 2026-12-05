<?php defined('APP') || exit; ?>
<section class="card stack narrow">
  <?php if ($forced): ?><div class="alert alert-info">Kamu harus mengganti password sebelum memakai aplikasi.</div><?php endif ?>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label class="field"><span>Password lama / sementara</span><input type="password" name="current" required autocomplete="current-password"></label>
    <label class="field"><span>Password baru (min. 8 karakter)</span><input type="password" name="new" required minlength="8" maxlength="72" autocomplete="new-password"></label>
    <label class="field"><span>Ulangi password baru</span><input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label>
    <button class="btn btn-primary">Simpan password</button>
  </form>
</section>
