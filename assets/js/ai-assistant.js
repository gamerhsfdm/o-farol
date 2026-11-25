/**
 * O FAROL - Assistente Editorial com IA
 * Lógica frontend: modal, chamada à API, renderização de sugestões
 */
(function () {
  'use strict';

  var BASE_URL = window.FAROL_BASE_URL || '';
  var CSRF = function () { return document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').content : (window.FAROL_CSRF || ''); };

  // ---- Estado global do assistente ----
  var state = {
    tipoConteudo: '',
    campoAlvo: null,          // elemento input/textarea que receberá o valor
    rotuloCampo: '',
    modoAtual: 'gerar',       // 'gerar' | 'aprimorar'
    sugestoes: [],
    carregando: false,
  };

  // ---- Referências do DOM ----
  var modal, modalResultados, modalTipoBadge;
  var inputAssunto, inputInformacoes, selectEstilo, selectTipoConteudo;
  var abaGerar, abaAprimorar;
  var inputTextoExistente, selectAcaoAprimoramento;

  // ---- Inicialização ----
  document.addEventListener('DOMContentLoaded', function () {
    modal             = document.getElementById('modal-ai-assistant');
    modalResultados   = document.getElementById('ai-results-area');
    modalTipoBadge    = document.getElementById('ai-tipo-badge');
    inputAssunto      = document.getElementById('ai-input-assunto');
    inputInformacoes  = document.getElementById('ai-input-informacoes');
    selectEstilo      = document.getElementById('ai-select-estilo');
    selectTipoConteudo = document.getElementById('ai-select-tipo');
    abaGerar          = document.getElementById('ai-tab-gerar');
    abaAprimorar      = document.getElementById('ai-tab-aprimorar');
    inputTextoExistente     = document.getElementById('ai-texto-existente');
    selectAcaoAprimoramento = document.getElementById('ai-acao-aprimoramento');

    if (!modal) return;

    // Escuta o botão Gerar
    var btnGerar = document.getElementById('ai-btn-gerar');
    if (btnGerar) btnGerar.addEventListener('click', function () { executarAssistente(); });

    // Escuta o botão Gerar Novamente
    var btnNovamente = document.getElementById('ai-btn-novamente');
    if (btnNovamente) btnNovamente.addEventListener('click', function () { executarAssistente(); });

    // Enter no campo assunto dispara geração
    if (inputAssunto) {
      inputAssunto.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); executarAssistente(); }
      });
    }

    // Troca de abas
    if (abaGerar)     abaGerar.addEventListener('click',     function () { setModo('gerar'); });
    if (abaAprimorar) abaAprimorar.addEventListener('click', function () { setModo('aprimorar'); });
  });

  // ---- Abre o modal ----
  window.abrirAssistenteIA = function (tipoConteudo, campoAlvoId, rotuloCampo, textoAtual) {
    if (!modal) return;

    state.tipoConteudo = tipoConteudo || 'titulo';
    state.campoAlvo    = campoAlvoId ? document.getElementById(campoAlvoId) : null;
    state.rotuloCampo  = rotuloCampo || 'conteúdo';
    state.sugestoes    = [];

    // Popula o badge do tipo
    if (modalTipoBadge) {
      var rotulos = {
        'titulo':          'Título do jornal',
        'subtitulo':       'Subtítulo institucional',
        'descricao':       'Descrição',
        'manchete':        'Manchete principal',
        'chamada':         'Chamada de capa',
        'keywords':        'Palavras-chave',
        'resumo':          'Resumo editorial',
        'apresentacao':    'Texto de apresentação',
        'meta_desc':       'Meta description (SEO)',
        'chapeu':          'Chapéu editorial',
        'citacao':         'Citação em destaque',
        'titulo_noticia':  'Título da reportagem',
        'subtitulo_noticia': 'Subtítulo da reportagem',
        'enquete_pergunta':  'Pergunta da enquete',
        'enquete_descricao': 'Descrição da enquete',
      };
      modalTipoBadge.textContent = '✨ ' + (rotulos[tipoConteudo] || rotuloCampo);
    }

    // Pré-seleciona o tipo no select
    if (selectTipoConteudo) {
      for (var i = 0; i < selectTipoConteudo.options.length; i++) {
        if (selectTipoConteudo.options[i].value === tipoConteudo) {
          selectTipoConteudo.selectedIndex = i;
          break;
        }
      }
    }

    // Pré-preenche texto existente para aprimoramento
    if (inputTextoExistente && textoAtual) {
      inputTextoExistente.value = textoAtual;
    }

    // Reseta para modo gerar
    setModo('gerar');

    // Reseta área de resultados
    mostrarEstadoInicial();

    // Abre o modal via sistema global
    if (window.farolModal) window.farolModal.open('modal-ai-assistant');

    // Foca no campo assunto
    setTimeout(function () {
      if (inputAssunto) inputAssunto.focus();
    }, 80);
  };

  // ---- Troca de modo (Gerar / Aprimorar) ----
  function setModo(modo) {
    state.modoAtual = modo;
    var painelGerar     = document.getElementById('ai-painel-gerar');
    var painelAprimorar = document.getElementById('ai-painel-aprimorar');

    if (abaGerar)     abaGerar.classList.toggle('is-active', modo === 'gerar');
    if (abaAprimorar) abaAprimorar.classList.toggle('is-active', modo === 'aprimorar');
    if (painelGerar)     painelGerar.style.display     = modo === 'gerar'     ? '' : 'none';
    if (painelAprimorar) painelAprimorar.style.display = modo === 'aprimorar' ? '' : 'none';

    mostrarEstadoInicial();
  }

  // ---- Coleta o contexto do jornal do formulário da página ----
  function coletarContextoJornal() {
    return {
      nome_jornal:  val('cfg-site_nome') || val('ed-titulo') || 'O Farol',
      publico_alvo: 'estudantes e comunidade escolar',
      cidade:       val('cfg-sede_redacao') || '',
      tema_edicao:  val('ed-titulo') || val('campo-categoria') || '',
    };
  }

  function val(id) {
    var el = document.getElementById(id);
    if (!el) return '';
    return (el.value || el.textContent || '').trim();
  }

  // ---- Executa a chamada à API ----
  function executarAssistente() {
    if (state.carregando) return;

    var ctx = coletarContextoJornal();
    var payload = {
      csrf_token:    getCsrf(),
      tipo_conteudo: selectTipoConteudo ? selectTipoConteudo.value : state.tipoConteudo,
      estilo:        selectEstilo ? selectEstilo.value : 'jornalistico',
      nome_jornal:   ctx.nome_jornal,
      publico_alvo:  ctx.publico_alvo,
      cidade:        ctx.cidade,
      tema_edicao:   ctx.tema_edicao,
      modo:          state.modoAtual,
    };

    if (state.modoAtual === 'gerar') {
      payload.assunto      = inputAssunto      ? inputAssunto.value.trim()      : '';
      payload.informacoes  = inputInformacoes  ? inputInformacoes.value.trim()  : '';
      if (!payload.assunto) {
        alertarCampo(inputAssunto, 'Informe o assunto ou contexto para a geração.');
        return;
      }
    } else {
      payload.texto_existente     = inputTextoExistente        ? inputTextoExistente.value.trim()        : '';
      payload.acao_aprimoramento  = selectAcaoAprimoramento    ? selectAcaoAprimoramento.value           : 'melhorar';
      if (!payload.texto_existente) {
        alertarCampo(inputTextoExistente, 'Cole o texto que deseja aprimorar.');
        return;
      }
    }

    state.carregando = true;
    mostrarCarregando();

    fetch(BASE_URL + '/admin/api-ai-assistant.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(payload),
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      state.carregando = false;
      if (data.erro) {
        mostrarErro(data.erro, data.ajuda);
      } else if (data.sugestoes && data.sugestoes.length > 0) {
        state.sugestoes = data.sugestoes;
        renderizarSugestoes(data.sugestoes);
      } else {
        mostrarErro('Nenhuma sugestão foi retornada. Tente novamente com mais contexto.');
      }
    })
    .catch(function (err) {
      state.carregando = false;
      mostrarErro('Erro de conexão. Verifique sua internet e tente novamente.');
    });
  }

  // ---- Renderiza os cards de sugestão ----
  function renderizarSugestoes(sugestoes) {
    if (!modalResultados) return;
    var html = '<div class="ai-suggestions">';

    sugestoes.forEach(function (s, i) {
      var idCard = 'ai-card-' + i;
      var textoEsc = escHTML(s.texto);
      var explEsc  = s.explicacao ? escHTML(s.explicacao) : '';

      html += '<div class="ai-suggestion-card" id="' + idCard + '">';
      html += '  <div class="ai-suggestion-card__header">';
      html += '    <span class="ai-suggestion-card__num">Sugestão ' + (i + 1) + '</span>';
      html += '  </div>';
      html += '  <div class="ai-suggestion-card__body">';
      html += '    <p class="ai-suggestion-card__text">' + textoEsc + '</p>';
      if (explEsc) {
        html += '  <p class="ai-suggestion-card__explain">' + explEsc + '</p>';
      }
      html += '    <div class="ai-suggestion-card__actions">';
      html += '      <button type="button" class="ai-btn-usar" onclick="usarSugestaoAI(' + i + ')" data-idx="' + i + '">✓ Usar esta sugestão</button>';
      html += '      <button type="button" class="ai-btn-copy" onclick="copiarSugestaoAI(' + i + ')" data-idx="' + i + '">⎘ Copiar</button>';
      html += '    </div>';
      html += '  </div>';
      html += '</div>';
    });

    html += '</div>';

    // Botão Gerar Novamente
    html += '<div style="margin-top:16px;text-align:center">';
    html += '  <button type="button" id="ai-btn-novamente" class="btn btn--sm" onclick="window.aiAssistenteGerar()">';
    html += '    ↻ Gerar outras sugestões';
    html += '  </button>';
    html += '</div>';

    // Aviso jornalístico
    html += '<div class="ai-journalism-notice" style="margin-top:14px">';
    html += '  <span>⚠️</span>';
    html += '  <span>Revise sempre as sugestões antes de usar. A IA não inventa fatos, mas você é o responsável editorial pelo conteúdo publicado.</span>';
    html += '</div>';

    modalResultados.innerHTML = html;

    // Reanexa listener do botão novamente
    var btnNov = document.getElementById('ai-btn-novamente');
    if (btnNov) btnNov.addEventListener('click', function () { executarAssistente(); });
  }

  // ---- Usar sugestão: preenche o campo alvo ----
  window.usarSugestaoAI = function (idx) {
    var s = state.sugestoes[idx];
    if (!s) return;

    if (state.campoAlvo) {
      state.campoAlvo.value = s.texto;
      // Dispara evento de input para atualizar contadores e previews
      state.campoAlvo.dispatchEvent(new Event('input', { bubbles: true }));
      state.campoAlvo.dispatchEvent(new Event('change', { bubbles: true }));

      // Marca card como usado
      document.querySelectorAll('.ai-btn-usar').forEach(function (b) {
        b.classList.remove('is-used');
        b.textContent = '✓ Usar esta sugestão';
      });
      var card = document.getElementById('ai-card-' + idx);
      if (card) {
        card.classList.add('is-selected');
        var btn = card.querySelector('.ai-btn-usar');
        if (btn) { btn.classList.add('is-used'); btn.textContent = '✔ Aplicado!'; }
      }

      // Fecha o modal após pequeno delay
      setTimeout(function () {
        if (window.farolModal) window.farolModal.close('modal-ai-assistant');
        if (window.farolToast) window.farolToast('✨ Sugestão aplicada ao campo!');
      }, 500);
    } else {
      // Sem campo alvo: apenas copia
      copiarTexto(s.texto, function () {
        if (window.farolToast) window.farolToast('✨ Texto copiado para a área de transferência!');
      });
    }
  };

  // ---- Copiar sugestão ----
  window.copiarSugestaoAI = function (idx) {
    var s = state.sugestoes[idx];
    if (!s) return;
    copiarTexto(s.texto, function () {
      var btns = document.querySelectorAll('[data-idx="' + idx + '"].ai-btn-copy');
      btns.forEach(function (b) {
        b.classList.add('is-copied');
        b.textContent = '✔ Copiado!';
        setTimeout(function () {
          b.classList.remove('is-copied');
          b.textContent = '⎘ Copiar';
        }, 2000);
      });
      if (window.farolToast) window.farolToast('Texto copiado!');
    });
  };

  // Expõe função para o botão novamente (re-anexa após re-render)
  window.aiAssistenteGerar = function () { executarAssistente(); };

  // ---- Estados da área de resultados ----
  function mostrarEstadoInicial() {
    if (!modalResultados) return;
    modalResultados.innerHTML =
      '<div class="ai-empty-state">' +
      '  <div class="ai-empty-state__icon">✨</div>' +
      '  <p class="ai-empty-state__text">Preencha os campos ao lado e clique em <strong>Gerar sugestões</strong> para o assistente criar opções de conteúdo para você.</p>' +
      '</div>';
  }

  function mostrarCarregando() {
    if (!modalResultados) return;
    modalResultados.innerHTML =
      '<div class="ai-loading">' +
      '  <div class="ai-loading__spinner"></div>' +
      '  <div class="ai-loading__text">Gerando sugestões editoriais<span class="ai-loading__dots"></span></div>' +
      '  <div style="font-size:12px;color:var(--text-muted)">O assistente está analisando o contexto e criando opções criativas</div>' +
      '</div>';
  }

  function mostrarErro(mensagem, ajuda) {
    if (!modalResultados) return;
    var htmlAjuda = ajuda ? '<p style="font-size:12px;margin-top:8px;color:#6b7280">' + escHTML(ajuda) + '</p>' : '';
    modalResultados.innerHTML =
      '<div class="ai-error">' +
      '  <div class="ai-error__icon">⚠️</div>' +
      '  <div class="ai-error__title">Não foi possível gerar sugestões</div>' +
      '  <p class="ai-error__msg">' + escHTML(mensagem) + '</p>' +
      htmlAjuda +
      '  <button type="button" class="btn btn--sm" onclick="window.aiAssistenteGerar()">↻ Tentar novamente</button>' +
      '</div>';
  }

  // ---- Utilitários ----
  function escHTML(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function copiarTexto(texto, callback) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(texto).then(callback, function () {
        window.prompt('Copie o texto:', texto);
      });
    } else {
      window.prompt('Copie o texto:', texto);
      if (callback) callback();
    }
  }

  function getCsrf() {
    // Tenta obter de meta tag, depois de variável global, depois do primeiro hidden input csrf
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) return meta.content;
    if (window.FAROL_CSRF) return window.FAROL_CSRF;
    var inp = document.querySelector('input[name="csrf_token"]');
    return inp ? inp.value : '';
  }

  function alertarCampo(el, msg) {
    if (!el) return;
    el.focus();
    el.style.border = '2px solid #ef4444';
    el.setAttribute('placeholder', msg);
    setTimeout(function () {
      el.style.border = '';
      el.setAttribute('placeholder', el.getAttribute('data-placeholder') || '');
    }, 2500);
    if (window.farolToast) window.farolToast('⚠️ ' + msg);
  }

})();
