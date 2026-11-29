<?php
$pageTitle = 'Kristallpalast – Ankündigungen';
require ROOT . '/src/Views/partials/header.php';
$isEdit = $editItem !== null;
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title">📌 Kristallpalast</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Ankündigungen verwalten</p>
        </div>
        <a href="<?= url('/admin') ?>" class="btn btn-outline btn-sm">← Zurück</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <!-- Formular -->
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title"><?= $isEdit ? '✏ Ankündigung bearbeiten' : '+ Neue Ankündigung' ?></div>

        <form method="post" action="<?= url('/admin/announcements/save') ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int)$editItem['id'] ?>">
            <?php endif; ?>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-bottom:1rem;">
                <div>
                    <label style="display:block; font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">Betreff *</label>
                    <input type="text" name="subject" required maxlength="255"
                           value="<?= htmlspecialchars($editItem['subject'] ?? '') ?>"
                           style="width:100%; padding:0.5rem 0.75rem; background:var(--bg-mid);
                                  border:1px solid var(--border); border-radius:4px;
                                  color:var(--text); font-size:0.9rem;">
                </div>
                <div>
                    <label style="display:block; font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">Server</label>
                    <select name="server_id"
                            style="width:100%; padding:0.5rem 0.75rem; background:var(--bg-mid);
                                   border:1px solid var(--border); border-radius:4px;
                                   color:var(--text); font-size:0.9rem;">
                        <option value="" <?= ($isEdit && $editItem['server_id'] === null) || !$isEdit ? 'selected' : '' ?>>
                            🌐 Global (alle Server)
                        </option>
                        <?php foreach ($servers as $srv): ?>
                        <option value="<?= (int)$srv['id'] ?>"
                            <?= ($isEdit && (int)$editItem['server_id'] === (int)$srv['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($srv['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="margin-bottom:1rem;">
                <label style="display:block; font-size:0.78rem; color:var(--text-dim); margin-bottom:0.3rem;">Text *</label>
                <textarea name="body" required rows="6"
                          style="width:100%; padding:0.5rem 0.75rem; background:var(--bg-mid);
                                 border:1px solid var(--border); border-radius:4px;
                                 color:var(--text); font-size:0.9rem; resize:vertical;
                                 font-family:inherit; line-height:1.5;"><?= htmlspecialchars($editItem['body'] ?? '') ?></textarea>
            </div>

            <div style="display:flex; align-items:center; justify-content:space-between;">
                <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer; font-size:0.88rem;">
                    <input type="checkbox" name="is_pinned" value="1"
                           <?= ($isEdit && $editItem['is_pinned']) || (!$isEdit && false) ? 'checked' : '' ?>>
                    📌 Angeheftet (erscheint immer oben)
                </label>
                <div style="display:flex; gap:0.75rem;">
                    <?php if ($isEdit): ?>
                        <a href="<?= url('/admin/announcements') ?>" class="btn btn-outline btn-sm">Abbrechen</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">
                        <?= $isEdit ? 'Speichern' : 'Ankündigung erstellen' ?>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Liste -->
    <?php if (empty($announcements)): ?>
    <div class="card" style="text-align:center; color:var(--text-muted); padding:2rem; font-size:0.85rem;">
        Noch keine Ankündigungen vorhanden.
    </div>
    <?php else: ?>
    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="width:130px;">Datum</th>
                    <th style="width:80px;">Server</th>
                    <th>Betreff</th>
                    <th style="width:110px;">Autor</th>
                    <th style="text-align:right; width:120px;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($announcements as $ann): ?>
            <tr>
                <td style="font-size:0.78rem; color:var(--text-muted); white-space:nowrap;">
                    <?php if ($ann['is_pinned']): ?>
                        <span style="color:var(--gold);">📌</span>
                    <?php endif; ?>
                    <?= date('d.m.Y H:i', strtotime($ann['created_at'])) ?>
                </td>
                <td>
                    <?php if ($ann['server_id']): ?>
                        <span style="font-size:0.72rem; font-weight:600; padding:0.1rem 0.35rem; border-radius:3px;
                                     background:rgba(74,158,255,0.12); color:var(--accent);">
                            <?= htmlspecialchars($ann['server_name'] ?? 'Server '.$ann['server_id']) ?>
                        </span>
                    <?php else: ?>
                        <span style="font-size:0.72rem; font-weight:600; padding:0.1rem 0.35rem; border-radius:3px;
                                     background:rgba(240,180,41,0.12); color:var(--gold);">
                            Global
                        </span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.88rem;">
                    <?= htmlspecialchars($ann['subject']) ?>
                    <?php if (mb_strlen($ann['body']) > 80): ?>
                        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.15rem;">
                            <?= htmlspecialchars(mb_substr($ann['body'], 0, 80)) ?>…
                        </div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.78rem; color:var(--text-dim);">
                    <?= htmlspecialchars($ann['author'] ?? '–') ?>
                </td>
                <td style="text-align:right;">
                    <div style="display:flex; gap:0.4rem; justify-content:flex-end;">
                        <a href="<?= url('/admin/announcements/'.(int)$ann['id'].'/edit') ?>"
                           class="btn btn-outline btn-sm">Bearbeiten</a>
                        <form method="post" action="<?= url('/admin/announcements/'.(int)$ann['id'].'/delete') ?>"
                              onsubmit="return confirm('Ankündigung wirklich löschen?')">
                            <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
