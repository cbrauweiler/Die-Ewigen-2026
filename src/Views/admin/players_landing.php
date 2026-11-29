<?php
$pageTitle = 'Spielerverwaltung';
require ROOT . '/src/Views/partials/header.php';
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">Spielerverwaltung</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Server auswählen, um Spieler zu verwalten</p>
        </div>
    </div>

    <?php if (empty($servers)): ?>
        <div class="card" style="text-align:center; color:var(--text-muted); padding:2rem;">
            Keine Server verfügbar.
        </div>
    <?php else: ?>
    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:1rem;">
        <?php foreach ($servers as $srv): ?>
        <a href="<?= url('/admin/server/'.$srv['id'].'/players') ?>"
           style="text-decoration:none; display:block;">
            <div class="card" style="cursor:pointer; transition:border-color 0.15s;"
                 onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor=''">
                <div style="font-weight:700; font-size:1rem; margin-bottom:0.35rem; color:var(--text);">
                    <?= htmlspecialchars($srv['name']) ?>
                </div>
                <div style="font-size:0.78rem; color:var(--text-dim);">
                    <?= htmlspecialchars($srv['galaxy_name'] ?? '') ?>
                    &nbsp;·&nbsp;
                    <span class="badge <?= $srv['status'] === 'active' ? 'badge-active' : 'badge-closed' ?>" style="font-size:0.7rem;">
                        <?= $srv['status'] === 'active' ? 'Aktiv' : ucfirst($srv['status']) ?>
                    </span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
