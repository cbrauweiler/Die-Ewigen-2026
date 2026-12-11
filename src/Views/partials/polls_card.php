<?php
/**
 * Umfragen-Karte (Portal-Übersicht und Spiel-Übersicht). Regeln in Core\Polls.
 * Erwartet: $polls (Polls::forAccount), $pollReturn (lokaler Pfad ohne Basis, z. B. /portal)
 */
if (empty($polls)) return;
use DieEwigen\Core\Csrf;

$__h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$__flash = $_SESSION['poll_flash'] ?? null;
unset($_SESSION['poll_flash']);
?>
<div class="card poll-card">
    <div class="card-title">📊 Umfragen</div>
    <?php if ($__flash): ?>
        <div class="alert alert-<?= $__flash[0] === 'ok' ? 'success' : 'error' ?>" style="margin-bottom:.75rem;"><?= $__h($__flash[1]) ?></div>
    <?php endif; ?>
    <?php foreach ($polls as $p): $total = array_sum($p['counts']); $voted = $p['my'] !== []; ?>
    <div class="poll" id="poll-<?= (int)$p['id'] ?>">
        <div class="poll-q">
            <?= $__h($p['question']) ?>
            <?php if (!$p['open']): ?><span class="fb-status fb-st-done">beendet</span><?php endif; ?>
            <?php if ($p['server_name']): ?><span class="poll-scope"><?= $__h($p['server_name']) ?></span><?php endif; ?>
        </div>
        <?php if (!empty($p['description'])): ?><p class="poll-desc"><?= nl2br($__h($p['description'])) ?></p><?php endif; ?>

        <?php if ($p['open'] && !$voted): ?>
        <form method="POST" action="<?= url('/poll/' . (int)$p['id'] . '/vote') ?>" class="poll-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="return" value="<?= $__h($pollReturn) ?>">
            <?php foreach ($p['opts'] as $i => $o): ?>
            <label class="poll-opt">
                <input type="<?= $p['multi'] ? 'checkbox' : 'radio' ?>" name="choice[]" value="<?= $i ?>" <?= $p['multi'] ? '' : 'required' ?>>
                <span><?= $__h($o) ?></span>
            </label>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary btn-sm">Abstimmen</button>
            <?php if ($p['multi']): ?><span class="poll-hint">Mehrere Antworten möglich</span><?php endif; ?>
        </form>
        <?php endif; ?>

        <?php if ($p['show'] && ($voted || !$p['open'] || $p['results'] === 'always')): ?>
            <?php foreach ($p['opts'] as $i => $o): $n = $p['counts'][$i] ?? 0; $pc = $total ? round($n * 100 / $total) : 0; ?>
            <div class="poll-res<?= in_array($i, $p['my'], true) ? ' is-mine' : '' ?>">
                <span class="poll-res-l"><?= in_array($i, $p['my'], true) ? '✓ ' : '' ?><?= $__h($o) ?></span>
                <span class="poll-bar"><i style="width:<?= $pc ?>%"></i></span>
                <span class="poll-res-v"><?= $pc ?> %</span>
            </div>
            <?php endforeach; ?>
        <?php elseif ($voted): ?>
            <p class="poll-hint">Danke für deine Stimme! Das Ergebnis erscheint <?= $p['results'] === 'end' ? 'nach dem Ende der Umfrage' : 'bald' ?>.</p>
        <?php endif; ?>

        <div class="poll-foot">
            <?= (int)$p['voters'] ?> Teilnehmer
            <?php if ($p['open'] && $p['ends_at']): ?> · endet am <?= date('d.m.Y \u\m H:i', strtotime($p['ends_at'])) ?> Uhr<?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
