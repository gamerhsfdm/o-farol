<?php
/**
 * O FAROL - Versão para impressão / PDF de uma edição.
 * Página independente (sem o painel): use "Imprimir" e escolha "Salvar como PDF" no navegador.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();
require_perm('edicoes.gerir');

$pdo = getDBConnection();
$id = (int)($_GET['id'] ?? 0);
if (!$pdo || $id <= 0) {
    header('Location: ' . BASE_URL . '/admin/edicoes.php');
    exit;
}

$st = $pdo->prepare("SELECT * FROM edicoes WHERE id = ?");
$st->execute([$id]);
$edicao = $st->fetch();
if (!$edicao) {
    header('Location: ' . BASE_URL . '/admin/edicoes.php');
    exit;
}

$st = $pdo->prepare("SELECT n.*, c.nome AS categoria_nome,
        (SELECT GROUP_CONCAT(a.nome SEPARATOR ', ') FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id) AS autores_nomes
    FROM noticias n JOIN categorias c ON c.id = n.categoria_id
    WHERE n.edicao_id = ? AND n.status IN ('publicado','aprovado','agendado')
    ORDER BY COALESCE(n.ordem_edicao, 9999), n.id");
$st->execute([$id]);
$materias = $st->fetchAll();

$correcoes = [];
try {
    if ($materias) {
        $marcas = implode(',', array_fill(0, count($materias), '?'));
        $sc = $pdo->prepare("SELECT noticia_id, tipo, texto, criado_em FROM noticia_correcoes WHERE noticia_id IN ({$marcas}) ORDER BY criado_em ASC");
        $sc->execute(array_map(static fn($m) => (int)$m['id'], $materias));
        foreach ($sc->fetchAll() as $c) {
            $correcoes[(int)$c['noticia_id']][] = $c;
        }
    }
} catch (Exception $e) {
    $correcoes = [];
}

$site = get_site_settings();
$nome_jornal = (string)($site['nome_jornal'] ?? 'O FAROL');
$img = static fn(?string $p): string => ($p !== null && $p !== '') ? BASE_URL . '/' . farol_midia_norm($p) : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= e($nome_jornal) ?> — Edição nº <?= (int)$edicao['numero'] ?> — <?= e($edicao['mes_ano']) ?></title>
<style>
  @page { size: A4; margin: 18mm 16mm 20mm; }
  * { box-sizing: border-box; }
  body { font-family: Georgia, "Times New Roman", serif; color: #1a1a1a; line-height: 1.55; font-size: 11.5pt; margin: 0; background: #e9e8e4; }
  .toolbar { position: sticky; top: 0; z-index: 10; background: #1d1c19; color: #fff; padding: 10px 16px; display: flex; gap: 12px; align-items: center; justify-content: space-between; font: 13px system-ui, sans-serif; }
  .toolbar button, .toolbar a { background: #fff; color: #1d1c19; border: 0; border-radius: 6px; padding: 8px 14px; font: 600 13px system-ui, sans-serif; cursor: pointer; text-decoration: none; }
  .folha { background: #fff; width: 210mm; max-width: 100%; margin: 16px auto; padding: 18mm 16mm; box-shadow: 0 2px 12px rgba(0,0,0,.12); }
  .capa { min-height: 255mm; display: flex; flex-direction: column; justify-content: space-between; text-align: center; }
  .capa__nome { letter-spacing: .3em; font: 700 13pt system-ui, sans-serif; text-transform: uppercase; }
  .capa h1 { font-size: 34pt; line-height: 1.1; margin: 10mm 0 4mm; }
  .capa__meta { font: 12pt system-ui, sans-serif; color: #555; text-transform: uppercase; letter-spacing: .12em; }
  .capa img { max-width: 100%; max-height: 120mm; object-fit: cover; margin: 8mm auto; display: block; }
  .capa p { max-width: 120mm; margin: 0 auto; color: #444; }
  .sumario h2 { font: 700 18pt system-ui, sans-serif; border-bottom: 2px solid #1a1a1a; padding-bottom: 4mm; }
  .sumario ol { padding-left: 6mm; }
  .sumario li { margin: 3mm 0; }
  .sumario small { display: block; color: #666; font: 9.5pt system-ui, sans-serif; text-transform: uppercase; letter-spacing: .06em; }
  article { page-break-before: always; }
  .hat { font: 700 9.5pt system-ui, sans-serif; text-transform: uppercase; letter-spacing: .1em; color: #8a1c1c; }
  article h2 { font-size: 24pt; line-height: 1.15; margin: 3mm 0 3mm; }
  .sub { font-size: 13pt; color: #444; margin: 0 0 4mm; }
  .byline { font: 10pt system-ui, sans-serif; color: #555; border-top: 1px solid #ccc; border-bottom: 1px solid #ccc; padding: 2mm 0; margin-bottom: 5mm; }
  figure { margin: 0 0 5mm; }
  figure img { width: 100%; max-height: 105mm; object-fit: cover; display: block; }
  figcaption { font: 9pt system-ui, sans-serif; color: #666; margin-top: 1.5mm; }
  .texto img { max-width: 100%; height: auto; }
  .texto p { margin: 0 0 3.5mm; text-align: justify; hyphens: auto; }
  .texto h2, .texto h3 { font-family: system-ui, sans-serif; margin: 6mm 0 2mm; page-break-after: avoid; }
  .texto blockquote { margin: 4mm 0; padding-left: 5mm; border-left: 3px solid #8a1c1c; font-style: italic; }
  .corr { margin-top: 6mm; padding: 3mm 4mm; background: #f6f1e4; border-left: 3px solid #b88a00; font: 10pt system-ui, sans-serif; }
  .rodape-final { text-align: center; font: 10pt system-ui, sans-serif; color: #666; margin-top: 10mm; }
  @media print {
    body { background: #fff; }
    .toolbar { display: none; }
    .folha { box-shadow: none; margin: 0; padding: 0; width: auto; }
    .capa { min-height: 245mm; }
    a { color: inherit; text-decoration: none; }
  }
</style>
</head>
<body>
<div class="toolbar">
  <span><?= count($materias) ?> matéria(s). Para gerar o PDF: clique em <strong>Imprimir</strong> e escolha <strong>Salvar como PDF</strong> (ative “Gráficos de segundo plano”).</span>
  <span><a href="<?= BASE_URL ?>/admin/edicao-montar.php?id=<?= $id ?>">Voltar</a> <button type="button" onclick="window.print()">Imprimir / Salvar PDF</button></span>
</div>

<section class="folha capa" aria-label="Capa">
  <div class="capa__nome"><?= e($nome_jornal) ?></div>
  <div>
    <div class="capa__meta">Edição nº <?= (int)$edicao['numero'] ?> · <?= e($edicao['mes_ano']) ?></div>
    <h1><?= e($edicao['titulo']) ?></h1>
    <?php if (!empty($edicao['capa_url'])): ?><img src="<?= e($img((string)$edicao['capa_url'])) ?>" alt="Capa da edição nº <?= (int)$edicao['numero'] ?>"><?php endif; ?>
    <?php if (!empty($edicao['descricao'])): ?><p><?= e((string)$edicao['descricao']) ?></p><?php endif; ?>
  </div>
  <div class="capa__meta">Publicado em <?= e(date('d/m/Y', strtotime((string)$edicao['data_publicacao']))) ?></div>
</section>

<section class="folha sumario" aria-label="Sumário" style="page-break-before:always">
  <h2>Nesta edição</h2>
  <?php if (!$materias): ?>
    <p>Nenhuma matéria foi incluída nesta edição ainda.</p>
  <?php else: ?>
    <ol>
      <?php foreach ($materias as $m): ?>
        <li><small><?= e($m['categoria_nome']) ?></small><strong><?= e($m['titulo']) ?></strong><?php if (!empty($m['autores_nomes'])): ?> — <?= e($m['autores_nomes']) ?><?php endif; ?></li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</section>

<?php foreach ($materias as $m): ?>
<section class="folha">
  <article>
    <div class="hat"><?= e(!empty($m['chapeu']) ? (string)$m['chapeu'] : (string)$m['categoria_nome']) ?></div>
    <h2><?= e($m['titulo']) ?></h2>
    <?php if (!empty($m['subtitulo'])): ?><p class="sub"><?= e((string)$m['subtitulo']) ?></p><?php endif; ?>
    <div class="byline">
      <?= !empty($m['autores_nomes']) ? 'Por <strong>' . e($m['autores_nomes']) . '</strong>' : '' ?>
      <?= !empty($m['publicado_em']) ? ' · ' . e(date('d/m/Y', strtotime((string)$m['publicado_em']))) : '' ?>
      <?= !empty($m['professor_orientador']) ? ' · Orientação: ' . e((string)$m['professor_orientador']) : '' ?>
    </div>
    <?php if (!empty($m['imagem_capa'])): ?>
      <figure>
        <img src="<?= e($img((string)$m['imagem_capa'])) ?>" alt="<?= e((string)($m['legenda_capa'] ?: $m['titulo'])) ?>">
        <?php if (!empty($m['legenda_capa']) || !empty($m['credito_foto'])): ?>
          <figcaption><?= e((string)$m['legenda_capa']) ?><?= !empty($m['credito_foto']) ? ' (Foto: ' . e((string)$m['credito_foto']) . ')' : '' ?></figcaption>
        <?php endif; ?>
      </figure>
    <?php endif; ?>
    <div class="texto"><?= sanitize_html_content((string)$m['conteudo']) ?></div>
    <?php foreach ($correcoes[(int)$m['id']] ?? [] as $c): ?>
      <div class="corr"><strong><?= $c['tipo'] === 'correcao' ? 'Correção' : 'Atualização' ?> (<?= e(date('d/m/Y', strtotime((string)$c['criado_em']))) ?>):</strong> <?= e((string)$c['texto']) ?></div>
    <?php endforeach; ?>
  </article>
</section>
<?php endforeach; ?>

<div class="rodape-final"><?= e($nome_jornal) ?> · Edição nº <?= (int)$edicao['numero'] ?> · <?= e($edicao['mes_ano']) ?></div>
</body>
</html>
