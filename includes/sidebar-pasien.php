<aside class="sidebar">
  <a class="brand brand-light sidebar-brand" href="dashboard.php"><span class="brand-icon">✚</span><span>SehatPlus</span></a>
  <nav class="side-nav">
    <a class="<?= ($active ?? '')==='dashboard'?'active':'' ?>" href="dashboard.php">⌂ <span>Dashboard</span></a>
    <a class="<?= ($active ?? '')==='pendaftaran'?'active':'' ?>" href="pendaftaran.php">▣ <span>Pendaftaran Online</span></a>
    <a class="<?= ($active ?? '')==='antrean'?'active':'' ?>" href="antrean.php">▤ <span>Nomor Antrean</span></a>
    <a class="<?= ($active ?? '')==='riwayat'?'active':'' ?>" href="riwayat.php">◷ <span>Riwayat Antrean</span></a>
    <a class="<?= ($active ?? '')==='profil'?'active':'' ?>" href="profil.php">◎ <span>Profil</span></a>
  </nav>
  <div class="queue-mini"><span>Sedang dilayani</span><strong>A-020</strong><small>3 antrean lagi menuju Anda</small><div class="progress"><i></i></div></div>
  <a class="logout-link" href="logout.php">⇥ <span>Keluar</span></a>
</aside>
