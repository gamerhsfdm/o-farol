<?php
/**
 * O FAROL - Edições Digitais e Dossiês (Portal Público)
 */
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';

$pdo = getDBConnection();
$edicoes = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT e.*, COUNT(CASE WHEN n.status = 'publicado' THEN 1 END) AS total_publicadas
            FROM edicoes e
            LEFT JOIN noticias n ON n.edicao_id = e.id
            GROUP BY e.id
            ORDER BY e.destaque DESC, e.numero DESC, e.data_publicacao DESC
        ");
        $edicoes = $stmt->fetchAll();
    } catch (Throwable $e) {
        $edicoes = [];
    }
}

$page_title = 'Edições Digitais e Dossiês — O Farol';
$page_description = 'Explore as edições digitais e dossiês temáticos publicados pelo jornal escolar O Farol.';
$current_page = 'edicoes.php';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container-farol" style="padding-top:32px;padding-bottom:64px;">
  <header style="margin-bottom:32px;border-bottom:1px solid var(--line,#e2e8f0);padding-bottom:20px;">
    <span style="display:inline-block;font-size:.75rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--brand,#0e3a4b);margin-bottom:8px;">Acervo Editorial</span>
    <h1 style="font-family:var(--font-serif,Georgia,serif);font-size:clamp(1.75rem,3vw,2.5rem);line-height:1.15;margin:0 0 8px;">Edições Digitais &amp; Dossiês</h1>
    <p style="color:var(--muted,#64748b);max-width:62ch;margin:0;">Números completos e cadernos especiais reunindo reportagens sobre eventos, feiras científicas e temas da escola.</p>
  </header>

  <?php if (empty($edicoes)): ?>
    <div style="padding:48px 24px;text-align:center;border:1px dashed var(--line,#cbd5e1);border-radius:12px;color:var(--muted,#64748b);">
      Nenhuma edição digital publicada até o momento.
    </div>
  <?php else: ?>
    <?php $destaque = $edicoes[0]; $restantes = array_slice($edicoes, 1); ?>
    <article style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:28px;align-items:center;padding:24px;border:1px solid var(--line,#e2e8f0);border-radius:16px;background:var(--surface,#fff);margin-bottom:40px;">
      <div>
        <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$destaque['id'] ?>" style="display:block;border-radius:10px;overflow:hidden;aspect-ratio:16/10;background:#0f172a;">
          <img src="<?= e(media_url((string)($destaque['capa_url'] ?? 'assets/images/hero-premiacao.jpg'))) ?>"
               alt="<?= e((string)$destaque['titulo']) ?>"
               style="width:100%;height:100%;object-fit:cover;display:block;">
        </a>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;font-size:.8125rem;color:var(--muted,#64748b);">
          <span style="font-weight:700;color:var(--brand,#0e3a4b);">Edição Nº <?= (int)$destaque['numero'] ?></span>
          <span>•</span>
          <span><?= e((string)$destaque['mes_ano']) ?></span>
          <span>•</span>
          <span><?= (int)$destaque['total_publicadas'] ?> reportagens</span>
        </div>
        <h2 style="font-family:var(--font-serif,Georgia,serif);font-size:1.75rem;line-height:1.2;margin:0 0 12px;">
          <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$destaque['id'] ?>" style="color:inherit;text-decoration:none;"><?= e((string)$destaque['titulo']) ?></a>
        </h2>
        <?php if (!empty($destaque['descricao'])): ?>
          <p style="color:var(--ink-2,#334155);line-height:1.6;margin:0 0 20px;"><?= e((string)$destaque['descricao']) ?></p>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$destaque['id'] ?>" class="btn btn--primary">Ler edição completa</a>
      </div>
    </article>

    <?php if (!empty($restantes)): ?>
      <h2 style="font-size:1.125rem;font-weight:700;margin:0 0 16px;">Edições anteriores</h2>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:24px;">
        <?php foreach ($restantes as $ed): ?>
          <article style="border:1px solid var(--line,#e2e8f0);border-radius:12px;overflow:hidden;background:var(--surface,#fff);display:flex;flex-direction:column;">
            <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$ed['id'] ?>" style="display:block;aspect-ratio:16/10;background:#0f172a;overflow:hidden;">
              <img src="<?= e(media_url((string)($ed['capa_url'] ?? 'assets/images/hero-premiacao.jpg'))) ?>"
                   alt="<?= e((string)$ed['titulo']) ?>"
                   style="width:100%;height:100%;object-fit:cover;display:block;">
            </a>
            <div style="padding:16px;flex:1;display:flex;flex-direction:column;">
              <div style="font-size:.75rem;color:var(--muted,#64748b);margin-bottom:6px;">
                <strong style="color:var(--brand,#0e3a4b);">Nº <?= (int)$ed['numero'] ?></strong> · <?= e((string)$ed['mes_ano']) ?> · <?= (int)$ed['total_publicadas'] ?> matérias
              </div>
              <h3 style="font-family:var(--font-serif,Georgia,serif);font-size:1.125rem;line-height:1.3;margin:0 0 8px;">
                <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$ed['id'] ?>" style="color:inherit;text-decoration:none;"><?= e((string)$ed['titulo']) ?></a>
              </h3>
              <?php if (!empty($ed['descricao'])): ?>
                <p style="font-size:.875rem;color:var(--muted,#64748b);line-height:1.5;margin:0 0 12px;flex:1;"><?= e(mb_strimwidth((string)$ed['descricao'], 0, 120, '…')) ?></p>
              <?php endif; ?>
              <a href="<?= BASE_URL ?>/edicao.php?id=<?= (int)$ed['id'] ?>" style="font-size:.875rem;font-weight:600;color:var(--brand,#0e3a4b);text-decoration:none;">Abrir edição →</a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
