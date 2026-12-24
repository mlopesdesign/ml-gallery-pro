<?php
/**
 * Desinstalação do ML Gallery Pro.
 *
 * Galerias, álbuns, imagens (wp-content/ml-gallery), configurações e licença são
 * PRESERVADOS de propósito: são dados do cliente e uma reinstalação deve encontrar tudo
 * como estava. Aqui só paramos as tarefas agendadas do plugin.
 *
 * @package MLGalleryPro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'mllc_ml_gallery_pro_refresh' );

// 0.27.1: cache da última release do GitHub (não é dado do cliente).
delete_option( 'mlgp_updater_last_release' );
delete_site_transient( 'ml_atu_ml_gallery_pro' );
delete_site_transient( 'ml_atu_ml_gallery_pro_falha' );
delete_site_option( 'ml_atu_ml_gallery_pro_ultima' );

// 0.37.0: estado da auditoria banco x disco (relatorio e lista de correcoes; nao e dado do cliente).
delete_option( 'mlgp_audit_state' );
delete_option( 'mlgp_audit_report' );
delete_option( 'mlgp_audit_backup' );
delete_option( 'mlgp_audit_runs' );
delete_option( 'mlgp_audit_dir' );
delete_option( 'mlgp_faces_last_import' );
delete_option( 'mlgp_faces_by_name' );
