<?php
/**
 * Core plugin bootstrap.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Core;

use MLGP\Admin\Admin;
use MLGP\Admin\Ajax;
use MLGP\Blocks\GalleryBlock;
use MLGP\Core\Updater;
use MLGP\Database\Installer;
use MLGP\Database\Repository;
use MLGP\Faces\Addon;
use MLGP\Faces\Faces;
use MLGP\Frontend\Shortcodes;
use MLGP\License\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Shared repository instance.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * Shared license manager.
	 *
	 * @var Manager
	 */
	private $license_manager;

	/**
	 * Prevents duplicate bootstrapping.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->repository = new Repository();
		$this->license_manager = new Manager();
	}

	/**
	 * Gets singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boots the plugin.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		if ( Installer::needs_upgrade() ) {
			Installer::maybe_upgrade();
		}

		$this->license_manager->hooks();

		// GitHub auto-updater — notifica o WP quando há nova versão disponível.
		$updater = new Updater(
			MLGP_BASENAME,
			'ml-gallery-pro',
			// Repositorio PUBLICO so com os ZIPs; o codigo-fonte sera privado.
			'mlopesdesign/ml-gallery-pro-releases',
			MLGP_VERSION
		);
		$updater->hooks();

		add_action( 'init', [ $this, 'load_textdomain' ] );

		$ajax = new Ajax( $this->repository, $this->license_manager );
		$ajax->hooks();

		$shortcodes = new Shortcodes( $this->repository );
		$shortcodes->hooks();

		// 0.36.0: o reconhecimento facial virou o plugin ML Facial Pro. O modulo daqui so continua
		// ligado em site que ja o usava e cede o lugar assim que o plugin novo e ativado.
		if ( ! defined( 'MLFP_VERSION' ) ) {
			$legacy = Addon::legacy_in_use();
			if ( $legacy ) {
				$faces = new Faces( $this->repository );
				$faces->hooks();
			}
			( new Addon( $this->license_manager ) )->hooks( $legacy );
		}

		// 0.37.0: auditoria banco x disco (tela, AJAX e porta REST para o MCP).
		( new \MLGP\Audit\Audit() )->hooks();

		$block = new GalleryBlock( $this->repository, $shortcodes );
		$block->hooks();

		if ( is_admin() ) {
			$admin = new Admin( $this->repository, $this->license_manager );
			$admin->hooks();
		}

		// WP-Cron handler: fires mlgp_after_items_stored in an isolated request.
		add_action( 'mlgp_fire_after_items_stored', [ $this, 'cron_fire_after_items_stored' ] );
	}

	/**
	 * Fires mlgp_after_items_stored from a WP-Cron context using a transient payload.
	 *
	 * @param string $transient_key Transient key holding the upload payload.
	 * @return void
	 */
	public function cron_fire_after_items_stored( string $transient_key ): void {
		$data = get_transient( $transient_key );
		if ( ! is_array( $data ) || empty( $data['uploads'] ) || ! isset( $data['gallery_id'] ) ) {
			return;
		}
		delete_transient( $transient_key );
		do_action( 'mlgp_after_items_stored', $data['uploads'], (int) $data['gallery_id'] );
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'ml-gallery-pro', false, dirname( MLGP_BASENAME ) . '/languages' );
	}
}
