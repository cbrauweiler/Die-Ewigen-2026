<?php
$pageTitle = htmlspecialchars($player['player_name']) . ' – Support';
require ROOT . '/src/Views/partials/header.php';
$races = ['eternal' => 'Ewiger', 'ishtar' => 'Ishtar', 'ktharr' => "K'Tharr", 'ztahara' => "Z'tah-ara"];
$sanctionUrl = url('/admin/support/'.$server['id'].'/player/'.$player['id'].'/sanction');
$liftBaseUrl = url('/admin/support/'.$server['id'].'/player/'.$player['id'].'/lift/');
$hfBanned       = !empty($player['hyperfunk_banned_until']) && strtotime($player['hyperfunk_banned_until']) > time();
$onVacation     = !empty($player['vacation_until'])        && strtotime($player['vacation_until'])        > time();
$manualVacation = !empty($player['vacation_started_at']);
$onDeletion     = !empty($player['deletion_at']);
$clearPauseUrl  = url('/admin/support/'.$server['id'].'/player/'.$player['id'].'/clear-pause');

/** Einfacher User-Agent-Parser für Browser/OS-Anzeige. */
$parseUa = function (?string $ua): string {
    if (!$ua) return '–';
    $os = 'unbek. OS';
    if (stripos($ua, 'Windows NT 10')   !== false) $os = 'Windows 10/11';
    elseif (stripos($ua, 'Windows NT')  !== false) $os = 'Windows';
    elseif (stripos($ua, 'iPhone')      !== false) $os = 'iPhone';
    elseif (stripos($ua, 'iPad')        !== false) $os = 'iPad';
    elseif (stripos($ua, 'Mac OS X')    !== false) $os = 'macOS';
    elseif (stripos($ua, 'Android')     !== false) $os = 'Android';
    elseif (stripos($ua, 'Linux')       !== false) $os = 'Linux';

    $browser = 'unbek. Browser';
    if     (stripos($ua, 'Edg/')      !== false) $browser = 'Edge';
    elseif (stripos($ua, 'OPR/')      !== false) $browser = 'Opera';
    elseif (stripos($ua, 'Firefox')   !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Chrome')    !== false) $browser = 'Chrome';
    elseif (stripos($ua, 'Safari')    !== false) $browser = 'Safari';
    elseif (stripos($ua, 'curl')      !== false) $browser = 'curl';

    $mobile = (stripos($ua, 'Mobile') !== false || stripos($ua, 'iPhone') !== false || stripos($ua, 'Android') !== false) ? ' · Mobile' : '';
    return $browser . ' / ' . $os . $mobile;
};

/** Aktions-Schlüssel auf lesbare Labels mappen. */
$actionLabel = [
    'hyperfunk_send' => 'Hyperfunk gesendet',
    'fleet_send'     => 'Flotte abgeschickt',
    'fleet_recall'   => 'Flotte zurückgerufen',
    'next_round_set' => 'Nächste Runde gesetzt',
];
?>

<div class="container">

    <div class="admin-header">
        <div>
            <h1 class="page-title"><?= htmlspecialchars($player['player_name']) ?></h1>
            <p class="page-subtitle" style="margin-bottom:0;">
                <span style="color:var(--race-<?= $player['race'] ?>); font-weight:600;"><?= htmlspecialchars($races[$player['race']] ?? $player['race']) ?></span>
                &nbsp;·&nbsp; <?= number_format((int)$player['points']) ?> Punkte
                &nbsp;·&nbsp; <?= $player['sector_num'] !== null ? $player['sector_num'].':'.$player['system_number'] : '–' ?>
            </p>
        </div>
        <a href="<?= url('/admin/support/'.$server['id'].'/players') ?>" class="btn btn-outline btn-sm">← Spielerliste</a>
    </div>

    <?php if ($error):   ?><div class="alert alert-error"><?=   htmlspecialchars($error)   ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; margin-bottom:1.25rem;">

        <!-- Aktive Sanktionen -->
        <div class="card">
            <div class="card-title">Aktive Sanktionen</div>
            <?php if ($hfBanned || $onVacation || $manualVacation || $onDeletion): ?>
                <?php if ($manualVacation): ?>
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.6rem; gap:0.5rem;">
                    <div>
                        <span class="badge badge-invite">Urlaubsmodus (manuell)</span>
                        <span style="font-size:0.78rem; color:var(--text-dim); margin-left:0.5rem;">
                            seit <?= date('d.m.Y H:i', strtotime($player['vacation_started_at'])) ?>
                        </span>
                    </div>
                    <form method="post" action="<?= $clearPauseUrl ?>"
                          onsubmit="return confirm('Urlaubsmodus dieses Spielers jetzt beenden?')">
                        <input type="hidden" name="kind" value="vacation">
                        <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">Sofort beenden</button>
                    </form>
                </div>
                <?php endif; ?>
                <?php if ($onDeletion): ?>
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.6rem; gap:0.5rem;">
                    <div>
                        <span class="badge badge-closed">Löschmodus</span>
                        <span style="font-size:0.78rem; color:var(--text-dim); margin-left:0.5rem;">
                            seit <?= date('d.m.Y H:i', strtotime($player['deletion_at'])) ?>
                            <?php if (!empty($player['deletion_relocated'])): ?>· bereits in Sektor 1<?php endif; ?>
                        </span>
                    </div>
                    <form method="post" action="<?= $clearPauseUrl ?>"
                          onsubmit="return confirm('Löschmodus abbrechen? Der Account wird dadurch NICHT gelöscht.')">
                        <input type="hidden" name="kind" value="deletion">
                        <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">Sofort beenden</button>
                    </form>
                </div>
                <?php endif; ?>
                <?php if ($hfBanned): ?>
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.6rem;">
                    <div>
                        <span class="badge badge-closed">Hyperfunk-Sperre</span>
                        <span style="font-size:0.78rem; color:var(--text-dim); margin-left:0.5rem;">
                            bis <?= date('d.m.Y H:i', strtotime($player['hyperfunk_banned_until'])) ?>
                        </span>
                    </div>
                </div>
                <?php endif; ?>
                <?php if ($onVacation): ?>
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.6rem;">
                    <div>
                        <span class="badge badge-invite">Zwangsurlaub</span>
                        <span style="font-size:0.78rem; color:var(--text-dim); margin-left:0.5rem;">
                            bis <?= date('d.m.Y H:i', strtotime($player['vacation_until'])) ?>
                        </span>
                    </div>
                </div>
                <?php endif; ?>
                <?php foreach ($sanctions as $s): ?>
                <div style="margin-top:0.5rem; padding:0.5rem 0.75rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; font-size:0.8rem;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:0.5rem;">
                        <span style="color:var(--text-dim);">
                            <?= $s['type'] === 'hyperfunk_ban' ? 'HF-Sperre' : 'Urlaub' ?>
                            · <?= htmlspecialchars($s['by_username'] ?? '?') ?>
                            · <?= date('d.m.Y', strtotime($s['created_at'])) ?>
                            <?php if ($s['reason']): ?>
                            · <em><?= htmlspecialchars($s['reason']) ?></em>
                            <?php endif; ?>
                        </span>
                        <form method="post" action="<?= $liftBaseUrl.$s['id'] ?>"
                              onsubmit="return confirm('Sanktion aufheben?')">
                            <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">Aufheben</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="font-size:0.82rem; color:var(--text-muted); margin:0;">Keine aktiven Sanktionen.</p>
            <?php endif; ?>
        </div>

        <!-- Sanktion ausstellen -->
        <div class="card">
            <div class="card-title">Sanktion ausstellen</div>
            <form method="post" action="<?= $sanctionUrl ?>">
                <div class="form-group" style="margin-bottom:0.75rem;">
                    <label>Typ</label>
                    <select name="type" style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;">
                        <option value="hyperfunk_ban">Hyperfunk-Sperre</option>
                        <option value="vacation">Zwangsurlaub</option>
                    </select>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.5rem; margin-bottom:0.75rem;">
                    <div class="form-group" style="margin:0;">
                        <label>Dauer</label>
                        <input type="number" name="duration" value="24" min="1" max="9999"
                               style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label>Einheit</label>
                        <select name="unit" style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem;">
                            <option value="hours">Stunden</option>
                            <option value="days">Tage</option>
                            <option value="weeks">Wochen</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0.75rem;">
                    <label>Grund <span style="color:var(--text-muted); font-weight:400;">(optional)</span></label>
                    <textarea name="reason" rows="2" placeholder="Kurze Begründung …"
                              style="width:100%; padding:0.4rem 0.6rem; background:var(--bg-mid); border:1px solid var(--border); border-radius:4px; color:var(--text); font-size:0.85rem; resize:vertical;"></textarea>
                </div>
                <button type="submit" class="btn btn-danger btn-sm"
                        onclick="return confirm('Sanktion wirklich ausstellen?')">Sanktion ausstellen</button>
            </form>
        </div>

    </div>

    <!-- Gesendete Hyperfunk-Nachrichten -->
    <div class="card" style="padding:0; overflow:hidden; margin-bottom:1.25rem;">
        <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--border);">
            <div class="card-title" style="margin-bottom:0;">Gesendete Nachrichten (Hyperfunk)</div>
        </div>
        <?php if (empty($messages)): ?>
            <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">Keine gesendeten Nachrichten.</div>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Empfänger</th>
                    <th>Betreff</th>
                    <th>Inhalt</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($messages as $msg): ?>
            <tr<?= !empty($msg['deleted_at']) ? ' style="opacity:0.55;"' : '' ?>>
                <td style="font-size:0.75rem; color:var(--text-muted); white-space:nowrap;">
                    <?= date('d.m.Y H:i', strtotime($msg['sent_at'])) ?>
                    <?php if (!empty($msg['deleted_at'])): ?>
                    <div style="font-size:0.68rem; color:var(--red);">gelöscht <?= date('d.m. H:i', strtotime($msg['deleted_at'])) ?></div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.82rem; color:var(--text-dim);">
                    <?= htmlspecialchars($msg['receiver_name'] ?? '?') ?>
                </td>
                <td style="font-size:0.82rem;">
                    <?= $msg['subject'] !== '' ? htmlspecialchars($msg['subject']) : '(kein Betreff)' ?>
                </td>
                <td style="font-size:0.8rem; color:var(--text-dim); max-width:400px;">
                    <?= nl2br(htmlspecialchars(mb_substr($msg['body'], 0, 300))) ?>
                    <?php if (mb_strlen($msg['body']) > 300): ?>
                    <span style="color:var(--text-muted);">…</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Empfangene System-Nachrichten -->
    <div class="card" style="padding:0; overflow:hidden; margin-bottom:1.25rem;">
        <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--border);">
            <div class="card-title" style="margin-bottom:0;">System-Nachrichten (empfangen)</div>
        </div>
        <?php if (empty($systemMessages)): ?>
            <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">Keine System-Nachrichten.</div>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Typ</th>
                    <th>Betreff</th>
                    <th>Inhalt</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($systemMessages as $sm): ?>
            <tr<?= !empty($sm['deleted_at']) ? ' style="opacity:0.55;"' : '' ?>>
                <td style="font-size:0.75rem; color:var(--text-muted); white-space:nowrap;">
                    <?= date('d.m.Y H:i', strtotime($sm['sent_at'])) ?>
                    <?php if (!empty($sm['deleted_at'])): ?>
                    <div style="font-size:0.68rem; color:var(--red);">gelöscht <?= date('d.m. H:i', strtotime($sm['deleted_at'])) ?></div>
                    <?php elseif (empty($sm['is_read'])): ?>
                    <div style="font-size:0.68rem; color:var(--accent);">ungelesen</div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.78rem; color:var(--text-dim);">
                    <?= htmlspecialchars($sm['type'] ?? 'system') ?>
                </td>
                <td style="font-size:0.82rem;">
                    <?= htmlspecialchars($sm['subject']) ?>
                </td>
                <td style="font-size:0.8rem; color:var(--text-dim); max-width:400px;">
                    <?php
                    $body = (string)$sm['body'];
                    if (preg_match('/^battle_report:(\d+)$/', trim($body), $brm)) {
                        echo '<em style="color:var(--text-muted);">Kampfbericht #' . (int)$brm[1] . '</em>';
                    } else {
                        echo nl2br(htmlspecialchars(mb_substr($body, 0, 300)));
                        if (mb_strlen($body) > 300) echo '<span style="color:var(--text-muted);">…</span>';
                    }
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Login-Historie -->
    <div class="card" style="padding:0; overflow:hidden; margin-bottom:1.25rem;">
        <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--border);">
            <div class="card-title" style="margin-bottom:0;">Login-Historie (letzte 20)</div>
        </div>
        <?php if (empty($loginHistory)): ?>
            <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">Keine Login-Daten verfügbar.</div>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Aktion</th>
                    <th>IP</th>
                    <th>Gerät / Browser</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($loginHistory as $lh): ?>
            <tr>
                <td style="font-size:0.78rem; color:var(--text-muted); white-space:nowrap;">
                    <?= date('d.m.Y H:i:s', strtotime($lh['created_at'])) ?>
                </td>
                <td style="font-size:0.78rem; color:<?= $lh['action']==='login' ? 'var(--neon-green)' : 'var(--text-dim)' ?>;">
                    <?= htmlspecialchars($lh['action']) ?>
                </td>
                <td style="font-size:0.78rem; font-family:monospace; color:var(--text-dim);">
                    <?= htmlspecialchars($lh['ip_address'] ?? '–') ?>
                </td>
                <td style="font-size:0.78rem; color:var(--text-dim);" title="<?= htmlspecialchars($lh['user_agent'] ?? '') ?>">
                    <?= htmlspecialchars($parseUa($lh['user_agent'])) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Aktions-Protokoll -->
    <div class="card" style="padding:0; overflow:hidden; margin-bottom:1.25rem;">
        <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--border);">
            <div class="card-title" style="margin-bottom:0;">Aktions-Protokoll (letzte 50)</div>
        </div>
        <?php if (empty($actionLog)): ?>
            <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">Keine protokollierten Aktionen.</div>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Aktion</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($actionLog as $al):
                $details = $al['details'] ? json_decode($al['details'], true) : null;
            ?>
            <tr>
                <td style="font-size:0.75rem; color:var(--text-muted); white-space:nowrap;">
                    <?= date('d.m.Y H:i:s', strtotime($al['created_at'])) ?>
                </td>
                <td style="font-size:0.78rem; color:var(--text);">
                    <?= htmlspecialchars($actionLabel[$al['action']] ?? $al['action']) ?>
                </td>
                <td style="font-size:0.75rem; color:var(--text-dim); max-width:480px;">
                    <?php if (is_array($details) && $details): ?>
                    <?php foreach ($details as $k => $v): ?>
                    <span style="display:inline-block; margin-right:0.6rem;">
                        <span style="color:var(--text-muted);"><?= htmlspecialchars((string)$k) ?>:</span>
                        <?= htmlspecialchars(is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE)) ?>
                    </span>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <span style="color:var(--text-muted);">–</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.75rem; font-family:monospace; color:var(--text-dim);">
                    <?= htmlspecialchars($al['ip_address'] ?? '–') ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<?php require ROOT . '/src/Views/partials/footer.php'; ?>
