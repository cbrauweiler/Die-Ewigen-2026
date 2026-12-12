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
    <?php foreach ($polls as $__pp): $__total = array_sum($__pp['counts']); $__voted = $__pp['my'] !== []; ?>
    <div class="poll" id="poll-<?= (int)$__pp['id'] ?>">
        <div class="poll-q">
            <?= $__h($__pp['question']) ?>
            <?php if (!$__pp['open']): ?><span class="fb-status fb-st-done">beendet</span><?php endif; ?>
            <?php if ($__pp['server_name']): ?><span class="poll-scope"><?= $__h($__pp['server_name']) ?></span><?php endif; ?>
        </div>
        <?php if (!empty($__pp['description'])): ?><p class="poll-desc"><?= nl2br($__h($__pp['description'])) ?></p><?php endif; ?>

        <?php if ($__pp['open'] && !$__voted): ?>
        <form method="POST" action="<?= url('/poll/' . (int)$__pp['id'] . '/vote') ?>" class="poll-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="return" value="<?= $__h($pollReturn) ?>">
            <?php foreach ($__pp['opts'] as $__i => $__o): ?>
            <label class="poll-opt">
                <input type="<?= $__pp['multi'] ? 'checkbox' : 'radio' ?>" name="choice[]" value="<?= $__i ?>" <?= $__pp['multi'] ? '' : 'required' ?>>
                <span><?= $__h($__o) ?></span>
            </label>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary btn-sm">Abstimmen</button>
            <?php if ($__pp['multi']): ?><span class="poll-hint">Mehrere Antworten möglich</span><?php endif; ?>
        </form>
        <?php endif; ?>

        <?php if ($__pp['show'] && ($__voted || !$__pp['open'] || $__pp['results'] === 'always')): ?>
            <?php foreach ($__pp['opts'] as $__i => $__o): $__n = $__pp['counts'][$__i] ?? 0; $__pc = $__total ? round($__n * 100 / $__total) : 0; ?>
            <div class="poll-res<?= in_array($__i, $__pp['my'], true) ? ' is-mine' : '' ?>">
                <span class="poll-res-l"><?= in_array($__i, $__pp['my'], true) ? '✓ ' : '' ?><?= $__h($__o) ?></span>
                <span class="poll-bar"><i style="width:<?= $__pc ?>%"></i></span>
                <span class="poll-res-v"><?= $__pc ?> %</span>
            </div>
            <?php endforeach; ?>
        <?php elseif ($__voted): ?>
            <p class="poll-hint">Danke für deine Stimme! Das Ergebnis erscheint <?= $__pp['results'] === 'end' ? 'nach dem Ende der Umfrage' : 'bald' ?>.</p>
        <?php endif; ?>

        <div class="poll-foot">
            <?= (int)$__pp['voters'] ?> Teilnehmer
            <?php if ($__pp['open'] && $__pp['ends_at']): ?> · endet am <?= date('d.m.Y \u\m H:i', strtotime($__pp['ends_at'])) ?> Uhr<?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
