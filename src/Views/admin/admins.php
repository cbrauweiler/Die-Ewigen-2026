<?php
$pageTitle = 'Admins verwalten';
require ROOT . '/src/Views/partials/header.php';
?>

<div class="container">

    <div style="margin-bottom:2rem;">
        <a href="<?= url('/admin') ?>" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">← Server-Admin</a>
        <h1 class="page-title">Admins verwalten</h1>
        <p class="page-subtitle" style="margin-bottom:0;">Rollen vergeben und entziehen.</p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-title">Rolle vergeben</div>
        <form method="POST" action="<?= url('/admin/admins/grant') ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label for="username">Benutzername</label>
                    <input type="text" id="username" name="username" required placeholder="Spielername">
                </div>
                <div class="form-group">
                    <label for="role">Rolle</label>
                    <select id="role" name="role" onchange="toggleServer(this.value)">
                        <option value="super_admin">Super-Admin (global)</option>
                        <option value="server_admin">Server-Admin (pro Server)</option>
                        <option value="supporter">Supporter (pro Server)</option>
                    </select>
                </div>
                <div class="form-group" id="server-select" style="display:none;">
                    <label for="server_id">Server</label>
                    <select id="server_id" name="server_id">
                        <option value="">– wählen –</option>
                        <?php foreach ($servers as $srv): ?>
                        <option value="<?= $srv['id'] ?>">
                            <?= htmlspecialchars($srv['name']) ?> (<?= $srv['type'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Rolle vergeben</button>
        </form>
    </div>

    <div class="card" style="padding:0; overflow:hidden;">
        <div style="padding:1.25rem 1.5rem; border-bottom:1px solid var(--border);">
            <div class="card-title" style="margin-bottom:0;">Aktuelle Admin-Rollen</div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Benutzer</th>
                        <th>Rolle</th>
                        <th>Server</th>
                        <th>Vergeben am</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($admins)): ?>
                    <tr><td colspan="5" style="text-align:center; color:var(--text-muted); padding:2rem;">Keine Rollen vergeben.</td></tr>
                <?php endif; ?>
                <?php foreach ($admins as $admin): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($admin['username']) ?></strong></td>
                        <td>
                            <?php if ($admin['role'] === 'super_admin'): ?>
                                <span class="badge badge-active">Super-Admin</span>
                            <?php elseif ($admin['role'] === 'supporter'): ?>
                                <span class="badge badge-invite">Supporter</span>
                            <?php else: ?>
                                <span class="badge badge-member">Server-Admin</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-dim"><?= $admin['server_name'] ? htmlspecialchars($admin['server_name']) : '— global —' ?></td>
                        <td class="text-dim text-sm"><?= date('d.m.Y', strtotime($admin['granted_at'])) ?></td>
                        <td style="text-align:right;">
                            <form method="POST" action="<?= url('/admin/admins/revoke/' . $admin['id']) ?>"
                                  onsubmit="return confirm('Rolle wirklich entziehen?')">
                                <button type="submit" class="btn btn-danger btn-sm">Entziehen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
function toggleServer(role) {
    document.getElementById('server-select').style.display =
        (role === 'server_admin' || role === 'supporter') ? 'block' : 'none';
}
</script>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
