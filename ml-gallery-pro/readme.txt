=== ML Gallery Pro ===
Contributors: mlopesdesign
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 0.38.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plugin comercial para galerias e albuns com painel proprio, AJAX e estrutura escalavel.

== Description ==

ML Gallery Pro nasce com base instalavel profissional:

* tabelas proprias para galerias, albuns e itens
* menu admin dedicado
* CRUD inicial via AJAX
* criacao de galerias com upload direto e shortcode automatico
* configuracoes globais
* shortcode base para galerias e albuns
* display types base para grid, slideshow e image browser
* tags por imagem com catalogo admin e shortcode global por tag

== Shortcodes ==

Use:

`[ml_gallery id="1"]`

ou:

`[ml_gallery type="album" id="1"]`

ou:

`[ml_gallery type="tag" tag="evento"]`

ou:

`[ml_tag_gallery tag="evento"]`

Compatibilidade legada:

`[ml_gallery_pro gallery="1"]`

ou:

`[ml_gallery_pro album="1"]`

== Changelog ==

= 0.38.9 =
* Contraste e legibilidade: texto de botoes, abas, listas, campos, foco e avisos sempre legivel (paleta ML).

= 0.38.8 =
* Contraste e legibilidade: texto de botoes, abas, listas, campos, foco e avisos sempre legivel (paleta ML).

= 0.38.7 =
* Avisos na tela (toasts) legiveis: sucesso em verde, erro em vermelho, texto com contraste.

= 0.38.6 =
* Corrigido: listas suspensas legíveis no fundo escuro.

= 0.38.5 =
* Melhoria de segurança no e-mail de nova senha e na saída da conta.
* Link de nova senha vencido agora mostra um aviso claro.

= 0.38.4 =
* Corrigido: no celular, o formulário de Adicionar imagens passa a usar a largura inteira da tela.

= 0.38.3 =
* Corrigido: telas Adicionar imagens e Auditoria sem rolagem lateral no celular.

= 0.38.2 =
* Melhoria de segurança na entrada e saída da área do assinante.
* Corrigido: assinante não fica mais bloqueado ao salvar preferências ou desbloquear fotos quando o site está sem licença.

= 0.38.1 =
* O painel abre mais rápido em sites com muitas galerias e mostra "Carregando" enquanto busca os dados.
* A logo do painel fica sempre em duas linhas, em qualquer largura de tela.
* Situação das galerias e álbuns recentes em português.

= 0.38.0 =
* Painel na paleta oficial ML Lopes Design, com a logo em destaque e o mesmo cabeçalho em todas as telas. O desenho, os botões e as funções são os mesmos.
* As cores de fábrica das galerias, da busca por selfie e da tela de login passam a ser as da paleta. Site que já usava o plugin continua com as cores que tinha.
* Apagar tudo (galerias, imagens e padrão de fábrica) agora pede para digitar uma palavra e salva uma cópia conferida das tabelas antes.
* Textos do painel revisados, em português com acento.
* Licença e atualização pelas peças comuns dos plugins ML: o aviso de falha na renovação aparece mesmo com outros plugins ML no site, e "Verificar novamente" consulta na hora.
* Novo: funções públicas para outros plugins lerem galerias, fotos e álbuns (includes/api.php).
* Painel de galerias e álbuns ajustado para celular.
* Requer PHP 8.1. O pacote passa a se chamar ml-gallery-pro-vX.Y.Z.zip.

= 0.37.5 =
* Melhorias de segurança.

= 0.37.4 =
* Novo: Auditoria > Repor fotos sumidas. Devolve ao álbum e à posição certa as fotos que o cadastro tem e o servidor perdeu, em WebP, com miniatura. Só aceita as fotos da lista aprovada pelo administrador, nunca grava por cima de arquivo que já existe e pode ser desfeito.
* A tela mostra o espaço livre do servidor e recusa a reposição se não couber com folga.

= 0.37.3 =
* Corrigido (crítico): busca por selfie lenta em acervo grande, que podia terminar em erro do servidor. O índice de rostos fica pronto na memória (só o álbum que mudou é relido) e a resposta é montada só com as fotos achadas, em vez de conferir todas as fotos de cada álbum. O resultado é o mesmo.
* Se a busca demorar, o visitante continua vendo "procurando" até o resultado, sem erro do servidor.
* O motor de busca se prepara sozinho antes de alguém buscar e, ao atualizar o plugin, a versão anterior continua atendendo até a nova estar pronta.
* Painel do reconhecimento: a barra conta só as fotos que existem no servidor; as sem arquivo aparecem em uma linha própria.

= 0.37.2 =
* Corrigido (crítico): quando o servidor de e-mail recusava uma mensagem, qualquer formulário do site mostrava "Há um erro crítico". O plugin chamava uma função retirada na 0.35.10.

= 0.37.1 =
* A conversão para WebP inclui a versão grande e a média da foto (a que abre ao clicar), não só a foto e a miniatura.
* A foto que só virou WebP aproveita a leitura de rosto já feita, sem ler de novo.
* Corrigido: na tela Auditoria, botões que deviam ficar escondidos apareciam; textos com acento.

= 0.37.0 =
* Novo: tela ML Gallery Pro > Auditoria. Confere cada foto do banco com o arquivo que existe no servidor e separa: nome certo, só mudou a extensão, maiúscula/minúscula ou nome codificado, arquivo em outra pasta, sumida de vez e arquivo no disco sem registro. Os totais fecham com o número de fotos do banco.
* Novo: correção com simulação, teste em um álbum, lotes e botão de desfazer. Só troca o nome do arquivo no cadastro: ordem, legenda, tags, capa e álbum não mudam e nenhuma foto é apagada. Exige antes uma cópia conferida das tabelas, feita pela própria tela.
* Novo: conversão de fotos e miniaturas JPG/PNG para WebP na mesma qualidade configurada no plugin; o WebP só entra no cadastro depois de abrir e ter o mesmo tamanho, e o original fica onde está.
* Novo: lista de fotos sumidas por álbum (CSV) e as mesmas funções por uma porta para automação (MCP).
* Corrigido: o reconhecimento facial acha a foto pelo nome mesmo quando a extensão mudou, e o resultado da busca não perde a foto convertida.
* Corrigido: o painel do reconhecimento facial não mostra mais 100% quando há foto sem leitura; mostra lidas, falhas, o motivo e o que está no índice de verdade.
* Novo: a tela Licença mostra quando a licença foi conferida pela última vez e até quando a prova vale, para dar para ver se a renovação diária está funcionando.
* Novo: a Auditoria cria a miniatura das fotos que existem e estão sem miniatura (ou com a miniatura quebrada).
* Atualizar o plugin não muda nada sozinho: conferir, corrigir, converter, criar miniatura e reler fotos só acontecem quando alguém clica.
* A auditoria separa o registro repetido da mesma foto (mesmo nome em WebP já cadastrado no álbum) e não o corrige sozinha, para não duplicar fotos.

= 0.36.0 =
* Novo: o reconhecimento facial virou um plugin próprio, o ML Facial Pro, instalado por um botão em ML Gallery Pro > Reconhecimento facial (exige a licença paga).
* O Gallery fica mais leve: o módulo antigo só carrega em sites que já o usavam e cede o lugar quando o ML Facial Pro é ativado, sem perder a leitura das fotos nem os cadastros.

= 0.35.23 =
* Corrigido (critico): reconhecimento facial não abria as fotos de álbuns antigos (caminho relativo) e as marcava como prontas; agora elas são lidas e entram na busca.
* Corrigido: foto encontrada só pelo endereço usado no site não aparecia no resultado da busca.

= 0.35.22 =
* Corrigido: tela de login - ícones de mostrar senha e de ajuda apareciam como quadradinho vazio; campo de senha com fonte diferente; caixa "Lembrar-me" azul; rótulos e botão colados; logo pequena; ajuda em inglês.

= 0.35.21 =
* Reconhecimento facial e cadastro de assinantes NUNCA travam por licenca (e publico). A licenca so trava criar/editar galerias, albuns e enviar fotos. Substitui a carencia de 30 dias da 0.35.20.

= 0.35.20 =
* Licenca: o botao "Conferir agora" agora aparece tambem quando a licenca esta travada (comprovante vencido).
* Reconhecimento facial e assinantes continuam funcionando por ate 30 dias quando o comprovante de uma licenca comprada vence e a renovacao falha. Criar e editar galerias segue travado.
* Licenca: a falha da renovacao diaria (inclusive "sem conexao") passa a ser gravada e aparece na tela de licenca, sem apagar o token nem a chave.
* Inclui as correcoes criticas das versoes 0.35.18 e 0.35.19, que nao tinham sido publicadas.

= 0.35.19 =
* Corrigido (critico): galeria ou album salvo sem status informado virava Rascunho e saia do indice facial e do site. Agora mantem o status atual, ou Publicado para novo.

= 0.35.18 =
* Corrigido (critico): fotos com erro na leitura de rostos eram marcadas como concluidas e nunca mais tentadas. Agora ficam pendentes e sao reprocessadas na proxima rodada.
* Corrigido: fotos cadastradas so com caminho local (file_path) eram descartadas do indice sem aviso. Agora entram na indexacao.

= 0.35.17 =
* Corrigido: o contador "Rostos encontrados" mostrava 0 quando a indexacao so confirmava fotos ja indexadas. Agora mostra o total de rostos guardados no indice.

= 0.35.16 =
* Novo: a tela de Reconhecimento facial mostra quantas fotos nao abriram, quantas nao tem rosto e quantos itens da galeria ficaram fora da indexacao (sem arquivo no disco, ou em galeria excluida), com o total cadastrado no banco.
* Corrigido: fotos que nao abrem deixavam de contar sem aviso; agora aparecem como "sem leitura".

= 0.35.15 =
* Corrigido: o motor de reconhecimento facial (engine/mlgp_faces.py) podia ser baixado pelo navegador de qualquer pessoa, pelo endereco do site. Agora o codigo fica guardado em arquivo PHP e e copiado para a pasta de dados fora do site ao usar o motor. Nada muda para quem usa o plugin.

= 0.35.14 =
* Novo: a pagina Reconhecimento facial mostra a versao do plugin no cabecalho.
* Novo: progresso real da indexacao: fotos feitas de fotos totais, percentual, barra, album atual de N, velocidade (fotos/min), tempo restante, rostos, erros, ultima atividade e estado (rodando, pausado, pausado por carga, travado, concluido). Atualiza sozinho a cada 2 segundos.

= 0.35.13 =
* Corrigido: a busca por rosto trazia so cerca de 60 albuns e cortava os antigos. O limite de 400 fotos era global e ordenado por semelhanca, entao albuns com semelhanca menor sumiam. Agora o limite vale por album e nao ha corte de albuns.
* Novo: cada album mostra a data. Os albuns saem do mais novo para o mais antigo, com filtro para escolher a ordem inversa.

= 0.35.12 =
* Corrigido: a busca por rosto nao mostrava os albuns antigos. Galerias com fotos da biblioteca de midia (sem caminho em disco) saiam do indice sem aviso. Agora cada foto e indexada pelo proprio arquivo; reindexe em Configuracoes do reconhecimento facial para incluir os albuns antigos.

= 0.35.11 =
* Corrigido: o botao x da estrutura do album nao removia o primeiro item da lista. Agora remove qualquer item; grave com Salvar alteracoes.

= 0.35.10 =
* Cadastro pelo pop-up agora pede a senha (minimo 8 caracteres) e a conta ja nasce ativa e logada, sem e-mail de confirmacao (o SMTP do host estava recusando envios).

= 0.35.9 =
* Corrigido (critico): quando o servidor SMTP recusa o envio de forma temporaria (ex.: erro 421 4.3.0 da Locaweb), o e-mail de criar senha do cadastro se perdia. Agora o cadastro tenta de novo na hora (2x) e, se persistir, reenvia automaticamente (2, 5, 10 e 20 min). O pop-up avisa a pessoa quando o envio esta demorando.

= 0.35.8 =
* Novo: entrar, criar conta e esqueci a senha abrem num pop-up pequeno em cima da pagina da busca (AJAX), sem sair da pagina; aviso claro de que a senha e criada pelo link enviado por e-mail.
* Melhorado: visual plano (sem molduras e sem cantos arredondados) no pop-up, no bloco de acesso e na tela nativa do WordPress; fonte sans-serif na tela nativa.

= 0.35.7 =
* Melhorado: tela nativa de login, cadastro e senha com visual premium (fundo escuro, cartao, campos grandes, botao vermelho, logo e nome do proprio site, Turnstile sem corte, responsivo). So em sites com o recurso ligado.
* Corrigido: textos de aceite usavam o nome fixo 'Cacique de Ramos'; agora usam o nome do site.

= 0.35.6 =
* Corrigido: cadastro no celular recusava o nome de usuario com 'caracteres nao permitidos' quando o teclado deixava espaco (ou caractere invisivel) no fim do nome de usuario ou do e-mail. Agora esses espacos sao removidos antes da validacao.

= 0.35.5 =
* Alterado: em sites que nao usam o reconhecimento facial (busca desligada e sem chaves Turnstile) o plugin nao aplica mais nenhum filtro de login, cadastro, perfil ou e-mail, nem cria pastas pelo cron. O menu Assinantes continua para configurar.
* Corrigido: alinhamento mobile agora mede o recuo do tema e deixa os blocos a 16 px das bordas em qualquer site (sem margem fixa).

= 0.35.4 =
* Alterado: a busca facial so mostra (e so bloqueia) fotos com semelhanca de 40% ou mais; abaixo disso eram sempre erros.

= 0.35.3 =
* Corrigido: no celular o bloco Minha area ficava mais estreito que o card da busca; agora os dois tem a mesma largura e alinham com o titulo.

= 0.35.2 =
* Corrigido: busca por selfie no celular. A caixa de concordancia agora e grande, destacada e a tela rola ate ela; se nao marcada, ela balanca em vermelho e recebe foco. Layout mobile sem margens duplas (card na largura da pagina), espacamentos acertados e sem bloco vazio.

= 0.35.1 =
* Corrigido (critico): o filtro login_url do cadastro/login nativo chamava a si mesmo em recursao infinita, deixando as paginas do admin com ~20 s de atraso e causando o 'erro critico' intermitente. A URL de login nativa agora e obtida sem passar pelo proprio filtro.

= 0.35.0 =
* Novo: data de nascimento e aceite de e-mails de aniversario no perfil do WordPress (Meu perfil e Usuarios > Editar), com termo e bloqueio exibidos. Contas antigas, como a do administrador, podem preencher a data.
* Novo: Reconhecimento facial > baixar galerias.json e importar o indice (.zip de <id>.npz) gerado no computador, com validacao de formato. O servidor nao precisa indexar.

= 0.34.1 =
* Corrigido: destaque da home no celular, com icone, textos e botao centralizados e simetricos.

= 0.34.0 =
* Corrigido (critico): o login do assinante nao funcionava no site (o ML Login Secury responde 403 em /wp-login.php). Agora Entrar e Criar conta usam a URL de login personalizada do site e aceitam usuario ou e-mail.
* Alterado: cadastro 100% nativo do WordPress (tela de registro do WP com campos extras: nome, nascimento, aceites, Turnstile). O e-mail nativo do WP com o link de definir senha e a confirmacao; a conta so ativa depois disso. Removido o formulario paralelo.
* Corrigido: links dos e-mails do WP (definir senha, recuperar) e Sair passam pela URL de login personalizada.
* Corrigido: layout do bloco de acesso no celular (botoes empilhados, centralizados e alinhados), mesmo com o tema sobrescrevendo estilos.
* Seguranca/LGPD: busca so para quem aceitou o termo; desbloquear nao libera fotos bloqueadas por outra conta; contas nao ativadas em 3 dias sao apagadas; cadastro nao revela e-mail existente sem passar no Turnstile; aviso de confirmar e-mail apos cadastrar; links Fazer login via URL personalizada.

= 0.33.0 =
* Novo: a busca facial agora exige cadastro de assinante (usuario WordPress, role subscriber) com nome, e-mail, senha, data de nascimento, aceite do termo (LGPD), aceite opcional de mensagens e autorizacao do responsavel para menores de 18.
* Novo: protecao antispam Cloudflare Turnstile (chaves em ML Gallery Pro > Assinantes), campo isca e e-mail de confirmacao para ativar a conta (link valido por 48 h). Conta nao ativada nao entra.
* Novo: area do assinante abaixo da busca: fotos bloqueadas, codigo de bloqueio, botao de desbloquear e preferencia de mensagens. O bloqueio passa a ficar ligado a conta (substitui o codigo por nome/e-mail da 0.32.0).
* Novo: aniversarios. Rotina diaria do WordPress envia parabens no dia e convite 7 dias antes (configuravel) so para quem aceitou, com link de cancelamento e uma vez por ano.
* Novo: ML Gallery Pro > Assinantes lista cadastro, aceites, buscas, bloqueios e exporta CSV.
* Seguranca: busca e bloqueio so para assinante ativo; senhas pelo WordPress; IP do aceite guardado como hash.

= 0.32.0 =
* Novo: desbloqueio pela propria pessoa. Ao bloquear, ela informa nome completo e e-mail e recebe um codigo de desbloqueio (mostrado na tela e enviado por e-mail). Com o codigo, "Ja bloqueou? Desbloqueie com o seu codigo" devolve as fotos a busca.
* Novo: "Perdi meu codigo": informando o mesmo nome e e-mail do bloqueio, um novo codigo e enviado ao e-mail (o antigo deixa de valer). A resposta e sempre a mesma, para nao revelar quais e-mails existem.
* Seguranca: o codigo e guardado so como hash; tentativas de desbloqueio e de reenvio tem limite por visitante.

= 0.31.0 =
* Novo: a propria pessoa bloqueia suas fotos. Depois de se achar na busca facial, ela marca "Confirmo que sou eu nas fotos encontradas" e clica em "Bloquear minhas fotos": as fotos de semelhanca alta e boa deixam de aparecer na busca por rosto (continuam nos albuns). Bloqueio so vale com o token da propria busca (uso unico, 1 hora).
* Alterado: o link "Nao quero ser encontrado(a)" (e-mail) foi trocado por orientacao para fazer a busca e bloquear.

= 0.30.3 =
* Corrigido: "Ver album completo" nao achava a pagina do album quando ela usa [ml_gallery type="album" id="N"] (caia na home). Agora reconhece ml_gallery, ml_album, mlgp_gallery e ml_gallery_pro.
* Corrigido: [mlgp_face_highlight] sem url nao encontrava a pagina da busca quando ela e feita no ML Builder (layout fica em post meta). Agora procura tambem no meta.

= 0.30.2 =
* Corrigido: ao clicar numa foto do resultado, abria uma miniatura (ML Lightbox Pro do site) antes da foto grande. A busca agora abre a foto grande direto.
* Corrigido: "Ver album completo" levava para a home. Agora abre o album real (pagina do album com a galeria selecionada).
* Novo: shortcode [mlgp_face_highlight] - bloco de destaque premium para a home, com link automatico para a pagina da busca facial.

= 0.30.1 =
* Visual da busca por rosto blindado contra estilos do tema (titulo, textos e botoes ficam sempre legiveis e lado a lado).

= 0.30.0 =
* Busca por rosto com câmera: no computador abre a webcam e no celular a câmera frontal, com moldura oval, botão de captura, "refazer" e tela de espera animada. Enviar foto da galeria virou opção secundária. Novo visual premium (preto e vermelho), responsivo.

= 0.29.2 =
* Busca por selfie: cada foto mostra o percentual de semelhança e o resultado traz o resumo de alta/boa/possível em %, com aviso claro de margem de erro.

= 0.29.1 =
* Busca por rosto agora funciona em hospedagens que bloqueiam a execução de processos pelo PHP (como o Hestia com open_basedir): o motor roda por um agendamento do servidor (engine/runner.sh, 1x por minuto) e a busca usa uma fila de arquivos. A pasta de dados passa a ficar na pasta temporária do usuário, fora do site. O painel mostra o comando exato do agendamento.

= 0.29.0 =
* Novo: busca por rosto. O visitante envia de 1 a 3 selfies pelo shortcode [mlgp_face_search] e recebe, agrupadas por álbum, as fotos em que pode aparecer, da mais parecida para a menos parecida (o resultado nunca afirma identidade). Processamento local no servidor (YuNet + SFace, sem serviço pago): os vetores ficam em arquivos em wp-content/ml-gallery-faces (protegida) e não no banco de dados; nenhuma foto é copiada ou alterada.
* Novo: painel ML Gallery Pro > Reconhecimento facial: preparar o motor, iniciar/pausar/parar a indexação em segundo plano (prioridade mínima, pausa se a carga do servidor subir), progresso, indexação diária só do que for novo, exclusão de álbuns ou fotos e contato de remoção.
* Privacidade (LGPD): exige aceite do termo, a selfie é apagada logo após a busca, limite de buscas por visitante e no máximo 2 buscas simultâneas.

= 0.28.0 =
* Corrigido: galerias e álbuns abriam com 20 imagens por página mesmo com 500 ou 1000 nas Configurações, porque o modelo escolhido ao criar a galeria gravava um número fixo (20, 24, 18 ou 30) na própria galeria, e esse número vencia o das Configurações. Agora o padrão é 500 em todos os modelos e nas Configurações, e 500 é o mínimo: galerias e álbuns já salvos com menos passam a mostrar 500 por página sozinhos (valores maiores, até 5000, continuam valendo). Vale para galeria, álbum, shortcode e bloco.
* Galeria e álbum novos nascem como Publicado (antes, Rascunho: esquecer de trocar deixava a galeria fora do carrossel). Editar sem informar o status mantém o status atual.

= 0.27.1 =
* Corrigido (critico): em hospedagem compartilhada a consulta ao GitHub era recusada (limite da API por IP) e o plugin sumia da lista de atualizações do WordPress: sem coluna de atualização automática e sem aviso de versão nova. Agora, se a API recusar, a versão é lida pela página pública da release; se o GitHub não responder, vale a última release conhecida. O plugin fica sempre registrado no WordPress.

= 0.27.0 =
* Licença passa a ser emitida e conferida pelo site tools.mlopesdesign.com.br. O servidor antigo (license.mlopesdesign.com.br) deixa de ser usado e será desligado.
* 1 licença = 1 site. Teste grátis de 30 dias por site (reinstalar não reinicia a contagem).
* Sem teste ou licença válidos, criar, editar e apagar galerias e álbuns fica travado no painel. As galerias publicadas continuam no ar e nenhum dado é apagado.
* Aba Licença refeita: ativar chave, começar teste, conferir, liberar este site (para usar a chave em outro) e link para comprar.
* Corrigido: erro do servidor de licenças aparecia como sucesso no painel; agora a mensagem real é mostrada.
* A resposta do servidor vem assinada; sem internet o site continua liberado por até 7 dias.

= 0.26.21 =
* Atualizações automáticas passam a vir do repositório público de releases (ml-gallery-pro-releases); o código-fonte passa a ser privado.
* Motor de atualização aceita somente o ZIP oficial da versão: removidos o fallback para "qualquer ZIP" e para o zipball da tag. Ícones na tela de atualizações.

= 0.26.20 =
* Corrige a acumulacao combinatoria de parametros publicos `mlgp_album_view_*` e `mlgp_page_*` nas URLs geradas pelo frontend.
* Navegacao de albuns passa a remover estados MLGP anteriores antes de adicionar o estado atual, evitando milhares de combinacoes equivalentes para crawlers.
* Paginacao remove estados de paginacao MLGP concorrentes antes de gerar novos links, preservando o contexto de album quando necessario.
* URLs legadas com multiplos estados MLGP sao normalizadas por redirecionamento 301 para no maximo um estado de album e um de pagina, preservando parametros nao relacionados.
* Mantem compatibilidade com ML Carousel Gallery Pro v1.10.13 e com os shortcodes, capas, ordem manual, licenca, updater e estrutura de dados existentes.

= 0.26.19 =
* Adiciona pagina de Diagnostico em `ML Gallery Pro > Diagnostico` mostrando versao, backfill, user_meta persistido e amostra do `sort_order`.
* Installer marca `mlgp_force_manual_after_upgrade = 1` na subida de qualquer versao < 0.26.19.
* `Repository::resolve_user_sort_mode` consome essa flag uma vez: grava `mlgp_gallery_sort_mode = manual` no user_meta do admin atual e retorna `manual`, garantindo que `user_meta` antigo (`id_asc`/`updated_at_*`) nao esconda mais os handles de drag.

= 0.26.18 =
* Correcao da ordem manual: backup do `sort_order` agora roda para qualquer update para 0.26.17+ (a condition anterior cobria apenas < 0.26.16 e perdia sites em 0.26.16).
* Mudanca no desempate do modo `manual` no SQL para `id DESC`, mantendo mais recente no topo enquanto o `sort_order` ainda nao foi preenchido.
* Idempotencia do backfill mantida via option `mlgp_gallery_sort_order_backfilled`.

= 0.26.17 =
* Habilita drag-and-drop de galerias por padrao: o modo "Manual (arrastar)" passa a ser o inicial do admin.
* Adiciona `Repository::DEFAULT_GALLERY_SORT_MODE` = `manual` e helper `resolve_user_sort_mode` para fallback por collection kind.
* Migra galerias existentes no upgrade para `0.26.16+`: preenche `sort_order` de mais recente para mais antiga, com passo 10, idempotente via option `mlgp_gallery_sort_order_backfilled`.

= 0.26.16 =
* Adiciona ordenacao manual das galerias na lista do admin: novo modo "Manual (arrastar)" no seletor de ordenacao.
* Permite arrastar galerias (HTML5 Drag and Drop nativo, sem dependencia) para reordenar a posicao na lista e no frontend.
* Inclui setas de subir/descer como fallback acessivel dentro do modo Manual.
* Adiciona coluna sort_order BIGINT UNSIGNED com indice na tabela de galerias (migracao via dbDelta, sem perda de dados).
* Novo endpoint AJAX `mlgp_reorder_galleries` com nonce, capability manage_options e sanitizacao.
* Atualiza o `renderSortControl` para expor a opcao "Manual (arrastar)" somente em galerias (albuns seguem com os modos automaticos).
* Mantem todos os fluxos existentes de criacao, edicao, exclusao, capas, importacao, shortcodes e licenca.

= 0.26.15 =
* Corrige execucao indevida de rotinas de instalacao/upgrade em requisicoes publicas.
* Impede cleanup_old_installations e filesystem writes durante frontend normal.
* Adiciona controle de versao instalada e lock curto de upgrade contra concorrencia.
* Sanitiza parametros publicos mlgp_album_view_* e mlgp_page_gallery_* com limite por request.
* Reduz carga causada por crawlers em paginas com multiplas galerias sem alterar a saida visual.

= 0.26.14 =
* Corrige a persistencia da capa escolhida ao salvar qualquer informacao ou configuracao da galeria.
* Corrige o atualizador GitHub herdado das versoes anteriores: elimina cache obsoleto, integra Verificar novamente e prioriza o asset versionado correto.
* Restaura compatibilidade real do updater com PHP 7.4 e preserva o estado de ativacao durante a atualizacao.
* Mantem slug, pasta, banco, frontend, editor, licenciamento e demais funcionalidades existentes.

= 0.26.12 =
* Corrige bug grave do lightbox que abria apenas o fundo escuro sem exibir a imagem.
* Isola a imagem do lightbox contra CSS global e mecanismos de lazy-load do tema.
* Adiciona carregamento visual, tratamento de erro e fallback automatico para a imagem grande quando o arquivo original falhar.

= 0.26.10 =
* Corrige pipeline de atualizacao automatica: o ZIP do plugin e agora anexado corretamente como asset da release no GitHub.
* Corrige after_install: renomeia a pasta extraida do source code zip do GitHub para o slug correto caso necessario.
* Esta versao e a primeira a ser entregue com o motor de atualizacao funcional de ponta a ponta.

= 0.26.9 =
* Adiciona GitHub Updater: o plugin agora aparece no painel WP Plugins > Atualizacoes quando ha nova versao disponivel no GitHub.
* Atualizacao automatica via botao nativo do WordPress sem necessidade de upload manual.
* Cache de verificacao: 6 horas quando ha versao disponivel, 15 minutos em caso de erro.
* Fallback de ZIP: usa asset da Release quando disponivel, ZIP automatico do GitHub como fallback.

= 0.26.8 =
* Corrige falha critica: lightbox agora possui navegacao completa (Anterior / Proximo).
* Adiciona suporte a teclado: seta esquerda = anterior, seta direita = proximo, Escape = fechar.
* Adiciona suporte a swipe/touch para navegar no mobile.
* Coleta automaticamente todos os itens da galeria ao abrir o lightbox (sem necessidade de fechar para ver a proxima imagem).
* Exibe contador "X / Y" no lightbox.
* Botoes Anterior/Anterior ocultados automaticamente quando ha apenas 1 item.
* Melhora visual do lightbox: botoes com SVG, stage centralizado, footer com caption e contador.
* Substitui document.body.style.overflow por classe CSS mlgp-lightbox-open para evitar conflitos.

= 0.26.7 =
* Corrige bloco Gutenberg para usar useBlockProps — o bloco agora e selecionavel, movivel, duplicavel e removivel como qualquer bloco nativo.
* Corrige bug de insercao duplicada: selecionar uma galeria/album atualiza o bloco atual em vez de inserir um novo.
* Muda BlockControls toolbar para exibir "Change Gallery" ou "Change Album" apenas apos selecao (nao mais Add Gallery/Add Album no toolbar vazio).
* Adiciona pointer-events:none no preview para que cliques cheguem ao wrapper do Gutenberg.
* Adiciona suporte a alinhamentos wide e full no bloco.
* Adiciona strings changeGalleryButton e changeAlbumButton no GalleryBlock.php.
* Atualiza block-editor.css com layout de preview-label, pointer-events fix e estilos do botao Change.

= 0.26.6 =
* Corrige categoria do bloco Gutenberg de "widgets" para "media" para aparecer na secao Media do inseridor.
* Expande keywords do bloco: gallery, album, photos, images, ml gallery pro.
* Preserva todo o comportamento de preview, insercao e sidebar existente.

= 0.26.5 =
* Adiciona botoes "Add Gallery" e "Add Album" no editor de blocos Gutenberg com modal de selecao direto no canvas.
* Adiciona botoes equivalentes na BlockControls toolbar do bloco para acesso rapido.
* Adiciona botoes secundarios no painel lateral (InspectorControls) para conveniencia.
* Localiza strings addGalleryButton, addAlbumButton, insertGalleryTitle, insertAlbumTitle e insertAction no GalleryBlock.php.
* Atualiza block-editor.css com estilos para os novos botoes e modal.

= 0.26.4 =
* Corrige docblocks orfaos no Ajax.php (deactivate_license, factory_reset, post() e regenerate_all_local_items).
* Corrige docblock errado em Plugin.php no metodo cron_fire_after_items_stored.
* Aplica sanitizacao de entrada (sanitize_text_field) nos campos de formulario admin-post da galeria e do album.
* Corrige logica do add_editor_buttons para nao passar pelo check de CPT quando a tela nao e editor de post.
* Sincroniza versao em todos os pontos exigidos pelo AGENT_RULES.md.
= 0.23.25 =
* Blinda o hook mlgp_after_items_stored contra saida indevida para preservar JSON no AJAX de importacao em lote.

= 0.23.24 =
* Corrige importacao de pasta do servidor com JSON seguro, lotes menores, log de erro real e preservacao do hook mlgp_after_items_stored por lote.


= 0.23.22 =
* ajusta a toolbar de galerias para manter contadores, ordenacao, busca e botao na mesma linha no desktop
* reduz o titulo administrativo e troca as thumbs da lista para formato horizontal com alinhamento refinado
* preserva o acesso ao editor completo e o restante das correcoes administrativas sem tocar no frontend

= 0.23.20 =
* restaura o botao Editar da lista de galerias para abrir o editor completo de gerenciamento
* ajusta o padrao de ordenacao para ID descendente quando nao houver preferencia salva
* remove o label visual do dropdown de ordenacao para manter a toolbar alinhada

= 0.23.19 =
* restaura o acesso direto a Licenca no menu e nas abas do painel sem alterar o motor de licenciamento
* normaliza status published como publish para leitura, gravacao e exibicao administrativa como Publicado
* melhora a listagem administrativa de galerias com toolbar alinhada, titulos menores e miniaturas quadradas

= 0.23.18 =
* corrige o texto do botao Voltar para a colecao no frontend sem reaproveitar rotulo antigo
* organiza o controle de ativar/desativar junto das opcoes do botao no painel
* preserva a heranca visual do tema quando as cores personalizadas estao vazias

= 0.23.17 =
* adiciona ordenacao visivel tambem na tela moderna de Gerenciar galerias
* remove chamada inexistente openGalleryCreator no fluxo Add Images
* completa o controle do botao Voltar para a colecao com borda e hover configuraveis sem herdar as cores do plugin

= 0.23.16 =
* adiciona controle administrativo do botao de navegacao do album no frontend
* permite ativar/desativar, alinhar, posicionar no topo/rodape/ambos e configurar cores sem sobrescrever o tema quando vazias
* preserva UTF-8/PT-BR e restaura a base administrativa da versao 0.23.14 antes de aplicar o controle do botao

= 0.23.15 =
* pacote descartado por regressao de encoding no admin

= 0.23.14 =
* confirma as queries administrativas de galerias e albuns com apenas um ORDER BY dinamico por SQL
* mantem a ordenacao persistente sem alterar frontend, Grid, Grid Plus, AJAX ou estrutura de banco

= 0.23.13 =
* adiciona ordenacao persistente por SQL para as listas administrativas de galerias e albuns
* sincroniza versionamento do cabecalho, constante interna e readme
* remove codigo de debug do admin que chamava acoes AJAX inexistentes
* corrige restauracao de texto dos botoes destrutivos no admin
* torna a limpeza de diretorios antigos mais restrita e preserva a licenca no reset de fabrica

= 0.22.92 =
* Isola Grid Plus apenas no print de álbum e restaura o fluxo original dos layouts existentes.


= 0.22.67 =

* reorganiza a listagem de Gerenciar galerias para o mesmo padrao visual de Albuns, com uma galeria por linha
* ajusta thumb, bloco de informacoes e acoes para evitar estouro e melhorar leitura da lista
* adiciona edicao em lote de ALT no manager de imagens, com substituir e limpar



= 0.22.25 =

* adiciona acao explicita para excluir todas as galerias com limpeza completa das imagens vinculadas
* adiciona acao explicita para excluir todas as imagens mantendo a estrutura das galerias
* expõe a zona de limpeza total na aba Ferramentas das configuracoes com reset de fabrica visivel

= 0.22.13 =

* corrige a integracao com a License Hub para enviar os campos reais esperados pelo servidor: domain, site_url, home_url, admin_email e site_fingerprint
* ajusta a validacao para ativar no servidor com bind correto do site e corrige a desativacao para comunicar a Hub antes de limpar o estado local
* preserva o slug canonico `ml-gallery-pro` no pacote final desta atualizacao, evitando repetir os fantasmas causados por empacotamentos antigos fora do slug oficial

= 0.22.12 =

* cria o modulo de licenca/serial inspirado no ML Media Optimizer com painel proprio e chamadas AJAX dedicadas
* conecta o HUD de validacao ao estado da licenca (plano Free/Full + mensagens) e expõe o mesmo status no dashboard
* protege acoes premium da aba de validacao via `is_full_license_active()` e libera a UI completa apenas apos validacao

= 0.22.11 =

* reduz a escala tipografica do hero e dos destaques do dashboard para um admin mais equilibrado
* conecta a HUD do dashboard ao relatorio real de validacao no carregamento inicial
* mantém a leitura comercial do painel sem deixar a validacao solta do estado da base

= 0.22.10 =

* refina o dashboard com entrada mais comercial, leitura de saude da base e proximos passos mais claros
* destaca validacao, colecoes e fluxo guiado como acoes principais do painel
* melhora a hierarquia visual do admin com novos cards de contexto e apresentacao mais curta do produto

= 0.22.9 =

* remove o visual de botao dos shortcodes no admin e no editor, mantendo apenas o shortcode clicavel para copiar
* melhora o alinhamento das linhas de galerias e albuns recentes para um acabamento mais profissional
* redistribui o card do manager de imagens com coluna lateral de acoes e campos mais compactos, reduzindo a altura visual do container

= 0.22.8 =

* corrige a linha de atualizacao acima da 0.22.4 com versao interna sincronizada entre cabecalho e assets
* reempacota o plugin em formato seguro para WordPress, com estrutura interna padrao `ml-gallery-pro/`
* preserva a base funcional da 0.22.4 como ponto confiavel para a proxima rodada de ajustes visuais

= 0.22.4 =

* suaviza a interface do admin com shortcodes mais clean, sem fundo preto pesado, e copia direta ao clicar no proprio shortcode
* reduz o peso visual do card de storage no dashboard e na tela de galerias, evitando caminho gigante com cara de metrica quebrada
* baixa o tamanho padrao dos titulos principais para um baseline mais limpo e comercial em galerias e albuns

= 0.22.3 =

* corrige a grade de albuns para que a largura configurada da capa de exibicao passe a controlar de verdade o tamanho visual do card no frontend
* melhora o comportamento da colecao de albuns em desktop, tablet e mobile, respeitando melhor as dimensoes configuradas

= 0.22.2 =

* torna opcionais o titulo principal e a descricao da galeria, com controle global nas configuracoes e override por galeria no editor
* corrige a persistencia das configuracoes por abas para evitar que campos ocultos zeren outras opcoes ao salvar
* restaura o lightbox como default seguro nas atualizacoes recentes, evitando que ele seja desativado por um save parcial das configuracoes
* melhora o frontend de albuns para respeitar melhor largura e altura configuradas da capa de exibicao

= 0.22.1 =

* corrige o empacotamento do ZIP para distribuicao em servidor Linux, garantindo estrutura interna padrao `ml-gallery-pro/` com caminhos compatveis com o WordPress
* mantem as melhorias da rodada anterior em configuracoes por setores, ocultacao global de titulos e manager mais comercial

= 0.22.0 =

* reorganiza a tela de configuracoes em setores com abas no topo, inspirada no fluxo mais claro de settings do NGG
* adiciona chave global para ocultar titulos em tudo no frontend, incluindo galerias, albuns, cards e origem das galerias por tag
* compacta o manager de imagens com acoes em lote por grupos, deixando a barra mais comercial e mais pratica para acervos grandes
* faz um passe de refinamento em PT-BR nos blocos principais desta rodada

= 0.21.0 =

* melhora a capa de exibicao dos albuns com largura e altura configuraveis no global e por album
* adiciona acoes em lote reais no manager para substituir e limpar titulos e legendas
* reorganiza a barra do manager em blocos mais comerciais para fluxo de acervo grande

= 0.20.3 =

* adiciona controle global para altura padrao e modo de encaixe da capa de exposicao dos albuns
* adiciona override por album no manager para decidir se a capa mostra a imagem inteira ou recorta para preencher
* corrige o frontend dos cards de album para deixar de herdar o crop fixo da galeria e respeitar a nova janela visual configuravel

= 0.20.2 =

* remove a duplicidade da tela de albuns, concentrando a experiencia em lista + manager sem bloco repetido de resumo
* adiciona controles reais de frontend do album no manager, incluindo titulo principal, descricao, titulos dos cards, descricoes, paginacao e cantos arredondados
* limpa os defaults do album para um visual mais comercial, sem titulo/descricao forçados no topo e sem arredondamento ligado por padrao
* corrige a estrutura interna da versao do plugin para manter cabecalho e constante sincronizados

= 0.20.1 =

* desliga por padrao os filtros de busca/tag no frontend e transforma esse recurso em opcional por galeria ou configuracao global
* desliga por padrao a exibicao de titulos, legendas e tags sobre as imagens, deixando tudo isso opcional e controlavel no editor
* adiciona controle global para novos padroes visuais de titulos, legendas e tags das imagens no frontend
* evita que galerias novas nascam com overlay editorial forcado em presets como mosaic, tile e filmstrip

= 0.20.0 =

* refaz o frontend de albuns para sair em colecao/grid de cards, sem hero inflado, com visual mais consistente com o shortcode de galerias
* elimina a duplicidade do breadcrumb na raiz do album, exibindo navegacao apenas quando houver profundidade real na colecao
* reorganiza o manager de imagens com barra de operacoes em lote mais compacta, horizontal e profissional
* remove a busca/filtro visual desnecessaria dessa tela de edicao para manter foco total no gerenciamento das imagens

= 0.19.1 =

* corrige o cadastro de albuns com fallback server-side em `admin-post`, evitando tela branca quando o submit nativo escapar do JavaScript
* adiciona rota segura, nonce e redirect correto de volta para a tela de albuns com o album ja aberto no manager
* reforca tambem o formulario base de galerias com `POST` seguro e endpoint explicito no admin

= 0.19.0 =

* adiciona preset global reutilizavel para novas galerias, aplicado automaticamente no editor a partir das configuracoes do produto
* adiciona filtros de frontend por busca e tag nas galerias em grid, masonry, mosaic, tile e justified
* aplica os filtros no servidor antes da paginacao, preservando navegacao, links e acervos grandes com mais consistencia

= 0.18.0 =

* adiciona bloco nativo do editor do WordPress para inserir `galeria`, `album` ou `tag` sem shortcode manual
* inclui preview dinamico do bloco no editor reaproveitando o motor real de renderizacao do plugin
* adiciona controles principais de layout, navegacao, paginacao, conteudo e tipografia direto no inspector do bloco

= 0.17.0 =

* adiciona `presets visuais por galeria` no editor para acelerar a configuracao comercial dos layouts
* fortalece o frontend de `albuns/colecoes` com hero visual, mosaic de capas e estatisticas da colecao
* prepara o fluxo para evolucoes futuras de presets e temas de exibicao sem quebrar o editor atual

= 0.16.0 =

* adiciona os novos display types `Tile` e `Filmstrip` no editor, na persistencia e no frontend
* melhora a opcao de `setas` no slideshow, removendo tambem as setas da faixa de miniaturas quando desativadas
* amplia a linha visual do frontend com novos layouts mais comerciais para aproximar o produto do ecossistema NGG

= 0.15.1 =

* corrige o `Justified` no responsivo, evitando que as linhas virem faixas muito baixas em telas estreitas
* troca o comportamento mobile do `Justified` para uma grade mais robusta, preservando melhor a leitura das imagens

= 0.15.0 =

* transforma a faixa de miniaturas do `Slideshow` em uma trilha unica horizontal com navegacao lateral, evitando a quebra em varias linhas
* centraliza automaticamente a miniatura ativa dentro da trilha durante a navegacao entre os slides
* adiciona suporte global a PNG personalizado para `seta anterior` e `seta proxima`, mantendo o icone nativo do plugin como fallback

= 0.14.0 =

* corrige o `Slideshow`, impedindo o empilhamento vertical dos slides no frontend
* adiciona controle global e por galeria para exibir ou ocultar `setas` e `miniaturas` no slideshow
* reforca o modo `Mosaic` com tiles mais estaveis e conteudo sobreposto sem bloquear a abertura da imagem

= 0.13.2 =

* corrige o preenchimento dos tiles no modo `Mosaic`, evitando cards vazios e blocos colapsados no frontend real
* reforca a camada de sobreposicao do conteudo no mosaico e elimina renderizacao vazia quando nao ha texto para exibir

= 0.13.1 =

* remove a duplicidade visual da tela de edicao, escondendo cards e listagens enquanto a galeria esta aberta no manager
* limpa a tela `Add Images` durante a edicao para manter foco apenas no editor da galeria

= 0.13.0 =

* adiciona o novo display type `Mosaic` com composicao visual mais proxima de galeria comercial
* melhora o `Masonry` e remove duplicidade visual da tela de galerias quando uma galeria esta aberta no editor
* refaz o `Slideshow` com setas reais de navegacao e trilha de miniaturas clicaveis
* reforca a inicializacao do frontend para casos em que o tema injeta ou re-renderiza galerias apos o carregamento inicial

= 0.12.1 =

* corrige o falso rodape branco dos cards quando titulos e legendas estao desligados no frontend
* melhora o comportamento visual do `Masonry`, removendo a quebra que fazia a galeria parecer grid comum
* adiciona controle global e por galeria para ligar/desligar a paginacao e definir quantas imagens aparecem por pagina
* adiciona controle global e por galeria para tamanho e cor do titulo principal e dos titulos das imagens
* inclui navegacao de colecao em albuns com breadcrumb, abertura de subalbum e abertura de galeria dentro do shortcode do album

= 0.11.0 =

* adiciona os modos de exibicao `Masonry` e `Justified` no editor, no shortcode e no frontend
* adiciona override por galeria para usar cantos arredondados ou vivos, sem depender apenas da configuracao global
* inclui controle por galeria para altura da linha no layout `Justified`
* consolida o frontend para uma linha visual mais comercial, mantendo compatibilidade com lightbox e shortcodes atuais

= 0.10.1 =

* corrige o espaco branco abaixo dos thumbs com renderizacao de imagem mais robusta no frontend
* adiciona opcao global para arredondar ou zerar os cantos das galerias e thumbs
* refina o visual dos cards para um layout mais limpo e mais proximo da linguagem comercial desejada

= 0.10.0 =

* painel de configuracoes ampliado com perfis reais de imagem para thumb, medium e large
* configuracao de watermark textual com opacidade e posicao, integrada ao motor local de geracao
* ferramenta de regeneracao global da biblioteca local a partir das configuracoes atuais
* acoes em lote novas no manager para rotacionar 90 graus para a esquerda ou direita
* rotas AJAX e mensagens operacionais consolidadas para o motor de imagem comercial

= 0.9.3 =

* corrige a persistencia de uploads grandes em lotes, com tratamento mais seguro de nomes de arquivo e retorno de erro mais claro
* impede que a galeria suma da interface quando um lote falha no envio ou no registro
* ajusta consultas de galerias e albuns para listagem segura em ambientes com SQL mais estrito

= 0.9.2 =
* Correcao do upload do computador para galerias grandes, com envio automatico em lotes internos em vez de uma unica requisicao
* Criacao de galeria com centenas ou milhares de imagens agora respeita os limites por requisicao do servidor sem cortar o total importado
* Tratamento de erro aprimorado para informar progresso parcial caso um lote falhe no meio do processo

= 0.9.1 =
* Todos os retornos de sucesso e erro do admin e do manager passaram a usar toast no canto superior direito
* Toasts padronizados com verde para sucesso, vermelho para erro e auto fechamento em 5 segundos

= 0.9.0 =
* Importacao por pasta do servidor em raizes autorizadas, tanto na criacao da galeria quanto no manager da galeria existente
* Acoes em lote ampliadas com adicionar tags, substituir tags, limpar tags e regenerar previews das imagens locais
* Ferramentas operacionais no manager para consolidar fluxo de acervo proprio em `wp-content/ml-gallery` sem depender da midia do WordPress

= 0.8.0 =
* Manager de imagens com filtros por busca, visibilidade e tag dentro da galeria
* Reordenacao por drag and drop no manager, com setas mantidas como fallback
* Paginacao real no frontend para galerias e galerias dinamicas por tag, com suporte a `per_page` e navegacao por pagina

= 0.7.0 =
* Motor de exibicao base com `grid`, `slideshow` e `image browser` no shortcode
* Configuracoes por galeria para colunas, espaco, titulos, legendas e autoplay
* Tags por imagem no manager e catalogo de tags com shortcode global `[ml_gallery type="tag" tag="slug"]`
* Nova aba `Tags` no admin para acompanhar cobertura e reutilizar shortcodes por assunto

= 0.6.0 =
* Manager real de albuns com abertura dedicada, estrutura persistida e shortcode padrao por colecao
* Vinculo de galerias e subalbuns com ordenacao manual e protecao contra ciclos
* Fluxo consolidado para salvar dados do album e estrutura da colecao no mesmo painel

= 0.5.1 =
* Nova tela dedicada `Add Images` no admin para criar galeria e subir imagens no mesmo fluxo
* Remocao da logo no menu lateral e limpeza do cabecalho para evitar duplicidade visual
* Ajustes no manager de galerias para reduzir espacos vazios e concentrar o fluxo principal

= 0.5.0 =
* Importacao de imagens por pasta local no manager da galeria
* Importacao de ZIP no fluxo de criar galeria e no manager existente
* Selecao multipla de imagens com acoes em massa para exibir, ocultar e excluir
* Fluxo admin mais proximo do gerenciador estilo NextGEN, com upload em storage proprio

= 0.4.0 =
* Navegacao por abas em todas as telas do plugin
* Dashboard de galerias refeito com busca, capa e shortcode
* Modal de criacao de galeria com upload multiplo no mesmo fluxo
* Novo shortcode simplificado `[ml_gallery id="123"]`
* Alias para album com `[ml_gallery type="album" id="123"]`

= 0.3.0 =
* Novo storage proprio em diretorio `ml-gallery` dentro de `wp-content`
* Upload AJAX direto de imagens sem usar a biblioteca de midia do WordPress
* Variantes locais para preview e frontend
* Compatibilidade mantida com itens antigos baseados em attachment
* Upgrade automatico de estrutura e banco ao atualizar o plugin

= 0.2.1 =
* Correcao robusta do cadastro de galeria para impedir tela em branco por submit nativo
* Fallback server-side com redirect seguro de volta para a tela de galerias
* Reabertura automatica da galeria apos salvar e entrada imediata no upload
* Atualizacao visual do painel admin para o padrao-base dos plugins ML

= 0.2.0 =
* Editor de galeria com selecao de imagens pela midia do WordPress
* Persistencia de capa, ordenacao e metadados basicos por imagem
* Refinos de frontend para alt, lazy load e capa de itens de album

= 0.1.0 =
* Base inicial instalavel do produto
