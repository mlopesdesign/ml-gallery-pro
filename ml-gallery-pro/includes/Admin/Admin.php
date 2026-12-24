<?php
/**
 * Admin screens and assets.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Admin;

use MLGP\Database\Repository;
use MLGP\License\Manager;
use MLGP\Media\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	/**
	 * Repository instance.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * License manager.
	 *
	 * @var Manager
	 */
	private $license_manager;

	/**
	 * Registered hooks.
	 *
	 * @var array<int, string>
	 */
	private $hook_suffixes = [];

	/**
	 * Constructor.
	 *
	 * @param Repository $repository Shared repository.
	 * @param Manager    $license_manager Shared license manager.
	 */
	public function __construct( Repository $repository, Manager $license_manager ) {
		$this->repository      = $repository;
		$this->license_manager = $license_manager;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_init', [ $this, 'init' ] );
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_post_mlgp_save_gallery_form', [ $this, 'handle_gallery_form_submit' ] );
		add_action( 'admin_post_mlgp_save_album_form', [ $this, 'handle_album_form_submit' ] );
		add_action( 'media_buttons', [ $this, 'add_editor_buttons' ] );
	}

	/**
	 * Initialization.
	 *
	 * @return void
	 */
	public function init(): void {
		// Placeholder for initial setup if needed.
	}

	/**
	 * Registers admin menu and submenus.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$capability = 'manage_options';

		$this->hook_suffixes[] = add_menu_page(
			__( 'ML Gallery Pro', 'ml-gallery-pro' ),
			__( 'ML Gallery Pro', 'ml-gallery-pro' ),
			$capability,
			'mlgp-dashboard',
			[ $this, 'render_page' ],
			'dashicons-format-gallery',
			58
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Painel', 'ml-gallery-pro' ),
			__( 'Painel', 'ml-gallery-pro' ),
			$capability,
			'mlgp-dashboard',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Galerias', 'ml-gallery-pro' ),
			__( 'Galerias', 'ml-gallery-pro' ),
			$capability,
			'mlgp-galleries',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Adicionar imagens', 'ml-gallery-pro' ),
			__( 'Adicionar imagens', 'ml-gallery-pro' ),
			$capability,
			'mlgp-add-images',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Álbuns', 'ml-gallery-pro' ),
			__( 'Álbuns', 'ml-gallery-pro' ),
			$capability,
			'mlgp-albums',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Tags', 'ml-gallery-pro' ),
			__( 'Tags', 'ml-gallery-pro' ),
			$capability,
			'mlgp-tags',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Configurações', 'ml-gallery-pro' ),
			__( 'Configurações', 'ml-gallery-pro' ),
			$capability,
			'mlgp-settings',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Licença', 'ml-gallery-pro' ),
			__( 'Licença', 'ml-gallery-pro' ),
			$capability,
			'mlgp-license',
			[ $this, 'render_page' ]
		);

		$this->hook_suffixes[] = add_submenu_page(
			'mlgp-dashboard',
			__( 'Diagnóstico', 'ml-gallery-pro' ),
			__( 'Diagnóstico', 'ml-gallery-pro' ),
			$capability,
			'mlgp-diagnostics',
			[ $this, 'render_diagnostics_page' ]
		);
	}

	/**
	 * Enqueues admin assets.
	 *
	 * @param string $hook_suffix Current hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$is_post_editor = in_array( $hook_suffix, [ 'post.php', 'post-new.php' ], true );

		// Auditoria, Assinantes e Reconhecimento facial tem os proprios scripts, mas o mesmo visual.
		if ( ! $is_post_editor && ! in_array( $hook_suffix, $this->hook_suffixes, true ) && preg_match( '/_page_mlgp-(audit|members|faces)$/', $hook_suffix ) ) {
			wp_enqueue_style( 'mlgp-admin', MLGP_URL . 'assets/css/admin.css', [], MLGP_VERSION );
		}

		if ( ! $is_post_editor && ! in_array( $hook_suffix, $this->hook_suffixes, true ) ) {
			return;
		}

		$page           = $this->detect_page();
		$active_gallery = in_array( $page, [ 'mlgp-galleries', 'mlgp-add-images' ], true ) ? $this->get_requested_gallery_id() : 0;
		$active_album   = 'mlgp-albums' === $page ? $this->get_requested_album_id() : 0;
		$notice         = $this->get_notice_payload();

		wp_enqueue_style(
			'mlgp-admin',
			MLGP_URL . 'assets/css/admin.css',
			[],
			MLGP_VERSION
		);

		wp_enqueue_script(
			'mlgp-admin',
			MLGP_URL . 'assets/js/admin.js',
			[],
			MLGP_VERSION,
			true
		);

		wp_enqueue_script(
			'mlgp-gallery-editor',
			MLGP_URL . 'assets/js/gallery-editor.js',
			[ 'mlgp-admin' ],
			MLGP_VERSION,
			true
		);

		if ( 'mlgp-settings' === $page ) {
			wp_enqueue_media();
		}

		wp_localize_script(
			'mlgp-admin',
			'MLGPAdmin',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'colors'    => \MLGP\Core\Colors::for_admin(),
				'nonce'     => wp_create_nonce( 'mlgp_admin_nonce' ),
				'page'      => $page,
				'pluginUrl' => MLGP_URL,
				'siteUrl'   => home_url(),
				'version'   => MLGP_VERSION,
				'sorting'   => [
					'galleries' => Repository::resolve_user_sort_mode( 'mlgp_gallery_sort_mode', Repository::DEFAULT_GALLERY_SORT_MODE ),
					'albums'    => Repository::resolve_user_sort_mode( 'mlgp_album_sort_mode', Repository::DEFAULT_ALBUM_SORT_MODE ),
				],
				'pageUrls'  => [
					'dashboard' => $this->get_admin_page_url( 'mlgp-dashboard' ),
					'galleries' => $this->get_admin_page_url( 'mlgp-galleries' ),
					'addImages' => $this->get_admin_page_url( 'mlgp-add-images' ),
					'albums'    => $this->get_admin_page_url( 'mlgp-albums' ),
					'tags'      => $this->get_admin_page_url( 'mlgp-tags' ),
					'settings'  => $this->get_admin_page_url( 'mlgp-settings' ),
					'license'   => $this->get_admin_page_url( 'mlgp-license' ),
				],
				'formEndpoints' => [
					'gallerySave' => admin_url( 'admin-post.php' ),
					'albumSave'   => admin_url( 'admin-post.php' ),
				],
				'formNonce'  => wp_create_nonce( 'mlgp_gallery_form_action' ),
				'albumFormNonce' => wp_create_nonce( 'mlgp_album_form_action' ),
				'activeGalleryId' => $active_gallery,
				'activeAlbumId'   => $active_album,
				'isPostEditor'    => $is_post_editor,
				'uploadBatchSize' => $this->get_upload_batch_size(),
				'storageLabel' => wp_normalize_path( str_replace( wp_normalize_path( trailingslashit( ABSPATH ) ), '', wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . Storage::BASE_DIRNAME ) ) ),
				'serverImportRoots' => $this->repository->get_server_import_sources(),
				'albumList'         => $this->repository->get_album_options_for_filter(),
				'notice'     => $notice,
				'settings'  => $this->repository->get_settings(),
				'license'   => $this->license_manager->build_payload(),
				'strings'   => [
					'confirmDeleteGallery' => __( 'Deseja realmente excluir esta galeria?', 'ml-gallery-pro' ),
					'confirmDeleteAlbum'   => __( 'Deseja realmente excluir este álbum?', 'ml-gallery-pro' ),
					'confirmDeleteSelectedGalleries' => __( 'Deseja realmente excluir as galerias selecionadas?', 'ml-gallery-pro' ),
					'confirmDeleteAllGalleries' => __( 'Deseja excluir todas as galerias? Esta ação também exclui todas as imagens vinculadas e não pode ser desfeita.', 'ml-gallery-pro' ),
					'confirmDeleteAllImages' => __( 'Deseja excluir todas as imagens do plugin e manter apenas a estrutura das galerias? Esta ação não pode ser desfeita.', 'ml-gallery-pro' ),
					'confirmDeleteSelectedAlbums' => __( 'Deseja realmente excluir os álbuns selecionados?', 'ml-gallery-pro' ),
					'confirmFactoryReset' => __( 'Deseja resetar o plugin para o estado de fábrica? Esta ação exclui galerias, imagens, álbuns, tags, configurações e armazenamento local do plugin. Esta operação não pode ser desfeita.', 'ml-gallery-pro' ),
					'confirmDiscardChanges'=> __( 'Existem alterações não salvas na galeria. Deseja continuar mesmo assim?', 'ml-gallery-pro' ),
					'saveSuccess'          => __( 'Registro salvo com sucesso.', 'ml-gallery-pro' ),
					'deleteSuccess'        => __( 'Registro excluído com sucesso.', 'ml-gallery-pro' ),
					'galleryItemsSaved'    => __( 'Itens da galeria salvos com sucesso.', 'ml-gallery-pro' ),
					'galleryImagesAdded'   => __( 'Imagens enviadas com sucesso.', 'ml-gallery-pro' ),
					'galleryOpenUpload'    => __( 'Galeria salva. Agora envie as imagens para o diretório próprio do plugin.', 'ml-gallery-pro' ),
					'selectFilesFirst'     => __( 'Selecione ao menos uma imagem válida para enviar.', 'ml-gallery-pro' ),
					'uploadingImages'      => __( 'Enviando imagens...', 'ml-gallery-pro' ),
					'creatingGallery'      => __( 'Criando galeria...', 'ml-gallery-pro' ),
					'creatingGalleryUpload'=> __( 'Criando galeria e enviando imagens...', 'ml-gallery-pro' ),
					'creatingGalleryZip'   => __( 'Criando galeria e importando ZIP...', 'ml-gallery-pro' ),
					'importingZip'         => __( 'Importando ZIP...', 'ml-gallery-pro' ),
					'uploadStorageLabel'   => __( 'As imagens desta galeria ficam em armazenamento próprio do plugin.', 'ml-gallery-pro' ),
					'selectGalleryFirst'   => __( 'Salve ou selecione uma galeria antes de gerenciar imagens.', 'ml-gallery-pro' ),
					'selectItemsFirst'     => __( 'Selecione pelo menos uma imagem da galeria para continuar.', 'ml-gallery-pro' ),
					'selectZipFirst'       => __( 'Selecione um arquivo ZIP válido para importar.', 'ml-gallery-pro' ),
					'searchGalleriesPlaceholder' => __( 'Buscar galerias...', 'ml-gallery-pro' ),
					'galleryCreated'       => __( 'Galeria criada com sucesso.', 'ml-gallery-pro' ),
					'galleryCreatedWithImages' => __( 'Galeria criada e imagens enviadas com sucesso.', 'ml-gallery-pro' ),
					'galleryCreatedWithZip' => __( 'Galeria criada e ZIP importado com sucesso.', 'ml-gallery-pro' ),
					'editorChangesSaved'   => __( 'Alterações da galeria salvas com sucesso.', 'ml-gallery-pro' ),
					'copyShortcode'        => __( 'Copiar shortcode', 'ml-gallery-pro' ),
					'shortcodeCopied'      => __( 'Shortcode copiado.', 'ml-gallery-pro' ),
					'newGalleryTitle'      => __( 'Adicionar nova galeria', 'ml-gallery-pro' ),
					'newGalleryDescription'=> __( 'Crie a galeria e envie imagens do computador, de uma pasta local ou de um ZIP no mesmo fluxo, com armazenamento próprio do plugin e shortcode automático.', 'ml-gallery-pro' ),
					'createGalleryAction'  => __( 'Criar galeria', 'ml-gallery-pro' ),
					'createGalleryAndUploadAction' => __( 'Criar galeria e enviar imagens', 'ml-gallery-pro' ),
					'createGalleryAndImportZipAction' => __( 'Criar galeria e importar ZIP', 'ml-gallery-pro' ),
					'createEmptyGalleryAction' => __( 'Criar galeria vazia', 'ml-gallery-pro' ),
					'computerUploadAction' => __( 'Computador', 'ml-gallery-pro' ),
					'computerUploadHint'   => __( 'Selecionar imagens avulsas', 'ml-gallery-pro' ),
					'importFolderAction'   => __( 'Importar pasta', 'ml-gallery-pro' ),
					'importFolderHint'     => __( 'Ler imagens de uma pasta local', 'ml-gallery-pro' ),
					'importZipAction'      => __( 'Importar ZIP', 'ml-gallery-pro' ),
					'importZipHint'        => __( 'Criar a galeria a partir de um arquivo ZIP', 'ml-gallery-pro' ),
					'serverImportAction'   => __( 'Pasta do servidor', 'ml-gallery-pro' ),
					'serverImportHint'     => __( 'Importar imagens de uma pasta já existente no servidor', 'ml-gallery-pro' ),
					'serverImportRootLabel'=> __( 'Raiz autorizada', 'ml-gallery-pro' ),
					'serverImportPathLabel'=> __( 'Pasta relativa', 'ml-gallery-pro' ),
					'serverImportPathHint' => __( 'Informe a pasta relativa dentro da raiz selecionada.', 'ml-gallery-pro' ),
					'serverImportPathPlaceholder' => __( 'ex: clientes/evento-a', 'ml-gallery-pro' ),
					'serverImportButton'   => __( 'Importar pasta do servidor', 'ml-gallery-pro' ),
					'createGalleryAndImportServerAction' => __( 'Criar galeria e importar pasta do servidor', 'ml-gallery-pro' ),
					'creatingGalleryServer'=> __( 'Criando galeria e importando pasta do servidor...', 'ml-gallery-pro' ),
					'galleryCreatedWithServer' => __( 'Galeria criada e pasta do servidor importada com sucesso.', 'ml-gallery-pro' ),
					'galleryServerImported'=> __( 'Pasta do servidor importada com sucesso.', 'ml-gallery-pro' ),
					'selectServerPathFirst'=> __( 'Informe a pasta relativa do servidor antes de continuar.', 'ml-gallery-pro' ),
					'dropFilesHint'        => __( 'Arraste imagens ou clique para selecionar', 'ml-gallery-pro' ),
					'dropFolderHint'       => __( 'Selecione uma pasta local com imagens', 'ml-gallery-pro' ),
					'dropZipHint'          => __( 'Arraste um arquivo ZIP ou clique para selecionar', 'ml-gallery-pro' ),
					'comingSoon'           => __( 'Em breve', 'ml-gallery-pro' ),
					'imagesSelected'       => __( 'arquivo(s) selecionado(s)', 'ml-gallery-pro' ),
					'noGalleryFound'       => __( 'Nenhuma galeria encontrada para a busca aplicada.', 'ml-gallery-pro' ),
					'galleryManagerTitle'  => __( 'Gerenciador de galerias', 'ml-gallery-pro' ),
					'galleryManagerDescription' => __( 'Crie, localize e gerencie galerias com shortcode pronto, capa, upload por arquivo, pasta local ou ZIP direto no diretório próprio do plugin.', 'ml-gallery-pro' ),
					'addImagesPageTitle'   => __( 'Adicionar imagens e gerar galeria', 'ml-gallery-pro' ),
					'addImagesPageDescription' => __( 'Fluxo direto para criar a galeria, subir imagens do computador, pasta ou ZIP e sair com shortcode pronto no mesmo passo.', 'ml-gallery-pro' ),
					'addImagesPrimaryAction' => __( 'Criar galeria com imagens', 'ml-gallery-pro' ),
					'openGalleryManagerAction' => __( 'Abrir gerenciador da galeria', 'ml-gallery-pro' ),
					'backToGalleriesAction' => __( 'Voltar para galerias', 'ml-gallery-pro' ),
					'gallerySettingsSaved' => __( 'Dados da galeria salvos com sucesso.', 'ml-gallery-pro' ),
					'galleryZipImported'   => __( 'ZIP importado com sucesso.', 'ml-gallery-pro' ),
					'bulkSelectAll'        => __( 'Selecionar tudo', 'ml-gallery-pro' ),
					'bulkClearSelection'   => __( 'Limpar seleção', 'ml-gallery-pro' ),
					'bulkShowSelected'     => __( 'Exibir', 'ml-gallery-pro' ),
					'bulkHideSelected'     => __( 'Ocultar', 'ml-gallery-pro' ),
					'bulkDeleteSelected'   => __( 'Excluir', 'ml-gallery-pro' ),
					'bulkAppendTags'       => __( 'Adicionar tags', 'ml-gallery-pro' ),
					'bulkReplaceTags'      => __( 'Substituir tags', 'ml-gallery-pro' ),
					'bulkClearTags'        => __( 'Limpar tags', 'ml-gallery-pro' ),
					'bulkRegenerate'       => __( 'Regenerar prévias', 'ml-gallery-pro' ),
					'bulkRotateLeft'       => __( 'Rotacionar 90 esquerda', 'ml-gallery-pro' ),
					'bulkRotateRight'      => __( 'Rotacionar 90 direita', 'ml-gallery-pro' ),
					'bulkTagsPlaceholder'  => __( 'evento, capa, destaque', 'ml-gallery-pro' ),
					'bulkTagsRequired'     => __( 'Informe ao menos uma tag para aplicar em lote.', 'ml-gallery-pro' ),
					'bulkActionSuccess'    => __( 'Ação em massa aplicada com sucesso.', 'ml-gallery-pro' ),
					'confirmDeleteSelectedItems' => __( 'Deseja excluir as imagens selecionadas?', 'ml-gallery-pro' ),
					'confirmRegenerateSelectedItems' => __( 'Deseja regenerar as prévias das imagens selecionadas?', 'ml-gallery-pro' ),
					'confirmRotateLeftSelectedItems' => __( 'Deseja rotacionar 90 graus para a esquerda as imagens selecionadas?', 'ml-gallery-pro' ),
					'confirmRotateRightSelectedItems' => __( 'Deseja rotacionar 90 graus para a direita as imagens selecionadas?', 'ml-gallery-pro' ),
					'globalRegenerateAction' => __( 'Regenerar toda a biblioteca local', 'ml-gallery-pro' ),
					'globalRegenerateRunning' => __( 'Regenerando toda a biblioteca local...', 'ml-gallery-pro' ),
					'confirmGlobalRegenerate' => __( 'Deseja regenerar todas as prévias locais com os perfis e marca d’água atuais? Essa operação pode levar alguns minutos.', 'ml-gallery-pro' ),
					'genericError'         => __( 'Não foi possível concluir a operação.', 'ml-gallery-pro' ),
					'licenseTitle'         => __( 'Licença', 'ml-gallery-pro' ),
					'licensePlan'          => __( 'Plano', 'ml-gallery-pro' ),
					'licenseStatus'        => __( 'Status', 'ml-gallery-pro' ),
					'licenseValidate'      => __( 'Ativar licença', 'ml-gallery-pro' ),
					'licenseDeactivate'    => __( 'Liberar este site', 'ml-gallery-pro' ),
					'licenseSuccess'       => __( 'Licença atualizada.', 'ml-gallery-pro' ),
					'licenseStartTrial'    => __( 'Começar teste grátis de 30 dias', 'ml-gallery-pro' ),
					'licenseStartTrialHint'=> __( 'O teste grátis libera tudo por 30 dias neste site.', 'ml-gallery-pro' ),
					'licenseProcessing'    => __( 'Conferindo...', 'ml-gallery-pro' ),
					'licenseRemoving'      => __( 'Liberando...', 'ml-gallery-pro' ),
					'licenseError'         => __( 'Não foi possível ativar a licença.', 'ml-gallery-pro' ),
					'licensePlaceholder'   => __( 'ML-XXXXX-XXXXX-XXXXX-XXXXX', 'ml-gallery-pro' ),
					'bulkDeleteSelectedGalleries' => __( 'Excluir galerias selecionadas', 'ml-gallery-pro' ),
					'deleteAllGalleriesAction' => __( 'Excluir todas as galerias', 'ml-gallery-pro' ),
					'deleteAllImagesAction' => __( 'Excluir todas as imagens', 'ml-gallery-pro' ),
					'bulkDeleteSelectedAlbums' => __( 'Excluir álbuns selecionados', 'ml-gallery-pro' ),
					'factoryResetAction'  => __( 'Resetar plugin para o estado de fábrica', 'ml-gallery-pro' ),
					'factoryResetRunning' => __( 'Resetando plugin...', 'ml-gallery-pro' ),
					'factoryResetSuccess' => __( 'Plugin resetado com sucesso.', 'ml-gallery-pro' ),
				],
				'licenseNonce' => wp_create_nonce( 'mlgp_license_action_nonce' ),
			]
		);
	}

	/**
	 * Renders admin page shell.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'ml-gallery-pro' ) );
		}

		$current_page = $this->detect_page();
		$page_meta    = $this->get_page_meta( $current_page );
		$tabs         = $this->get_shell_tabs( $current_page );
		?>
		<div class="wrap mlgp-shell">
			<?php self::render_brand( $page_meta['title'], $page_meta['description'] ); ?>

			<nav class="mlgp-shell__tabs" aria-label="<?php esc_attr_e( 'Navegação do plugin', 'ml-gallery-pro' ); ?>">
				<?php foreach ( $tabs as $tab ) : ?>
					<a class="mlgp-shell__tab <?php echo ! empty( $tab['is_active'] ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $tab['url'] ); ?>">
						<?php echo esc_html( $tab['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="mlgp-shell__content">
				<div id="mlgp-admin-app" data-page="<?php echo esc_attr( $page_meta['page'] ); ?>"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Cabecalho do painel: logo em duas linhas, versao e titulo da tela. O mesmo em todas as telas do plugin.
	 *
	 * @param string $title       Titulo da tela.
	 * @param string $description Texto curto (opcional).
	 * @return void
	 */
	public static function render_brand( string $title, string $description = '' ): void {
		?>
		<div class="mlgp-shell__hero">
			<div class="mlgp-shell__top">
				<div class="mlgp-logo">
					<img src="<?php echo esc_url( MLGP_URL . 'assets/images/logo-symbol.png?ver=' . rawurlencode( MLGP_VERSION ) ); ?>" alt="" width="55" height="78">
					<div><strong>ML Gallery Pro</strong><span><?php esc_html_e( 'Galerias e álbuns', 'ml-gallery-pro' ); ?></span></div>
				</div>
				<div class="mlgp-shell__meta">
					<span class="mlgp-shell__version"><?php echo esc_html( 'v' . MLGP_VERSION ); ?></span>
					<div class="mlgp-shell__tags">
						<span class="mlgp-shell__tag"><?php esc_html_e( 'Painel comercial', 'ml-gallery-pro' ); ?></span>
						<span class="mlgp-shell__tag"><?php esc_html_e( 'Armazenamento próprio', 'ml-gallery-pro' ); ?></span>
						<span class="mlgp-shell__tag"><?php esc_html_e( 'Shortcodes nativos', 'ml-gallery-pro' ); ?></span>
					</div>
				</div>
			</div>
			<div class="mlgp-shell__copy">
				<h1><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $description ) : ?>
					<p><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Adds "Add Gallery" and "Add Album" buttons to the editor toolbar.
	 *
	 * @return void
	 */
	public function add_editor_buttons(): void {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$is_post_editor_screen = in_array( $screen->base, [ 'post', 'page' ], true );
		$is_cpt_editor         = ! $is_post_editor_screen && post_type_supports( (string) get_post_type(), 'editor' );

		if ( ! $is_post_editor_screen && ! $is_cpt_editor ) {
			return;
		}

		printf(
			'<button type="button" class="button mlgp-editor-button" data-mlgp-trigger-picker="gallery" title="%1$s"><span class="wp-media-buttons-icon dashicons dashicons-lightbulb"></span> %2$s</button>',
			esc_attr__( 'Inserir galeria', 'ml-gallery-pro' ),
			esc_html__( 'Inserir galeria', 'ml-gallery-pro' )
		);

		printf(
			'<button type="button" class="button mlgp-editor-button" data-mlgp-trigger-picker="album" title="%1$s"><span class="wp-media-buttons-icon dashicons dashicons-lightbulb"></span> %2$s</button>',
			esc_attr__( 'Inserir álbum', 'ml-gallery-pro' ),
			esc_html__( 'Inserir álbum', 'ml-gallery-pro' )
		);
	}

	/**
	 * Handles gallery form fallback submission.
	 *
	 * @return void
	 */
	public function handle_gallery_form_submit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'ml-gallery-pro' ) );
		}

		$nonce = isset( $_POST['mlgp_gallery_form_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['mlgp_gallery_form_nonce'] ) ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'mlgp_gallery_form_action' ) ) {
			$this->redirect_to_galleries(
				[
					'mlgp_notice'  => 'error',
					'mlgp_message' => __( 'Falha de segurança no cadastro da galeria. Recarregue a tela e tente novamente.', 'ml-gallery-pro' ),
				]
			);
		}

		$gallery = $this->repository->save_gallery(
			[
				'id'          => isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0,
				'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'slug'        => isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'status'      => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'publish',
			]
		);

		if ( is_wp_error( $gallery ) ) {
			$this->redirect_to_galleries(
				[
					'mlgp_notice'  => 'error',
					'mlgp_message' => $gallery->get_error_message(),
				]
			);
		}

		$this->redirect_to_galleries(
			[
				'gallery_id'   => (int) $gallery['id'],
				'mlgp_notice'  => 'success',
				'mlgp_message' => __( 'Galeria salva com sucesso.', 'ml-gallery-pro' ),
			]
		);
	}

	/**
	 * Handles album form fallback submission.
	 *
	 * @return void
	 */
	public function handle_album_form_submit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'ml-gallery-pro' ) );
		}

		$nonce = isset( $_POST['mlgp_album_form_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['mlgp_album_form_nonce'] ) ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'mlgp_album_form_action' ) ) {
			$this->redirect_to_albums(
				[
					'mlgp_notice'  => 'error',
					'mlgp_message' => __( 'Falha de segurança no cadastro do álbum. Recarregue a tela e tente novamente.', 'ml-gallery-pro' ),
				]
			);
		}

		$album = $this->repository->save_album(
			[
				'id'          => isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0,
				'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'slug'        => isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'status'      => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'publish',
			]
		);

		if ( is_wp_error( $album ) ) {
			$this->redirect_to_albums(
				[
					'mlgp_notice'  => 'error',
					'mlgp_message' => $album->get_error_message(),
				]
			);
		}

		$this->redirect_to_albums(
			[
				'album_id'     => (int) $album['id'],
				'mlgp_notice'  => 'success',
				'mlgp_message' => __( 'Álbum salvo com sucesso.', 'ml-gallery-pro' ),
			]
		);
	}

	/**
	 * Detects current plugin page.
	 *
	 * @return string
	 */
	private function detect_page(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'mlgp-dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $page, [ 'mlgp-dashboard', 'mlgp-galleries', 'mlgp-add-images', 'mlgp-albums', 'mlgp-tags', 'mlgp-settings', 'mlgp-license' ], true ) ? $page : 'mlgp-dashboard';
	}

	/**
	 * Returns a plugin admin page URL.
	 *
	 * @param string $page_slug Page slug.
	 * @return string
	 */
	private function get_admin_page_url( string $page_slug ): string {
		return admin_url( 'admin.php?page=' . sanitize_key( $page_slug ) );
	}

	/**
	 * Returns the requested gallery ID when present.
	 *
	 * @return int
	 */
	private function get_requested_gallery_id(): int {
		$gallery_id = isset( $_GET['gallery_id'] ) ? absint( wp_unslash( $_GET['gallery_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $gallery_id > 0 ) {
			return $gallery_id;
		}

		return isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Returns the requested album ID when present.
	 *
	 * @return int
	 */
	private function get_requested_album_id(): int {
		$album_id = isset( $_GET['album_id'] ) ? absint( wp_unslash( $_GET['album_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $album_id > 0 ) {
			return $album_id;
		}

		return isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Returns a sanitized notice payload from the request.
	 *
	 * @return array<string, string>
	 */
	private function get_notice_payload(): array {
		$type    = isset( $_GET['mlgp_notice'] ) ? sanitize_key( wp_unslash( $_GET['mlgp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = isset( $_GET['mlgp_message'] ) ? sanitize_text_field( wp_unslash( $_GET['mlgp_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $message || ! in_array( $type, [ 'success', 'error' ], true ) ) {
			return [];
		}

		return [
			'type'    => $type,
			'message' => $message,
		];
	}

	/**
	 * Returns a safe internal batch size for large computer uploads.
	 *
	 * This is not a user-facing gallery limit. It only slices one large upload
	 * into several requests so the plugin can handle galleries with hundreds or
	 * thousands of images without hitting PHP request caps such as max_file_uploads.
	 *
	 * @return int
	 */
	private function get_upload_batch_size(): int {
		$max_file_uploads = (int) ini_get( 'max_file_uploads' );

		if ( $max_file_uploads <= 0 ) {
			$max_file_uploads = 20;
		}

		if ( $max_file_uploads > 3 ) {
			$max_file_uploads -= 1;
		}

		return max( 1, min( 50, $max_file_uploads ) );
	}

	/**
	 * Redirects back to the galleries page with query arguments.
	 *
	 * @param array<string, string|int> $args Redirect query arguments.
	 * @return void
	 */
	private function redirect_to_galleries( array $args = [] ): void {
		$url = add_query_arg( $args, $this->get_admin_page_url( 'mlgp-galleries' ) );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Redirects back to the albums page with query arguments.
	 *
	 * @param array<string, string|int> $args Redirect query arguments.
	 * @return void
	 */
	private function redirect_to_albums( array $args = [] ): void {
		$url = add_query_arg( $args, $this->get_admin_page_url( 'mlgp-albums' ) );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Returns human page data.
	 *
	 * @param string $page Page slug.
	 * @return array<string, string>
	 */
	private function get_page_meta( string $page ): array {
		$pages = [
			'mlgp-dashboard' => [
				'page'        => 'dashboard',
				'title'       => __( 'Painel', 'ml-gallery-pro' ),
				'description' => __( 'Visão geral do produto com atalhos, status da base instalada, galerias recentes e shortcodes prontos para uso.', 'ml-gallery-pro' ),
			],
			'mlgp-galleries' => [
				'page'        => 'galleries',
				'title'       => __( 'Gerenciar galerias', 'ml-gallery-pro' ),
				'description' => __( 'Crie galerias com upload imediato de imagens, capa, ordenação e shortcode automático, tudo em armazenamento próprio do plugin.', 'ml-gallery-pro' ),
			],
			'mlgp-add-images' => [
				'page'        => 'add-images',
				'title'       => __( 'Adicionar imagens', 'ml-gallery-pro' ),
				'description' => __( 'Crie a galeria e envie as imagens no mesmo fluxo, com armazenamento próprio do plugin e shortcode nativo pronto para uso.', 'ml-gallery-pro' ),
			],
			'mlgp-albums' => [
				'page'        => 'albums',
				'title'       => __( 'Gerenciar álbuns', 'ml-gallery-pro' ),
				'description' => __( 'Monte álbuns com galerias e subálbuns, controle a ordem dos itens e publique a coleção via shortcode do álbum.', 'ml-gallery-pro' ),
			],
			'mlgp-tags' => [
				'page'        => 'tags',
				'title'       => __( 'Gerenciar tags', 'ml-gallery-pro' ),
				'description' => __( 'Acompanhe as tags aplicadas nas imagens, reaproveite shortcodes globais por tag e organize filtros por assunto em todas as galerias.', 'ml-gallery-pro' ),
			],
			'mlgp-settings' => [
				'page'        => 'settings',
				'title'       => __( 'Configurações globais', 'ml-gallery-pro' ),
				'description' => __( 'Defina grid, perfis de imagem, marca d’água, lightbox, carregamento sob demanda e ferramentas de regeneração reutilizadas em toda a biblioteca.', 'ml-gallery-pro' ),
			],
			'mlgp-license' => [
				'page'        => 'license',
				'title'       => __( 'Licença', 'ml-gallery-pro' ),
				'description' => __( 'Ative a sua licença, comece o teste grátis de 30 dias ou libere este site para usar a chave em outro.', 'ml-gallery-pro' ),
			],
		];

		return $pages[ $page ] ?? $pages['mlgp-dashboard'];
	}

	/**
	 * Returns the shell tabs for all plugin dashboards.
	 *
	 * @param string $current_page Current page slug.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_shell_tabs( string $current_page ): array {
		$items = [
			[
				'label' => __( 'Painel', 'ml-gallery-pro' ),
				'page'  => 'mlgp-dashboard',
			],
			[
				'label' => __( 'Galerias', 'ml-gallery-pro' ),
				'page'  => 'mlgp-galleries',
			],
			[
				'label' => __( 'Adicionar imagens', 'ml-gallery-pro' ),
				'page'  => 'mlgp-add-images',
			],
			[
				'label' => __( 'Álbuns', 'ml-gallery-pro' ),
				'page'  => 'mlgp-albums',
			],
			[
				'label' => __( 'Tags', 'ml-gallery-pro' ),
				'page'  => 'mlgp-tags',
			],
			[
				'label' => __( 'Configurações', 'ml-gallery-pro' ),
				'page'  => 'mlgp-settings',
			],
			[
				'label' => __( 'Licença', 'ml-gallery-pro' ),
				'page'  => 'mlgp-license',
			],
		];

		foreach ( $items as &$item ) {
			$item['url']       = $this->get_admin_page_url( $item['page'] );
			$item['is_active'] = $current_page === $item['page'];
		}
		unset( $item );

		return $items;
	}

	/**
	 * Renders the diagnostics page. Surfaces plugin state that affects the
	 * gallery ordering — version, sort mode, backfill flag, and a sample of
	 * actual sort_order values from the galleries table — to make it obvious
	 * whether manual ordering is wired up correctly.
	 *
	 * @return void
	 */
	public function render_diagnostics_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'ml-gallery-pro' ) );
		}

		global $wpdb;

		$tables          = \MLGP\Database\Installer::get_tables();
		$galleries_table = $tables['galleries'];
		$user_id         = get_current_user_id();

		$stored_version    = (string) get_option( 'mlgp_version', '' );
		$backfilled        = (string) get_option( 'mlgp_gallery_sort_order_backfilled', '0' );
		$user_sort_mode    = get_user_meta( $user_id, 'mlgp_gallery_sort_mode', true );
		$user_sort_mode    = is_string( $user_sort_mode ) ? $user_sort_mode : '';

		$sample = $wpdb->get_results(
			"SELECT id, title, sort_order FROM {$galleries_table} ORDER BY id DESC LIMIT 25"
		);

		$counts = array(
			'total'      => 0,
			'zero'       => 0,
			'desc_top'   => 0,
			'desc_other' => 0,
			'duplicates' => 0,
		);

		if ( is_array( $sample ) ) {
			foreach ( $sample as $row ) {
				++$counts['total'];
				$so = (int) $row->sort_order;
				if ( 0 === $so ) {
					++$counts['zero'];
				}
			}
		}

		$has_zero  = $counts['zero'] > 0;
		$sort_ok   = ! $has_zero && $counts['total'] > 0;
		$user_ok   = in_array( $user_sort_mode, \MLGP\Database\Repository::get_sort_modes(), true );
		$auto_mode = '' !== $user_sort_mode && 'manual' !== $user_sort_mode;

		// Apply the same logic as resolve_user_sort_mode to suggest what the
		// admin page will actually render.
		$resolved_mode = \MLGP\Database\Repository::resolve_user_sort_mode(
			'mlgp_gallery_sort_mode',
			\MLGP\Database\Repository::DEFAULT_GALLERY_SORT_MODE
		);
		?>
		<div class="wrap mlgp-shell mlgp-diag">
			<?php self::render_brand( __( 'Diagnóstico', 'ml-gallery-pro' ), __( 'Estado interno do plugin relevante para a ordenação manual de galerias. Use esta página para confirmar versão, ajuste inicial da ordem e sort_order persistido.', 'ml-gallery-pro' ) ); ?>

			<table class="widefat striped" style="max-width:920px;">
				<thead>
					<tr>
						<th style="width:30%;">Item</th>
						<th>Valor</th>
						<th style="width:15%;">Estado</th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td>Versão instalada (MLGP_VERSION)</td>
						<td><code><?php echo esc_html( MLGP_VERSION ); ?></code></td>
						<td><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>Option <code>mlgp_version</code></td>
						<td><code><?php echo esc_html( $stored_version ?: '(vazio)' ); ?></code></td>
						<td><?php echo $stored_version === MLGP_VERSION ? '&#x2713;' : '&#x26A0;'; ?></td>
					</tr>
					<tr>
						<td>Backfill <code>mlgp_gallery_sort_order_backfilled</code></td>
						<td><code><?php echo esc_html( $backfilled ); ?></code></td>
						<td><?php echo '1' === $backfilled ? '&#x2713;' : '&#x26A0;'; ?></td>
					</tr>
					<tr>
						<td>Modo persistido no seu user_meta (<code>mlgp_gallery_sort_mode</code>)</td>
						<td><code><?php echo esc_html( $user_sort_mode ?: '(vazio)' ); ?></code></td>
						<td>
							<?php
							if ( '' === $user_sort_mode ) {
								echo '&#x2713;';
							} elseif ( 'manual' === $user_sort_mode ) {
								echo '&#x2713;';
							} elseif ( $user_ok && ! $auto_mode ) {
								echo '&#x26A0;';
							} else {
								echo '&#x26A0;';
							}
							?>
						</td>
					</tr>
					<tr>
						<td>Modo que a página Galerias vai carregar</td>
						<td><code><?php echo esc_html( $resolved_mode ); ?></code></td>
						<td>
							<?php echo 'manual' === $resolved_mode ? '&#x2713;' : '&#x26A0;'; ?>
						</td>
					</tr>
					<tr>
						<td>Amostra de galerias (<code>ORDER BY id DESC LIMIT 25</code>)</td>
						<td><?php echo esc_html( (string) $counts['total'] ); ?> retornadas</td>
						<td>&mdash;</td>
					</tr>
					<tr>
						<td>Saúde esperada</td>
						<td>
							<ul style="margin:0;padding-left:18px;">
								<li>Versão em <code>mlgp_version</code> = <code><?php echo esc_html( MLGP_VERSION ); ?></code></li>
								<li><code>backfilled</code> = 1</li>
								<li>Modo persistido = <code>manual</code></li>
								<li>Todas as galerias com <code>sort_order &gt; 0</code></li>
							</ul>
						</td>
						<td>
							<?php echo ( $sort_ok && 'manual' === $resolved_mode ) ? '&#x2713;' : '&#x26A0;'; ?>
						</td>
					</tr>
				</tbody>
			</table>

			<h2 style="margin-top:24px;">Amostra: <code>wp_mlgp_galleries</code></h2>
			<?php if ( empty( $sample ) ) : ?>
				<p><em>Nenhuma galeria cadastrada ainda.</em></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:920px;">
					<thead>
						<tr>
							<th style="width:10%;">id</th>
							<th style="width:60%;">title</th>
							<th style="width:20%;">sort_order</th>
							<th>Esperado</th>
						</tr>
					</thead>
					<tbody>
						<?php
						$expected_step = 10;
						$expected_so   = $expected_step;
						foreach ( $sample as $row ) :
							$expected = $expected_so;
							$actual   = (int) $row->sort_order;
							$ok       = $actual === $expected || ( $counts['zero'] === $counts['total'] && 0 === $actual );
							$expected_so += $expected_step;
							?>
							<tr>
								<td><code><?php echo esc_html( (string) $row->id ); ?></code></td>
								<td><?php echo esc_html( (string) $row->title ); ?></td>
								<td>
									<code style="<?php echo $ok ? '' : 'color:#E8711A;font-weight:bold;'; ?>">
										<?php echo esc_html( (string) $actual ); ?>
									</code>
								</td>
								<td><code><?php echo esc_html( (string) $expected ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description" style="max-width:920px;">
					Esperado após o ajuste inicial da ordem: id mais recente (primeira linha) recebe <code>sort_order = 10</code>,
					próximo <code>20</code>, próximo <code>30</code>... passo 10.
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
