<?php
/**
 * Botão "Instalar reconhecimento facial": baixa, instala e ativa o plugin ML Facial Pro.
 *
 * Só a INSTALAÇÃO exige a licença paga do ML Gallery Pro (o teste grátis não libera).
 *
 * @package MLGalleryPro
 */

namespace MLGP\Faces;

use MLGP\License\Manager;

defined( 'ABSPATH' ) || exit;

final class Addon {

	private const FILE = 'ml-facial-pro/ml-facial-pro.php';
	private const API  = 'https://api.github.com/repos/mlopesdesign/ml-facial-pro-releases/releases/latest';

	/**
	 * Licenças.
	 *
	 * @var Manager
	 */
	private $license;

	/**
	 * @param Manager $license Licenças.
	 */
	public function __construct( Manager $license ) {
		$this->license = $license;
	}

	/**
	 * O site já usa o módulo que vinha dentro do Gallery.
	 *
	 * @return bool
	 */
	public static function legacy_in_use(): bool {
		return (bool) get_option( Faces::OPTION, [] ) || (bool) get_option( Members::OPTION, [] );
	}

	/**
	 * @param bool $legacy Módulo antigo em uso (a tela já existe; só entra o cartão).
	 * @return void
	 */
	public function hooks( bool $legacy ): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_ajax_mlgp_faces_addon', [ $this, 'ajax' ] );
		if ( $legacy ) {
			add_action( 'mlgp_faces_admin_top', [ $this, 'card' ] );
			return;
		}
		add_action(
			'admin_menu',
			function () {
				add_submenu_page( 'mlgp-dashboard', __( 'Reconhecimento facial', 'ml-gallery-pro' ), __( 'Reconhecimento facial', 'ml-gallery-pro' ), 'manage_options', 'mlgp-faces', [ $this, 'page' ] );
			},
			30
		);
	}

	/**
	 * Licença paga e ativa.
	 *
	 * @return bool
	 */
	private function paid(): bool {
		$s = $this->license->get_state();
		return ! empty( $s['active'] ) && 'license' === (string) ( $s['mode'] ?? '' );
	}

	/**
	 * Tela do recurso em sites que ainda não têm o plugin.
	 *
	 * @return void
	 */
	public function page(): void {
		echo '<div class="wrap"><h1 class="screen-reader-text">' . esc_html__( 'Reconhecimento facial', 'ml-gallery-pro' ) . '</h1><hr class="wp-header-end">';
		$this->card();
		echo '</div>';
	}

	/**
	 * Cartão com o botão de instalação.
	 *
	 * @return void
	 */
	public function card(): void {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}
		$paid   = $this->paid();
		$legacy = self::legacy_in_use();
		wp_enqueue_style( 'mlgp-faces-addon', MLGP_URL . 'assets/css/faces-addon.css', [], MLGP_VERSION );
		wp_enqueue_script( 'mlgp-faces-addon', MLGP_URL . 'assets/js/faces-addon.js', [], MLGP_VERSION, true );
		wp_localize_script( 'mlgp-faces-addon', 'MLGPFacesAddon', [ 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'mlgp_faces_addon' ), 'next' => admin_url( 'admin.php?page=mlgp-faces' ) ] );
		?>
		<section class="mlgp-addon" id="mlgp-addon">
			<div class="mlgp-addon__logo">
				<svg viewBox="0 0 48 48" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="square"><path d="M3 14V3h11M34 3h11v11M45 34v11H34M14 45H3V34"/><circle cx="24" cy="19" r="6.5"/><path d="M12 37c1.2-6 6-9 12-9s10.8 3 12 9"/></svg>
				<div><strong>ML Facial Pro</strong><span><?php esc_html_e( 'Reconhecimento facial', 'ml-gallery-pro' ); ?></span></div>
			</div>
			<p class="mlgp-addon__text">
				<?php
				echo $legacy
					? esc_html__( 'O reconhecimento facial agora é um plugin próprio, com instalação guiada e e-mails editáveis. As fotos já lidas, os cadastros e os textos deste site continuam valendo.', 'ml-gallery-pro' )
					: esc_html__( 'O visitante envia uma selfie e encontra as fotos dele em todos os seus álbuns. Tudo roda no seu servidor, sem serviço pago.', 'ml-gallery-pro' );
				?>
			</p>
			<?php if ( $paid ) : ?>
				<p class="mlgp-addon__row"><button type="button" class="mlgp-addon__btn" id="mlgp-addon-go"><?php esc_html_e( 'Instalar reconhecimento facial', 'ml-gallery-pro' ); ?></button></p>
			<?php else : ?>
				<p class="mlgp-addon__text"><?php esc_html_e( 'Este recurso faz parte do ML Gallery Pro pago. Ative a sua licença para instalar.', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-addon__row"><a class="mlgp-addon__btn" href="<?php echo esc_url( admin_url( 'admin.php?page=mlgp-license' ) ); ?>"><?php esc_html_e( 'Ativar licença', 'ml-gallery-pro' ); ?></a></p>
			<?php endif; ?>
			<div id="mlgp-addon-run" hidden>
				<div class="mlgp-addon__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php esc_attr_e( 'Instalação', 'ml-gallery-pro' ); ?>"><span></span></div>
				<p class="mlgp-addon__msg" role="status"></p>
			</div>
		</section>
		<?php
	}

	/**
	 * Uma etapa por chamada (baixar, instalar, ativar): o andamento mostrado é o real.
	 *
	 * @return void
	 */
	public function ajax(): void {
		check_ajax_referer( 'mlgp_faces_addon', 'nonce' );
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( [ 'message' => __( 'Sem permissão para instalar plugins.', 'ml-gallery-pro' ) ], 403 );
		}
		if ( ! $this->paid() ) {
			wp_send_json_error( [ 'message' => __( 'Ative a licença paga do ML Gallery Pro para instalar o reconhecimento facial.', 'ml-gallery-pro' ) ], 403 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$key  = 'mlgp_faces_addon_zip_' . get_current_user_id();
		$res  = new \WP_Error( 'step', __( 'Etapa desconhecida.', 'ml-gallery-pro' ) );
		if ( 'download' === $step ) {
			$res = is_file( WP_PLUGIN_DIR . '/' . self::FILE ) ? 'pronto' : $this->download();
			if ( ! is_wp_error( $res ) ) {
				set_transient( $key, $res, 15 * MINUTE_IN_SECONDS );
			}
		} elseif ( 'install' === $step ) {
			$zip = (string) get_transient( $key );
			$res = 'pronto' === $zip ? true : $this->install( $zip );
			delete_transient( $key );
		} elseif ( 'activate' === $step ) {
			$res = activate_plugin( self::FILE );
		}
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( [ 'message' => $res->get_error_message() ] );
		}
		wp_send_json_success();
	}

	/**
	 * Baixa o pacote da última release e confere a assinatura do arquivo (SHA-256).
	 *
	 * @return string|\WP_Error Caminho do .zip.
	 */
	private function download() {
		$fail = new \WP_Error( 'download', __( 'Não foi possível baixar o ML Facial Pro agora. Tente de novo em alguns minutos.', 'ml-gallery-pro' ) );
		$r    = wp_remote_get( self::API, [ 'timeout' => 15, 'headers' => [ 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'ML-Gallery-Pro/' . MLGP_VERSION ] ] );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return $fail;
		}
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$name = 'ml-facial-pro-' . ltrim( (string) ( $j['tag_name'] ?? '' ), 'v' ) . '.zip';
		foreach ( (array) ( $j['assets'] ?? [] ) as $a ) {
			$url = (string) ( $a['browser_download_url'] ?? '' );
			if ( $name !== (string) ( $a['name'] ?? '' ) || 0 !== strpos( $url, 'https://github.com/mlopesdesign/ml-facial-pro-releases/' ) ) {
				continue;
			}
			$tmp = download_url( $url, 120 );
			if ( is_wp_error( $tmp ) ) {
				return $fail;
			}
			$sum = (string) ( $a['digest'] ?? '' );
			if ( ! hash_equals( $sum, 'sha256:' . hash_file( 'sha256', $tmp ) ) ) {
				wp_delete_file( $tmp );
				return new \WP_Error( 'digest', __( 'O arquivo chegou incompleto. Tente de novo.', 'ml-gallery-pro' ) );
			}
			return $tmp;
		}
		return $fail;
	}

	/**
	 * Instala o .zip já conferido.
	 *
	 * @param string $zip Caminho.
	 * @return true|\WP_Error
	 */
	private function install( string $zip ) {
		if ( '' === $zip || ! is_file( $zip ) ) {
			return new \WP_Error( 'zip', __( 'O arquivo baixado se perdeu. Tente de novo.', 'ml-gallery-pro' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin = new \WP_Ajax_Upgrader_Skin();
		$ok   = ( new \Plugin_Upgrader( $skin ) )->install( $zip );
		if ( is_file( $zip ) ) {
			wp_delete_file( $zip );
		}
		wp_clean_plugins_cache();
		if ( true === $ok && is_file( WP_PLUGIN_DIR . '/' . self::FILE ) ) {
			return true;
		}
		return new \WP_Error( 'install', __( 'O WordPress não conseguiu gravar o plugin. Confira se este site permite instalar plugins pelo painel.', 'ml-gallery-pro' ) );
	}
}
