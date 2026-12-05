<?php defined('APP') || exit; ?>
<section class="card">
  <div class="card-head">
    <p class="muted">100 notifikasi terbaru. Notifikasi dimuat saat halaman dibuka.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="all"><button class="btn"><?= icon('check') ?>Tandai semua dibaca</button></form>
  </div>
  <?php if (!$items): ?><p class="empty">Belum ada notifikasi.</p><?php endif ?>
  <ul class="stack" role="list">
    <?php foreach ($items as $n): ?>
      <li class="card row-between">
        <div>
          <p><?php if (!$n['read_at']): ?><span class="badge badge-booking">Baru</span> <?php endif ?><strong><?= e($n['title']) ?></strong></p>
          <p class="muted"><?= e($n['body']) ?></p>
          <p class="small muted"><?= e(fmt_datetime($n['created_at'])) ?></p>
        </div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn btn-sm"><?= $n['url'] ? 'Buka' : 'Tandai dibaca' ?></button></form>
      </li>
    <?php endforeach ?>
  </ul>
</section>
