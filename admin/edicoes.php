<?php
/**
 * O FAROL - Gestão de Edições Impressas e Digitais
 */
declare(strict_types=1);
$admin_title = "Edições";
$admin_breadcrumb = "Edições do jornal";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
$erro_carga = '';

// Criar nova edição
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar_edicao'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $numero = (int)($_POST['numero'] ?? 0);
        $titulo = trim($_POST['titulo'] ?? '');
        $mes_ano = trim($_POST['mes_ano'] ?? '');
        $data_pub = trim($_POST['data_publicacao'] ?? date('Y-m-d'));
        $capa_url = trim($_POST['capa_url'] ?? 'assets/images/hero-premiacao.jpg');
        $descricao = trim($_POST['descricao'] ?? '');

        if ($numero <= 0 || empty($titulo) || empty($mes_ano)) {
            $erro = "Preencha o número da edição, título e mês/ano.";
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("INSERT INTO edicoes (numero, titulo, mes_ano, data_publicacao, capa_url, descricao, destaque, criado_em) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
                $stmt->execute([$numero, $titulo, $mes_ano, $data_pub, $capa_url, $descricao]);
                $novoId = (int)$pdo->lastInsertId();
                log_audit('criar_edicao', 'edicoes', $novoId, "Edição Nº {$numero} cadastrada");
                $mensagem = "Edição Nº {$numero} cadastrada com sucesso!";
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao cadastrar edição.");
            }
        } else {
            $erro = "Banco de dados temporariamente inacessível.";
        }
    }
}

// Consultar edições reais do banco
$edicoes = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT e.*, COUNT(n.id) as total_noticias 
                             FROM edicoes e 
                             LEFT JOIN noticias n ON e.id = n.edicao_id 
                             GROUP BY e.id 
                             ORDER BY e.numero DESC");
        $edicoes = $stmt->fetchAll();
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}
?>

<?= ui_page_header('Edições do jornal', 'Gerencie as publicações mensais, impressas e digitais de O Farol.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-edicao">' . ui_icon('plus') . ' Nova edição</button>') ?>

<?= ui_alerts($mensagem, $erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<?php if (empty($edicoes)): ?>
  <div class="card">
    <?= ui_empty('newspaper', 'Nenhuma edição cadastrada', 'Cadastre a primeira edição digital ou impressa do jornal.',
        '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-edicao">' . ui_icon('plus') . ' Nova edição</button>') ?>
  </div>
<?php else: ?>
  <?php
    $edicao_destaque = $edicoes[0];
    foreach ($edicoes as $ed_cand) {
      if (!empty($ed_cand['destaque'])) { $edicao_destaque = $ed_cand; break; }
    }
    $edicoes_arquivo = array_values(array_filter($edicoes, static fn($e_item) => (int)$e_item['id'] !== (int)$edicao_destaque['id']));
  ?>

  <!-- Edição em destaque -->
  <section class="issue-hero" aria-label="Edição principal">
    <div class="issue-hero__cover">
      <?php if (!empty($edicao_destaque['capa_url'])): ?>
        <img src="<?= BASE_URL ?>/<?= e((string)$edicao_destaque['capa_url']) ?>" alt="Capa Edição <?= e((string)$edicao_destaque['numero']) ?>">
      <?php else: ?>
        <div class="issue-card__empty">Sem capa</div>
      <?php endif; ?>
    </div>
    <div class="issue-hero__body">
      <div>
        <div class="issue-hero__kicker">
          <?= ui_badge('Edição nº ' . (string)$edicao_destaque['numero'], 'brand') ?>
          <?php if (!empty($edicao_destaque['destaque'])): ?><?= ui_badge('Atual', 'accent') ?><?php endif; ?>
          <span class="muted text-xs strong" style="text-transform:uppercase;letter-spacing:.06em"><?= e($edicao_destaque['mes_ano']) ?></span>
        </div>
        <h2 class="issue-hero__title"><?= e($edicao_destaque['titulo']) ?></h2>
        <p class="issue-hero__desc"><?= e($edicao_destaque['descricao'] ?: 'Edição oficial do jornal escolar.') ?></p>
      </div>
      <div class="issue-hero__foot">
        <span class="muted text-sm strong"><?= (int)$edicao_destaque['total_noticias'] ?> matéria<?= (int)$edicao_destaque['total_noticias'] === 1 ? '' : 's' ?> vinculada<?= (int)$edicao_destaque['total_noticias'] === 1 ? '' : 's' ?></span>
<<<<<<< HEAD
        <span class="row" style="gap:8px"><a href="<?= BASE_URL ?>/admin/edicao-montar.php?id=<?= (int)$edicao_destaque['id'] ?>" class="btn btn--primary btn--sm">Montar edição / PDF</a>
        <a href="<?= BASE_URL ?>/admin/noticias.php?edicao=<?= (int)$edicao_destaque['id'] ?>" class="btn btn--sm">Ver matérias &rarr;</a></span>
=======
        <a href="<?= BASE_URL ?>/admin/noticias.php?edicao=<?= (int)$edicao_destaque['id'] ?>" class="btn btn--primary btn--sm">Ver matérias da edição &rarr;</a>
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
      </div>
    </div>
  </section>

  <?php if (!empty($edicoes_arquivo)): ?>
  <div class="cols cols--3">
    <?php foreach ($edicoes_arquivo as $ed): ?>
      <div class="card card--hover issue-card">
        <div class="issue-card__cover">
          <?php if (!empty($ed['capa_url'])): ?>
            <img src="<?= BASE_URL ?>/<?= e((string)$ed['capa_url']) ?>" alt="Capa Edição <?= e((string)$ed['numero']) ?>" loading="lazy">
          <?php else: ?>
            <div class="issue-card__empty">Sem capa</div>
          <?php endif; ?>
          <div class="issue-card__badges">
            <?= ui_badge('Nº ' . (string)$ed['numero'], 'brand') ?>
          </div>
        </div>

        <div class="issue-card__body">
          <div>
            <div class="issue-card__date"><?= e($ed['mes_ano']) ?></div>
            <h3 class="issue-card__title"><?= e($ed['titulo']) ?></h3>
            <p class="issue-card__desc clamp-2"><?= e($ed['descricao'] ?: 'Edição oficial do jornal escolar.') ?></p>
          </div>

          <div class="issue-card__foot">
            <span><?= (int)$ed['total_noticias'] ?> matéria<?= (int)$ed['total_noticias'] === 1 ? '' : 's' ?></span>
<<<<<<< HEAD
            <span><a href="<?= BASE_URL ?>/admin/edicao-montar.php?id=<?= (int)$ed['id'] ?>" class="link">Montar / PDF</a> · <a href="<?= BASE_URL ?>/admin/noticias.php?edicao=<?= (int)$ed['id'] ?>" class="link">Matérias &rarr;</a></span>
=======
            <a href="<?= BASE_URL ?>/admin/noticias.php?edicao=<?= (int)$ed['id'] ?>" class="link">Ver matérias &rarr;</a>
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>

<!-- MODAL NOVA EDIÇÃO -->
<div id="modal-nova-edicao" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-nova-edicao">
  <form method="POST" action="" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-nova-edicao">Nova Edição do Jornal</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>

    <div class="modal__body stack stack--sm">
      <div class="form-grid">
        <div class="field">
          <label class="label" for="ed-numero">Número *</label>
          <input type="number" id="ed-numero" name="numero" required min="1" placeholder="Ex: 19" class="input">
        </div>
        <div class="field">
          <label class="label" for="ed-mesano">Mês / Ano *</label>
          <input type="text" id="ed-mesano" name="mes_ano" required placeholder="Ex: Julho de 2026" class="input">
        </div>
      </div>

      <div class="field">
        <div class="label-ai-row">
          <label class="label" for="ed-titulo">Título Editorial da Edição *</label>
          <button type="button" class="ai-btn ai-btn--sm" onclick="abrirAssistenteIA('manchete','ed-titulo','Título da edição',document.getElementById('ed-titulo').value)"><span class="ai-btn__spark">✨</span> Sugerir com IA</button>
        </div>
        <input type="text" id="ed-titulo" name="titulo" required placeholder="Ex: Juventude, Clima e Futuro" class="input">
      </div>

      <div class="field">
        <label class="label" for="ed-data">Data de Publicação</label>
        <input type="date" id="ed-data" name="data_publicacao" value="<?= date('Y-m-d') ?>" class="input">
      </div>

      <div class="field">
        <label class="label" for="ed-capa">Capa da Edição (Caminho ou URL)</label>
        <input type="text" id="ed-capa" name="capa_url" value="assets/images/hero-premiacao.jpg" class="input">
      </div>

      <div class="field">
        <div class="label-ai-row">
          <label class="label" for="ed-desc">Descrição</label>
          <button type="button" class="ai-btn ai-btn--sm" onclick="abrirAssistenteIA('descricao','ed-desc','Descrição da edição',document.getElementById('ed-desc').value)"><span class="ai-btn__spark">✨</span> Sugerir com IA</button>
        </div>
        <textarea id="ed-desc" name="descricao" rows="2" placeholder="Resumo dos principais tópicos da edição..." class="textarea"></textarea>
      </div>
    </div>

    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="criar_edicao" value="1" class="btn btn--primary">Cadastrar Edição</button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
