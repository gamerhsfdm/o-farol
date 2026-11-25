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
                    $sucesso = true;
                } catch (Exception $e) {
                    $erro = 'Erro ao registrar pauta: ' . $e->getMessage();
                }
            } else {
                // Modo demonstração
                $sucesso = true;
            }
        }
    }
}

$page_title = "Envie sua Pauta ou Sugestão";
require_once __DIR__ . '/includes/header.php';
?>

<main id="conteudo-principal" class="container-farol py-10 sm:py-14">
  <div class="max-w-3xl mx-auto bg-white border border-[#e2e8f0] rounded-2xl p-6 sm:p-10">
    
    <div class="border-b border-[#e2e8f0] pb-6 mb-8">
      <div class="flex items-center gap-2.5 mb-3">
        <span class="editorial-badge badge-crimson">Participação discente</span>
        <span class="text-xs text-[#64748b] font-medium">Canal aberto de redação</span>
      </div>
      <h1 class="text-2xl sm:text-4xl font-bold text-[#0f172a] leading-tight tracking-tight">
        Tem uma pauta, história ou projeto científico?
      </h1>
      <p class="text-sm text-[#475569] mt-3 leading-relaxed">
        A redação de <strong>O Farol</strong> é feita por e para os estudantes do Sesc-Senac. Conte para nossa equipe o que está acontecendo na sua turma, oficina ou laboratório.
      </p>
    </div>

    <?php if ($sucesso): ?>
      <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 p-8 rounded-xl text-center space-y-4">
        <div class="w-14 h-14 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center mx-auto">
          <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </div>
        <h3 class="text-xl font-bold text-[#0f172a]">Pauta enviada com sucesso</h3>
        <p class="text-sm text-[#475569] leading-relaxed max-w-md mx-auto">
          Nossa equipe editorial recebeu sua sugestão. Ela será avaliada na próxima reunião de pauta e poderá virar reportagem no portal.
        </p>
        <div class="pt-3 flex flex-wrap justify-center gap-3">
          <a href="<?= BASE_URL ?>/index.php" class="btn-editorial-primary rounded-full px-6 text-xs">
            Voltar ao início
          </a>
          <a href="<?= BASE_URL ?>/enviar-pauta.php" class="btn btn--outline rounded-full px-5 text-xs">
            Enviar outra ideia
          </a>
        </div>
      </div>
    <?php else: ?>

      <?php if (!empty($erro)): ?>
        <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-lg text-xs mb-6 flex items-center gap-2.5">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
          <span><?= e($erro) ?></span>
        </div>
      <?php endif; ?>

      <form action="<?= BASE_URL ?>/enviar-pauta.php" method="POST" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

        <!-- Identificação do Estudante -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Seu nome completo *</label>
            <input type="text" name="nome_estudante" required placeholder="Ex: Mariana Alves" 
                   value="<?= e($_POST['nome_estudante'] ?? '') ?>"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white">
          </div>
          <div>
            <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">E-mail institucional *</label>
            <input type="email" name="email" required placeholder="mariana.alves@aluno.sescsenac.edu.br" 
                   value="<?= e($_POST['email'] ?? '') ?>"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Turma / Série / Curso *</label>
            <input type="text" name="turma_curso" required placeholder="Ex: 2º ano A — Técnico em Informática" 
                   value="<?= e($_POST['turma_curso'] ?? '') ?>"
                   class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white">
          </div>
          <div>
            <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Editoria / Tema sugerido *</label>
            <select name="tipo_sugestao" class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white">
              <option value="projeto_cientifico">Ciência e Prática Técnica</option>
              <option value="reportagem">Cultura e Empreendedorismo</option>
              <option value="esporte">Jogos Escolares Interclasses</option>
              <option value="resenha">Clube do Livro / Literatura</option>
              <option value="evento">Feira do Conhecimento / FECCI / SBPC</option>
              <option value="outro">Cotidiano Escolar / Comunidade</option>
            </select>
          </div>
        </div>

        <!-- Conteúdo da Sugestão -->
        <div>
          <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Ideia ou título proposto *</label>
          <input type="text" name="titulo_sugestao" required placeholder="Ex: Uma horta comunitária para nossa escola" 
                 value="<?= e($_POST['titulo_sugestao'] ?? '') ?>"
                 class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white">
        </div>

        <div>
          <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Descrição da sugestão *</label>
          <textarea name="descricao" rows="4" required placeholder="Conte em detalhes: o que aconteceu ou vai acontecer? Quem são as pessoas envolvidas? Onde e quando?" 
                    class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white"><?= e($_POST['descricao'] ?? '') ?></textarea>
        </div>

        <div>
          <label class="block text-xs font-semibold text-[#1e293b] mb-1.5">Por que essa pauta é importante para a comunidade?</label>
          <textarea name="justificativa" rows="2" placeholder="Explique por que os leitores vão se interessar por esse assunto..." 
                    class="w-full border border-[#cbd5e1] rounded-lg px-3.5 py-2.5 text-sm bg-[#fafafa] focus:bg-white"><?= e($_POST['justificativa'] ?? '') ?></textarea>
        </div>

        <div class="pt-4 border-t border-[#e2e8f0] flex flex-wrap items-center justify-between gap-3">
          <span class="text-xs text-[#64748b]">Todos os dados são enviados diretamente à redação.</span>
          <button type="submit" class="btn-editorial-primary py-3 px-7 text-xs font-bold rounded-full">
            Enviar pauta para a redação &rarr;
          </button>
        </div>
      </form>

    <?php endif; ?>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
