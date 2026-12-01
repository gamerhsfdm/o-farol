# O FAROL — Jornal Escolar Sesc-Senac
## Sistema CMS Editorial Completo

Sistema completo de jornal escolar digital com portal público de credibilidade editorial e painel administrativo (CMS) desenvolvido sob medida em **PHP 8.2+**, **Tailwind CSS**, **JavaScript ES6+** e **MySQL/MariaDB**, pronto para o ambiente tradicional do **XAMPP**.

---

## 1. Instruções para Importação do Banco de Dados via phpMyAdmin

1. Abra o **XAMPP Control Panel** e inicie os serviços **Apache** e **MySQL**.
2. Abra seu navegador e acesse o phpMyAdmin: `http://localhost/phpmyadmin/`.
3. Clique em **Novo** (lado esquerdo) e crie um banco de dados com:
   - **Nome:** `o_farol`
   - **Agrupamento (Collation):** `utf8mb4_unicode_ci`
4. Com o banco `o_farol` selecionado, clique na aba **Importar** no menu superior.
5. Em **Arquivo para importar**, clique em **Escolher arquivo** e selecione o arquivo:
   `c:\xampp\htdocs\o-farol\database.sql`
6. Clique no botão **Executar** no final da página.
7. O banco será criado com todas as tabelas e a carga inicial idêntica à referência visual do jornal.

---

## 2. Acesso ao Painel Administrativo CMS

- **URL de Login:** `http://localhost/o-farol/admin/index.php`
- **Usuário inicial:** `admin@ofarol.sescsenac.edu.br` — a senha provisória está no próprio `database.sql` (hash) e **o painel obriga a troca no primeiro login**. Se esquecer a senha, use o script de linha de comando (não existe mais página web de reset):
  ```bash
  php cron/resetar-senha.php admin@ofarol.sescsenac.edu.br "NovaSenha123"
  ```
- **Arquivo `.env`:** copie `.env.example` para `.env` e preencha (chave do Gemini, `APP_DEBUG=false` em produção). O `.env` nunca deve ser enviado ao Git nem compartilhado.
- **Atualizando um projeto já em uso:** basta copiar os arquivos por cima e abrir o painel uma vez. A estrutura do banco é atualizada automaticamente (`includes/schema.php`). Quem preferir pode rodar manualmente `database/migrations/2026-11-29_seguranca_analytics_kanban_pautas_auditoria.sql`.

### Papéis e permissões

| Recurso | Colaborador | Editor | Editor-chefe | Admin |
|---|:-:|:-:|:-:|:-:|
| Criar matérias / editar **as próprias** (rascunho e revisão) | ✔ | ✔ | ✔ | ✔ |
| Ver e editar matérias de todos | — | ✔ | ✔ | ✔ |
| Enviar para revisão | ✔ | ✔ | ✔ | ✔ |
| Agendar / publicar / arquivar | — | ✔ | ✔ | ✔ |
| Aprovar matérias, excluir, categorias, página inicial | — | — | ✔ | ✔ |
| Autores, enquetes, pautas (gestão), comentários, edições, agendamento, audiência | — | ✔ | ✔ | ✔ |
| Ignorar o checklist de publicação (fica na auditoria) | — | — | ✔ | ✔ |
| Equipe, aprovação de cadastros, auditoria | — | — | ✔ | ✔ |
| Configurações, backup e saúde do sistema | — | — | — | ✔ |

Cadastro de novos membros (Configurações → *Acesso e fluxo editorial*): **aprovação pela coordenação** (padrão), **código de convite** ou **fechado**. Contas novas sempre entram como colaborador.

### Agendador e backups (recomendado no servidor)

```cron
* * * * *  php /caminho/o-farol/cron/publicar-agendadas.php     # publica matérias agendadas
0 3 * * *  php /caminho/o-farol/cron/backup.php                 # backup diário do banco
0 4 * * 0  php /caminho/o-farol/cron/backup.php completo        # domingo: banco + uploads
```
Sem o cron, as matérias agendadas ainda são publicadas quando alguém abre a página inicial. Acionar pela web é opcional e exige `CRON_SECRET` no `.env`.

---

## 3. Funcionalidades Implementadas

### 3.1. Frontend Editorial Fiel à Referência
- **Topo Institucional:** Edição Nº 18, data e selo de parceria institucional Sesc-Senac.
- **Cabeçalho Clássico:** Ilustração SVG do Farol, tipografia serifada de alto impacto e barra de navegação com categorias dinâmicas do banco de dados.
- **Manchete Principal (Hero):** Tag vermelha editorial, citação em destaque (*blockquote*), assinatura de múltiplos autores discentes, professor orientador e fotografia com legenda e créditos.
- **Ciência & Prática Técnica:** Card com foco em projetos integradores de robótica e eletrônica.
- **Jogos Escolares Interclasses:** Cobertura esportiva integrada a quadro dinâmico de resultados e chaveamentos.
- **Cultura & Empreendedorismo:** Divulgação em grade de eventos, oficinas e feiras.
- **Coluna de Opinião:** Artigo discente assinado com avatar e identificação de turma.
- **Flagrantes da Semana:** Galeria fotográfica escolar ("Campus em Foco").
- **Sidebar Dinâmica:**
  - *Clube do Livro (Obra do Mês):* Capa, resenha, próxima leitura e inscrições.
  - *Processos Seletivos:* Editais, bolsas e prazos com botão para download de calendário.
  - *Voz do Aluno (Enquete Interativa):* Votação assíncrona com prevenção de voto duplicado (hash de IP + UserAgent) e cálculo percentual dinâmico.
- **Faixa de Envio de Pautas:** Canal com formulário real para envio de matérias pelos estudantes.
- **Rodapé Institucional em 4 Colunas:** Corpo Editorial Discente, Orientação Pedagógica, Links Oficiais e Sede da Redação.

### 3.2. Painel Administrativo CMS (`/admin`) & Novo Fluxo Editorial
- **Editor Visual WYSIWYG Nativo:** Editor rápido e leve em `contenteditable`, sem dependências pesadas, com atalhos de teclado (Ctrl+B, Ctrl+I, Ctrl+K, Ctrl+S, Ctrl+P), contadores de palavras e caracteres, cálculo de tempo de leitura e filtro de cola Word/Docs.
- **Live Preview em Tempo Real:** Pré-visualização com 3 visões (Página da matéria, Card da capa e Card da editoria) e seletor de viewport (Desktop, Tablet e Celular) com sincronização e debounce.
- **Sanitização Rigorosa:** Allowlist estrita de tags e atributos HTML via `DOMDocument` (`sanitize_html_content`) tanto no painel quanto no portal público.
- **Controle de Posição na Capa:** Seleção de posições no Hero e seções com verificação de ocupação e detecção de matéria substituída.
- **SEO & Google Snippet:** Edição de `meta_description` com contador de 155 caracteres, `meta_keywords`, verificação de slug em tempo real e preview visual do snippet do Google.
- **Múltiplos Autores & Edição:** Suporte completo à tabela pivô `noticia_autores` (N:N) e vínculo a edições do jornal.
- **Fluxo Editorial & Bloqueio Simultâneo:** Transições completas de status (`rascunho`, `revisao`, `aprovado`, `agendado`, `publicado`, `arquivado`), autosave de 30s com beacon de heartbeat contra edições simultâneas e notas editoriais internas para diálogo orientador-aluno.
- **Histórico & Diff Visual:** Auditoria de alterações e comparação visual palavra por palavra (*diff* com inserções e deleções destacadas) e restauração em 1 clique.
- **Listagem Otimizada de Notícias:** Miniaturas de capa, badges de pendências editoriais, ações em lote (publicar, enviar para revisão, arquivar, excluir), ordenação rápida, paginação e ação de duplicar notícia como novo rascunho.
- **Publicação Automática de Agendadas:** Script CLI/cron (`cron/publicar-agendadas.php`) e rotina de fallback leve na capa do portal.
- **Galeria de Imagens com Lightbox & Compartilhamento Social:** Modal lightbox nativo na matéria e na capa, botões diretos para WhatsApp, X (Twitter), cópia de link e estilo de impressão limpa / exportação para PDF (`@media print`).

### 3.3. Novidades da versão 5 (painel)

- **Segurança:** matriz de permissões por papel aplicada em todas as páginas e APIs; cadastro com aprovação/convite; bloqueio de conta após 5 tentativas inválidas e limite por IP; sessão renovada no login, expiração por inatividade e revalidação da conta; política de senha (8+ caracteres com letras e números); proteção do último administrador; upload de imagens validado pelo tipo real; erros técnicos só no log do servidor; pastas internas e `uploads/` protegidas no `.htaccess`.
- **Audiência (`Audiência`):** visualizações **únicas** (1 leitor por matéria por dia), sem robôs nem equipe logada; origem (WhatsApp, Instagram, buscadores…), dispositivo, matérias e categorias mais lidas, termos mais buscados e buscas sem resultado. Guarda apenas um hash do visitante, nunca o IP.
- **Quadro editorial (Kanban):** cartões por etapa com arrastar-e-soltar (ou seletor no celular), filtros por autor e categoria, selo do checklist e aviso de notas em aberto.
- **Checklist de publicação:** itens obrigatórios (título, texto, categoria, autor, orientador, crédito da capa, notas resolvidas) bloqueiam aprovar/agendar/publicar no editor, no Kanban, em lote e no agendamento; itens recomendados apenas avisam. A chefia pode ignorar com registro na auditoria; o bloqueio pode ser desligado em Configurações.
- **Pautas como mini-CRM:** funil nova → em análise → atribuída → em produção → publicada, com responsável, prazo, prioridade e orientações; colaboradores veem só as pautas atribuídas a eles; prazos vencidos aparecem nas notificações; a pauta vira rascunho já no nome do responsável.
- **Auditoria:** linha do tempo filtrável (usuário, ação, IP, período, texto), atalho de eventos de segurança, paginação e exportação CSV.
- **Backup e saúde:** dump SQL em PHP puro (`.sql.gz`) ou backup completo com uploads (`.zip`), retenção configurável, download protegido e painel de saúde (PHP, extensões, disco, cron, HTTPS, backup).


<<<<<<< HEAD
### 3.4. Gestão do conteúdo e qualidade editorial

**Gestão do conteúdo do portal**
- **Telas novas** (grupo *Portal* no menu): Jogos escolares, Clube do Livro, Processos seletivos e Flagrantes da semana, com cadastro, edição, ordem, visibilidade, upload de imagem ou escolha na biblioteca e auditoria. Tudo é lido pela capa sem alterar o site.
- **Editor visual da capa** (*Página Inicial*): arraste os blocos (manchete, destaques, últimas, editorias, opinião, campus) para mudar a ordem; vale ao publicar.
- **Biblioteca de mídia**: mostra onde cada imagem é usada, filtra imagens **sem uso** e **sem texto alternativo**, converte JPG/PNG para **WebP** (atualiza os links em todo o site e só mantém se o arquivo ficar menor) e exclui imagens sem uso com segurança.
- **Montar edição**: escolha e ordene as matérias de cada edição (inclusive "todas do mês"), marque a edição atual e abra a **versão para impressão/PDF** (capa, sumário e matérias com correções; use *Imprimir → Salvar como PDF*).

**Qualidade editorial** (dentro do editor de matérias)
- **Revisão por regras do jornal** (offline): palavras repetidas, pontuação, espaços, gerundismo, expressões problemáticas, frases e parágrafos longos, glossário próprio e nível de leitura (Flesch adaptado).
- **Revisão com IA**: usa o **manual de redação** e o glossário (Configurações → Manual de redação). Sugestões "inventadas" (trecho que não existe no texto) são descartadas, e nada é alterado automaticamente.
- **Acessibilidade ao vivo**: imagens sem alt, hierarquia de títulos, links vagos e tabelas sem cabeçalho; entram no checklist como itens recomendados.
- **Originalidade**: compara o texto com as matérias do próprio jornal (trechos repetidos). Não consulta a internet e não detecta texto gerado por IA, porque esses detectores não são confiáveis.
- **Banco de fontes** (menu *Gerenciamento*): cadastro reaproveitável de entrevistados com histórico de uso, aviso para menores de idade e contatos restritos por papel (LGPD). Vincule as fontes dentro de cada matéria.
- **Correções e atualizações públicas**: matérias publicadas recebem registros datados que aparecem para o leitor no topo do texto.

=======
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
---

## 4. Compilação do Tailwind CSS (Opcional)

Se desejar alterar classes e recompilar o arquivo CSS principal:
```bash
npm install
npm run build:css
```
O arquivo CSS pronto para produção já está compilado e disponível em `assets/css/main.css`.
