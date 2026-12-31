<aside class="sidebar">
  <a class="brand brand-light sidebar-brand" href="dashboard.php"><span class="brand-icon">✚</span><span>SehatPlus</span></a>
  <nav class="side-nav">
    <a class="<?= ($active ?? '')==='dashboard'?'active':'' ?>" href="dashboard.php">⌂ <span>Dashboard</span></a>
    <a class="<?= ($active ?? '')==='antrean'?'active':'' ?>" href="antrean.php">▤ <span>Kelola Antrean</span></a>
    <a class="<?= ($active ?? '')==='pasien'?'active':'' ?>" href="pasien.php">♟ <span>Data Pasien</span></a>
    <a class="<?= ($active ?? '')==='dokter'?'active':'' ?>" href="dokter.php">✚ <span>Data Dokter</span></a>
    <a class="<?= ($active ?? '')==='laporan'?'active':'' ?>" href="laporan.php">▥ <span>Laporan</span></a>
    <a class="<?= ($active ?? '')==='pengaturan'?'active':'' ?>" href="pengaturan.php">⚙ <span>Pengaturan</span></a>
  </nav>
 <a class="logout-link" href="logout.php">⇥ <span>Keluar</span></a>
</aside>
