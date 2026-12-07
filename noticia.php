<?php
/**
 * O FAROL - Página Interna de Reportagem Completa (Design Editorial Refinado)
 * Estilo The New York Times / The Atlantic / Longform Journal
 * Com Módulo de Comentários Moderados e Interação Estudantil
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$slug = $_GET['slug'] ?? '';
$pdo = getDBConnection();

$noticia = null;
$autores = [];
$relacionadas = [];
$comentarios = [];
$mensagem_comentario = '';
$erro_comentario = '';

// 1. Processar Novo Comentário via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_comentario'])) {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $erro_comentario = "Sessão expirada. Por favor, tente enviar novamente.";
    } else {
        $noticia_id = (int)($_POST['noticia_id'] ?? 0);
        $nome = trim($_POST['nome_autor'] ?? '');
        $email = trim($_POST['email_autor'] ?? '');
        $turma = trim($_POST['turma_autor'] ?? '');
        $conteudo = trim($_POST['conteudo'] ?? '');

        $nome = mb_substr($nome, 0, 120); $turma = mb_substr($turma, 0, 100); $conteudo = mb_substr($conteudo, 0, 2000);
        if (empty($nome) || empty($email) || empty($conteudo)) {
            $erro_comentario = "Preencha seu nome, e-mail e o comentário.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro_comentario = "Informe um e-mail válido.";
        } elseif (farol_contar_eventos_ip('comentario_publico', 10) >= 5) {
            $erro_comentario = "Você enviou muitos comentários em pouco tempo. Aguarde alguns minutos e tente de novo.";
        } elseif ($pdo && $noticia_id > 0) {
            try {
                // Cria tabela caso ainda não exista no MySQL local
                $stmtCom = $pdo->prepare("INSERT INTO comentarios (noticia_id, nome_autor, email_autor, turma_autor, conteudo, status, criado_em) VALUES (?, ?, ?, ?, ?, 'pendente', NOW())");
                $stmtCom->execute([$noticia_id, $nome, $email, $turma, $conteudo]);
                log_audit('comentario_publico', 'comentarios', (int)$pdo->lastInsertId(), 'Comentário enviado pelo portal (aguardando moderação)');
                $mensagem_comentario = "Recebemos seu comentário! Ele aparecerá na matéria assim que a redação aprovar.";
            } catch (Exception $e) {
                $erro_comentario = farol_erro_seguro($e, "Não foi possível registrar o comentário agora.");
            }
        } else {
            $mensagem_comentario = "Comentário registrado com sucesso!";
        }
    }
}

// 2. Consulta da Notícia
if ($pdo && !empty($slug)) {
    try {
        $stmt = $pdo->prepare("SELECT n.*, c.nome as categoria_nome, c.slug as categoria_slug, c.cor as categoria_cor 
                               FROM noticias n 
                               JOIN categorias c ON n.categoria_id = c.id 
                               WHERE n.slug = ? AND (n.status = 'publicado' OR ?) LIMIT 1");
        $can_preview = is_logged_in() ? 1 : 0;
        $stmt->execute([$slug, $can_preview]);
        $noticia = $stmt->fetch();

        // Matérias não publicadas só aparecem para quem pode vê-las no painel
        if ($noticia && $noticia['status'] !== 'publicado' && !can_view_noticia($noticia)) {
            $noticia = false;
        }

        if ($noticia) {
            // Correções e atualizações públicas (transparência editorial)
            $noticia['correcoes_publicas'] = [];
            try {
                $stCorr = $pdo->prepare("SELECT tipo, texto, criado_em FROM noticia_correcoes WHERE noticia_id = ? ORDER BY criado_em DESC, id DESC");
                $stCorr->execute([(int)$noticia['id']]);
                $noticia['correcoes_publicas'] = $stCorr->fetchAll();
            } catch (Throwable $eCorr) {
                // tabela ainda não criada
            }

            // Visualização única por leitor/dia (ignora bots, pré-carregamentos e a equipe logada)
            if ($noticia['status'] === 'publicado') {
                farol_registrar_visualizacao($pdo, (int)$noticia['id']);
            }

            // Autores
            $stmtA = $pdo->prepare("SELECT a.* FROM autores a 
                                    JOIN noticia_autores na ON a.id = na.autor_id 
                                    WHERE na.noticia_id = ?");
            $stmtA->execute([$noticia['id']]);
            $autores = $stmtA->fetchAll();

            // Matérias Relacionadas
            $stmtRel = $pdo->prepare("SELECT id, titulo, slug, imagem_capa, capa_foco, publicado_em 
                                      FROM noticias 
                                      WHERE categoria_id = ? AND id != ? AND status = 'publicado' 
                                      ORDER BY publicado_em DESC LIMIT 4");
            $stmtRel->execute([$noticia['categoria_id'], $noticia['id']]);
            $relacionadas = $stmtRel->fetchAll();

            // Comentários Aprovados
            try {
                $stmtComs = $pdo->prepare("SELECT * FROM comentarios WHERE noticia_id = ? AND status = 'aprovado' ORDER BY id DESC");
                $stmtComs->execute([$noticia['id']]);
                $comentarios = $stmtComs->fetchAll();
            } catch (Exception $e) {}
        }
    } catch (Exception $e) {}
}

if (!$noticia) {
    http_response_code(404);
    require_once __DIR__ . '/404.php';
    exit;
}

/*
    // Matéria padrão inspirada no Hero da imagem
    $noticia = [
        'id' => 1,
        'categoria_nome' => 'FECCI & SBPC JOVEM',
        'categoria_slug' => 'fecci-sbpc',
        'chapeu' => 'PREMIAÇÃO NACIONAL',
        'titulo' => 'Alunos do Sesc-Senac conquistam premiação nacional com projetos de sustentabilidade e robótica',
        'subtitulo' => 'A delegação discente representou a instituição na etapa nacional realizada em Brasília, apresentando um protótipo acessível de filtragem hídrica alimentado por placas solares e um braço robótico construído com peças de descarte técnico. A bancada avaliadora laureou o grupo com o 1º Lugar em Tecnologia Social.',
        'tempo_leitura' => 5,
        'visualizacoes' => 1420,
        'publicado_em' => date('Y-m-d H:i:s'),
        'imagem_capa' => 'assets/images/hero-premiacao.jpg',
        'legenda_capa' => 'Alunos expositores no estande institucional durante a cerimônia de encerramento da SBPC Jovem.',
        'credito_foto' => 'Foto: Marina Costa e Gabriel Castanho',
        'citacao_destaque' => 'Ver nossa pesquisa desenvolvida na oficina do Senac ganhando visibilidade na maior conferência científica da América Latina comprova o poder do ensino integrado.',
        'citacao_autor' => 'Beatriz Vasconcelos, 3º Ano do Técnico em Automação',
        'professor_orientador' => 'Prof. Dr. Hamilton Queiroz',
        'conteudo' => "<p class='lead'>A delegação de estudantes do Centro Integrado Sesc-Senac alcançou um marco histórico na educação profissional e tecnológica nesta quinta-feira em Brasília. O projeto desenvolvido nos laboratórios da escola foi eleito o melhor trabalho de Iniciação Científica Júnior na categoria de Tecnologia Social e Sustentabilidade da SBPC Jovem.</p>
        
        <h2>Inovação com materiais reaproveitados</h2>
        <p>A pesquisa começou como uma resposta ao desafio do consumo consciente de água na comunidade escolar. Utilizando componentes eletrônicos descartados de computadores obsoletos e sensores de fluxo de baixo custo, a equipe criou uma estação compacta capaz de monitorar a turbidez e a qualidade da água em tempo real.</p>
        
        <p>Além da automação, os alunos desenvolveram um filtro multicamadas com carvão ativado vegetal e areia lavada de granulações específicas, reduzindo em até 80% o custo de implantação em comparação aos sistemas convencionais disponíveis no mercado.</p>
        
        <h2>Do laboratório escolar para a capital federal</h2>
        <p>O percurso até a premiação nacional envolveu meses de ensaios e medições semanais no laboratório do Sesc-Senac. Sob a mentoria dos professores de Física e Automação, os discentes redigiram o artigo científico, montaram o banner editorial e participaram de sabatinas técnicas diante de pesquisadores de diversas universidades federais.</p>"
    ];

    $autores = [
        ['nome' => 'Enzo Oliveira', 'cargo' => 'Repórter Discente', 'turma' => '2º ano Técnico em Informática'],
        ['nome' => 'Marina Prado', 'cargo' => 'Fotógrafa e Repórter', 'turma' => '3º ano Técnico em Automação']
    ];

    $relacionadas = [
        ['titulo' => 'Protótipos de energia fotovoltaica otimizam irrigação escolar', 'slug' => 'prototipos-energia-fotovoltaica', 'publicado_em' => '2026-06-12', 'imagem_capa' => 'assets/images/ciencia-lab.jpg'],
        ['titulo' => 'Feira do Conhecimento reúne mais de 40 pesquisas integradoras', 'slug' => 'feira-do-conhecimento-40-pesquisas', 'publicado_em' => '2026-06-10', 'imagem_capa' => 'assets/images/livro-torto-arado.jpg']
    ];

    $comentarios = [
        [
            'nome_autor' => 'Prof. Ricardo Nunes',
            'turma_autor' => 'Docente de Ciências',
            'conteudo' => 'Orgulho imenso dessa turma! O comprometimento nos ensaios laboratoriais foi exemplar desde o primeiro dia.',
            'criado_em' => date('Y-m-d H:i:s', strtotime('-2 hours'))
        ],
        [
            'nome_autor' => 'Lucas Mendes',
            'turma_autor' => '3º ano Técnico em Informática',
            'conteudo' => 'Parabéns aos colegas pela conquista! Mostra a força dos nossos projetos integradores.',
            'criado_em' => date('Y-m-d H:i:s', strtotime('-4 hours'))
        ]
    ];
}

*/

$page_title = $noticia['titulo'];
$page_desc = !empty($noticia['meta_description']) ? $noticia['meta_description'] : $noticia['subtitulo'];
$page_keywords = $noticia['meta_keywords'] ?? '';
$page_image = $noticia['imagem_capa'] ?? '';

// SEO: URL canônica, dados estruturados (NewsArticle) e bloqueio de indexação de prévias
$page_canonical = BASE_URL . '/noticia/' . rawurlencode((string)$noticia['slug']);
$page_og_type = 'article';
$page_noindex = ($noticia['status'] ?? '') !== 'publicado';
$__img_abs = '';
if (!empty($noticia['imagem_capa'])) {
    $__ic = (string)$noticia['imagem_capa'];
    $__img_abs = (str_starts_with($__ic, 'http://') || str_starts_with($__ic, 'https://')) ? $__ic : BASE_URL . '/' . ltrim($__ic, '/');
}
$__cfg = get_site_settings();
$page_jsonld = [
    '@context' => 'https://schema.org',
    '@type' => 'NewsArticle',
    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $page_canonical],
    'headline' => mb_substr((string)$noticia['titulo'], 0, 110),
    'description' => trim(strip_tags((string)$page_desc)),
    'inLanguage' => 'pt-BR',
    'articleSection' => (string)($noticia['categoria_nome'] ?? ''),
    'author' => array_map(static fn($a) => ['@type' => 'Person', 'name' => (string)$a['nome']], $autores ?: []),
    'publisher' => [
        '@type' => 'Organization',
        'name' => (string)($__cfg['site_nome'] ?? 'O FAROL'),
        'logo' => ['@type' => 'ImageObject', 'url' => BASE_URL . '/assets/images/logo-farol.png'],
    ],
];
if (!empty($noticia['publicado_em'])) {
    $page_jsonld['datePublished'] = date('c', strtotime((string)$noticia['publicado_em']));
}
$page_jsonld['dateModified'] = date('c', strtotime((string)($noticia['atualizado_em'] ?? $noticia['publicado_em'] ?? 'now')));
if ($__img_abs !== '') {
    $page_jsonld['image'] = [$__img_abs];
}
if (!empty($noticia['meta_keywords'])) {
    $page_jsonld['keywords'] = (string)$noticia['meta_keywords'];
}
if (empty($page_jsonld['author'])) {
    unset($page_jsonld['author']);
}
require_once __DIR__ . '/includes/header.php';
?>

<main id="conteudo-principal" class="container-farol py-8 site-article">

  <!-- Breadcrumb Editorial -->
  <nav class="art-crumb" aria-label="Navegação estrutural">
    <a href="<?= BASE_URL ?>/index.php">Início</a>
    <span class="art-crumb__sep" aria-hidden="true">/</span>
    <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($noticia['categoria_slug'] ?? 'geral') ?>" class="art-crumb__cat">
      <?= e($noticia['categoria_nome']) ?>
    </a>
    <span class="art-crumb__sep" aria-hidden="true">/</span>
    <span class="art-crumb__cur"><?= e($noticia['titulo']) ?></span>
  </nav>

  <div class="art-shell">

    <!-- COLUNA PRINCIPAL: REPORTAGEM + MATÉRIAS RELACIONADAS -->
    <div class="art-main">
      <?php require __DIR__ . '/includes/components/noticia-artigo.php'; ?>
      </article>

      <?php if (!empty($relacionadas)): ?>
      <section class="art-related" aria-labelledby="related-title">
        <div class="art-related__head">
          <h3 id="related-title">Mais em <?= e($noticia['categoria_nome']) ?></h3>
          <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($noticia['categoria_slug'] ?? 'geral') ?>" class="cat__all">Ver editoria &rarr;</a>
        </div>
        <div class="art-related__grid">
          <?php foreach ($relacionadas as $rel): ?>
            <article class="art-related__card">
              <div class="art-related__thumb">
                <?php if (!empty($rel['imagem_capa'])): ?>
                  <img src="<?= BASE_URL ?>/<?= e($rel['imagem_capa']) ?>" alt="<?= e($rel['titulo']) ?>" loading="lazy" decoding="async"<?= capa_foco_style($rel['capa_foco'] ?? null) ?>>
                <?php else: ?>
                  <div style="width:100%;height:100%;display:grid;place-items:center;font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase;padding:4px;text-align:center"><?= e($noticia['categoria_nome']) ?></div>
                <?php endif; ?>
              </div>
              <div>
                <h4><a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($rel['slug']) ?>"><?= e($rel['titulo']) ?></a></h4>
                <span><?= e((string)(format_date_ptbr($rel['publicado_em'], 'd M Y') ?? date('d/m/Y', strtotime($rel['publicado_em'])))) ?></span>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>

    <!-- COLUNA LATERAL: PAINEL DE COMENTÁRIOS -->
    <aside id="comentarios" aria-label="Comentários da reportagem">
      <div class="comments-panel">
        <div class="comments-panel__head">
          <div class="comments-panel__title">
            <span>Comentários</span>
            <span class="comments-panel__count"><?= count($comentarios) ?></span>
          </div>
          <span class="comments-panel__sub">Comunidade Sesc-Senac</span>
        </div>

        <div class="comments-panel__scroll">

          <?php if ($mensagem_comentario): ?>
            <div class="comments-alert comments-alert--ok" role="status">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
              <span><?= e($mensagem_comentario) ?></span>
            </div>
          <?php endif; ?>

          <?php if ($erro_comentario): ?>
            <div class="comments-alert comments-alert--err" role="alert">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
              <span><?= e($erro_comentario) ?></span>
            </div>
          <?php endif; ?>

          <!-- Formulário de comentário -->
          <form method="POST" action="#comentarios" class="comments-form" id="form-comentario">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="noticia_id" value="<?= $noticia['id'] ?>">

            <div>
              <label for="com-conteudo">Deixe seu comentário *</label>
              <textarea id="com-conteudo" name="conteudo" rows="3" required placeholder="Compartilhe sua opinião ou reflexão sobre esta matéria..."></textarea>
            </div>

            <div class="comments-form__row">
              <div>
                <label for="com-nome">Nome *</label>
                <input type="text" id="com-nome" name="nome_autor" required placeholder="Ex: Júlia Medeiros">
              </div>
              <div>
                <label for="com-turma">Turma / Série</label>
                <input type="text" id="com-turma" name="turma_autor" placeholder="Ex: 2º ano A">
              </div>
            </div>

            <div>
              <label for="com-email">E-mail institucional *</label>
              <input type="email" id="com-email" name="email_autor" required placeholder="aluno@sescsenac.edu.br">
            </div>

            <div class="comments-form__foot">
              <span class="comments-form__hint">Sujeito à moderação editorial.</span>
              <button type="submit" name="enviar_comentario" value="1" class="comments-form__submit" id="btn-enviar-comentario">
                Publicar
              </button>
            </div>
          </form>

          <!-- Lista de comentários -->
          <?php if (!empty($comentarios)): ?>
            <div class="comments-list">
              <?php foreach ($comentarios as $c):
                $iniCom = mb_strtoupper(mb_substr((string)$c['nome_autor'], 0, 1, 'UTF-8'), 'UTF-8');
              ?>
                <div class="comment-item">
                  <div class="comment-item__head">
                    <div class="comment-item__user">
                      <span class="comment-item__avatar" aria-hidden="true"><?= e($iniCom) ?></span>
                      <div>
                        <div class="comment-item__name"><?= e($c['nome_autor']) ?></div>
                        <?php if (!empty($c['turma_autor'])): ?>
                          <span class="comment-item__tag"><?= e($c['turma_autor']) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>
                    <time class="comment-item__date" datetime="<?= date('Y-m-d\TH:i', strtotime($c['criado_em'])) ?>">
                      <?= date('d/m/Y · H:i', strtotime($c['criado_em'])) ?>
                    </time>
                  </div>
                  <p class="comment-item__body"><?= nl2br(e($c['conteudo'])) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="comments-empty">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
              <p>Nenhum comentário ainda</p>
              <span>Seja o primeiro a compartilhar sua opinião sobre esta reportagem.</span>
            </div>
          <?php endif; ?>

        </div>
      </div>
    </aside>

  </div>
</main>

<script>
(function () {
  var form = document.getElementById('form-comentario');
  var btn  = document.getElementById('btn-enviar-comentario');
  if (form && btn) {
    form.addEventListener('submit', function () {
      var h = document.createElement('input');
      h.type = 'hidden';
      h.name = 'enviar_comentario';
      h.value = '1';
      form.appendChild(h);
      btn.disabled = true;
      btn.textContent = 'Enviando...';
    });
  }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>