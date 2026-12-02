<?php
/**
 * O FAROL - Backup e saúde do sistema (somente administradores)
 */
declare(strict_types=1);
$admin_title = "Backup e saúde";
$admin_breadcrumb = "Backup e saúde do sistema";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';

// Download (POST com token) — antes de qualquer saída
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['baixar'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão inválida ou expirada. Tente novamente.';
    } else {
        $caminho = farol_caminho_backup((string)$_POST['baixar']);
        if ($caminho === null) {
            $erro = 'Backup não encontrado.';
        } else {
            log_audit('backup_baixado', null, null, 'Download do backup ' . basename($caminho));
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($caminho) . '"');
            header('Content-Length: ' . filesize($caminho));
            header('X-Content-Type-Options: nosniff');
            readfile($caminho);
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão inválida ou expirada. Tente novamente.';
    } elseif (!$pdo) {
        $erro = 'Banco de dados inacessível.';
    } else {
        $acao = (string)($_POST['acao'] ?? '');
        try {
            if ($acao === 'gerar') {
                $tipo = ($_POST['tipo'] ?? 'db') === 'completo' ? 'completo' : 'db';
                $res = farol_gerar_backup($pdo, $tipo);
                if ($res['ok']) {
                    $removidos = farol_limpar_backups_antigos((int)farol_config('backup_manter', '10'));
                    $mensagem = 'Backup gerado: ' . $res['arquivo'] . ' (' . farol_formatar_bytes((int)$res['tamanho']) . ')' . ($removidos ? " — {$removidos} backup(s) antigo(s) removido(s) pela retenção." : '.');
                } else {
                    $erro = $res['erro'] ?? 'Não foi possível gerar o backup.';
                }
            } elseif ($acao === 'excluir') {
                $caminho = farol_caminho_backup((string)($_POST['arquivo'] ?? ''));
                if ($caminho !== null && @unlink($caminho)) {
                    log_audit('backup_excluido', null, null, 'Backup excluído: ' . basename($caminho));
                    $mensagem = 'Backup excluído.';
                } else {
                    $erro = 'Não foi possível excluir o backup.';
                }
            } elseif ($acao === 'retencao') {
                $n = max(1, min(60, (int)($_POST['backup_manter'] ?? 10)));
                farol_config_salvar($pdo, 'backup_manter', (string)$n);
                $mensagem = "Retenção atualizada: manter os {$n} backups mais recentes.";
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, 'Não foi possível concluir a operação de backup.');
        }
    }
}

$backups = farol_listar_backups();
$manter = (int)farol_config('backup_manter', '10');

// ----- Saúde do sistema -----
$checks = []; // [rótulo, tom (ok|warn|bad), detalhe]
$add = static function (string $rotulo, string $tom, string $detalhe) use (&$checks): void { $checks[] = [$rotulo, $tom, $detalhe]; };

$add('Versão do PHP', version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'warn', PHP_VERSION . (version_compare(PHP_VERSION, '8.1', '>=') ? '' : ' — recomendado 8.1 ou superior'));
foreach (['pdo_mysql' => 'Banco de dados (PDO MySQL)', 'mbstring' => 'Texto UTF-8 (mbstring)', 'fileinfo' => 'Validação de uploads (fileinfo)', 'dom' => 'Sanitização de HTML (dom)', 'zip' => 'Backup completo (zip)', 'zlib' => 'Backup compactado (zlib)'] as $ext => $nome) {
    $add($nome, extension_loaded($ext) ? 'ok' : ($ext === 'zip' || $ext === 'zlib' ? 'warn' : 'bad'), extension_loaded($ext) ? 'Ativa' : "Extensão \"{$ext}\" não encontrada");
}
if ($pdo) {
    try {
        $versao = (string)$pdo->query("SELECT VERSION()")->fetchColumn();
        $tam = $pdo->query("SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE()")->fetchColumn();
        $add('Banco de dados', 'ok', 'MySQL/MariaDB ' . $versao . ' · ' . farol_formatar_bytes((int)$tam));
        $add('Estrutura do banco', ((int)farol_config('schema_versao', '0')) >= FAROL_SCHEMA_VERSAO ? 'ok' : 'warn', 'Versão ' . farol_config('schema_versao', '0') . ' de ' . FAROL_SCHEMA_VERSAO);
    } catch (Exception $e) {
        $add('Banco de dados', 'warn', 'Conectado, mas sem acesso às estatísticas');
    }
} else {
    $add('Banco de dados', 'bad', 'Sem conexão');
}
$raiz = realpath(__DIR__ . '/..') ?: __DIR__;
$livre = @disk_free_space($raiz);
if ($livre !== false) {
    $add('Espaço em disco', $livre < 500 * 1048576 ? 'bad' : ($livre < 2 * 1073741824 ? 'warn' : 'ok'), farol_formatar_bytes((int)$livre) . ' livres');
}
$up = __DIR__ . '/../uploads/media';
$add('Pasta de uploads', is_dir($up) && is_writable($up) ? 'ok' : 'bad', is_dir($up) ? (is_writable($up) ? 'Com permissão de escrita' : 'Sem permissão de escrita') : 'Pasta não encontrada');
$add('Pasta de backups', is_writable(farol_dir_backups()) ? 'ok' : 'bad', is_writable(farol_dir_backups()) ? 'Com permissão de escrita' : 'Sem permissão de escrita em storage/backups');

$cron = farol_config('cron_ultima_execucao', '');
if ($cron === '') {
    $add('Publicação agendada (cron)', 'warn', 'O agendador nunca rodou. Matérias agendadas são publicadas quando alguém abre a página inicial; configure o cron para pontualidade (veja o README).');
} else {
    $idade = time() - (int)strtotime($cron);
    $add('Publicação agendada (cron)', $idade <= 600 ? 'ok' : 'warn', 'Última execução ' . ui_ago($cron) . ($idade <= 600 ? '' : ' — verifique o agendamento do servidor'));
}
$ultimo = $backups[0]['data'] ?? 0;
if ($ultimo === 0) {
    $add('Último backup', 'bad', 'Nenhum backup gerado ainda');
} else {
    $dias = (int)floor((time() - $ultimo) / 86400);
    $add('Último backup', $dias <= 7 ? 'ok' : 'warn', date('d/m/Y H:i', $ultimo) . ($dias > 7 ? " — há {$dias} dias" : ''));
}
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$local = in_array(strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))), ['localhost', '127.0.0.1', '::1'], true);
$add('Conexão segura (HTTPS)', $https || $local ? 'ok' : 'warn', $https ? 'Ativa' : ($local ? 'Ambiente local' : 'Site sem HTTPS: senhas trafegam sem criptografia'));
$add('Modo de depuração', farol_debug() ? 'warn' : 'ok', farol_debug() ? 'APP_DEBUG=true — desative em produção (.env)' : 'Desligado');
$problemas = count(array_filter($checks, static fn($c) => $c[1] !== 'ok'));
?>
<?= ui_page_header('Backup e saúde do sistema', 'Gere cópias de segurança do banco e dos uploads e confira se o ambiente está saudável.') ?>

<?= ui_alerts($mensagem, $erro) ?>

<div class="split split--wide" style="margin-bottom:20px">
  <div class="card card--flush">
    <div class="card__head">
      <div><div class="card__title">Backups</div><div class="card__sub">Guardados em storage/backups (inacessíveis pela web). Baixe e guarde uma cópia fora do servidor.</div></div>
      <form method="POST" class="row" style="gap:8px">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="acao" value="gerar">
        <button type="submit" name="tipo" value="db" class="btn btn--primary"><?= ui_icon('database', 'ic--sm') ?> Backup do banco</button>
        <button type="submit" name="tipo" value="completo" class="btn" title="Banco de dados + imagens enviadas"><?= ui_icon('download', 'ic--sm') ?> Backup completo</button>
      </form>
    </div>
    <?php if (empty($backups)): ?>
      <?= ui_empty('database', 'Nenhum backup ainda', 'Gere o primeiro backup agora. Para backups automáticos, use cron/backup.php.') ?>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl" style="min-width:560px">
          <thead><tr><th>Arquivo</th><th>Tipo</th><th>Tamanho</th><th>Gerado</th><th class="t-right">Ações</th></tr></thead>
          <tbody>
            <?php foreach ($backups as $b): ?>
              <tr>
                <td class="mono"><?= e($b['nome']) ?></td>
                <td><?= ui_badge($b['tipo'] === 'completo' ? 'Banco + uploads' : 'Somente banco', $b['tipo'] === 'completo' ? 'brand' : 'neutral') ?></td>
                <td class="t-nowrap"><?= e(farol_formatar_bytes($b['tamanho'])) ?></td>
                <td class="t-nowrap muted"><?= e(date('d/m/Y H:i', $b['data'])) ?></td>
                <td class="t-right t-nowrap">
                  <form method="POST" style="display:inline" data-no-loading>
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="baixar" value="<?= e($b['nome']) ?>">
                    <button type="submit" class="btn btn--sm"><?= ui_icon('download', 'ic--sm') ?> Baixar</button>
                  </form>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Excluir este backup definitivamente?');">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="acao" value="excluir">
                    <input type="hidden" name="arquivo" value="<?= e($b['nome']) ?>">
                    <button type="submit" class="icon-btn icon-btn--sm icon-btn--danger" title="Excluir backup" aria-label="Excluir backup"><?= ui_icon('trash') ?></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <div class="card__foot">
      <form method="POST" class="row" style="gap:8px;align-items:center">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="acao" value="retencao">
        <label class="label" for="b-manter" style="margin:0">Manter os</label>
        <input type="number" id="b-manter" name="backup_manter" min="1" max="60" value="<?= (int)$manter ?>" class="input" style="width:80px">
        <span class="muted text-sm">backups mais recentes</span>
        <button type="submit" class="btn btn--sm">Salvar</button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card__head"><div><div class="card__title">Como restaurar</div><div class="card__sub">A restauração é manual, por segurança.</div></div></div>
    <div class="card__body text-sm" style="line-height:1.65">
      <ol style="padding-left:18px;margin:0;display:grid;gap:6px">
        <li>Baixe o backup e, se for <code>.zip</code>, extraia: ele traz <code>banco.sql</code> e a pasta <code>uploads/</code>.</li>
        <li>No phpMyAdmin, importe o <code>.sql</code> (ou <code>.sql.gz</code>) no banco do projeto. As tabelas existentes serão recriadas.</li>
        <li>Copie a pasta <code>uploads/</code> de volta para a raiz do projeto.</li>
      </ol>
      <p class="muted" style="margin-top:12px">Dica: agende <code>php cron/backup.php</code> no cron do servidor para backups diários automáticos.</p>
    </div>
  </div>
</div>

<div class="card card--flush">
  <div class="card__head"><div><div class="card__title">Saúde do sistema</div><div class="card__sub"><?= $problemas === 0 ? 'Tudo certo por aqui.' : $problemas . ' ponto' . ($problemas === 1 ? '' : 's') . ' pedindo atenção' ?></div></div></div>
  <div class="tbl-wrap">
    <table class="tbl" style="min-width:520px">
      <tbody>
        <?php foreach ($checks as [$rotulo, $tom, $detalhe]): ?>
          <tr>
            <td style="width:32%" class="strong"><?= e($rotulo) ?></td>
            <td style="width:110px"><?= ui_badge($tom === 'ok' ? 'OK' : ($tom === 'warn' ? 'Atenção' : 'Problema'), $tom) ?></td>
            <td class="muted"><?= e($detalhe) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>