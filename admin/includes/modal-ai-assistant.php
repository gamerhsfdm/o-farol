<?php
/**
 * O FAROL - Modal do Assistente Editorial com IA
 * Incluir antes de footer.php nas páginas que precisam do assistente.
 */
?>
<!-- MODAL: Assistente Editorial com IA -->
<div id="modal-ai-assistant" class="modal" role="dialog" aria-modal="true" aria-labelledby="ai-modal-titulo">
  <div class="modal__panel" style="max-width:820px;display:flex;flex-direction:column;max-height:92vh">

    <!-- Cabeçalho -->
    <div class="modal__head" style="background:linear-gradient(135deg,#0e3a4b 0%,#1a5f7a 100%);color:#fff;border-radius:var(--r,8px) var(--r,8px) 0 0;flex-shrink:0">
      <h3 class="modal__title" id="ai-modal-titulo" style="color:#fff;display:flex;align-items:center;gap:8px">
        <span style="font-size:20px">✨</span> Assistente Editorial com IA
      </h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar" style="color:rgba(255,255,255,.8)">
        <?= ui_icon('x') ?>
      </button>
    </div>

    <!-- Badge do tipo de conteúdo -->
    <div style="padding:12px 24px 0;flex-shrink:0">
      <span id="ai-tipo-badge" style="display:inline-flex;align-items:center;gap:5px;padding:4px 12px;background:rgba(14,58,75,.1);color:#0e3a4b;border-radius:20px;font-size:12px;font-weight:600;letter-spacing:.03em">
        ✨ Assistente Editorial
      </span>
    </div>

    <!-- Tabs Gerar / Aprimorar -->
    <div style="padding:0 24px;flex-shrink:0;margin-top:12px">
      <div class="ai-tabs">
        <button type="button" class="ai-tab-btn is-active" id="ai-tab-gerar">✦ Gerar conteúdo</button>
        <button type="button" class="ai-tab-btn" id="ai-tab-aprimorar">✎ Aprimorar texto</button>
      </div>
    </div>

    <!-- Corpo principal: dois painéis lado a lado -->
    <div style="display:flex;flex:1;min-height:0;overflow:hidden">

      <!-- Painel esquerdo: configuração -->
      <div style="width:320px;flex-shrink:0;border-right:1px solid var(--line,#e5e7eb);display:flex;flex-direction:column;overflow-y:auto">

        <!-- Painel GERAR -->
        <div id="ai-painel-gerar" style="padding:20px 20px 0">

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-select-tipo">Tipo de conteúdo</label>
            <select id="ai-select-tipo" class="select">
              <option value="titulo">Título do jornal</option>
              <option value="subtitulo">Subtítulo institucional</option>
              <option value="descricao">Descrição da edição</option>
              <option value="manchete">Manchete principal</option>
              <option value="chamada">Chamada de capa</option>
              <option value="keywords">Palavras-chave</option>
              <option value="resumo">Resumo editorial</option>
              <option value="apresentacao">Texto de apresentação</option>
              <option value="meta_desc">Meta description (SEO)</option>
              <option value="chapeu">Chapéu editorial</option>
              <option value="citacao">Citação em destaque</option>
              <option value="titulo_noticia">Título de reportagem</option>
              <option value="subtitulo_noticia">Subtítulo de reportagem</option>
              <option value="enquete_pergunta">Pergunta de enquete</option>
              <option value="enquete_descricao">Descrição de enquete</option>
            </select>
          </div>

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-select-estilo">Estilo editorial</label>
            <select id="ai-select-estilo" class="select">
              <option value="jornalistico">Jornalístico e profissional</option>
              <option value="informativo">Informativo e objetivo</option>
              <option value="criativo">Criativo e impactante</option>
              <option value="formal">Formal e institucional</option>
              <option value="popular">Popular e acessível</option>
              <option value="investigativo">Investigativo</option>
            </select>
          </div>

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-input-assunto">Assunto / Contexto *</label>
            <textarea id="ai-input-assunto" class="textarea" rows="3" placeholder="Descreva o assunto, tema ou contexto da edição…" data-placeholder="Descreva o assunto, tema ou contexto da edição…"></textarea>
            <span class="hint">Seja específico para melhores sugestões.</span>
          </div>

          <div class="field" style="margin-bottom:16px">
            <label class="label" for="ai-input-informacoes">Informações adicionais <small>(opcional)</small></label>
            <textarea id="ai-input-informacoes" class="textarea" rows="2" placeholder="Fatos, nomes, datas, destaques da edição…"></textarea>
          </div>

          <div style="padding-bottom:20px">
            <button type="button" id="ai-btn-gerar" class="btn btn--primary" style="width:100%">
              ✨ Gerar sugestões
            </button>
          </div>
        </div>

        <!-- Painel APRIMORAR -->
        <div id="ai-painel-aprimorar" style="padding:20px 20px 0;display:none">

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-select-tipo">Tipo de conteúdo</label>
            <select id="ai-select-tipo-apr" class="select">
              <option value="titulo">Título do jornal</option>
              <option value="subtitulo">Subtítulo institucional</option>
              <option value="descricao">Descrição</option>
              <option value="manchete">Manchete</option>
              <option value="chamada">Chamada de capa</option>
              <option value="meta_desc">Meta description</option>
              <option value="chapeu">Chapéu editorial</option>
              <option value="citacao">Citação em destaque</option>
              <option value="titulo_noticia">Título de reportagem</option>
              <option value="subtitulo_noticia">Subtítulo de reportagem</option>
              <option value="enquete_pergunta">Pergunta de enquete</option>
              <option value="enquete_descricao">Descrição de enquete</option>
            </select>
          </div>

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-acao-aprimoramento">O que deseja fazer?</label>
            <select id="ai-acao-aprimoramento" class="select">
              <option value="melhorar">Melhorar o texto</option>
              <option value="gramatica">Corrigir gramática e ortografia</option>
              <option value="profissional">Tornar mais profissional</option>
              <option value="atrativo">Tornar mais atrativo</option>
              <option value="encurtar">Encurtar o texto</option>
              <option value="objetivo">Criar versão mais objetiva</option>
              <option value="alternativas">Criar alternativas</option>
              <option value="descricao">Melhorar sem alterar sentido</option>
            </select>
          </div>

          <div class="field" style="margin-bottom:12px">
            <label class="label" for="ai-select-estilo-apr">Estilo editorial</label>
            <select id="ai-select-estilo-apr" class="select">
              <option value="jornalistico">Jornalístico e profissional</option>
              <option value="informativo">Informativo e objetivo</option>
              <option value="criativo">Criativo e impactante</option>
              <option value="formal">Formal e institucional</option>
              <option value="popular">Popular e acessível</option>
              <option value="investigativo">Investigativo</option>
            </select>
          </div>

          <div class="field" style="margin-bottom:16px">
            <label class="label" for="ai-texto-existente">Texto a aprimorar *</label>
            <textarea id="ai-texto-existente" class="textarea" rows="4" placeholder="Cole ou escreva o texto que deseja aprimorar…" data-placeholder="Cole ou escreva o texto que deseja aprimorar…"></textarea>
          </div>

          <div style="padding-bottom:20px">
            <button type="button" class="btn btn--primary" style="width:100%" onclick="window.aiAssistenteAprimorar()">
              ✨ Aprimorar texto
            </button>
          </div>
        </div>

        <!-- Aviso de boas práticas -->
        <div style="padding:0 20px 20px;margin-top:auto;flex-shrink:0">
          <div style="font-size:11.5px;color:var(--text-muted,#6b7280);line-height:1.6;padding:10px;background:var(--surface-2,#f9fafb);border-radius:var(--r-sm,6px);border:1px solid var(--line,#e5e7eb)">
            <strong>⚖️ Boas práticas:</strong> A IA não inventa fatos. Sempre revise o conteúdo antes de publicar. Você é o responsável editorial.
          </div>
        </div>
      </div>

      <!-- Painel direito: resultados -->
      <div id="ai-results-area" style="flex:1;overflow-y:auto;padding:20px">
        <div style="display:flex;flex-direction:column;align-items:center;gap:10px;padding:32px 20px;text-align:center;color:var(--text-muted,#6b7280)">
          <div style="font-size:36px;opacity:.4">✨</div>
          <p style="font-size:14px;line-height:1.6;max-width:280px">
            Configure o tipo de conteúdo e estilo, informe o contexto e clique em <strong>Gerar sugestões</strong>.
          </p>
        </div>
      </div>

    </div><!-- /corpo -->

    <!-- Rodapé -->
    <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 20px;border-top:1px solid var(--line,#e5e7eb);background:var(--surface-2,#f9fafb);flex-shrink:0;gap:12px;flex-wrap:wrap">
      <span style="font-size:11.5px;color:var(--text-muted,#6b7280);display:flex;align-items:center;gap:5px">
        <span style="font-size:14px">✨</span>
        Assistente Editorial — Jornal O Farol
      </span>
      <button type="button" class="btn btn--ghost btn--sm" data-modal-close>Fechar</button>
    </div>

  </div>
</div>

<script>
// Inicializa o modo aprimorar com select sincronizado
(function () {
  document.addEventListener('DOMContentLoaded', function () {
    var abaApr = document.getElementById('ai-tab-aprimorar');
    var selTipo = document.getElementById('ai-select-tipo');
    var selTipoApr = document.getElementById('ai-select-tipo-apr');
    var selEstiloApr = document.getElementById('ai-select-estilo-apr');
    var selAcao = document.getElementById('ai-acao-aprimoramento');
    var selectEstilo = document.getElementById('ai-select-estilo');

    // Botão aprimorar do painel
    var btnApr = document.querySelector('#ai-painel-aprimorar .btn--primary');
    if (btnApr) {
      btnApr.addEventListener('click', function () {
        // Sincroniza tipo e estilo do painel aprimorar para o estado
        if (selTipoApr && selTipo) selTipo.value = selTipoApr.value;
        if (selEstiloApr && selectEstilo) selectEstilo.value = selEstiloApr.value;
        window.aiAssistenteGerar();
      });
    }
  });

  // Expõe função de aprimorar (sobrescreve o gerar)
  window.aiAssistenteAprimorar = function () {
    var selTipo = document.getElementById('ai-select-tipo');
    var selTipoApr = document.getElementById('ai-select-tipo-apr');
    var selEstiloApr = document.getElementById('ai-select-estilo-apr');
    var selectEstilo = document.getElementById('ai-select-estilo');
    if (selTipoApr && selTipo) selTipo.value = selTipoApr.value;
    if (selEstiloApr && selectEstilo) selectEstilo.value = selEstiloApr.value;
    window.aiAssistenteGerar();
  };
})();
</script>
