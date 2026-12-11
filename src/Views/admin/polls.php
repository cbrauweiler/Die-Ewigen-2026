<?php
/**
 * Admin → Umfragen (CommunityController::adminPolls). Erwartet: $polls, $servers, $old, $isSuper, $error, $success
 */
$pageTitle = 'Umfragen';
require ROOT . '/src/Views/partials/header.php';
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Polls;

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
?>

<div class="container">
    <div class="admin-header">
        <div>
            <h1 class="page-title">Umfragen</h1>
            <p class="page-subtitle" style="margin-bottom:0;">Erscheinen im Portal und auf der Spielübersicht – für alle oder nur für die Spieler eines Servers.</p>
        </div>
        <a href="<?= url('/admin/feedback') ?>" class="btn btn-outline btn-sm">Feedback</a>
    </div>

    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>

    <form method="POST" action="<?= url('/admin/polls') ?>" class="card">
        <div class="card-title">Neue Umfrage</div>
        <?= Csrf::field() ?>
        <div class="form-group">
            <label>Frage</label>
            <input type="text" name="question" maxlength="200" required value="<?= $h($old['question'] ?? '') ?>" placeholder="z. B. Wie lang soll die nächste Runde dauern?">
        </div>
        <div class="form-group">
            <label>Beschreibung <small class="text-muted">(optional)</small></label>
            <textarea name="description" rows="2" maxlength="1000"><?= $h($old['description'] ?? '') ?></textarea>
        </div>
        <div class="form-group">
            <label>Antworten <small class="text-muted">(eine je Zeile, 2–<?= Polls::MAX_OPTIONS ?>)</small></label>
            <textarea name="options" rows="5" required placeholder="4 Wochen&#10;6 Wochen&#10;8 Wochen"><?= $h($old['options'] ?? '') ?></textarea>
        </div>
        <div class="fb-row">
            <div class="form-group" style="flex:1 1 12rem;">
                <label>Für</label>
                <select name="server_id">
                    <?php if ($isSuper): ?><option value="0">alle (Portal + jeder Server)</option><?php endif; ?>
                    <?php foreach ($servers as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= (int)($old['server_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>nur <?= $h($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:1 1 12rem;">
                <label>Ergebnis sichtbar</label>
                <select name="results">
                    <?php foreach (Polls::RESULTS as $k => $l): ?>
                    <option value="<?= $k ?>" <?= ($old['results'] ?? 'vote') === $k ? 'selected' : '' ?>><?= $h($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:1 1 12rem;">
                <label>Ende <small class="text-muted">(leer = bis beendet)</small></label>
                <input type="datetime-local" name="ends_at" value="<?= $h($old['ends_at'] ?? '') ?>">
            </div>
        </div>
        <label class="checkbox-label" style="display:flex; gap:.5rem; align-items:center; margin-bottom:1rem;">
            <input type="checkbox" name="multi" value="1" <?= !empty($old['multi']) ? 'checked' : '' ?>> Mehrfachauswahl erlauben
        </label>
        <button type="submit" class="btn btn-primary">Umfrage starten</button>
    </form>

    <?php foreach ($polls as $p): $total = array_sum($p['counts']); ?>
    <div class="card poll-admin">
        <div class="poll-admin-head">
            <div>
                <strong><?= $h($p['question']) ?></strong>
                <span class="fb-status <?= $p['open'] ? 'fb-st-open' : 'fb-st-done' ?>"><?= $p['open'] ? 'läuft' : 'beendet' ?></span>
                <div class="text-muted" style="font-size:.78rem;">
                    <?= $p['server_name'] ? 'nur ' . $h($p['server_name']) : 'alle' ?> ·
                    <?= $p['multi'] ? 'Mehrfachauswahl' : 'eine Antwort' ?> ·
                    Ergebnis <?= $h(Polls::RESULTS[$p['results']] ?? $p['results']) ?> ·
                    seit <?= date('d.m.Y H:i', strtotime($p['created_at'])) ?><?= $p['creator'] ? ' von ' . $h($p['creator']) : '' ?>
                    <?php if ($p['closed_at']): ?> · beendet <?= date('d.m.Y H:i', strtotime($p['closed_at'])) ?>
                    <?php elseif ($p['ends_at']): ?> · Ende <?= date('d.m.Y H:i', strtotime($p['ends_at'])) ?><?php endif; ?>
                    · <?= (int)$p['voters'] ?> Teilnehmer
                </div>
            </div>
            <div class="poll-admin-actions">
                <?php if ($p['open']): ?>
                <form method="POST" action="<?= url('/admin/polls/' . (int)$p['id'] . '/close') ?>"><?= Csrf::field() ?><button class="btn btn-outline btn-sm" type="submit">Beenden</button></form>
                <?php endif; ?>
                <form method="POST" action="<?= url('/admin/polls/' . (int)$p['id'] . '/delete') ?>" onsubmit="return confirm('Umfrage samt Stimmen löschen?')"><?= Csrf::field() ?><button class="btn btn-danger btn-sm" type="submit">Löschen</button></form>
            </div>
        </div>
        <?php foreach ($p['opts'] as $i => $o): $n = $p['counts'][$i] ?? 0; $pc = $total ? round($n * 100 / $total) : 0; ?>
        <div class="poll-res"><span class="poll-res-l"><?= $h($o) ?></span><span class="poll-bar"><i style="width:<?= $pc ?>%"></i></span><span class="poll-res-v"><?= $n ?> · <?= $pc ?> %</span></div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
