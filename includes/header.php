<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$role = $role ?? 'pasien';
?>
<header class="topbar">
  <div class="topbar-greeting"><span class="small-muted">Selamat datang,</span><strong><?= htmlspecialchars($displayName ?? 'Pengguna SehatPlus') ?>!</strong></div>
  <div class="topbar-actions"><div class="search-box">⌕ <span>Cari layanan</span></div><button class="icon-button" aria-label="Notifikasi">♧</button><div class="avatar"><?= $role === 'admin' ? 'AD' : 'NM' ?></div></div>
</header>
