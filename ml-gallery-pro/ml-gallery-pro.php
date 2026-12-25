<?php
/**
 * Plugin Name: ML Gallery Pro
 * Plugin URI: https://mlopesdesign.com/
 * Update URI: https://github.com/mlopesdesign/ml-gallery-pro-releases
 * Description: Galerias e álbuns profissionais para WordPress com painel dedicado, AJAX e estrutura escalável.
 * Version: 0.38.4
 * Author: Mlopesdesign
 * Author URI: https://mlopesdesign.com/
 * Text Domain: ml-gallery-pro
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.1
 *
 * @package MLGalleryPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MLGP_VERSION', '0.38.4' );
define( 'MLGP_FILE', __FILE__ );
define( 'MLGP_BASENAME', plugin_basename( __FILE__ ) );
define( 'MLGP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MLGP_URL', plugin_dir_url( __FILE__ ) );
// Imagens/itens por página: padrão e mínimo em todos os modelos (pedido do Marcio, 16/11/2026).
define( 'MLGP_MIN_PER_PAGE', 500 );

// Licença e atualização: peças comuns dos plugins ML (sempre a cópia mais nova do site).
require_once __DIR__ . '/includes/ml-comum/carregar.php';

if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	new ML_Comum_Atualizador( __FILE__, array( 'testado' => '7.2' ) );
}

require_once MLGP_DIR . 'includes/Core/Colors.php';
require_once MLGP_DIR . 'includes/Media/Storage.php';
require_once MLGP_DIR . 'includes/Database/Installer.php';
require_once MLGP_DIR . 'includes/Database/Repository.php';
require_once MLGP_DIR . 'includes/Admin/Admin.php';
require_once MLGP_DIR . 'includes/Admin/Ajax.php';
require_once MLGP_DIR . 'includes/License/Manager.php';
require_once MLGP_DIR . 'includes/Frontend/Shortcodes.php';
require_once MLGP_DIR . 'includes/Audit/Restore.php';
require_once MLGP_DIR . 'includes/Audit/Audit.php';
require_once MLGP_DIR . 'includes/Faces/Members.php';
require_once MLGP_DIR . 'includes/Faces/Faces.php';
require_once MLGP_DIR . 'includes/Faces/Addon.php';
require_once MLGP_DIR . 'includes/Blocks/GalleryBlock.php';
require_once MLGP_DIR . 'includes/Core/Plugin.php';
require_once MLGP_DIR . 'includes/api.php';

register_activation_hook( __FILE__, [ 'MLGP\Database\Installer', 'activate' ] );

// 0.27.0: ao desativar, para a renovação diária da licença (o estado salvo é mantido).
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'mllc_ml_gallery_pro_refresh' );
		wp_clear_scheduled_hook( 'mlgp_faces_autoindex' );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		\MLGP\Core\Plugin::instance()->boot();
	}
);


if ( ! function_exists( 'mlgp_get_gallery_url' ) ) {
	/**
	 * Returns the canonical frontend URL for one gallery.
	 *
	 * @param int $gallery_id Gallery ID.
	 * @return string
	 */
	function mlgp_get_gallery_url( $gallery_id ): string {
		$gallery_id = absint( $gallery_id );

		if ( $gallery_id <= 0 ) {
			return '';
		}

		$repository = new \MLGP\Database\Repository();

		return $repository->get_gallery_public_url( $gallery_id );
	}
}


if ( ! function_exists( 'mlgp_get_gallery_shortcode' ) ) {
	/**
	 * Returns the official shortcode for one gallery.
	 *
	 * @param int $gallery_id Gallery ID.
	 * @return string
	 */
	function mlgp_get_gallery_shortcode( $gallery_id ): string {
		$gallery_id = absint( $gallery_id );

		if ( $gallery_id <= 0 ) {
			return '';
		}

		$repository = new \MLGP\Database\Repository();

		return $repository->get_gallery_shortcode( $gallery_id );
	}
}


/**
 * Flushes gallery rewrite rules after plugin updates.
 *
 * @return void
 */
function mlgp_maybe_flush_rewrite_rules(): void {
	if ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	$flushed_version = (string) get_option( 'mlgp_rewrite_rules_version', '' );

	if ( MLGP_VERSION === $flushed_version ) {
		return;
	}

	flush_rewrite_rules( false );
	update_option( 'mlgp_rewrite_rules_version', MLGP_VERSION );
}

add_action( 'admin_init', 'mlgp_maybe_flush_rewrite_rules', 99 );
