<?php
$pageTitle = 'Techtree-Kategorien';
require ROOT . '/src/Views/partials/header.php';
$types = ['buildings' => 'Gebäude', 'research' => 'Forschungen'];
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Techtree-Kategorien</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Kategorien für Gebäude und Forschungen verwalten und sortieren</p>
        </div>
        <div style="display:flex; gap:0.75rem;">
            <a href="<?= url('/admin/techtree') ?>" class="btn btn-ghost btn-sm">← Techtree</a>
        </div>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- Typ-Tabs -->
    <div style="display:flex; gap:0; border-bottom:1px solid var(--border); margin-bottom:1.25rem;">
        <?php foreach ($types as $t => $l): ?>
        <a href="<?= url('/admin/techtree/categories?type='.$t) ?>"
           style="padding:0.6rem 1.1rem; font-size:0.82rem; text-decoration:none;
                  border-bottom:2px solid <?= $type===$t?'var(--accent)':'transparent' ?>;
                  color:<?= $type===$t?'var(--accent)':'var(--text-dim)' ?>; transition:all 0.15s;">
            <?= $l ?>
        </a>
        <?php endforeach; ?>
    </div>

    <form method="POST" action="<?= url('/admin/techtree/categories/save') ?>">
        <input type="hidden" name="type" value="<?= $type ?>">

        <div class="card" style="padding:0; overflow:hidden; margin-bottom:1.25rem;">
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="width:40px;">Sort</th>
                    <th>Key</th>
                    <th>Bezeichnung</th>
                    <th>Farbe</th>
                    <th style="text-align:center; width:60px;">Aktiv</th>
                    <th style="text-align:right; width:80px;">Aktion</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cats as $i => $cat): ?>
            <tr>
                <td>
                    <input type="hidden" name="id[]" value="<?= $cat['id'] ?>">
                    <input type="number" name="sort[]" value="<?= $cat['sort_order'] ?>"
                           style="width:50px; text-align:center; padding:0.2rem 0.3rem; font-size:0.78rem;">
                </td>
                <td>
                    <code style="font-size:0.75rem; color:var(--accent);"><?= htmlspecialchars($cat['key']) ?></code>
                </td>
                <td>
                    <input type="text" name="label[]" value="<?= htmlspecialchars($cat['label']) ?>"
                           style="width:100%; padding:0.25rem 0.4rem; font-size:0.82rem;" required>
                </td>
                <td>
                    <div style="display:flex; align-items:center; gap:0.4rem;">
                        <div style="width:14px; height:14px; border-radius:2px; background:<?= htmlspecialchars($cat['color']) ?>;
                                    border:1px solid var(--border); flex-shrink:0;"></div>
                        <input type="text" name="color[]" value="<?= htmlspecialchars($cat['color']) ?>"
                               style="flex:1; padding:0.25rem 0.4rem; font-size:0.75rem; font-family:monospace;">
                    </div>
                </td>
                <td style="text-align:center;">
                    <input type="checkbox" name="active[<?= $i ?>]" value="1" <?= $cat['active'] ? 'checked' : '' ?>>
                </td>
                <td style="text-align:right;">
                    <a href="<?= url('/admin/techtree/categories/'.$cat['id'].'/delete?type='.$type) ?>"
                       class="btn btn-danger btn-sm"
                       onclick="return confirm('Kategorie löschen?')">✕</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        </div>

        <!-- Neue Kategorie -->
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-title">Neue Kategorie</div>
            <div style="display:grid; grid-template-columns:120px 1fr 180px 80px; gap:0.75rem; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label>Key</label>
                    <input type="text" name="new_key" placeholder="z.B. special"
                           pattern="[a-z0-9_]+" style="width:100%;">
                    <span class="form-hint">Kleinbuchst., Zahlen, _</span>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Bezeichnung</label>
                    <input type="text" name="new_label" placeholder="z.B. Spezial" style="width:100%;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Farbe (CSS)</label>
                    <input type="text" name="new_color" value="var(--text-dim)"
                           placeholder="var(--accent) oder #ff0000" style="width:100%; font-family:monospace; font-size:0.78rem;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Sortierung</label>
                    <input type="number" name="new_sort" value="99" style="width:100%;">
                </div>
            </div>
        </div>

        <div style="display:flex; justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">Speichern</button>
        </div>
    </form>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
