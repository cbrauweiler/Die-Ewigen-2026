<?php
/**
 * DIE EWIGEN – Einstiegspunkt
 * Alle Anfragen laufen durch diese Datei (via .htaccess)
 */

declare(strict_types=1);

define('ROOT', __DIR__);

// ─── Noch nicht installiert? → Web-Installer ──────────────────────────────────
// Konfiguriert ist die Instanz über config/portal.local.php ODER Umgebungs-
// variablen (DE_DB_USER, z.B. Docker). base_path ist hier noch unbekannt,
// daher aus dem Script-Pfad ableiten.
if (!is_file(ROOT . '/config/portal.local.php') && getenv('DE_DB_USER') === false) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    header('Location: ' . $base . '/install/web_install.php');
    exit;
}

// Timezone & Error-Handling
$cfg = require ROOT . '/config/portal.php';

// ─── URL-Hilfsfunktion ────────────────────────────────────────────────────────
// Baut URLs korrekt mit base_path (Unterordner-Betrieb)
// Verwendung in Views: url('/portal'), url('/auth/login')
function url(string $path = ''): string {
    $cfg      = require ROOT . '/config/portal.php';
    $basePath = rtrim($cfg['app']['base_path'] ?? '', '/');
    return $basePath . '/' . ltrim($path, '/');
}
date_default_timezone_set($cfg['app']['timezone'] ?? 'Europe/Berlin');

if ($cfg['app']['debug'] ?? false) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

// -----------------------------------------------------------------------------
// Autoloader (PSR-4: DieEwigen\... → src/...)
// -----------------------------------------------------------------------------
spl_autoload_register(function (string $class): void {
    $prefix = 'DieEwigen\\';
    if (!str_starts_with($class, $prefix)) return;

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file     = ROOT . '/src/' . $relative . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// -----------------------------------------------------------------------------
// Health-Check für externe Überwachung (Uptime Kuma, UptimeRobot …): ohne Session,
// 200 = ok, 503 = Cron steht oder ein Alarm ist offen. Details nur mit ?token=.
// -----------------------------------------------------------------------------
(function () use ($cfg) {
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $b = rtrim($cfg['app']['base_path'] ?? '', '/');
    if ($b !== '' && str_starts_with($p, $b)) $p = substr($p, strlen($b));
    if (rtrim($p, '/') !== '/health') return;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $h = \DieEwigen\Core\Alerts::health(isset($_GET['token']) ? (string)$_GET['token'] : null);
        if (is_file(ROOT . '/storage/maintenance.flag')) $h['maintenance'] = true;
    } catch (\Throwable) {
        $h = ['status' => 'error'];
    }
    http_response_code(($h['status'] ?? '') === 'ok' ? 200 : 503);
    echo json_encode($h, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
})();

// -----------------------------------------------------------------------------
// Wartungsmodus (während Updates): nur Login und System-Seite erreichbar
// -----------------------------------------------------------------------------
if (is_file(ROOT . '/storage/maintenance.flag')) {
    $reqPath  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $basePath = rtrim($cfg['app']['base_path'] ?? '', '/');
    if ($basePath !== '' && str_starts_with($reqPath, $basePath)) {
        $reqPath = substr($reqPath, strlen($basePath));
    }
    $reqPath = '/' . trim($reqPath, '/');
    if (!str_starts_with($reqPath, '/auth/') && !str_starts_with($reqPath, '/admin/system')) {
        http_response_code(503);
        header('Retry-After: 300');
        header('Content-Type: text/html; charset=utf-8');
        $css = htmlspecialchars(url('/assets/css/main.css'));
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
           . '<title>Wartung – Die Ewigen</title><link rel="stylesheet" href="' . $css . '"></head><body>'
           . '<div class="container" style="max-width:560px; padding-top:15vh; text-align:center;">'
           . '<h1 class="page-title">Wartungsarbeiten</h1>'
           . '<p class="page-subtitle">Die Ewigen wird gerade aktualisiert. Bitte versuche es in wenigen Minuten erneut.</p>'
           . '<p class="text-xs text-muted"><a href="' . htmlspecialchars(url('/auth/login')) . '">Admin-Login</a></p>'
           . '</div></body></html>';
        exit;
    }
}

// -----------------------------------------------------------------------------
// Session (frühzeitig starten damit Auth sie nutzen kann)
// -----------------------------------------------------------------------------
use DieEwigen\Core\Router;
use DieEwigen\Controllers\AdminBalanceController;
use DieEwigen\Controllers\HallOfFameController;
use DieEwigen\Controllers\AuthController;
use DieEwigen\Controllers\PortalController;
use DieEwigen\Controllers\AccountController;
use DieEwigen\Controllers\AdminController;
use DieEwigen\Controllers\GameController;
use DieEwigen\Controllers\CommunityController;
use DieEwigen\Controllers\HyperfunkController;
use DieEwigen\Controllers\ResourceController;
use DieEwigen\Controllers\BuildController;
use DieEwigen\Controllers\ProductionController;
use DieEwigen\Controllers\MissionController;
use DieEwigen\Controllers\DefenseController;
use DieEwigen\Controllers\MilitaryController;
use DieEwigen\Controllers\IntelController;
use DieEwigen\Controllers\TradeController;
use DieEwigen\Controllers\AdminTechtreeController;
use DieEwigen\Controllers\AdminTechtreeCatController;
use DieEwigen\Controllers\AdminMissionController;
use DieEwigen\Controllers\AdminUnitsController;
use DieEwigen\Controllers\AdminOpsController;
use DieEwigen\Controllers\AdminProgressController;
use DieEwigen\Controllers\AdminSupportController;
use DieEwigen\Controllers\AllianceController;
use DieEwigen\Controllers\PoliticsController;
use DieEwigen\Controllers\SystemController;
use DieEwigen\Controllers\ChatController;
use DieEwigen\Controllers\LegalController;
use DieEwigen\Controllers\AdminPortalController;

// -----------------------------------------------------------------------------
// Routen
// -----------------------------------------------------------------------------
$router = new Router();

// Auth
$router->get ('/auth/login',    [AuthController::class, 'loginForm']);
$router->post('/auth/login',    [AuthController::class, 'loginPost']);
$router->get ('/auth/register', [AuthController::class, 'registerForm']);
$router->post('/auth/register', [AuthController::class, 'registerPost']);
$router->any ('/auth/logout',   [AuthController::class, 'logout']);
$router->get ('/auth/mfa',             [AuthController::class, 'mfaForm']);
$router->post('/auth/mfa',             [AuthController::class, 'mfaPost']);
$router->get ('/auth/confirm',         [AuthController::class, 'confirm']);
$router->get ('/auth/email-confirm',   [AuthController::class, 'emailConfirm']);
$router->get ('/auth/forgot',          [AuthController::class, 'forgotForm']);
$router->post('/auth/forgot',          [AuthController::class, 'forgotPost']);
$router->get ('/auth/reset',           [AuthController::class, 'resetForm']);
$router->post('/auth/reset',           [AuthController::class, 'resetPost']);
$router->post('/auth/passkey/options', [AuthController::class, 'passkeyOptions']);
$router->post('/auth/passkey/login',   [AuthController::class, 'passkeyLogin']);

// Öffentliche Seiten
$router->get('/impressum',        [LegalController::class, 'impressum']);
$router->get('/datenschutz',      [LegalController::class, 'datenschutz']);
$router->get('/mail/unsubscribe', [LegalController::class, 'unsubscribe']);

// Portal
$router->get('/portal', [PortalController::class, 'dashboard']);
$router->get('/',       [PortalController::class, 'dashboard']);
$router->post('/portal/server/{slug}/vacation-off', [PortalController::class, 'cancelVacation']);
$router->post('/portal/server/{slug}/deletion-off', [PortalController::class, 'cancelDeletion']);
$router->get ('/ruhmeshalle',            [HallOfFameController::class, 'index']);
$router->get ('/ruhmeshalle/{id}',       [HallOfFameController::class, 'show']);
$router->post('/ruhmeshalle/{id}/delete',[HallOfFameController::class, 'delete']);
$router->get ('/feedback',               [CommunityController::class, 'feedback']);
$router->post('/feedback',               [CommunityController::class, 'feedbackPost']);
$router->post('/poll/{id}/vote',         [CommunityController::class, 'vote']);
$router->get ('/admin/feedback',         [CommunityController::class, 'adminFeedback']);
$router->post('/admin/feedback/{id}',    [CommunityController::class, 'adminFeedbackPost']);
$router->get ('/admin/polls',            [CommunityController::class, 'adminPolls']);
$router->post('/admin/polls',            [CommunityController::class, 'adminPollCreate']);
$router->post('/admin/polls/{id}/{action}', [CommunityController::class, 'adminPollAction']);
$router->get ('/portal/account',        [AccountController::class, 'show']);
$router->post('/portal/account',        [AccountController::class, 'update']);
$router->post('/portal/account/delete', [AccountController::class, 'delete']);
$router->post('/portal/account/notify',           [AccountController::class, 'notify']);
$router->post('/portal/account/attack',           [AccountController::class, 'attackSave']);
$router->post('/portal/account/attack/test',      [AccountController::class, 'attackTest']);
$router->post('/portal/account/push/subscribe',   [AccountController::class, 'pushSubscribe']);
$router->post('/portal/account/push/unsubscribe', [AccountController::class, 'pushUnsubscribe']);
$router->post('/portal/account/push/{id}/delete', [AccountController::class, 'pushDelete']);
$router->post('/portal/account/export',           [AccountController::class, 'export']);
$router->post('/portal/account/mfa/setup',        [AccountController::class, 'mfaSetup']);
$router->post('/portal/account/mfa/cancel',       [AccountController::class, 'mfaCancel']);
$router->post('/portal/account/mfa/enable',       [AccountController::class, 'mfaEnable']);
$router->post('/portal/account/mfa/disable',      [AccountController::class, 'mfaDisable']);
$router->post('/portal/account/mfa/recovery',     [AccountController::class, 'mfaRecovery']);
$router->post('/portal/account/passkey/options',  [AccountController::class, 'passkeyOptions']);
$router->post('/portal/account/passkey/register', [AccountController::class, 'passkeyRegister']);
$router->post('/portal/account/passkey/{id}/delete', [AccountController::class, 'passkeyDelete']);

// Admin
$router->get ('/admin',                        [AdminController::class, 'dashboard']);
$router->post('/admin/servers/order',          [AdminController::class, 'serverOrder']);
$router->get ('/admin/server/create',          [AdminController::class, 'serverCreate']);
$router->post('/admin/server/create',          [AdminController::class, 'serverCreatePost']);
$router->get ('/admin/server/{id}/edit',       [AdminController::class, 'serverEdit']);
$router->get ('/admin/server/{id}/logs',       [AdminController::class, 'serverLogs']);
$router->get ('/admin/server/{id}/bots',       [AdminController::class, 'serverBots']);
$router->get ('/admin/balance',               [AdminBalanceController::class, 'index']);
$router->post('/admin/server/{id}/bots',       [AdminController::class, 'serverBotsPost']);
$router->get ('/admin/server/{id}/players',    [AdminController::class, 'serverPlayers']);
$router->post('/admin/server/{id}/players/bulk',[AdminController::class, 'serverPlayersBulk']);
$router->get ('/admin/server/{id}/trade-audit',[AdminController::class, 'tradeAudit']);
$router->get ('/admin/server/{id}/player/{pid}',    [AdminController::class, 'serverPlayerEdit']);
$router->post('/admin/server/{id}/player/{pid}/save',[AdminController::class, 'serverPlayerSave']);
$router->post('/admin/server/{id}/edit',       [AdminController::class, 'serverEditPost']);
$router->post('/admin/server/{id}/reset',      [AdminController::class, 'serverReset']);
$router->post('/admin/server/{id}/toggle/{field}', [AdminController::class, 'serverToggle']);
$router->post('/admin/server/{id}/delete',     [AdminController::class, 'serverDelete']);
$router->post('/admin/server/{id}/battleround/start',    [AdminController::class, 'battleroundStart']);
$router->post('/admin/server/{id}/battleround/cancel',   [AdminController::class, 'battleroundCancel']);
$router->post('/admin/server/{id}/battleround/schedule', [AdminController::class, 'battleroundSchedule']);
$router->post('/admin/server/{id}/round/reset',          [AdminController::class, 'roundResetNow']);
$router->post('/admin/server/{id}/round/start',          [AdminController::class, 'roundStartNow']);
$router->post('/admin/server/{id}/round/schedule',       [AdminController::class, 'roundSchedule']);
$router->get ('/admin/players',                [AdminController::class, 'playerLanding']);
$router->get ('/admin/sectors',                                  [AdminController::class, 'sectorLanding']);
$router->get ('/admin/server/{id}/sectors',                      [AdminController::class, 'serverSectors']);
$router->get ('/admin/server/{id}/sector/{sid}',                 [AdminController::class, 'serverSectorEdit']);
$router->post('/admin/server/{id}/sector/{sid}/save',            [AdminController::class, 'serverSectorSave']);
$router->get ('/admin/admins',                 [AdminController::class, 'admins']);
$router->get ('/admin/admins/suggest',         [AdminController::class, 'adminSuggest']);
$router->post('/admin/admins/grant',           [AdminController::class, 'adminGrantPost']);
$router->post('/admin/admins/revoke/{id}',     [AdminController::class, 'adminRevokePost']);
$router->get ('/admin/announcements',          [AdminController::class, 'announcements']);
$router->get ('/admin/announcements/{id}/edit',[AdminController::class, 'announcements']);
$router->post('/admin/announcements/save',     [AdminController::class, 'announcementSave']);
$router->post('/admin/announcements/{id}/delete', [AdminController::class, 'announcementDelete']);

// System & Updates (Super-Admin)
$router->get ('/admin/mail',          [AdminPortalController::class, 'mail']);
$router->post('/admin/mail/settings', [AdminPortalController::class, 'mailSettings']);
$router->post('/admin/mail/test',     [AdminPortalController::class, 'mailTest']);
$router->post('/admin/mail/send',     [AdminPortalController::class, 'mailSend']);
$router->post('/admin/mail/retry',    [AdminPortalController::class, 'mailRetry']);
$router->post('/admin/mail/discard',  [AdminPortalController::class, 'mailDiscard']);
$router->get ('/admin/ops',                       [AdminOpsController::class, 'index']);
$router->post('/admin/ops/backup',                [AdminOpsController::class, 'saveBackup']);
$router->post('/admin/ops/backup/now',            [AdminOpsController::class, 'backupNow']);
$router->get ('/admin/ops/backup/{run}/{file}',   [AdminOpsController::class, 'download']);
$router->post('/admin/ops/alerts',                [AdminOpsController::class, 'saveAlerts']);
$router->post('/admin/ops/alerts/test',           [AdminOpsController::class, 'alertTest']);
$router->get ('/admin/legal',         [AdminPortalController::class, 'legal']);
$router->post('/admin/legal',         [AdminPortalController::class, 'legalSave']);
$router->get ('/admin/system',             [SystemController::class, 'index']);
$router->post('/admin/system/settings',    [SystemController::class, 'saveSettings']);
$router->post('/admin/system/check',       [SystemController::class, 'check']);
$router->post('/admin/system/update',      [SystemController::class, 'update']);
$router->post('/admin/system/finalize',    [SystemController::class, 'finalize']);
$router->post('/admin/system/maintenance', [SystemController::class, 'maintenance']);
$router->post('/admin/system/restore',     [SystemController::class, 'restore']);


// Game – Beitritt
$router->get ('/game/{slug}/join',          [GameController::class, 'join']);
$router->post('/game/{slug}/join',          [GameController::class, 'joinPost']);

// Game – Spielseiten
$router->get ('/game/{slug}',               [GameController::class, 'overview']);
$router->get ('/game/{slug}/overview',      [GameController::class, 'overview']);
// Hyperfunk – spezifische Routen VOR generischen
$router->get ('/game/{slug}/hyperfunk',                  [HyperfunkController::class, 'index']);
$router->get ('/game/{slug}/hyperfunk/compose',          [HyperfunkController::class, 'compose']);
$router->get ('/game/{slug}/hyperfunk/read/{id}',        [HyperfunkController::class, 'read']);
$router->post('/game/{slug}/hyperfunk/send',             [HyperfunkController::class, 'send']);
$router->post('/game/{slug}/hyperfunk/delete/{id}',      [HyperfunkController::class, 'delete']);
$router->get ('/game/{slug}/hyperfunk/{folder}',         [HyperfunkController::class, 'index']);
$router->get ('/game/{slug}/messages',            [GameController::class, 'messages']);
$router->post('/game/{slug}/messages/delete-all',  [GameController::class, 'messagesDeleteAll']);
$router->get ('/game/{slug}/buildings',           [GameController::class, 'buildings']);
$router->post('/game/{slug}/buildings/build',      [BuildController::class, 'buildBuilding']);
$router->get ('/game/{slug}/research',             [GameController::class, 'research']);
$router->post('/game/{slug}/research/start',       [BuildController::class, 'startResearch']);
$router->get ('/game/{slug}/resources',                  [GameController::class, 'resources']);
$router->post('/game/{slug}/resources/build-collector',  [ResourceController::class, 'buildCollector']);
$router->post('/game/{slug}/resources/save-converters',  [ResourceController::class, 'saveConverters']);
$router->post('/game/{slug}/resources/donate-sector',    [ResourceController::class, 'donateToSector']);
$router->get ('/game/{slug}/trade',                  [TradeController::class, 'index']);
$router->post('/game/{slug}/trade/create',           [TradeController::class, 'create']);
$router->post('/game/{slug}/trade/accept/{id}',      [TradeController::class, 'accept']);
$router->post('/game/{slug}/trade/cancel/{id}',      [TradeController::class, 'cancel']);
$router->get ('/game/{slug}/production',       [ProductionController::class, 'index']);
$router->post('/game/{slug}/production/build',  [ProductionController::class, 'build']);
$router->get ('/game/{slug}/defense',          [DefenseController::class, 'index']);
$router->post('/game/{slug}/defense/build',    [DefenseController::class, 'build']);
$router->get ('/game/{slug}/military',              [MilitaryController::class, 'index']);
$router->post('/game/{slug}/military/assign',        [MilitaryController::class, 'assignFleets']);
$router->post('/game/{slug}/military/send',          [MilitaryController::class, 'sendFleet']);
$router->get ('/game/{slug}/military/recall/{slot}', [MilitaryController::class, 'recallFleet']);
$router->get ('/game/{slug}/sector',        [GameController::class, 'sector']);
$router->get ('/game/{slug}/sector/{sector}', [GameController::class, 'sector']);
$router->post('/game/{slug}/sector/{sector}/rename', [GameController::class, 'sectorRename']);
$router->get ('/game/{slug}/sectorstatus',  [GameController::class, 'sectorStatus']);
$router->get ('/game/{slug}/missions',       [MissionController::class, 'index']);
$router->post('/game/{slug}/missions/start', [MissionController::class, 'start']);
$router->get ('/game/{slug}/chat/poll',      [ChatController::class, 'poll']);
$router->get ('/game/{slug}/chat/names',     [ChatController::class, 'names']);
$router->post('/game/{slug}/chat/send',      [ChatController::class, 'send']);
$router->post('/game/{slug}/chat/sector-alert', [ChatController::class, 'sectorAlert']);
$router->post('/game/{slug}/chat/delete',    [ChatController::class, 'delete']);
$router->post('/game/{slug}/chat/ignore',    [ChatController::class, 'ignore']);
$router->post('/game/{slug}/chat/share',     [ChatController::class, 'share']);

// Geheimdienst
$router->get ('/game/{slug}/intel',                        [IntelController::class, 'index']);
$router->post('/game/{slug}/intel/probe',                  [IntelController::class, 'sendProbe']);
$router->post('/game/{slug}/intel/agents',                 [IntelController::class, 'sendAgents']);
$router->post('/game/{slug}/intel/build',                  [IntelController::class, 'build']);
$router->get ('/game/{slug}/intel/report/{target}/{type}', [IntelController::class, 'report']);
$router->get ('/game/{slug}/intel/target/{target}',        [IntelController::class, 'target']);
$router->post('/game/{slug}/intel/status',                 [IntelController::class, 'setStatus']);
$router->post('/game/{slug}/intel/note',                   [IntelController::class, 'saveNote']);
$router->get ('/game/{slug}/politics',                          [PoliticsController::class, 'index']);
$router->post('/game/{slug}/politics/vote',                     [PoliticsController::class, 'vote']);
$router->post('/game/{slug}/politics/rename',                   [PoliticsController::class, 'rename']);
$router->post('/game/{slug}/politics/sphere-code',              [PoliticsController::class, 'sphereCode']);
$router->post('/game/{slug}/politics/set-tax',                  [PoliticsController::class, 'setTax']);
$router->post('/game/{slug}/politics/appoint-bk',               [PoliticsController::class, 'appointBk']);
$router->post('/game/{slug}/politics/build-sector-building',    [PoliticsController::class, 'buildSectorBuilding']);
$router->post('/game/{slug}/politics/build-sector-ships',       [PoliticsController::class, 'buildSectorShips']);
$router->post('/game/{slug}/politics/build-sector-probes',      [PoliticsController::class, 'buildSectorProbes']);
$router->post('/game/{slug}/politics/launch-sector-probe',      [PoliticsController::class, 'launchSectorProbe']);
$router->post('/game/{slug}/politics/send-sector-ships',        [PoliticsController::class, 'sendSectorShips']);

// Allianz
$router->get ('/game/{slug}/alliance',                               [AllianceController::class, 'show']);
$router->get ('/game/{slug}/alliance/{tab}',                         [AllianceController::class, 'show']);
$router->post('/game/{slug}/alliance/create',                        [AllianceController::class, 'create']);
$router->post('/game/{slug}/alliance/apply/{id}',                    [AllianceController::class, 'apply']);
$router->post('/game/{slug}/alliance/apply-action',                  [AllianceController::class, 'applyAction']);
$router->post('/game/{slug}/alliance/leave',                         [AllianceController::class, 'leave']);
$router->post('/game/{slug}/alliance/kick/{id}',                     [AllianceController::class, 'kick']);
$router->post('/game/{slug}/alliance/role/{id}',                     [AllianceController::class, 'setRole']);
$router->post('/game/{slug}/alliance/edit',                          [AllianceController::class, 'editInfo']);
$router->post('/game/{slug}/alliance/treaty/{id}',                   [AllianceController::class, 'proposeTreaty']);
$router->post('/game/{slug}/alliance/treaty-accept/{id}',            [AllianceController::class, 'acceptTreaty']);
$router->post('/game/{slug}/alliance/war/{id}',                      [AllianceController::class, 'declareWar']);
$router->post('/game/{slug}/alliance/diplomacy-end/{id}',            [AllianceController::class, 'endDiplomacy']);
$router->post('/game/{slug}/alliance/peace-reject/{id}',             [AllianceController::class, 'rejectPeace']);
$router->post('/game/{slug}/alliance/dissolve',                      [AllianceController::class, 'dissolve']);
$router->post('/game/{slug}/alliance/deposit',                       [AllianceController::class, 'deposit']);
$router->post('/game/{slug}/alliance/goal',                          [AllianceController::class, 'treasuryGoal']);
$router->post('/game/{slug}/alliance/remind/{id}',                   [AllianceController::class, 'treasuryRemind']);
$router->post('/game/{slug}/alliance/build/{key}',                   [AllianceController::class, 'buildProject']);
$router->post('/game/{slug}/alliance/convert',                       [AllianceController::class, 'convert']);
$router->post('/game/{slug}/alliance/gift',                          [AllianceController::class, 'claimGift']);
$router->get ('/game/{slug}/ranking',           [GameController::class, 'ranking']);
$router->get ('/game/{slug}/ranking/{tab}',      [GameController::class, 'ranking']);
$router->get ('/game/{slug}/battle-report/{id}', [GameController::class, 'battleReport']);
$router->get ('/game/{slug}/statistics',          [GameController::class, 'statistics']);
$router->get ('/game/{slug}/statistics/server',   [GameController::class, 'serverStatistics']);
$router->get ('/game/{slug}/verify',              [GameController::class, 'verify']);
$router->post('/game/{slug}/verify',              [GameController::class, 'verify']);
$router->post('/game/{slug}/options/sphere',      [GameController::class, 'spherePost']);
$router->get ('/game/{slug}/options',             [GameController::class, 'options']);
$router->post('/game/{slug}/options/save',         [GameController::class, 'optionsPost']);
$router->post('/game/{slug}/options/rename',       [GameController::class, 'optionsPost']);
$router->post('/game/{slug}/options',       [GameController::class, 'optionsPost']);

// Support
$router->get ('/admin/support',                                         [AdminSupportController::class, 'dashboard']);
$router->get ('/admin/support/{id}/players',                            [AdminSupportController::class, 'playerList']);
$router->get ('/admin/support/{id}/player/{pid}',                       [AdminSupportController::class, 'playerView']);
$router->post('/admin/support/{id}/player/{pid}/sanction',              [AdminSupportController::class, 'sanctionPost']);
$router->post('/admin/support/{id}/player/{pid}/lift/{sid}',            [AdminSupportController::class, 'liftSanction']);
$router->post('/admin/support/{id}/player/{pid}/clear-pause',           [AdminSupportController::class, 'clearPause']);

// Admin Techtree Kategorien
$router->get ('/admin/techtree/categories',              [AdminTechtreeCatController::class, 'index']);
$router->post('/admin/techtree/categories/save',         [AdminTechtreeCatController::class, 'save']);
$router->get ('/admin/techtree/categories/{id}/delete',  [AdminTechtreeCatController::class, 'delete']);

// Admin Techtree
$router->get ('/admin/combat-simulator',   [AdminController::class, 'combatSimulator']);
$router->post('/admin/combat-simulator',   [AdminController::class, 'combatSimulator']);
// Admin Missionen (Katalog)
$router->get ('/admin/missions',               [AdminMissionController::class, 'index']);
$router->post('/admin/missions/save',          [AdminMissionController::class, 'save']);
$router->post('/admin/missions/defaults',      [AdminMissionController::class, 'defaults']);
$router->get ('/admin/missions/new',           [AdminMissionController::class, 'edit']);
$router->get ('/admin/missions/{id}',          [AdminMissionController::class, 'edit']);
$router->post('/admin/missions/{id}/toggle',   [AdminMissionController::class, 'toggle']);
$router->post('/admin/missions/{id}/delete',   [AdminMissionController::class, 'delete']);
$router->get ('/admin/progress',               [AdminProgressController::class, 'index']);
$router->post('/admin/progress/save',          [AdminProgressController::class, 'save']);
$router->post('/admin/progress/defaults',      [AdminProgressController::class, 'defaults']);
$router->get ('/admin/progress/new',           [AdminProgressController::class, 'edit']);
$router->get ('/admin/progress/{id}',          [AdminProgressController::class, 'edit']);
$router->post('/admin/progress/{id}/toggle',   [AdminProgressController::class, 'toggle']);
$router->post('/admin/progress/{id}/delete',   [AdminProgressController::class, 'delete']);
// Schiffe & Verteidigung: Werte-Vorlagen je Server (Core\UnitTemplates) + Grunddaten
$router->get ('/admin/units',                              [AdminUnitsController::class, 'index']);
$router->post('/admin/units/assign',                       [AdminUnitsController::class, 'assign']);
$router->post('/admin/units/template/copy',                [AdminUnitsController::class, 'copy']);
$router->get ('/admin/units/template/{id}',                [AdminUnitsController::class, 'show']);
$router->post('/admin/units/template/{id}/meta',           [AdminUnitsController::class, 'meta']);
$router->post('/admin/units/template/{id}/delete',         [AdminUnitsController::class, 'delete']);
$router->get ('/admin/units/template/{id}/unit/{key}',     [AdminUnitsController::class, 'unitEdit']);
$router->post('/admin/units/template/{id}/unit/{key}',     [AdminUnitsController::class, 'unitSave']);
$router->get ('/admin/units/unit/{id}',                    [AdminUnitsController::class, 'baseEdit']);
$router->post('/admin/units/unit/{id}',                    [AdminUnitsController::class, 'baseSave']);
$router->post('/admin/units/unit/{id}/toggle',             [AdminUnitsController::class, 'toggle']);
$router->get ('/admin/techtree',              [AdminTechtreeController::class, 'index']);
$router->get ('/admin/techtree/new',          [AdminTechtreeController::class, 'edit']);
$router->post('/admin/techtree/save',         [AdminTechtreeController::class, 'save']);
$router->get ('/admin/techtree/{id}/edit',    [AdminTechtreeController::class, 'edit']);
$router->post('/admin/techtree/{id}/save',    [AdminTechtreeController::class, 'save']);
$router->post('/admin/techtree/{id}/delete',  [AdminTechtreeController::class, 'delete']);
$router->get ('/admin/techtree/{id}/toggle',  [AdminTechtreeController::class, 'toggle']);

// Dispatch
$router->dispatch();
