<?php
$pageTitle = 'Neue Nachricht';
require ROOT . '/src/Views/game/partials/layout_start.php';
?>

<div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:1.25rem;">
    <a href="<?= url('/game/'.$slug.'/hyperfunk/inbox') ?>" class="btn btn-ghost btn-sm">← Zurück</a>
    <div class="game-page-title" style="margin-bottom:0;">Neue Nachricht</div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <form method="POST" action="<?= url('/game/'.$slug.'/hyperfunk/send') ?>" id="compose-form">
        <input type="hidden" name="folder" id="compose-folder" value="inbox">

        <!-- Typ-Auswahl -->
        <div style="display:flex; gap:0.5rem; margin-bottom:1.25rem;">
            <?php foreach (['player'=>'Spieler','sector'=>'Mein Sektor','alliance'=>'Meine Allianz'] as $t => $tl): ?>
            <label class="hf-type-btn <?= $t==='player'?'active':'' ?>" id="type-<?= $t ?>">
                <input type="radio" name="type" value="<?= $t ?>"
                       <?= ($t === 'player') ? 'checked' : '' ?>
                       onchange="switchType('<?= $t ?>')">
                <?= $tl ?>
            </label>
            <?php endforeach; ?>
        </div>

        <!-- Empfänger: Spieler (Koordinate) -->
        <div id="to-player" class="form-group">
            <label>Empfänger <span class="text-muted" style="font-size:0.72rem;">(Sektor : System)</span></label>
            <div style="display:flex; align-items:center; gap:0.4rem;">
                <input type="number" name="to_sector" id="to-sector-input" onfocus="this.select()"
                       value="<?= htmlspecialchars($prefillSec ?? '') ?>"
                       placeholder="Sektor" min="1"
                       style="width:80px; text-align:center;" autocomplete="off">
                <span style="color:var(--text-muted); font-size:1.1rem;">:</span>
                <input type="number" name="to_system" id="to-system-input" onfocus="this.select()"
                       value="<?= htmlspecialchars($prefillSys ?? '') ?>"
                       placeholder="System" min="1"
                       style="width:80px; text-align:center;" autocomplete="off">
                <input type="hidden" name="to" id="to-input" value="<?= htmlspecialchars(null) ?>">
            </div>
            <span class="form-hint">Findest du in der Sektoransicht</span>
        </div>

        <!-- Empfänger: Sektor (nur eigener) -->
        <div id="to-sector" class="form-group" style="display:none;">
            <input type="hidden" name="sector_id" value="<?= $player['sector_id'] ?>">
            <div style="font-size:0.82rem; color:var(--text-dim); padding:0.4rem 0;">
                Nachricht wird an alle Spieler in deinem Sektor gesendet.
            </div>
        </div>

        <!-- Empfänger: Allianz -->
        <div id="to-alliance" class="form-group" style="display:none;">
            <?php if (!empty($alliance)): ?>
            <div class="alert alert-info">
                Nachricht wird an alle Mitglieder der Allianz
                <strong><?= htmlspecialchars($alliance['name'] ?? '') ?></strong>
                gesendet.
            </div>
            <?php else: ?>
            <div class="alert alert-error">Du bist in keiner Allianz.</div>
            <?php endif; ?>
        </div>

        <!-- Betreff -->
        <div class="form-group">
            <label>Betreff</label>
            <input type="text" name="subject" maxlength="128"
                   value="<?= htmlspecialchars(($replyTo ? 'AW: '.$replyTo['subject'] : '')) ?>"
                   placeholder="Betreff eingeben...">
        </div>

        <!-- BBCode Toolbar -->
        <div class="hf-toolbar">
            <?php
            $tools = [
                ['[b]','/b]','B','Fett'],
                ['[i]','/i]','I','Kursiv'],
                ['[u]','/u]','U','Unterstrichen'],
                ['[s]','/s]','S','Durchgestrichen'],
                ['[color=#ff4444]','/color]','C','Farbe'],
                ['[quote]','/quote]','❝','Zitat'],
                ['[code]','/code]','</>','Code'],
                ['[url=http://]','/url]','🔗','Link'],
            ];
            foreach ($tools as $t): ?>
            <button type="button" class="hf-tool-btn" tabindex="-1"
                    onclick="insertBB('<?= $t[0] ?>','<?= $t[1] ?>')"
                    title="<?= $t[3] ?>">
                <span style="<?= in_array($t[2],['B']) ? 'font-weight:700;' : '' ?>
                             <?= $t[2]==='I' ? 'font-style:italic;' : '' ?>
                             <?= $t[2]==='U' ? 'text-decoration:underline;' : '' ?>">
                    <?= $t[2] ?>
                </span>
            </button>
            <?php endforeach; ?>

            <!-- Smilies -->
            <div class="hf-smilies-wrap">
                <button type="button" class="hf-tool-btn" tabindex="-1" onclick="toggleSmilies()" title="Smilies">😊</button>
                <div class="hf-smilies" id="smilies-panel" style="display:none;">
                    <?php foreach ([':)',':(', ':D',';)',':P',':o','>:(', ":'(",':*','B)','o:)','>:)'] as $s): ?>
                    <span class="hf-smilie" onclick="insertText('<?= $s ?>')" title="<?= $s ?>">
                        <?= ['😊','😞','😄','😉','😛','😮','😠','😢','😘','😎','😇','😈'][array_search($s,[':)',':(', ':D',';)',':P',':o','>:(', ":'(",':*','B)','o:)','>:)'])] ?>
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Nachrichtentext -->
        <div class="form-group">
            <textarea name="body" id="compose-body" rows="12"
                      style="font-family:monospace; font-size:0.85rem; resize:vertical;"
                      maxlength="10000"
                      placeholder="Nachricht eingeben...&#10;&#10;BBCode: [b]fett[/b]  [i]kursiv[/i]  [color=#ff0000]rot[/color]  [quote]Zitat[/quote]"><?php if ($replyTo): ?>[quote=<?= htmlspecialchars($replyTo['sender_name'] ?? '?') ?>]<?= htmlspecialchars($replyTo['body']) ?>[/quote]

<?php endif; ?></textarea>
            <div style="display:flex; justify-content:flex-end;">
                <span id="char-count" style="font-size:0.7rem; color:var(--text-muted);">0 / 10.000</span>
            </div>
        </div>

        <div style="display:flex; gap:0.75rem; justify-content:flex-end;">
            <a href="<?= url('/game/'.$slug.'/hyperfunk/inbox') ?>" class="btn btn-ghost">Abbrechen</a>
            <button type="submit" class="btn btn-primary">Senden →</button>
        </div>

    </form>
</div>

<script>
function switchType(t) {
    ['player','sector','alliance'].forEach(x => {
        document.getElementById('to-'+x).style.display = x===t ? 'block' : 'none';
        document.getElementById('type-'+x).classList.toggle('active', x===t);
    });
    const folderMap = {player:'inbox', sector:'sector', alliance:'alliance'};
    document.getElementById('compose-folder').value = folderMap[t] || 'inbox';
}

function insertBB(open, close) {
    const ta = document.getElementById('compose-body');
    const start = ta.selectionStart, end = ta.selectionEnd;
    const sel = ta.value.substring(start, end);
    const newText = '[' + open.replace('[','') + sel + '[' + close;
    ta.value = ta.value.substring(0,start) + newText + ta.value.substring(end);
    ta.selectionStart = ta.selectionEnd = start + newText.length;
    ta.focus();
    updateCount();
}

function insertText(txt) {
    const ta = document.getElementById('compose-body');
    const pos = ta.selectionStart;
    ta.value = ta.value.substring(0,pos) + txt + ta.value.substring(pos);
    ta.selectionStart = ta.selectionEnd = pos + txt.length;
    ta.focus();
    document.getElementById('smilies-panel').style.display = 'none';
    updateCount();
}

function toggleSmilies() {
    const p = document.getElementById('smilies-panel');
    p.style.display = p.style.display === 'none' ? 'flex' : 'none';
}

function updateCount() {
    const len = document.getElementById('compose-body').value.length;
    const el  = document.getElementById('char-count');
    el.textContent = len.toLocaleString('de') + ' / 10.000';
    el.style.color = len > 9000 ? 'var(--red)' : 'var(--text-muted)';
}

document.getElementById('compose-body').addEventListener('input', updateCount);
document.addEventListener('click', e => {
    if (!e.target.closest('.hf-smilies-wrap')) {
        document.getElementById('smilies-panel').style.display = 'none';
    }
});

// Vorausgefüllten Typ aktivieren
<?php if (isset($prefillType)): ?>
switchType('<?= $prefillType ?? 'player' ?>');
<?php endif; ?>
updateCount();
</script>

<?php require ROOT . '/src/Views/game/partials/layout_end.php'; ?>
