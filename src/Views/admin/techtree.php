<?php
$pageTitle = 'Technologien';
require ROOT . '/src/Views/partials/header.php';

$categories = [
    'buildings'        => 'Gebäude',
    'research'         => 'Forschungen',
    'intel'            => 'Geheimdienst',
    'sector_buildings' => 'Sektorgebäude',
    'sector_artifacts' => 'Sektorartefakte',
];
$subCatOptions = $db->fetchAll(
    "SELECT * FROM techtree_categories WHERE type = ? AND active=1 ORDER BY sort_order",
    [$filter]
);
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Techtree-Editor</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Gebäude, Forschungen, Geheimdienst und Sektor-Einträge verwalten – Schiffe und Verteidigung unter <a href="<?= url('/admin/units') ?>" style="color:var(--accent);">Schiffe &amp; Verteidigung</a></p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="<?= url('/admin/techtree/categories?type='.$filter) ?>" class="btn btn-outline btn-sm">Kategorien</a>
            <a href="<?= url('/admin/techtree/new?category='.$filter) ?>" class="btn btn-primary">+ Neuer Eintrag</a>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Kategorie-Tabs mit korrekter Zählung -->
    <div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem;">
        <?php foreach ($categories as $cat => $label): 
            $cnt = (int)$db->fetchValue("SELECT COUNT(*) FROM techtree_items WHERE category=?", [$cat]);
        ?>
        <a href="<?= url('/admin/techtree?category='.$cat) ?>"
           style="padding:0.6rem 1.1rem; font-size:0.82rem; text-decoration:none;
                  border-bottom:2px solid <?= $filter===$cat?'var(--accent)':'transparent' ?>;
                  color:<?= $filter===$cat?'var(--accent)':'var(--text-dim)' ?>; transition:all 0.15s;">
            <?= $label ?>
            <span style="font-size:0.7rem; color:var(--text-muted);">(<?= $cnt ?>)</span>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap">
    <table>
        <?php $hasSubCat = in_array($filter, ['buildings', 'research']); ?>
        <thead>
            <tr>
                <th style="width:40px;">Sort</th>
                <th>Key</th>
                <th>Name</th>
                <?php if ($hasSubCat): ?>
                <th style="width:180px;">Unterkategorie</th>
                <?php endif; ?>
                <th style="text-align:center; width:60px;">Aktiv</th>
                <th style="text-align:right;">Aktionen</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)): ?>
            <tr><td colspan="<?= $hasSubCat ? 6 : 5 ?>" style="text-align:center; padding:2rem; color:var(--text-muted);">
                Keine Einträge. <a href="<?= url('/admin/techtree/new?category='.$filter) ?>" style="color:var(--accent);">Ersten anlegen →</a>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($items as $item): ?>
        <tr style="<?= !$item['active'] ? 'opacity:0.45;' : '' ?>">
            <td class="text-muted" style="font-size:0.75rem;"><?= $item['sort_order'] ?></td>
            <td><code style="font-size:0.75rem; color:var(--accent);"><?= htmlspecialchars($item['key']) ?></code></td>
            <td style="font-weight:600;"><?= htmlspecialchars($item['general_name']) ?></td>
            <?php if ($hasSubCat): ?>
            <td>
                <!-- Inline Unterkategorie-Wechsel -->
                <form method="POST" action="<?= url('/admin/techtree/'.$item['id'].'/save') ?>">
                    <input type="hidden" name="inline" value="1">
                    <input type="hidden" name="category" value="<?= $item['category'] ?>">
                    <input type="hidden" name="key" value="<?= htmlspecialchars($item['key']) ?>">
                    <input type="hidden" name="general_name" value="<?= htmlspecialchars($item['general_name']) ?>">
                    <input type="hidden" name="active" value="<?= $item['active'] ?>">
                    <input type="hidden" name="sort_order" value="<?= $item['sort_order'] ?>">
                    <div style="display:flex; gap:0.3rem; align-items:center;">
                        <select name="sub_category" style="flex:1; font-size:0.75rem; padding:0.2rem 0.3rem;">
                            <?php foreach ($subCatOptions as $sc): ?>
                            <option value="<?= $sc['key'] ?>" <?= $item['sub_category']===$sc['key']?'selected':'' ?>>
                                <?= htmlspecialchars($sc['label']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-ghost btn-sm" style="padding:0.2rem 0.4rem;">✓</button>
                    </div>
                </form>
            </td>
            <?php endif; ?>
            <td style="text-align:center;">
                <a href="<?= url('/admin/techtree/'.$item['id'].'/toggle?category='.$filter) ?>"
                   class="badge <?= $item['active'] ? 'badge-active' : 'badge-closed' ?>">
                   <?= $item['active'] ? 'Aktiv' : 'Inaktiv' ?>
                </a>
            </td>
            <td style="text-align:right;">
                <div style="display:flex; gap:0.4rem; justify-content:flex-end;">
                    <a href="<?= url('/admin/techtree/'.$item['id'].'/edit?category='.$filter) ?>" class="btn btn-outline btn-sm">Bearbeiten</a>
                    <form method="POST" action="<?= url('/admin/techtree/'.$item['id'].'/delete') ?>"
                          onsubmit="return confirm('Wirklich löschen?')">
                        <input type="hidden" name="category" value="<?= $filter ?>">
                        <button type="submit" class="btn btn-danger btn-sm">✕</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </div>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
