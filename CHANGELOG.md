# Changelog

All notable changes to **ML Gallery Pro** are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres
to [Semantic Versioning](https://semver.org/).

The WordPress.org changelog (used by the WP admin updater) lives in
[`ml-gallery-pro/readme.txt`](./ml-gallery-pro/readme.txt) and stays in lockstep
with this file.

---

## 0.38.9

- Contraste e legibilidade: texto de botoes, abas, listas, campos, foco e avisos sempre legivel (paleta ML).

## 0.38.8

- Contraste e legibilidade: texto de botoes, abas, listas, campos, foco e avisos sempre legivel (paleta ML).

## 0.38.7

- Avisos na tela (toasts) legiveis: sucesso em verde, erro em vermelho, texto com contraste.

## [0.38.6] - 2026-12-25

### Fixed
- Listas suspensas legíveis no fundo escuro (painel e busca por selfie).

## [0.38.5] - 2026-12-25

- Melhoria de segurança no e-mail de nova senha e na saída da conta.
- Link de nova senha vencido agora mostra um aviso claro.

## [0.38.4] - 2026-12-25

### Fixed
- No celular, o formulário de Adicionar imagens passa a usar a largura inteira da tela.

## [0.38.3] - 2026-12-25

### Fixed
- Telas Adicionar imagens e Auditoria sem rolagem lateral no celular.

## [0.38.2] - 2026-12-25

- Melhoria de segurança na entrada e saída da área do assinante.
- Corrigido: ações do assinante não travam por licença.

## [0.38.1] - 2026-12-24

- Painel: resumo montado só para as 5 galerias e os 5 álbuns que aparecem (antes, para todos); aviso "Carregando".
- Logo sem quebra de linha entre 783 e 1180 px.
- Situação dos itens recentes em português.

## [0.38.0] - 2026-12-24

- Painel na paleta oficial (um ponto único de cores em `admin.css`), logo em duas linhas em todas as telas, contraste mínimo de 4,5:1.
- Cores de fábrica na paleta; sites existentes gravam as cores atuais em `mlgp_site_colors` na atualização e não mudam de aparência.
- Apagar tudo exige a palavra APAGAR e uma cópia das tabelas conferida há menos de 10 minutos (conferido no servidor).
- 600 textos corrigidos (acentos e termos em inglês).
- `includes/ml-comum` (licença 4.0.0 e atualizador 1.0.0) no lugar das cópias próprias.
- `includes/api.php`: porta oficial de leitura. Um só lugar define "publicado" (`Installer::published_sql()`).
- Pacote `ml-gallery-pro-vX.Y.Z.zip`, com `icon-128x128.png` e `icon-256x256.png`; sem arquivos internos.
- PHP mínimo 8.1.

## [0.37.5] - 2026-12-24

- Melhorias de segurança.

## [0.37.4] - 2026-12-24

- Novo: reposição de fotos sumidas (Auditoria), pela tela e pelo MCP (`restore_open`, `restore_close` em `mlgp/v1/audit`; envio em `mlgp/v1/restore`). Autorização pela assinatura SHA-256 de cada foto aprovada pelo administrador, sem chave.

## [0.37.3] - 2026-12-24

- Corrigido (crítico): busca por selfie lenta em acervo grande (índice na memória do serviço, resposta montada só com as fotos achadas, busca acompanhada pela página em vez de um pedido longo). Mesmo resultado.
- Serviço de busca: prepara o índice antes, troca de versão sem parar, volta sozinho se cair, respeita a memória livre do servidor.
- Painel: barra só com as fotos que existem; "sem arquivo no servidor" em linha própria.

## [0.37.2] - 2026-12-24

- Corrigido (crítico): os ganchos `wp_mail_failed` e `mlgp_resend_activation` apontavam para funções retiradas na 0.35.10. E-mail recusado pelo servidor derrubava a página de qualquer formulário.

## [0.37.1] - 2026-12-24

### Alterado
- Auditoria: a conversao para WebP inclui a versao grande e a media (large/medium), com o mesmo registro de desfazer.
- Motor facial: foto que so mudou de extensao aproveita a leitura ja feita (troca o nome no indice; so com a leitura pelo nome ligada por um clique).

### Corrigido
- Tela Auditoria: botoes com `hidden` apareciam por causa do estilo `.button` do WordPress; textos com acento.

## [0.37.0] - 2026-12-24

### Novo
- Tela ML Gallery Pro > Auditoria (includes/Audit/Audit.php): confere cada item do banco com o arquivo real e separa nome certo, so mudou a extensao, maiuscula/minuscula ou nome codificado, arquivo em outra pasta, sumida de vez e arquivo no disco sem registro. Os totais fecham com o numero de itens do banco.
- Correcao com simulacao, teste em um album, lotes e desfazer. So troca o nome do arquivo no cadastro (ordem, legenda, tags, capa e album intocados; nada e apagado). Exige copia conferida das tabelas, feita pela tela.
- Conversao de fotos e miniaturas JPG/PNG para WebP na qualidade configurada no plugin; o WebP so entra no cadastro depois de abrir com o mesmo tamanho. O original nao e apagado.
- Lista de fotos sumidas por album (CSV) e porta REST `mlgp/v1/audit` com as mesmas operacoes (para o MCP).

### Corrigido
- Reconhecimento facial acha a foto pelo nome quando a extensao mudou (Faces::resolve_file) e o resultado da busca casa o indice tambem pelo nome sem extensao, sem repetir a foto.
- Painel do reconhecimento facial nao mostra 100% com foto sem leitura: mostra lidas, falhas, motivo e o indice em uso (albuns e ultima importacao do computador).
- Tela Licenca mostra a data da ultima conferencia e ate quando a prova de 7 dias vale (antes last_sync saia sempre 0).
- Auditoria: cria a miniatura das fotos que existem e estao sem miniatura ou com ela quebrada (reaproveita a que ja estiver na pasta thumbs).
- Nada roda sozinho ao atualizar: a leitura facial pelo nome so liga depois de um clique em indexar ou em corrigir.
- Auditoria: registro repetido da mesma foto (o .webp de mesmo nome ja e de outro item do album) vira classe propria e nao e corrigido sozinho.

## [0.36.0] - 2026-12-23

### Novo
- O reconhecimento facial virou o plugin ML Facial Pro, instalado por um botao em ML Gallery Pro > Reconhecimento facial (exige a licenca paga; o teste gratis nao libera).
- O modulo antigo so carrega em site que ja o usava e cede o lugar quando o ML Facial Pro e ativado, sem perder leitura das fotos nem cadastros.

## [0.35.23] - 2026-12-23

### Corrigido
- (critico) Reconhecimento facial não abria as fotos de álbuns antigos (caminho relativo no banco) e as marcava como prontas. Agora o caminho sai completo e essas fotos são lidas de novo.
- Foto encontrada só por file_path/file_url era indexada mas sumia do resultado: a regra do arquivo agora é uma só.
- A lista de fotos é refeita ao salvar também em servidor sem proc_open.

## [0.35.22] - 2026-12-23

### Corrigido
- Tela de login - ícones de mostrar senha e de ajuda apareciam como quadradinho vazio; campo de senha com fonte diferente; caixa "Lembrar-me" azul; rótulos e botão colados; logo pequena; ajuda em inglês.

## [0.35.21] - 2026-12-17

### Corrigido
- Reconhecimento facial e cadastro de assinantes nunca travam por licenca. A licenca so trava criar/editar galerias, albuns e enviar fotos. Substitui a carencia de 30 dias da 0.35.20.

## [0.35.20] - 2026-12-17

### Corrigido
- Licenca: "Conferir agora" aparece tambem com a licenca travada.
- Reconhecimento facial e assinantes seguem funcionando por ate 30 dias quando o comprovante de uma licenca comprada vence e a renovacao falha.
- Licenca: falha da renovacao diaria (inclusive sem conexao) fica gravada e visivel na tela de licenca.
- Inclui as correcoes criticas das versoes 0.35.18 e 0.35.19, ainda nao publicadas.

## [0.35.19] - 2026-12-14

### Corrigido
- Critico: galeria ou album salvo sem status informado virava Rascunho e saia do indice facial e do site. Agora mantem o status atual, ou Publicado para novo.

## [0.35.18] - 2026-12-14

### Corrigido
- Critico: fotos com erro na leitura de rostos eram marcadas como concluidas e nunca mais tentadas. Agora ficam pendentes e sao reprocessadas na proxima rodada.
- Fotos cadastradas so com caminho local (file_path) eram descartadas do indice sem aviso. Agora entram na indexacao.

## [0.35.17] - 2026-12-14

### Corrigido
- Reconhecimento facial: "Rostos encontrados" mostrava 0 numa rodada que nao processava fotos novas. Agora o contador soma os rostos ja guardados no indice.

## [0.35.16] - 2026-12-14

### Adicionado
- Reconhecimento facial: diagnostico da indexacao na tela: fotos sem leitura, fotos sem rosto, itens sem arquivo no disco e itens em galerias excluidas, com o total cadastrado no banco.

### Corrigido
- Fotos que o OpenCV nao abre eram descartadas sem aviso; agora sao contadas.

## [0.35.15] - 2026-12-14

### Corrigido
- Seguranca: o motor de reconhecimento facial (`engine/mlgp_faces.py`) deixou de ficar na pasta publica do plugin. O codigo agora vive em `engine/mlgp_faces.php` (guarda que encerra a requisicao HTTP) e e copiado para a pasta de dados ao usar o motor (`bin/mlgp_faces.py`). Os scripts `runner.sh` e `setup.sh` continuam em `engine/` porque o agendamento do servidor aponta para eles.

## [0.35.14] - 2026-12-14

### Adicionado
- Reconhecimento facial: a pagina mostra a versao do plugin no cabecalho.
- Indexacao: progresso real. `engine/mlgp_faces.py` conta o total de fotos antes de comecar e grava a cada foto (no maximo 1 s), com fotos feitas, percentual, album atual de N, velocidade e tempo restante. Pausa e carga alta ficam fora da conta de velocidade. `assets/js/faces-admin.js` atualiza a tela a cada 2 s durante a indexacao.

## [0.35.13] - 2026-12-14

### Corrigido
- Busca por rosto: o limite de 400 fotos era global e ordenado por semelhanca, o que cortava os albuns antigos (scores menores). Agora o limite e por album (`engine/mlgp_faces.py`, `search_core`) e `build_results` nao corta mais em 60 albuns (`includes/Faces/Faces.php`).

### Adicionado
- Busca por rosto: cada album mostra a data (publicacao ou criacao). Os albuns saem do mais novo para o mais antigo, com filtro "Ordem dos albuns" para a ordem inversa (`assets/js/faces-frontend.js`). Albuns sem data vao para o fim.

## [0.35.12] - 2026-12-14

### Corrigido
- Busca por rosto: albuns antigos com fotos da biblioteca de midia (anexos, sem caminho em disco) saiam do indice. `write_manifest()` usava `MIN(large_path)`/`MIN(large_url)` por galeria, que viravam vazios, e descartava a galeria inteira (`includes/Faces/Faces.php`). Agora o manifesto lista cada foto visivel (arquivo local ou original do anexo) e o motor indexa essa lista (`engine/mlgp_faces.py`, `_cmd_index`). A busca resolve as URLs dos anexos (`build_results`).

## [0.35.11] - 2026-12-13

### Corrigido
- Albuns: o botao x da estrutura do album nao removia o primeiro item (indice 0 virava -1 em `removeAlbumItem`).

## [0.35.10] - 2026-12-10

### Alterado
- Cadastro pelo pop-up pede a senha e ativa/loga na hora, sem e-mail de confirmacao.

## [0.35.9] - 2026-12-10

### Corrigido
- E-mail de criar senha perdido quando o SMTP recusa temporariamente (421 4.3.0): reenvio imediato (2x) e por cron (2/5/10/20 min) para contas pendentes; aviso no pop-up.

## [0.35.8] - 2026-12-10

### Added
- Pop-up (`assets/js/faces-modal.js`, `Members::ajax_login/ajax_register/ajax_lost`): entrar, criar conta e esqueci a senha por AJAX na propria pagina; reaproveita `register_new_user()` (registration_errors, user_register, e-mail nativo).

### Changed
- Visual plano sem molduras/cantos arredondados; `faces-login.css` reescrito (sans-serif, sem card).

## [0.35.7] - 2026-12-10

### Changed
- `assets/css/faces-login.css` (novo) + `Members::login_assets()`: visual premium do wp-login (login, cadastro, senha) escopo `body.login`; logo do site, `login_headerurl`/`login_headertext`.
- Textos de aceite usam `get_bloginfo('name')` em vez de nome fixo.

## [0.35.6] - 2026-12-10

### Fixed
- `Members::trim_register_fields()` (login_form_register): remove espacos/invisiveis nas pontas de user_login e user_email. O core valida o valor cru com `validate_username()` e recusava 'ronaldo ' (espaco do teclado do celular).

## [0.35.5] - 2026-12-10

### Changed
- `Members::in_use()`: hooks de login/cadastro/perfil/e-mail e cron so em sites com a busca facial ligada ou Turnstile configurado. `cron_autoindex` nao cria pastas em site que nunca usou o recurso.

### Fixed
- Mobile: alinhamento por medicao em JS (16 px das bordas) no lugar de margem negativa fixa.

## [0.35.4] - 2026-12-10

### Changed
- Semelhanca minima de 40% (MIN_SCORE 0.40) no engine (floor) e em build_results; antes o piso era 0.38 e o PHP nao filtrava.

## [0.35.3] - 2026-12-10

### Fixed
- Mobile: bloco Minha area (.mlgp-mb) alinhado com o card da busca (mesma largura, alinhado ao titulo).

## [0.35.2] - 2026-12-10

### Fixed
- Busca por selfie no celular: concordancia destacada (caixa 26 px, borda, verde ao marcar, erro vermelho com shake e scroll); foto+form rolam para a tela ao abrir a revisao. Layout mobile: card alinhado ao titulo (sem padding duplicado), espacos verticais padronizados, mensagem vazia oculta.

## [0.35.1] - 2026-12-10

### Fixed
- Recursao infinita em `Members::login_url_filter` (introduzida na 0.34.0): `login_base()` chamava `wp_login_url()`, que dispara o proprio filtro. Causava ~20 s de atraso nas paginas do admin e o erro critico intermitente. Novo `native_login_url()` remove o filtro durante a chamada.

## [0.35.0] - 2026-12-10

### Added
- Birth date and birthday-mail consent fields in the native WordPress profile (own profile and Users > Edit), plus read-only terms and block status.
- Face search: `galerias.json` export and validated index import (`<id>.npz` zip) so indexing can run on a local computer instead of the shared server.

## [0.34.1] - 2026-12-10

### Corrigido
- Destaque da home no celular: icone, textos e botao centralizados e simetricos.

## [0.34.0] - 2026-12-10

### Corrigido
- Login do assinante bloqueado pelo 403 do ML Login Secury em /wp-login.php: Entrar/Criar conta/Sair e links dos e-mails usam a URL de login personalizada; login por usuario ou e-mail.
- Layout do bloco de acesso no celular.

### Alterado
- Cadastro passa a usar o registro nativo do WordPress (hooks register_form, registration_errors, user_register); e-mail nativo de definir senha ativa a conta.

## [0.33.0] - 2026-12-10

### Adicionado
- Cadastro de assinante obrigatorio para a busca facial (Turnstile, e-mail de ativacao, aceites LGPD, data de nascimento).
- Area do assinante (bloqueio, codigo, desbloqueio, preferencias) e pagina de admin "Assinantes" com CSV.
- Mensagens de aniversario (dia e 7 dias antes) por wp-cron, so para quem aceitou.

### Alterado
- Bloqueio ligado a conta; removido o fluxo de codigo por nome/e-mail da 0.32.0.

## [0.32.0] - 2026-12-10

### Adicionado
- Desbloqueio pela propria pessoa com codigo (mostrado na tela e enviado por e-mail); bloqueio agora exige nome completo e e-mail.
- "Perdi meu codigo": nome + e-mail iguais aos do bloqueio geram novo codigo enviado ao e-mail.
- Codigo guardado so como hash; limite de tentativas por visitante.

## [0.31.0] - 2026-12-10

### Adicionado
- Bloqueio pela propria pessoa na busca facial: confirmacao "sou eu nas fotos" + botao "Bloquear minhas fotos". Fotos de semelhanca alta/boa saem da busca por rosto (opcao `mlgp_faces_blocked`), sem sair dos albuns. Endpoint `mlgp_face_block` exige token de uso unico gerado pela busca.

### Alterado
- Link de e-mail "Nao quero ser encontrado(a)" substituido por orientacao de buscar e bloquear.

## [0.30.3] - 2026-12-10

### Corrigido
- "Ver album completo" nao achava a pagina do album quando ela usa `[ml_gallery type="album" id="N"]`; agora reconhece `ml_gallery`, `ml_album`, `mlgp_gallery` e `ml_gallery_pro`.
- `[mlgp_face_highlight]` sem `url` nao achava a pagina da busca criada no ML Builder (layout em post meta); agora procura tambem no meta.

## [0.30.2] - 2026-12-10

### Corrigido
- Lightbox dos resultados da busca facial abria uma miniatura (ML Lightbox Pro) antes da foto grande; agora abre a foto grande direto (`data-mllbp-ignore` + stopPropagation).
- "Ver album completo" levava para a home; agora usa a pagina real do album (`?mlgp_album_view_<album>=gallery-<id>`), com a rota `/galeria/<slug>/` como fallback.

### Adicionado
- Shortcode `[mlgp_face_highlight]`: bloco de destaque para a home que aponta para a pagina da busca facial.

## [0.30.1] - 2026-12-10

### Fixed
- Face search UI hardened against theme CSS (dark headings, uppercase, global button styles); two entry buttons fit side by side.

## [0.30.0] - 2026-12-10

### Changed
- Face search is camera-first: live webcam / front camera capture with oval guide, shutter, retake and scanning state; file upload kept as secondary fallback (`capture=user`). New dark/red premium layout, responsive.

## [0.29.2] - 2026-12-09

### Changed
- Face search results show per-photo similarity % and a summary by level with an error-margin notice.

## [0.29.1] - 2026-12-09

### Added
- Queue mode for the face module: `engine/runner.sh` (cron) + resident `serve` command; used automatically when PHP `proc_open` is disabled. Data dir prefers the user temp dir (outside the web root).

## [0.29.0] - 2026-12-09

### Added
- Face search module (`includes/Faces/Faces.php`, `engine/mlgp_faces.py`, `engine/setup.sh`): shortcode `[mlgp_face_search]`, admin page *Reconhecimento facial*, background indexer (YuNet + SFace through OpenCV, vectors in `wp-content/ml-gallery-faces/`, never in the database), daily incremental auto-index, exclusions, opt-out contact, consent, rate limit, selfie deleted right after the search.

## [0.28.0] - 2026-11-16

### Fixed
- Galerias e álbuns abriam com 20 imagens por página mesmo com 500/1000 nas Configurações: o modelo escolhido ao criar a galeria gravava um número fixo (20/24/18/30) na própria galeria, que vencia o global. Padrão agora é 500 em todos os modelos e nas Configurações, e 500 é o mínimo (constante `MLGP_MIN_PER_PAGE`): galerias/álbuns já salvos com menos passam a mostrar 500 sem precisar editar; valores até 5000 continuam valendo. Galeria, álbum, shortcode, bloco e painel.

### Changed
- Galeria e álbum novos nascem como Publicado (antes Rascunho). Editar sem status mantém o atual.

## [0.27.1] - 2026-10-28

### Fixed
- Corrigido (critico): updater dependia só da API do GitHub. Em hospedagem compartilhada (IP dividido) a API responde 403 por limite de consultas e o plugin saía do transient `update_plugins` (sem coluna de atualização automática, sem detecção de versão nova). Agora: API → página pública `releases/latest` (redireciona para a tag; o asset oficial é conferido por HEAD 302) → última release boa (`mlgp_updater_last_release`). `no_update` é registrado sempre que não há oferta.

## [0.27.0] - 2026-10-15

### Changed
- Licenciamento migrado para o site tools.mlopesdesign.com.br (`ML_License_Client_V2`, `includes/class-ml-license-client.php`). O servidor antigo deixa de ser chamado; a option antiga `mlgp_license_state` é preservada.
- 1 licença = 1 site; teste grátis de 30 dias por site (endpoint `license/trial`).
- Trava: sem teste/licença válidos, ações AJAX de escrita e os formulários `admin-post` do plugin respondem 403. Leitura, licença e o front-end continuam funcionando.
- Aba Licença refeita (ativar, teste, conferir, liberar site, comprar) e faixa de aviso em todas as telas quando travado.

### Fixed
- Erro do servidor de licenças virava resposta de sucesso no AJAX.

## [0.26.21] - 2026-10-14

### Changed
- Updater consulta `ml-gallery-pro-releases` (público, só ZIPs); `Update URI` atualizado. Código-fonte será privado.
- `find_zip_url` aceita somente o asset oficial da versão; sem fallback para qualquer ZIP nem zipball da tag. Sem asset, não há oferta.
- Ícones no transient e no `plugins_api`.

## [0.26.20] - 2026-09-27

### Fixed
- Corrige a acumulacao combinatoria de parametros publicos `mlgp_album_view_*` e `mlgp_page_*` nas URLs geradas pelo frontend.
- Navegacao de albuns agora remove estados MLGP anteriores antes de adicionar o estado atual, impedindo a proliferacao de URLs equivalentes em paginas com muitos albuns.
- Paginacao remove estados de pagina MLGP concorrentes antes de gerar novos links, preservando o contexto ativo de album quando necessario.
- URLs legadas que ja contenham multiplos estados MLGP sao normalizadas com redirecionamento 301 para no maximo um estado de album e um de pagina, preservando parametros nao relacionados.

### Compatibility
- Preserva shortcodes, galerias, albuns, capas, ordenacao manual, licenca, updater e estrutura de banco existentes.
- Mantem o formato nativo de link consumido pelo ML Carousel Gallery Pro v1.10.13: `?mlgp_album_view_{album_id}=gallery-{gallery_id}`.
- Nenhuma alteracao necessaria no ML Carousel Gallery Pro.

---

## [0.26.19] - 2026-07-09

### Added
- Nova pagina de Diagnostico (submenu `ML Gallery Pro > Diagnostico`) com versao, backfill, modo persistido e amostra do `sort_order`.
- Installer marca `mlgp_force_manual_after_upgrade = 1` em upgrades de qualquer versao < 0.26.19; `Repository::resolve_user_sort_mode` consome a flag no primeiro load do admin e forca `mlgp_gallery_sort_mode = manual` no user_meta.

### Compatibility
- Mantem todos os fluxos existentes: criacao, edicao, exclusao, capas, importacao, shortcodes e licenca.
- Preserva slug `ml-gallery-pro`, pasta raiz e arquivo principal.
- Compatível com atualizacao por cima da v0.26.18 sem perder configuracoes.

---

## [0.26.18] - 2026-07-09

### Fixed
- Backfill de `sort_order` agora roda em qualquer atualização para 0.26.17+ (a condition anterior era `< 0.26.16` e ignorava sites que já estavam em v0.26.16).
- Desempate do modo `manual` mudou de `id ASC` para `id DESC`, mantendo mais recente no topo quando o `sort_order` ainda não foi populado (defesa em profundidade).

### Compatibility
- Mantém todos os fluxos existentes: criação, edição, exclusão, capas, importação, shortcodes e licença.
- Preserva slug `ml-gallery-pro`, pasta raiz e arquivo principal.
- Compatível com atualização por cima da v0.26.17 sem perder configurações.

---

## [0.26.17] - 2026-07-09

### Fixed
- Drag-and-drop de galerias agora liga por padrão: o modo "Manual (arrastar)" passa a ser o sort inicial do admin (era `id_desc` antes, escondia os handles).
- Fallback separado por collection: galerias usam `Repository::DEFAULT_GALLERY_SORT_MODE = manual`, álbuns mantêm `id_desc`.
- Migração retroativa do `sort_order` roda uma vez no upgrade para `0.26.16+` (sites existentes): preenche `sort_order` de mais recente para mais antiga com passo 10, idempotente via option `mlgp_gallery_sort_order_backfilled`.

### Compatibility
- Mantém todos os fluxos existentes: criação, edição, exclusão, capas, importação, shortcodes e licença.
- Preserva slug `ml-gallery-pro`, pasta raiz e arquivo principal.
- Compatível com atualização por cima da v0.26.16 sem perder configurações.

---

## [0.26.16] - 2026-07-09

### Added
- Reordenação manual das galerias na lista do admin: novo modo "Manual (arrastar)" no seletor de ordenação.
- Permite arrastar galerias (HTML5 Drag and Drop nativo, sem dependência) para reordenar a posição na lista e no frontend.
- Inclui setas de subir/descer como fallback acessível dentro do modo Manual.
- Adiciona coluna `sort_order BIGINT UNSIGNED` com índice na tabela de galerias (migração via `dbDelta`, sem perda de dados).
- Novo endpoint AJAX `mlgp_reorder_galleries` com `nonce`, capability `manage_options` e sanitização.
- Atualiza o `renderSortControl` para expor a opção "Manual (arrastar)" somente em galerias (álbuns seguem com os modos automáticos).

### Compatibility
- Mantém todos os fluxos existentes de criação, edição, exclusão, capas, importação, shortcodes e licença.
- Preserva slug `ml-gallery-pro`, pasta raiz e arquivo principal.
- Compatível com atualização por cima da v0.26.15 sem perder configurações.

---

## [0.26.15] - 2026-07-02

### Fixed
- Indevida execução de rotinas de instalação/upgrade em requisições públicas.
- `cleanup_old_installations()` e escritas via filesystem durante frontend normal.
- Concorrência em upgrade com lock curto e controle de versão instalada.
- Sanitização de parâmetros públicos `mlgp_album_view_*` e `mlgp_page_gallery_*`.
- Carga causada por crawlers em páginas com múltiplas galerias.
- Flush de rewrite indevido separado do controle de upgrade.

### Compatibility
- Preserva ML Carousel Gallery Pro.
- Preserva shortcodes existentes.
- Preserva capas, títulos, álbuns, galerias, URLs públicas e estrutura de dados.
- Não altera saída visual validada.

---

## [0.26.14] - 2026-06-27

### Fixed
- Persistência da capa escolhida ao salvar qualquer informação da galeria.
- Updater GitHub herdado: cache obsoleto eliminado, integração com "Verificar novamente".
- Compatibilidade do updater com PHP 7.4 e preservação do estado de ativação.

### Compatibility
- Mantém slug, pasta, banco, frontend, editor, licenciamento.

---

## [0.26.13] - 2026-06-27

### Fixed
- Capa voltando para a primeira imagem após salvar título, descrição, status, layout ou configurações visuais.
- `cover_item_id` e `cover_attachment_id` preservados em salvamentos parciais.
- Fallback de capa continua restrito ao caso de remoção da imagem usada.

---

## [0.26.12] - 2026-06-04

### Fixed
- Lightbox exibindo apenas fundo escuro sem a imagem.
- Isolamento da imagem do lightbox contra CSS global e lazy-load do tema.
- Carregamento visual, tratamento de erro e fallback automático para imagem grande.

---

## [0.26.11] - 2026-05-27

### Internal
- Versão de teste do auto-updater. Sem alterações funcionais.

---

## [0.26.10] - 2026-05-27

### Fixed
- Pipeline de atualização automática: ZIP anexado corretamente como asset da release.
- `after_install` renomeia a pasta extraída do source archive para o slug correto.
- Primeira versão com motor de atualização funcional de ponta a ponta.

### Note
- **Instalação manual obrigatória desta versão.** Próximas versões chegam via WP Admin > Plugins > Atualizações.

---

## [0.26.9] - 2026-05-27

### Added
- GitHub Updater: plugin aparece em WP Admin > Plugins > Atualizações quando há nova versão.
- Atualização automática com 1 clique direto pelo painel WordPress.
- Cache de 6 horas quando há versão, 15 min em caso de erro.
- Fallback de ZIP: asset da Release como primário, ZIP do GitHub como fallback.

---

## [0.26.8] - 2026-05-27

### Fixed
- Lightbox: navegação completa (Anterior / Próximo) e contador X/Y.
- Teclado: setas ←/→, Esc fecha.
- Touch: swipe no mobile.
- Visual: stage + botões prev/next com SVG.

---

## [0.26.7] - 2026-05-27

### Fixed
- Bloco Gutenberg usa `useBlockProps`: selecionável, movível, duplicável, removível.
- Inserção duplicada: seleciona galeria/álbum atualiza o bloco atual.
- `BlockControls` mostra "Change Gallery/Album" só após seleção.
- Suporte a alinhamentos `wide` e `full`.

---

## Earlier versions

Veja [`ml-gallery-pro/readme.txt`](./ml-gallery-pro/readme.txt) para histórico completo (≥0.1.0).
