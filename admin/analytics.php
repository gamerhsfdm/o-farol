<?php
/**
 * O FAROL - Audiência
 * Visualizações únicas (1 leitor por matéria por dia), origens, dispositivos e buscas do portal.
 * Não contam: robôs, pré-carregamentos e a equipe logada no painel.
 */
declare(strict_types=1);
$admin_title = "Audiência";
$admin_breadcrumb = "Audiência";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$dias = (int)($_GET['dias'] ?? 30);
if (!in_array($dias, [7, 30, 90], true)) {
    $dias = 30;
}
$erro_carga = '';

$kpi = ['views' => 0, 'visitantes' => 0, 'materias' => 0, 'buscas' => 0];
$ant = ['views' => 0, 'visitantes' => 0, 'materias' => 0, 'buscas' => 0];
$serie = [];
$top = [];
$por_categoria = [];
$origens = [];
$dispositivos = [];
$termos = [];
$sem_resultado = [];
$acumulado = 0;
$dados_desde = null;

$consulta = static function (PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
};

if ($pdo) {
    try {
        $ini = "DATE_SUB(CURDATE(), INTERVAL " . ($dias - 1) . " DAY)";
        $ini_ant = "DATE_SUB(CURDATE(), INTERVAL " . (2 * $dias - 1) . " DAY)";
        $fim_ant = "DATE_SUB(CURDATE(), INTERVAL " . $dias . " DAY)";

        $r = $consulta($pdo, "SELECT COUNT(*) v, COUNT(DISTINCT visitante) u, COUNT(DISTINCT noticia_id) m FROM visualizacoes_log WHERE dia >= $ini")[0] ?? [];
        $kpi['views'] = (int)($r['v'] ?? 0); $kpi['visitantes'] = (int)($r['u'] ?? 0); $kpi['materias'] = (int)($r['m'] ?? 0);
        $r = $consulta($pdo, "SELECT COUNT(*) v, COUNT(DISTINCT visitante) u, COUNT(DISTINCT noticia_id) m FROM visualizacoes_log WHERE dia >= $ini_ant AND dia <= $fim_ant")[0] ?? [];
        $ant['views'] = (int)($r['v'] ?? 0); $ant['visitantes'] = (int)($r['u'] ?? 0); $ant['materias'] = (int)($r['m'] ?? 0);

        $kpi['buscas'] = (int)($consulta($pdo, "SELECT COUNT(*) c FROM buscas_log WHERE criado_em >= $ini")[0]['c'] ?? 0);
        $ant['buscas'] = (int)($consulta($pdo, "SELECT COUNT(*) c FROM buscas_log WHERE criado_em >= $ini_ant AND criado_em < $ini")[0]['c'] ?? 0);

        $por_dia = [];
        foreach ($consulta($pdo, "SELECT dia, COUNT(*) c FROM visualizacoes_log WHERE dia >= $ini GROUP BY dia") as $l) {
            $por_dia[$l['dia']] = (int)$l['c'];
        }
        $dias_lista = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $dias_lista[$d] = $por_dia[$d] ?? 0;
        }
        if ($dias === 90) { // agrupa por semana para o gráfico caber
            $semana = 0; $acc = 0; $primeiro = null; $k = 0;
            foreach ($dias_lista as $d => $v) {
                if ($k % 7 === 0) { $primeiro = $d; $acc = 0; }
                $acc += $v; $k++;
                if ($k % 7 === 0 || $k === count($dias_lista)) {
                    $serie[] = ['rotulo' => date('d/m', strtotime((string)$primeiro)), 'valor' => $acc];
                }
            }
        } else {
            foreach ($dias_lista as $d => $v) {
                $serie[] = ['rotulo' => date('d/m', strtotime($d)), 'valor' => $v];
            }
        }

        $top = $consulta($pdo, "SELECT n.id, n.titulo, n.slug, n.status, c.nome AS categoria, COUNT(*) AS views, COUNT(DISTINCT v.visitante) AS leitores
                                FROM visualizacoes_log v JOIN noticias n ON n.id = v.noticia_id JOIN categorias c ON c.id = n.categoria_id
                                WHERE v.dia >= $ini GROUP BY n.id, n.titulo, n.slug, n.status, c.nome ORDER BY views DESC, n.id DESC LIMIT 10");
        $por_categoria = $consulta($pdo, "SELECT c.nome AS rotulo, COUNT(*) AS valor FROM visualizacoes_log v JOIN noticias n ON n.id = v.noticia_id JOIN categorias c ON c.id = n.categoria_id
                                          WHERE v.dia >= $ini GROUP BY c.id, c.nome ORDER BY valor DESC LIMIT 8");
        $origens = $consulta($pdo, "SELECT origem AS rotulo, COUNT(*) AS valor FROM visualizacoes_log WHERE dia >= $ini GROUP BY origem ORDER BY valor DESC");
        $dispositivos = $consulta($pdo, "SELECT dispositivo AS rotulo, COUNT(*) AS valor FROM visualizacoes_log WHERE dia >= $ini GROUP BY dispositivo ORDER BY valor DESC");
        $termos = $consulta($pdo, "SELECT termo, COUNT(*) AS buscas, MAX(resultados) AS resultados FROM buscas_log WHERE criado_em >= $ini GROUP BY termo ORDER BY buscas DESC, termo ASC LIMIT 10");
        $sem_resultado = $consulta($pdo, "SELECT termo, COUNT(*) AS buscas FROM buscas_log WHERE criado_em >= $ini GROUP BY termo HAVING MAX(resultados) = 0 ORDER BY buscas DESC, termo ASC LIMIT 10");
        $acumulado = (int)($consulta($pdo, "SELECT COALESCE(SUM(visualizacoes),0) s FROM noticias")[0]['s'] ?? 0);
        $dados_desde = $consulta($pdo, "SELECT MIN(dia) d FROM visualizacoes_log")[0]['d'] ?? null;
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar as estatísticas.');
    }
}

$variacao = static function (int $atual, int $anterior): string {
    if ($anterior === 0) {
        return $atual > 0 ? 'novo período com dados' : 'sem dados no período anterior';
    }
    $p = (int)round(($atual - $anterior) / $anterior * 100);
    return ($p >= 0 ? '+' : '') . $p . '% vs. período anterior';
};
$max_serie = max(1, ...array_map(static fn($s) => $s['valor'], $serie ?: [['valor' => 1]]));
$barras = static function (array $linhas, ?callable $rotulo = null): string {
    if (!$linhas) {
        return '<div class="muted text-sm" style="padding:6px 0">Sem dados no período.</div>';
    }
    $max = max(1, ...array_map(static fn($l) => (int)$l['valor'], $linhas));
    $total = max(1, array_sum(array_map(static fn($l) => (int)$l['valor'], $linhas)));
    $html = '<div style="display:grid;gap:10px">';
    foreach ($linhas as $l) {
        $nome = $rotulo ? $rotulo((string)$l['rotulo']) : (string)$l['rotulo'];
        $pct = (int)round((int)$l['valor'] / $max * 100);
        $share = (int)round((int)$l['valor'] / $total * 100);
        $html .= '<div><div style="display:flex;justify-content:space-between;gap:8px;font-size:12.5px;margin-bottom:4px"><span>' . htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="muted" style="font-variant-numeric:tabular-nums">' . number_format((int)$l['valor'], 0, ',', '.') . ' · ' . $share . '%</span></div>'
            . '<div style="height:8px;background:#ecebe6;border-radius:99px;overflow:hidden"><div style="height:100%;width:' . $pct . '%;background:var(--brand)"></div></div></div>';
    }
    return $html . '</div>';
};
?>
<?= ui_page_header('Audiência', 'Visualizações únicas do portal: cada leitor conta uma vez por matéria por dia. Robôs e a equipe logada ficam de fora.',
    '<div class="tabs" style="margin:0">' . implode('', array_map(static fn($d) => '<a class="tab ' . ($dias === $d ? 'is-active' : '') . '" href="?dias=' . $d . '">' . $d . ' dias</a>', [7, 30, 90])) . '</div>') ?>

<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<div class="card card--flush" style="margin-bottom:20px">
  <div class="kpi-strip">
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Visualizações únicas</span><?= ui_icon('eye', 'ic--sm') ?></div><div class="kpi-cell__val"><?= number_format($kpi['views'], 0, ',', '.') ?></div><div class="kpi-cell__meta"><?= e($variacao($kpi['views'], $ant['views'])) ?></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Leitores distintos</span><?= ui_icon('users', 'ic--sm') ?></div><div class="kpi-cell__val"><?= number_format($kpi['visitantes'], 0, ',', '.') ?></div><div class="kpi-cell__meta"><?= e($variacao($kpi['visitantes'], $ant['visitantes'])) ?></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Matérias lidas</span><?= ui_icon('news', 'ic--sm') ?></div><div class="kpi-cell__val"><?= number_format($kpi['materias'], 0, ',', '.') ?></div><div class="kpi-cell__meta"><?= e($variacao($kpi['materias'], $ant['materias'])) ?></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Buscas no portal</span><?= ui_icon('search', 'ic--sm') ?></div><div class="kpi-cell__val"><?= number_format($kpi['buscas'], 0, ',', '.') ?></div><div class="kpi-cell__meta"><?= e($variacao($kpi['buscas'], $ant['buscas'])) ?></div></div>
  </div>
</div>

<?php if ($kpi['views'] === 0 && $dados_desde === null): ?>
  <?= ui_alerts('', '', 'A contagem de visualizações únicas começa a partir de agora: assim que leitores abrirem matérias publicadas, os números aparecem aqui. O total acumulado antigo (' . number_format($acumulado, 0, ',', '.') . ') continua disponível na lista de notícias.') ?>
<?php endif; ?>

<div class="card" style="margin-bottom:20px">
  <div class="card__head"><div><div class="card__title"><?= $dias === 90 ? 'Visualizações por semana' : 'Visualizações por dia' ?></div><div class="card__sub">Últimos <?= $dias ?> dias</div></div></div>
  <div class="card__body">
    <div style="display:flex;align-items:flex-end;gap:<?= count($serie) > 40 ? 2 : 4 ?>px;height:150px" role="img" aria-label="Gráfico de visualizações no período">
      <?php foreach ($serie as $s): ?>
        <div title="<?= e($s['rotulo']) ?>: <?= (int)$s['valor'] ?>" style="flex:1;min-width:2px;background:<?= $s['valor'] > 0 ? 'var(--brand)' : '#ecebe6' ?>;height:<?= max(2, (int)round($s['valor'] / $max_serie * 100)) ?>%;border-radius:3px 3px 0 0"></div>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:11.5px;color:var(--muted);margin-top:6px"><span><?= e($serie[0]['rotulo'] ?? '') ?></span><span><?= e($serie ? $serie[count($serie) - 1]['rotulo'] : '') ?></span></div>
  </div>
</div>

<div class="split split--wide" style="margin-bottom:20px">
  <div class="card card--flush">
    <div class="card__head"><div><div class="card__title">Matérias mais lidas</div><div class="card__sub">Top 10 do período</div></div></div>
    <?php if (!$top): ?>
      <?= ui_empty('trending', 'Sem leituras no período', 'Quando houver visitas, as matérias mais lidas aparecem aqui.') ?>
    <?php else: ?>
      <div class="tbl-wrap"><table class="tbl" style="min-width:520px">
        <thead><tr><th>#</th><th>Matéria</th><th>Categoria</th><th class="t-right">Leituras</th><th class="t-right">Leitores</th></tr></thead>
        <tbody>
          <?php foreach ($top as $i => $t): ?>
            <tr>
              <td class="muted"><?= $i + 1 ?></td>
              <td><a class="cell__title" href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$t['id'] ?>"><?= e($t['titulo']) ?></a></td>
              <td><?= ui_badge($t['categoria'], 'brand') ?></td>
              <td class="t-right" style="font-variant-numeric:tabular-nums"><?= number_format((int)$t['views'], 0, ',', '.') ?></td>
              <td class="t-right muted" style="font-variant-numeric:tabular-nums"><?= number_format((int)$t['leitores'], 0, ',', '.') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card__head"><div class="card__title">Origem dos leitores</div></div>
    <div class="card__body"><?= $barras($origens, 'farol_rotulo_origem') ?></div>
  </div>
</div>

<div class="split split--even" style="margin-bottom:20px">
  <div class="card">
    <div class="card__head"><div class="card__title">Leituras por categoria</div></div>
    <div class="card__body"><?= $barras($por_categoria) ?></div>
  </div>
  <div class="card">
    <div class="card__head"><div class="card__title">Dispositivos</div></div>
    <div class="card__body"><?= $barras($dispositivos, static fn($d) => match ($d) { 'mobile' => 'Celular', 'tablet' => 'Tablet', default => 'Computador' }) ?></div>
  </div>
</div>

<div class="split split--even" style="margin-bottom:20px">
  <div class="card card--flush">
    <div class="card__head"><div><div class="card__title">Termos mais buscados</div><div class="card__sub">Ideias de pauta vindas dos leitores</div></div></div>
    <?php if (!$termos): ?><div class="card__body muted text-sm">Nenhuma busca registrada no período.</div><?php else: ?>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Termo</th><th class="t-right">Buscas</th><th class="t-right">Resultados</th></tr></thead><tbody>
        <?php foreach ($termos as $t): ?><tr><td><?= e($t['termo']) ?></td><td class="t-right"><?= (int)$t['buscas'] ?></td><td class="t-right muted"><?= (int)$t['resultados'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="card card--flush">
    <div class="card__head"><div><div class="card__title">Buscas sem resultado</div><div class="card__sub">O que o leitor procura e o jornal ainda não publicou</div></div></div>
    <?php if (!$sem_resultado): ?><div class="card__body muted text-sm">Nenhuma busca sem resultado no período. 🎉</div><?php else: ?>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Termo</th><th class="t-right">Buscas</th></tr></thead><tbody>
        <?php foreach ($sem_resultado as $t): ?><tr><td><?= e($t['termo']) ?></td><td class="t-right"><?= (int)$t['buscas'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>

<p class="muted text-sm">Total acumulado de leituras (inclui a contagem anterior, que somava cada recarregamento): <strong><?= number_format($acumulado, 0, ',', '.') ?></strong>.
<?php if ($dados_desde): ?> Estatísticas únicas disponíveis desde <?= e(ui_date($dados_desde . ' 00:00:00', false)) ?>.<?php endif; ?></p>

<?php require_once __DIR__ . '/footer.php'; ?>
