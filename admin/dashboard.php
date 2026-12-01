<?php
/**
 * O FAROL - Dashboard Editorial
 * Indicadores, publicações por dia, distribuição por categoria, últimas notícias, agenda e atividade (dados reais).
 */
declare(strict_types=1);
$admin_title = "Visão geral";
$admin_breadcrumb = "Visão geral";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();

$total_noticias = 0;
$publicadas = 0;
$em_revisao = 0;
$rascunhos = 0;
$agendadas = 0;
$views = 0;
$erro_carga = '';
$dias = [];
$por_categoria = [];
$ultimas = [];
$agenda = [];
$atividades = [];

for ($i = 13; $i >= 0; $i--) {
    $dias[date('Y-m-d', strtotime("-{$i} days"))] = 0;
}

if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT status, COUNT(*) AS qtd, COALESCE(SUM(visualizacoes), 0) AS v FROM noticias GROUP BY status");
        foreach ($stmt->fetchAll() as $r) {
            $q = (int)$r['qtd'];
            $total_noticias += $q;
            $views += (int)$r['v'];
            if ($r['status'] === 'publicado') {
                $publicadas = $q;
            } elseif ($r['status'] === 'revisao') {
                $em_revisao = $q;
            } elseif ($r['status'] === 'rascunho') {
                $rascunhos = $q;
            } elseif ($r['status'] === 'agendado') {
                $agendadas = $q;
            }
        }
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    try {
        $stmt = $pdo->query("SELECT DATE(COALESCE(publicado_em, criado_em)) AS dia, COUNT(*) AS qtd FROM noticias WHERE status = 'publicado' AND COALESCE(publicado_em, criado_em) >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY dia");
        foreach ($stmt->fetchAll() as $r) {
            if (isset($dias[$r['dia']])) {
                $dias[$r['dia']] = (int)$r['qtd'];
            }
        }
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    try {
        $stmt = $pdo->query("SELECT c.nome, c.cor, COUNT(n.id) AS qtd FROM categorias c LEFT JOIN noticias n ON n.categoria_id = c.id GROUP BY c.id, c.nome, c.cor ORDER BY qtd DESC, c.nome ASC LIMIT 5");
        $por_categoria = $stmt->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    try {
        if (can('noticias.ver_todas')) {
            $stmt = $pdo->query("SELECT n.*, c.nome AS categoria_nome FROM noticias n JOIN categorias c ON n.categoria_id = c.id ORDER BY n.id DESC LIMIT 6");
        } else {
            $stmt = $pdo->prepare("SELECT n.*, c.nome AS categoria_nome FROM noticias n JOIN categorias c ON n.categoria_id = c.id WHERE n.criado_por = ? ORDER BY n.id DESC LIMIT 6");
            $stmt->execute([user_id()]);
        }
        $ultimas = $stmt->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    try {
        $stmt = $pdo->query("SELECT id, titulo, agendado_para FROM noticias WHERE status = 'agendado' AND agendado_para IS NOT NULL ORDER BY agendado_para ASC LIMIT 4");
        $agenda = $stmt->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    try {
        $ruido = "l.acao NOT IN ('login_falha','comentario_publico','pauta_publica','login','logout')";
        if (can('auditoria.ver')) {
            $stmt = $pdo->query("SELECT l.acao, l.detalhes, l.criado_em, u.nome AS usuario_nome FROM logs_auditoria l LEFT JOIN usuarios u ON u.id = l.usuario_id WHERE $ruido ORDER BY l.id DESC LIMIT 8");
        } else {
            $stmt = $pdo->prepare("SELECT l.acao, l.detalhes, l.criado_em, u.nome AS usuario_nome FROM logs_auditoria l LEFT JOIN usuarios u ON u.id = l.usuario_id WHERE l.usuario_id = ? AND $ruido ORDER BY l.id DESC LIMIT 8");
            $stmt->execute([user_id()]);
        }
        $atividades = $stmt->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

$views_fmt = $views >= 1000 ? number_format($views / 1000, 1, ',', '.') . ' mil' : (string)$views;
$pct_pub = $total_noticias > 0 ? (int)round($publicadas / $total_noticias * 100) : 0;
$max_dia = max(1, max($dias));
$total_14 = array_sum($dias);

$paleta = ['#c0262d', '#0e3a4b', '#d97706', '#6b21a8', '#0d9488'];
$total_cat = 0;
foreach ($por_categoria as $c) {
    $total_cat += (int)$c['qtd'];
}
$grad = [];
$acc = 0.0;
foreach ($por_categoria as $i => $c) {
    $por_categoria[$i]['_cor'] = ui_color($c['cor'] ?? null, $paleta[$i % 5]);
    $pct = $total_cat > 0 ? ((int)$c['qtd'] / $total_cat * 100) : 0;
    $grad[] = $por_categoria[$i]['_cor'] . ' ' . round($acc, 2) . '% ' . round($acc + $pct, 2) . '%';
    $acc += $pct;
}
$donut_bg = ($total_cat > 0) ? 'conic-gradient(' . implode(', ', $grad) . ')' : 'conic-gradient(#e6e5e0 0 100%)';

$rotulos = [
    'login'            => ['Entrou no painel', 'user'],
    'logout'           => ['Saiu do painel', 'logout'],
    'criar_usuario'    => ['Cadastrou um membro da equipe', 'user-plus'],
    'editar_usuario'   => ['Editou um membro da equipe', 'users'],
    'excluir_usuario'  => ['Excluiu um membro da equipe', 'trash'],
    'atualizar_config' => ['Atualizou as configurações', 'sliders'],
    'restaurar_versao' => ['Restaurou uma versão de matéria', 'restore'],
    'editar_perfil'    => ['Editou o próprio perfil', 'user'],
    'registro_conta'   => ['Nova conta criada', 'user-plus'],
];
$meses = ['', 'JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
?>

<?= ui_page_header('Redação hoje', 'Ritmo de publicações, pendências e atividade recente do jornal.',
    '<a href="' . BASE_URL . '/admin/noticias.php" class="btn">' . ui_icon('news', 'ic--sm') . ' Notícias</a>'
    . '<a href="' . BASE_URL . '/admin/editor.php" class="btn btn--primary">' . ui_icon('plus', 'ic--sm') . ' Nova notícia</a>') ?>

<?php if ($erro_carga !== ''): ?>
  <?= ui_load_error($erro_carga) ?>
<?php endif; ?>

<!-- Indicadores (KPI strip unificado) -->
<div class="kpi-strip">
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Notícias</span><?= ui_icon('news') ?></div>
    <div class="kpi-cell__val"><?= $total_noticias ?></div>
    <div class="kpi-cell__meta">Total cadastrado</div>
  </div>
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Publicadas</span><?= ui_icon('check-c') ?></div>
    <div class="kpi-cell__val"><?= $publicadas ?></div>
    <div class="kpi-cell__meta"><?= $pct_pub ?>% do total</div>
  </div>
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Em revisão</span><?= ui_icon('clock') ?></div>
    <div class="kpi-cell__val"><?= $em_revisao ?></div>
    <div class="kpi-cell__meta"><?= $rascunhos ?> rascunho<?= $rascunhos === 1 ? '' : 's' ?> · <?= $agendadas ?> agendada<?= $agendadas === 1 ? '' : 's' ?></div>
  </div>
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Visualizações</span><?= ui_icon('trending') ?></div>
    <div class="kpi-cell__val"><?= e($views_fmt) ?></div>
    <div class="kpi-cell__meta">Soma de todas as notícias</div>
  </div>
</div>

<!-- Grade Editorial Assimétrica -->
<div class="dash-grid">

  <!-- Coluna Principal: Ritmo + Últimas notícias -->
  <div class="dash-col">
    <div class="card">
      <div class="card__head">
        <div>
          <div class="card__title">Ritmo de publicações</div>
          <div class="card__sub"><?= $total_14 ?> publicaç<?= $total_14 === 1 ? 'ão' : 'ões' ?> nos últimos 14 dias</div>
        </div>
        <span class="badge badge--plain">14 dias</span>
      </div>
      <div class="card__body">
        <?php if ($total_14 === 0): ?>
          <div class="dash-empty-inline" style="padding:12px 0">
            <span>Sem publicações registradas nos últimos 14 dias.</span>
            <a href="<?= BASE_URL ?>/admin/editor.php" class="link">Escrever reportagem &rarr;</a>
          </div>
        <?php else: ?>
          <div class="bars" role="img" aria-label="Publicações por dia nos últimos 14 dias">
            <?php foreach ($dias as $dia => $qtd): ?>
              <div class="bars__col" title="<?= e(date('d/m/Y', strtotime($dia))) ?>: <?= $qtd ?>">
                <div class="bars__bar-wrap">
                  <div class="bars__bar" style="height: <?= $qtd > 0 ? round($qtd / $max_dia * 88) : 0 ?>%"><?php if ($qtd > 0): ?><span class="bars__val"><?= $qtd ?></span><?php endif; ?></div>
                </div>
                <div class="bars__lbl"><?= e(date('d/m', strtotime($dia))) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card card--flush">
      <div class="card__head">
        <div>
          <div class="card__title">Últimas notícias</div>
          <div class="card__sub">Conteúdos cadastrados recentemente</div>
        </div>
        <a href="<?= BASE_URL ?>/admin/noticias.php" class="link text-sm">Ver todas &rarr;</a>
      </div>
      <?php if (empty($ultimas)): ?>
        <?= ui_empty('news', 'Nenhuma notícia cadastrada', 'Crie a primeira reportagem para começar a alimentar o jornal.',
            '<a href="' . BASE_URL . '/admin/editor.php" class="btn btn--primary">' . ui_icon('plus') . ' Nova notícia</a>') ?>
      <?php else: ?>
        <div class="list">
          <?php foreach ($ultimas as $n): ?>
            <?php $capa = $n['imagem_capa'] ?? ''; ?>
            <div class="list__item">
              <?php if (!empty($capa)): ?>
                <img src="<?= BASE_URL ?>/<?= e((string)$capa) ?>" alt="" class="thumb" loading="lazy">
              <?php else: ?>
                <div class="thumb"><?= ui_icon('image', 'ic--sm') ?></div>
              <?php endif; ?>
              <div class="grow">
                <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$n['id'] ?>" class="cell__title clamp-2"><?= e($n['titulo']) ?></a>
                <div class="cell__meta"><?= e($n['categoria_nome']) ?> · <?= e(ui_date($n['criado_em'] ?? null)) ?></div>
              </div>
              <?= ui_news_status($n['status'] ?? '') ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Coluna Lateral: Categorias + Agenda + Atividade -->
  <div class="dash-col">
    <div class="card">
      <div class="card__head">
        <div>
          <div class="card__title">Por categoria</div>
          <div class="card__sub"><?= $total_noticias ?> notícias distribuídas</div>
        </div>
        <a href="<?= BASE_URL ?>/admin/categorias.php" class="link text-sm">Gerenciar</a>
      </div>
      <div class="card__body">
        <?php if ($total_cat === 0): ?>
          <div class="dash-empty-inline" style="padding:4px 0">
            <span>Nenhuma notícia categorizada ainda.</span>
          </div>
        <?php else: ?>
          <div class="cat-bars">
            <?php foreach ($por_categoria as $c):
              $pct_c = $total_cat > 0 ? round(((int)$c['qtd'] / $total_cat) * 100) : 0;
            ?>
              <div class="cat-bar-row">
                <div class="cat-bar-row__top">
                  <span class="cat-bar-row__name">
                    <i class="legend__dot" style="background: <?= e($c['_cor']) ?>"></i>
                    <span class="truncate-1"><?= e($c['nome']) ?></span>
                  </span>
                  <span class="cat-bar-row__val"><?= (int)$c['qtd'] ?> <span class="muted" style="font-weight:400">(<?= $pct_c ?>%)</span></span>
                </div>
                <div class="cat-bar-row__track">
                  <div class="cat-bar-row__fill" style="width: <?= $pct_c ?>%; background: <?= e($c['_cor']) ?>"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card card--flush">
      <div class="card__head">
        <div>
          <div class="card__title">Próximas publicações</div>
          <div class="card__sub">Agenda editorial</div>
        </div>
        <a href="<?= BASE_URL ?>/admin/agendamento.php" class="link text-sm">Agenda</a>
      </div>
      <?php if (empty($agenda)): ?>
        <div class="dash-empty-inline">
          <span>Nenhuma publicação agendada.</span>
          <a href="<?= BASE_URL ?>/admin/agendamento.php" class="btn btn--sm">Agendar</a>
        </div>
      <?php else: ?>
        <div class="list">
          <?php foreach ($agenda as $a): ?>
            <?php $ts = strtotime($a['agendado_para']); ?>
            <div class="list__item">
              <div class="date-chip"><b><?= date('d', $ts) ?></b><span><?= $meses[(int)date('n', $ts)] ?></span></div>
              <div class="grow">
                <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$a['id'] ?>" class="cell__title clamp-2"><?= e($a['titulo']) ?></a>
                <div class="cell__meta"><?= date('H:i', $ts) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card card--flush">
      <div class="card__head">
        <div>
          <div class="card__title">Atividade recente</div>
          <div class="card__sub"><?= can('auditoria.ver') ? 'Histórico de ações no painel' : 'Suas últimas ações no painel' ?></div>
        </div>
      </div>
      <?php if (empty($atividades)): ?>
        <div class="dash-empty-inline"><span>Nenhuma atividade registrada ainda.</span></div>
      <?php else: ?>
        <div class="dash-log">
          <?php foreach ($atividades as $at): ?>
            <?php $rot = $rotulos[$at['acao']] ?? [farol_rotulo_acao((string)$at['acao']), 'info']; ?>
            <div class="dash-log__item">
              <div style="min-width:0">
                <span class="dash-log__who"><?= e($at['usuario_nome'] ?? 'Sistema') ?></span>
                <span class="dash-log__act">· <?= e($rot[0]) ?></span>
              </div>
              <span class="dash-log__time"><?= e(ui_ago($at['criado_em'] ?? null)) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/footer.php'; ?>
