<?php
/**
 * O FAROL - Configurações Gerais e Institucionais do Jornal
 */
declare(strict_types=1);
$admin_title = "Configurações Gerais";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$sucesso = '';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf($_POST['csrf_token'] ?? '')) {
        $chaves = [
            'site_nome', 'site_subtitulo', 'site_descricao', 'edicao_atual_numero',
            'edicao_atual_data', 'corpo_editorial_discente', 'orientacao_pedagogica',
            'links_oficiais', 'sede_redacao', 'direitos_autorais',
            'banner_chamada_titulo', 'banner_chamada_texto', 'banner_chamada_botao'
        ];

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
            foreach ($chaves as $ch) {
                if (isset($_POST[$ch])) {
                    $stmt->execute([$ch, trim($_POST[$ch])]);
                }
            }
            // Acesso e fluxo editorial (valores validados individualmente)
            $modo_reg = (string)($_POST['registro_modo'] ?? 'aprovacao');
            if (!in_array($modo_reg, ['aprovacao', 'convite', 'fechado'], true)) {
                $modo_reg = 'aprovacao';
            }
            $stmt->execute(['registro_modo', $modo_reg]);
            $stmt->execute(['codigo_convite', mb_substr(trim((string)($_POST['codigo_convite'] ?? '')), 0, 60)]);
            $stmt->execute(['checklist_bloqueia', isset($_POST['checklist_bloqueia']) ? '1' : '0']);
<<<<<<< HEAD
            $stmt->execute(['manual_redacao', mb_substr(trim((string)($_POST['manual_redacao'] ?? '')), 0, 4000)]);
            $stmt->execute(['glossario_redacao', mb_substr(trim((string)($_POST['glossario_redacao'] ?? '')), 0, 3000)]);
=======
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
            $pdo->commit();
            log_audit('atualizar_config', 'configuracoes', 0, 'Configurações atualizadas (cadastro: ' . $modo_reg . ')');
            $sucesso = 'Configurações institucionais atualizadas com sucesso!';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = farol_erro_seguro($e, 'Não foi possível salvar as configurações.');
        }
    } else {
        $erro = 'Sessão expirada. Recarregue a página e tente novamente.';
    }
}

$cfg = get_site_settings();
?>

<form action="<?= BASE_URL ?>/admin/settings.php" method="POST">
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

  <?= ui_page_header('Configurações gerais', 'Edite a identidade do portal, a edição atual e as colunas do rodapé institucional.',
      '<button type="submit" class="btn btn--primary">' . ui_icon('save') . ' Salvar configurações</button>') ?>

  <?= ui_alerts((string)$sucesso, (string)$erro) ?>

  <section class="settings-section">
    <div class="settings-section__aside">
      <h2>Identidade do portal e edição ativa</h2>
      <p>Nome, subtítulo e a edição exibida no topo do site público.</p>
    </div>
    <div class="card">
      <div class="card__body">
        <div class="form-grid">
          <div class="field">
            <div class="label-ai-row">
              <label class="label" for="cfg-site_nome">Nome do jornal</label>
              <button type="button" class="ai-btn ai-btn--sm" onclick="abrirAssistenteIA('titulo','cfg-site_nome','Nome do jornal',document.getElementById('cfg-site_nome').value)"><span class="ai-btn__spark">✨</span> Sugerir com IA</button>
            </div>
            <input type="text" id="cfg-site_nome" name="site_nome" value="<?= e((string)($cfg['site_nome'])) ?>" class="input">
          </div>
          <div class="field">
            <div class="label-ai-row">
              <label class="label" for="cfg-site_subtitulo">Subtítulo institucional</label>
              <button type="button" class="ai-btn ai-btn--sm" onclick="abrirAssistenteIA('subtitulo','cfg-site_subtitulo','Subtítulo',document.getElementById('cfg-site_subtitulo').value)"><span class="ai-btn__spark">✨</span> Sugerir com IA</button>
            </div>
            <input type="text" id="cfg-site_subtitulo" name="site_subtitulo" value="<?= e((string)($cfg['site_subtitulo'])) ?>" class="input">
          </div>
          <div class="field"><label class="label" for="cfg-edicao_atual_numero">Número da edição atual</label><input type="text" id="cfg-edicao_atual_numero" name="edicao_atual_numero" value="<?= e((string)($cfg['edicao_atual_numero'])) ?>" class="input"></div>
          <div class="field"><label class="label" for="cfg-edicao_atual_data">Data / mês da edição atual</label><input type="text" id="cfg-edicao_atual_data" name="edicao_atual_data" value="<?= e((string)($cfg['edicao_atual_data'])) ?>" placeholder="Ex: Junho de 2026" class="input"></div>
          <div class="span-2">
            <div class="field">
              <div class="label-ai-row">
                <label class="label" for="cfg-site_descricao">Descrição oficial (topo do rodapé)</label>
                <button type="button" class="ai-btn ai-btn--sm" onclick="abrirAssistenteIA('descricao','cfg-site_descricao','Descrição do jornal',document.getElementById('cfg-site_descricao').value)"><span class="ai-btn__spark">✨</span> Sugerir com IA</button>
              </div>
              <textarea id="cfg-site_descricao" name="site_descricao" rows="2" class="textarea"><?= e((string)($cfg['site_descricao'])) ?></textarea>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="settings-section">
    <div class="settings-section__aside">
      <h2>Acesso e fluxo editorial</h2>
      <p>Como novas pessoas entram na equipe e se o checklist impede publicar matérias incompletas.</p>
    </div>
    <div class="card">
      <div class="card__body">
        <div class="form-grid">
          <div class="field">
            <label class="label" for="cfg-registro_modo">Cadastro de novos membros</label>
            <select id="cfg-registro_modo" name="registro_modo" class="select">
              <?php $modo_atual = (string)($cfg['registro_modo'] ?? 'aprovacao'); ?>
              <option value="aprovacao" <?= $modo_atual === 'aprovacao' ? 'selected' : '' ?>>Qualquer pessoa pede acesso e a coordenação aprova</option>
              <option value="convite" <?= $modo_atual === 'convite' ? 'selected' : '' ?>>Somente com código de convite (acesso imediato)</option>
              <option value="fechado" <?= $modo_atual === 'fechado' ? 'selected' : '' ?>>Fechado (apenas a coordenação cria contas)</option>
            </select>
            <span class="hint">Contas novas sempre entram como colaborador e nunca ficam ativas sem aprovação ou convite.</span>
          </div>
          <div class="field">
            <label class="label" for="cfg-codigo_convite">Código de convite</label>
            <input type="text" id="cfg-codigo_convite" name="codigo_convite" value="<?= e((string)($cfg['codigo_convite'] ?? '')) ?>" autocomplete="off" class="input mono" placeholder="Ex.: farol-turma-2026">
            <span class="hint">Usado apenas no modo "código de convite". Troque o código sempre que ele vazar.</span>
          </div>
          <div class="field span-2">
            <label class="label" style="display:flex;gap:8px;align-items:center;font-weight:600">
              <input type="checkbox" name="checklist_bloqueia" value="1" <?= ($cfg['checklist_bloqueia'] ?? '1') !== '0' ? 'checked' : '' ?>>
              Bloquear aprovação, agendamento e publicação quando houver pendências obrigatórias no checklist
            </label>
            <span class="hint">Editor-chefe e administrador podem ignorar o bloqueio caso a caso (fica registrado na auditoria).</span>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="settings-section">
    <div class="settings-section__aside">
<<<<<<< HEAD
      <h2>Manual de redação</h2>
      <p>Regras de estilo do jornal usadas na revisão com IA e na revisão por regras dentro do editor.</p>
    </div>
    <div class="card">
      <div class="card__body">
        <div class="field">
          <label class="label" for="cfg-manual_redacao">Orientações de estilo</label>
          <textarea id="cfg-manual_redacao" name="manual_redacao" rows="6" class="textarea" maxlength="4000" placeholder="Ex.: Use frases curtas. Prefira voz ativa. Cite sempre a fonte no primeiro parágrafo. Evite gírias, exceto entre aspas. Escreva números de zero a dez por extenso."><?= e((string)($cfg['manual_redacao'] ?? '')) ?></textarea>
          <span class="hint">A IA recebe este texto como critério de revisão (até 3.000 caracteres são enviados).</span>
        </div>
        <div class="field">
          <label class="label" for="cfg-glossario_redacao">Glossário (termos a evitar → preferidos)</label>
          <textarea id="cfg-glossario_redacao" name="glossario_redacao" rows="5" class="textarea mono" maxlength="3000" placeholder="um termo por linha, assim:&#10;alunos => estudantes&#10;professor Fulano => Prof. Fulano&#10;COVID => Covid-19"><?= e((string)($cfg['glossario_redacao'] ?? '')) ?></textarea>
          <span class="hint">Formato: <code>termo a evitar =&gt; termo preferido</code>. Funciona na revisão offline e na IA.</span>
        </div>
      </div>
    </div>
  </section>

  <section class="settings-section">
    <div class="settings-section__aside">
      <h2>Colunas do rodapé institucional</h2>
      <p>Conteúdo das quatro colunas exibidas no rodapé do portal e texto de direitos autorais.</p>
    </div>
    <div class="card">
      <div class="card__body">
=======
      <h2>Colunas do rodapé institucional</h2>
      <p>Conteúdo das quatro colunas exibidas no rodapé do portal e texto de direitos autorais.</p>
    </div>
    <div class="card">
      <div class="card__body">
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
        <div class="form-grid">
          <div class="field"><label class="label" for="cfg-corpo_editorial_discente">Coluna 1: corpo editorial discente</label><textarea id="cfg-corpo_editorial_discente" name="corpo_editorial_discente" rows="6" class="textarea mono"><?= e((string)($cfg['corpo_editorial_discente'] ?? '')) ?></textarea><span class="hint">Um nome por linha.</span></div>
          <div class="field"><label class="label" for="cfg-orientacao_pedagogica">Coluna 2: orientação pedagógica</label><textarea id="cfg-orientacao_pedagogica" name="orientacao_pedagogica" rows="6" class="textarea mono"><?= e((string)($cfg['orientacao_pedagogica'] ?? '')) ?></textarea><span class="hint">Um nome por linha.</span></div>
          <div class="field"><label class="label" for="cfg-links_oficiais">Coluna 3: links oficiais</label><textarea id="cfg-links_oficiais" name="links_oficiais" rows="6" class="textarea mono"><?= e((string)($cfg['links_oficiais'] ?? '')) ?></textarea><span class="hint">Formato: Nome|URL, um por linha.</span></div>
          <div class="field"><label class="label" for="cfg-sede_redacao">Coluna 4: sede da redação e contato</label><textarea id="cfg-sede_redacao" name="sede_redacao" rows="6" class="textarea mono"><?= e((string)($cfg['sede_redacao'] ?? '')) ?></textarea></div>
          <div class="span-2"><div class="field"><label class="label" for="cfg-direitos_autorais">Texto de direitos autorais</label><input type="text" id="cfg-direitos_autorais" name="direitos_autorais" value="<?= e((string)($cfg['direitos_autorais'] ?? '')) ?>" class="input"></div></div>
        </div>
      </div>
    </div>
  </section>

  <div class="settings-actions">
    <button type="submit" class="btn btn--primary"><?= ui_icon('save') ?> Salvar configurações</button>
  </div>
</form>

<?php require_once __DIR__ . '/footer.php'; ?>
