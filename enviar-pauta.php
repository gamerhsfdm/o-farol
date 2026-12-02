<?php
/**
 * O FAROL - Formulário Editorial Moderno de Sugestão e Envio de Pautas Estudantis
 * Conectado diretamente com a tabela pautas_sugestoes e com o painel admin/pautas.php
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$sucesso = false;
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $erro = 'Sessão expirada ou token de segurança inválido. Tente novamente.';
    } elseif (trim((string)($_POST['site_url'] ?? '')) !== '') {
        // Campo isca preenchido: é um robô. Finge sucesso e não grava nada.
        log_audit('pauta_isca', null, null, 'Envio descartado pelo campo isca');
        $sucesso = true;
    } elseif (isset($_SESSION['pauta_form_ts']) && (time() - (int)$_SESSION['pauta_form_ts']) < 3) {
        $erro = 'Você enviou rápido demais. Releia os campos e envie novamente em alguns segundos.';
    } else {
        $nome = trim($_POST['nome_estudante'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $turma = trim($_POST['turma_curso'] ?? '');
        $tipo = $_POST['tipo_sugestao'] ?? 'reportagem';
        $titulo = trim($_POST['titulo_sugestao'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $justificativa = trim($_POST['justificativa'] ?? '');

        if (empty($nome) || empty($email) || empty($turma) || empty($titulo) || empty($descricao)) {
            $erro = 'Por favor, preencha todos os campos obrigatórios (*).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Informe um endereço de e-mail institucional válido.';
        } elseif (mb_strlen($titulo) > 200 || mb_strlen($nome) > 120 || mb_strlen($turma) > 100 || mb_strlen($descricao) > 5000 || mb_strlen($justificativa) > 3000) {
            $erro = 'Algum campo ultrapassou o tamanho permitido. Resuma o texto e tente novamente.';
        } elseif (!in_array($tipo, ['reportagem', 'projeto_cientifico', 'evento', 'resenha', 'esporte', 'outro'], true)) {
            $erro = 'Tipo de sugestão inválido.';
        } elseif (farol_contar_eventos_ip('pauta_publica', 60) >= 5) {
            $erro = 'Você já enviou várias sugestões nesta hora. Tente novamente mais tarde.';
        } else {
            // Se houver justificativa preenchida pelo aluno, anexa na descrição formatada
            $descricaoCompleta = $descricao;
            if (!empty($justificativa)) {
                $descricaoCompleta .= "\n\n[POR QUE ESSA PAUTA É IMPORTANTE?]\n" . $justificativa;
            }

            if ($pdo) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO pautas_sugestoes (nome_estudante, email, turma_curso, tipo_sugestao, titulo_sugestao, descricao, status, criado_em) VALUES (?, ?, ?, ?, ?, ?, 'pendente', NOW())");
                    $stmt->execute([$nome, $email, $turma, $tipo, $titulo, $descricaoCompleta]);
                    log_audit('pauta_publica', 'pautas_sugestoes', (int)$pdo->lastInsertId(), 'Sugestão de pauta enviada pelo portal');
                    $sucesso = true;
                } catch (Exception $e) {
                    $erro = farol_erro_seguro($e, 'Não foi possível registrar a pauta agora. Tente novamente.');
                }
            } else {
                // Modo demonstração
                $sucesso = true;
            }
        }
    }
}

// Marca a hora em que o formulário foi exibido (robôs costumam enviar em menos de 3 segundos)
$_SESSION['pauta_form_ts'] = time();

$page_title = "Envie sua Pauta ou Sugestão";
require_once __DIR__ . '/includes/header.php';
?>

<main id="conteudo-principal" class="container-farol pitch-page">
  <div class="pitch-grid">

    <!-- COLUNA ESQUERDA: CONTEXTO E GUIA EDITORIAL -->
    <aside class="pitch-guide">
      <div class="pitch-guide__eyebrow">Redação O Farol &middot; Canal aberto</div>
      <h1>Conte uma história que merece ganhar destaque.</h1>
      <p class="pitch-guide__lead">
        Nossa redação é feita por e para estudantes do Sesc-Senac. Envie projetos, acontecimentos da sua turma ou temas que a comunidade precisa conhecer.
      </p>

      <div class="pitch-steps">
        <div class="pitch-step">
          <span class="pitch-step__num">01</span>
          <div>
            <h2>Projetos e descobertas</h2>
            <p>Pesquisas de laboratório, oficinas técnicas, FECCI, SBPC e soluções criadas pelos alunos.</p>
          </div>
        </div>
        <div class="pitch-step">
          <span class="pitch-step__num">02</span>
          <div>
            <h2>Cultura e esportes</h2>
            <p>Jogos interclasses, apresentações musicais, clubes de leitura e eventos estudantis.</p>
          </div>
        </div>
        <div class="pitch-step">
          <span class="pitch-step__num">03</span>
          <div>
            <h2>Cotidiano escolar</h2>
            <p>Histórias inspiradoras, debates relevantes e iniciativas que movimentam o campus.</p>
          </div>
        </div>
      </div>

      <p class="pitch-guide__note">
        Todas as sugestões passam pela reunião semanal de pauta da equipe editorial discente.
      </p>
    </aside>

    <!-- COLUNA DIREITA: FORMULÁRIO -->
    <section class="pitch-card" aria-label="Formulário de envio de pauta">
      <?php if ($sucesso): ?>
        <div class="pitch-success" role="status">
          <span class="pitch-success__badge">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            Pauta registrada
          </span>
          <h2>Obrigado por colaborar com a edição.</h2>
          <p>
            Nossa equipe editorial recebeu a sua sugestão. Ela será analisada na próxima reunião de pauta e poderá virar reportagem no portal.
          </p>
          <div class="pitch-success__actions">
            <a href="<?= BASE_URL ?>/index.php" class="btn-editorial-primary rounded-full px-6 text-xs">
              Voltar ao início
            </a>
            <a href="<?= BASE_URL ?>/enviar-pauta.php" class="btn btn--outline rounded-full px-5 text-xs">
              Enviar outra sugestão
            </a>
          </div>
        </div>
      <?php else: ?>

        <?php if (!empty($erro)): ?>
          <div class="comments-alert comments-alert--err mb-6" role="alert">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span><?= e($erro) ?></span>
          </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/enviar-pauta.php" method="POST">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">
            <label>Não preencha este campo <input type="text" name="site_url" tabindex="-1" autocomplete="off"></label>
          </div>

          <!-- Seção 1: Quem envia -->
          <div class="pitch-section">
            <div class="pitch-section__title">1. Seus dados</div>
            <div class="pitch-fields">
              <div class="pitch-row">
                <div>
                  <label class="pitch-label" for="pauta-nome">Nome completo *</label>
                  <input type="text" id="pauta-nome" name="nome_estudante" required placeholder="Ex: Mariana Alves"
                         value="<?= e($_POST['nome_estudante'] ?? '') ?>">
                </div>
                <div>
                  <label class="pitch-label" for="pauta-email">E-mail institucional *</label>
                  <input type="email" id="pauta-email" name="email" required placeholder="mariana.alves@aluno.sescsenac.edu.br"
                         value="<?= e($_POST['email'] ?? '') ?>">
                </div>
              </div>
              <div>
                <label class="pitch-label" for="pauta-turma">Turma, série ou curso *</label>
                <input type="text" id="pauta-turma" name="turma_curso" required placeholder="Ex: 2º ano A — Técnico em Informática"
                       value="<?= e($_POST['turma_curso'] ?? '') ?>">
              </div>
            </div>
          </div>

          <!-- Seção 2: A pauta -->
          <div class="pitch-section">
            <div class="pitch-section__title">2. Sobre a pauta</div>
            <div class="pitch-fields">
              <div>
                <span class="pitch-label">Editoria ou tema *</span>
                <?php
                  $sel_tipo = $_POST['tipo_sugestao'] ?? 'projeto_cientifico';
                  $temas = [
                    'projeto_cientifico' => 'Ciência e Prática Técnica',
                    'reportagem'         => 'Cultura e Empreendedorismo',
                    'esporte'            => 'Jogos Escolares Interclasses',
                    'resenha'            => 'Clube do Livro / Literatura',
                    'evento'             => 'FECCI / SBPC / Feiras',
                    'outro'              => 'Cotidiano e Comunidade',
                  ];
                ?>
                <div class="pitch-topics" role="radiogroup" aria-label="Editoria ou tema">
                  <?php foreach ($temas as $val => $rot): ?>
                    <label class="pitch-topic">
                      <input type="radio" name="tipo_sugestao" value="<?= e($val) ?>" <?= $sel_tipo === $val ? 'checked' : '' ?>>
                      <span><?= e($rot) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <div>
                <label class="pitch-label" for="pauta-titulo">Ideia ou título proposto *</label>
                <input type="text" id="pauta-titulo" name="titulo_sugestao" required placeholder="Ex: Uma horta comunitária para nossa escola"
                       value="<?= e($_POST['titulo_sugestao'] ?? '') ?>">
              </div>

              <div>
                <label class="pitch-label" for="pauta-desc">O que aconteceu ou vai acontecer? *</label>
                <textarea id="pauta-desc" name="descricao" rows="4" required placeholder="Conte os detalhes principais: quem está envolvido, onde e quando acontece..."><?= e($_POST['descricao'] ?? '') ?></textarea>
              </div>

              <div>
                <label class="pitch-label" for="pauta-just">Por que esse assunto interessa à comunidade? <span style="font-weight:400;color:#64748b">(opcional)</span></label>
                <textarea id="pauta-just" name="justificativa" rows="2" placeholder="Explique o impacto ou relevância para os demais leitores..."><?= e($_POST['justificativa'] ?? '') ?></textarea>
              </div>
            </div>
          </div>

          <div class="pitch-foot">
            <span class="pitch-foot__hint">Campos com * são obrigatórios.</span>
            <button type="submit" class="pitch-submit">
              <span>Enviar para a redação</span>
              <span aria-hidden="true">&rarr;</span>
            </button>
          </div>
        </form>

      <?php endif; ?>
    </section>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>