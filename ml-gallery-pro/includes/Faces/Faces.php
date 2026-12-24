<?php
/**
 * Face search module (YuNet + SFace engine running locally on the server).
 *
 * Vectors live in files under wp-content/ml-gallery-faces/ (never in the database).
 * The database only keeps light settings (one option). Photos are never copied.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Faces;

use MLGP\Database\Installer;
use MLGP\Database\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Faces {

	/** Option com as fotos bloqueadas pelos proprios visitantes ('galeria:arquivo' => timestamp). */
	const BLOCK_OPT = 'mlgp_faces_blocked';
	const SCAN_OPT  = 'mlgp_faces_scan';
	/** @var Members */
	private $members;

	public const OPTION   = 'mlgp_faces_settings';
	public const DIRNAME  = 'ml-gallery-faces';
	public const CRON     = 'mlgp_faces_autoindex';
	public const MAX_SELF = 3;
	/** Semelhanca minima (cosseno) para exibir/bloquear: abaixo de 40% e erro. */
	public const MIN_SCORE = 0.40;

	/**
	 * Repository.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * @param Repository $repository Repository.
	 */
	public function __construct( Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		$this->members = new Members();
		$this->members->hooks();
		add_shortcode( 'mlgp_face_search', [ $this, 'render_shortcode' ] );
		add_shortcode( 'mlgp_face_highlight', [ $this, 'render_highlight' ] );
		add_action( 'wp_ajax_mlgp_face_block', [ $this, 'ajax_block' ] );
		add_action( 'wp_ajax_nopriv_mlgp_face_block', [ $this, 'ajax_block' ] );
		add_action( 'wp_ajax_mlgp_face_search', [ $this, 'ajax_search' ] );
		add_action( 'wp_ajax_nopriv_mlgp_face_search', [ $this, 'ajax_search' ] );
		add_action( 'wp_ajax_mlgp_face_result', [ $this, 'ajax_result' ] );
		add_action( 'wp_ajax_nopriv_mlgp_face_result', [ $this, 'ajax_result' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_front_assets' ] );
		add_action( self::CRON, [ $this, 'cron_autoindex' ] );

		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}

		if ( is_admin() ) {
			add_action( 'admin_menu', [ $this, 'register_menu' ], 30 );
			add_action( 'admin_enqueue_scripts', [ $this, 'admin_assets' ] );
			add_action( 'admin_post_mlgp_faces_export', [ $this, 'handle_export' ] );
			add_action( 'admin_post_mlgp_faces_import', [ $this, 'handle_import' ] );
			foreach ( [ 'status', 'setup', 'start', 'stop', 'pause', 'save' ] as $action ) {
				add_action( 'wp_ajax_mlgp_faces_' . $action, [ $this, 'ajax_admin_' . $action ] );
			}
		}
	}

	/* ---------------------------------------------------------------- paths / settings */

	/**
	 * Data directory (protected).
	 *
	 * @return string
	 */
	public function data_dir(): string {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		$saved = (string) get_option( 'mlgp_faces_dir2', '' );
		if ( '' !== $saved ) {
			$cached = $saved;
			return $cached;
		}
		// Preferencia: fora da pasta publica (nginx ignora .htaccess). Fallback: wp-content com sufixo aleatorio.
		// Sufixo por site: varios sites do mesmo usuario (mesma pasta tmp/pai) nunca dividem indice nem fila.
		$name    = self::DIRNAME . '-' . substr( md5( ABSPATH . '|' . home_url() ), 0, 12 );
		$outside = dirname( untrailingslashit( ABSPATH ) ) . '/' . $name;
		$dir     = '';
		if ( is_dir( $outside ) || @mkdir( $outside, 0750 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions
			if ( is_writable( $outside ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$dir = $outside;
			}
		}
		if ( '' === $dir ) {
			// Hospedagem com open_basedir (Hestia): a pasta temporaria do usuario fica fora do site e e acessivel ao PHP.
			$tmp = untrailingslashit( get_temp_dir() ) . '/' . $name;
			if ( ( is_dir( $tmp ) || @mkdir( $tmp, 0750 ) ) && is_writable( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions
				$dir = $tmp;
			}
		}
		if ( '' === $dir ) {
			$dir = trailingslashit( WP_CONTENT_DIR ) . self::DIRNAME . '-' . wp_generate_password( 24, false );
		}
		update_option( 'mlgp_faces_dir2', $dir, false );
		$cached = $dir;
		return $cached;
	}

	/**
	 * Whether the data dir is under the public web root.
	 *
	 * @return bool
	 */
	private function dir_is_public(): bool {
		return 0 === strpos( wp_normalize_path( $this->data_dir() ), wp_normalize_path( ABSPATH ) );
	}

	/**
	 * Confirms the data dir is NOT downloadable (HEAD on a sentinel file).
	 *
	 * @return bool True when safe.
	 */
	private function dir_is_private(): bool {
		if ( ! $this->dir_is_public() ) {
			return true;
		}
		$this->ensure_dirs();
		$rel = ltrim( substr( wp_normalize_path( $this->data_dir() ), strlen( wp_normalize_path( ABSPATH ) ) ), '/' );
		@file_put_contents( $this->data_dir() . '/sentinel.txt', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		$res = wp_remote_head( home_url( '/' . $rel . '/sentinel.txt' ), [ 'timeout' => 8, 'redirection' => 0 ] );
		return is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res );
	}

	/**
	 * Removes stale temporary files (selfies, outputs) older than 10 minutes.
	 *
	 * @return void
	 */
	private function purge_tmp(): void {
		foreach ( (array) glob( $this->data_dir() . '/tmp/*' ) as $f ) {
			if ( is_file( $f ) && '.lock' !== substr( $f, -5 ) && time() - (int) filemtime( $f ) > 600 ) {
				@unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Deletes vectors of galleries that are excluded or no longer in the manifest.
	 *
	 * @param int[] $keep Gallery IDs that stay.
	 * @return void
	 */
	private function purge_orphans( array $keep ): void {
		$keep = array_flip( $keep );
		foreach ( (array) glob( $this->data_dir() . '/idx/*.npz' ) as $f ) {
			if ( ! isset( $keep[ (int) basename( $f, '.npz' ) ] ) ) {
				@unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Creates the protected data directory tree.
	 *
	 * @return bool
	 */
	public function ensure_dirs(): bool {
		$dir = $this->data_dir();
		foreach ( [ $dir, $dir . '/idx', $dir . '/models', $dir . '/tmp', $dir . '/queue' ] as $path ) {
			if ( ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
				return false;
			}
		}
		@chmod( $dir, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( function_exists( 'posix_geteuid' ) && fileowner( $dir ) !== posix_geteuid() ) {
			return false; // Pasta criada por outro usuario: nao confiar (o cron executa env.sh).
		}
		$guards = [
			'.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'index.php' => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		];
		foreach ( $guards as $name => $body ) {
			$file = $dir . '/' . $name;
			if ( ! file_exists( $file ) ) {
				@file_put_contents( $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		return true;
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		$saved = get_option( self::OPTION, [] );
		$saved = is_array( $saved ) ? $saved : [];
		return array_merge(
			[
				'enabled'     => 0,
				'auto_index'  => 1,
				'contact'     => '',
				'exclusions'  => '',
				'limit_ip'    => 6,
				'limit_min'   => 10,
				'threads'     => 2,
				'max_load'    => 4,
			],
			$saved
		);
	}

	/**
	 * Whether the host can run the engine from PHP.
	 *
	 * @return bool
	 */
	public function exec_available(): bool {
		if ( ! function_exists( 'proc_open' ) ) {
			return false;
		}
		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		return ! in_array( 'proc_open', $disabled, true );
	}

	/**
	 * True when PHP cannot run processes: the engine then runs from the server cron (runner.sh).
	 *
	 * @return bool
	 */
	public function queue_mode(): bool {
		return ! $this->exec_available();
	}

	/**
	 * Cron line that must exist in queue mode.
	 *
	 * @return string
	 */
	public function cron_line(): string {
		return 'bash ' . escapeshellarg( MLGP_DIR . 'engine/runner.sh' ) . ' ' . escapeshellarg( $this->data_dir() );
	}

	/**
	 * Whether the cron runner has run in the last 3 minutes.
	 *
	 * @return bool
	 */
	public function runner_ok(): bool {
		$beat = $this->data_dir() . '/runner.beat';
		return is_file( $beat ) && time() - (int) filemtime( $beat ) < 180;
	}

	/**
	 * Writes env.sh (indexer limits) and the 'enabled' flag read by runner.sh.
	 *
	 * @return void
	 */
	private function sync_runtime_files(): void {
		if ( ! $this->ensure_dirs() ) {
			return;
		}
		$s = $this->settings();
		file_put_contents( $this->data_dir() . '/env.sh', 'export OMP_NUM_THREADS=1 OPENBLAS_NUM_THREADS=1 MKL_NUM_THREADS=1' . "\nexport MLGP_FACES_THREADS=" . (int) $s['threads'] . "\nexport MLGP_FACES_MAXLOAD=" . (float) $s['max_load'] . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$flag = $this->data_dir() . '/enabled';
		if ( ! empty( $s['enabled'] ) ) {
			file_put_contents( $flag, '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		} elseif ( is_file( $flag ) ) {
			@unlink( $flag ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

		/**
	 * Copies the Python engine out of the public plugin folder into the data dir.
	 * The source is engine/mlgp_faces.php (guard line exits when requested over HTTP),
	 * so the web server never returns the .py as text. The copy is rewritten only when its content changes.
	 *
	 * @return void
	 */
	private function sync_engine_copy(): void {
	$raw = @file_get_contents( MLGP_DIR . 'engine/mlgp_faces.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( false === $raw ) {
	return;
	}
	$nl = strpos( $raw, "\n" );
	if ( false === $nl ) {
	return;
	}
	$py  = substr( $raw, $nl + 1 );
	$bin = $this->data_dir() . '/bin';
	if ( ! is_dir( $bin ) && ! wp_mkdir_p( $bin ) ) {
	return;
	}
	$dst = $bin . '/mlgp_faces.py';
	if ( is_file( $dst ) && md5_file( $dst ) === md5( $py ) ) {
	return;
	}
	$tmp = $dst . '.part';
	if ( false === file_put_contents( $tmp, $py ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	return;
	}
	rename( $tmp, $dst ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
	}

	/**
	 * Engine files location.
	 *
	 * @return array<string,string>
	 */
	private function engine(): array {
		$data = $this->data_dir();
			$this->sync_engine_copy();
		return [
			'script' => $data . '/bin/mlgp_faces.py',
			'setup'  => MLGP_DIR . 'engine/setup.sh',
			'python' => $data . '/venv/bin/python',
			'data'   => $data,
		];
	}

	/**
	 * Engine readiness.
	 *
	 * @return bool
	 */
	public function engine_ready(): bool {
		$e = $this->engine();
		return is_file( $e['python'] ) && is_file( $e['data'] . '/models/sface.onnx' ) && is_file( $e['data'] . '/setup.ok' );
	}

	/**
	 * Index state written by the engine.
	 *
	 * @return array<string,mixed>
	 */
	public function state(): array {
		$file = $this->data_dir() . '/state.json';
		$raw  = is_file( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$st   = $raw ? json_decode( $raw, true ) : [];
		$st   = is_array( $st ) ? $st : [];
		if ( ! empty( $st['status'] ) && in_array( $st['status'], [ 'running', 'paused' ], true ) && ! $this->index_running() ) {
			$st['status'] = 'interrupted';
		}
		return $st;
	}

	/**
	 * Whether the indexer holds the lock right now.
	 *
	 * @return bool
	 */
	public function index_running(): bool {
		$lock = $this->data_dir() . '/lock';
		if ( ! is_file( $lock ) ) {
			return false;
		}
		$fh = @fopen( $lock, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $fh ) {
			return false;
		}
		$free = flock( $fh, LOCK_EX | LOCK_NB );
		if ( $free ) {
			flock( $fh, LOCK_UN );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return ! $free;
	}

	/* ---------------------------------------------------------------- manifest / spawn */

	/**
	 * Achar a foto pelo nome quando a extensao mudou: ligado no primeiro clique em indexar ou em corrigir (Auditoria).
	 *
	 * @return bool
	 */
	private function by_name(): bool {
		return (bool) get_option( 'mlgp_faces_by_name', 0 );
	}

	/**
	 * Resolves the folder of a gallery from its stored paths.
	 *
	 * @param string $path Sample large_path / file_path.
	 * @param string $url  Sample large_url.
	 * @return string
	 */
	private function resolve_dir( string $path, string $url ): string {
		$file = $this->resolve_file( $path, $url );
		return '' !== $file ? dirname( $file ) : '';
	}

	/**
	 * Absolute file of one photo with local storage (large_path, or large_url under the content dir).
	 *
	 * @param string $path Stored large_path.
	 * @param string $url  Stored large_url.
	 * @return string Absolute file path, or '' when it is not on disk.
	 */
	private function resolve_file( string $path, string $url ): string {
		$candidates = [];
		if ( '' !== $path ) {
			// 0.35.23: caminho relativo ("wp-content/...") so vale junto com a raiz do site. Antes ele ia cru para o
			// manifesto: o PHP achava o arquivo, mas o motor (que roda em outra pasta) nao abria a foto.
			if ( path_is_absolute( $path ) ) {
				$candidates[] = $path;
			}
			$candidates[] = ABSPATH . ltrim( $path, '/' );
			$candidates[] = trailingslashit( WP_CONTENT_DIR ) . 'ml-gallery/' . ltrim( $path, '/' );
		}
		if ( '' !== $url ) {
			// Mesmo site com ou sem www e http/https conta como local (enderecos antigos).
			$norm        = static function ( string $u ): string {
				return (string) preg_replace( '#^(https?:)?//(www\.)?#i', '', $u );
			};
			$content_url = $norm( trailingslashit( content_url() ) );
			$clean       = $norm( (string) strtok( $url, '?#' ) );
			if ( 0 === stripos( $clean, $content_url ) ) {
				$rel = ltrim( substr( $clean, strlen( $content_url ) ), '/' );
				if ( false === strpos( rawurldecode( $rel ), '..' ) ) {
					$candidates[] = trailingslashit( WP_CONTENT_DIR ) . $rel;
					$candidates[] = trailingslashit( WP_CONTENT_DIR ) . rawurldecode( $rel );
				}
			}
		}
		foreach ( $candidates as $file ) {
			if ( is_file( $file ) ) {
				return $file;
			}
		}
		// 0.37.0: o cadastro pode apontar para um nome que mudou so na extensao (.jpg que virou .webp) ou em
		// maiusculas/minusculas. A leitura acha a foto pelo nome, na mesma pasta, em vez de desistir.
		// So depois que alguem clicar em iniciar a indexacao ou em corrigir na Auditoria: atualizar o plugin, sozinho,
		// nao muda a lista de fotos lidas de nenhum site.
		return $this->by_name() ? \MLGP\Audit\Audit::find_real_file( $path, $url ) : '';
	}

	/**
	 * Absolute file of one visible photo: local file first, then the media library original (attachment storage).
	 *
	 * @param string $path          Stored large_path.
	 * @param string $url           Stored large_url.
	 * @param int    $attachment_id Attachment id (0 for local storage).
	 * @return string Absolute file path, or ''.
	 */
	private function item_file( string $path, string $url, int $attachment_id ): string {
		$file = $this->resolve_file( $path, $url );
		if ( '' === $file && $attachment_id > 0 ) {
			$orig = (string) get_attached_file( $attachment_id );
			if ( '' !== $orig && is_file( $orig ) ) {
				$file = $orig;
			}
		}
		return $file;
	}

	/**
	 * Arquivo de um item da galeria. Regra UNICA para o manifesto e para o resultado da busca: antes eram duas,
	 * e a foto achada so por file_path era indexada, mas sumia do resultado.
	 *
	 * @param object $row Linha com large_path, large_url, attachment_id, file_path e file_url.
	 * @return string Caminho absoluto, ou ''.
	 */
	private function row_file( $row ): string {
		$file = $this->item_file( (string) $row->large_path, (string) $row->large_url, (int) $row->attachment_id );
		if ( '' === $file ) {
			// file_url e o endereco que o site usa para mostrar a foto.
			$file = $this->resolve_file( (string) $row->file_path, (string) $row->file_url );
		}
		return $file;
	}

	/**
	 * Writes manifest.json: every published gallery with its photo folder.
	 *
	 * @return int Galleries written.
	 */
	public function write_manifest(): int {
		global $wpdb;
		$tables = Installer::get_tables();
		// Uma linha por foto visivel, na ordem do album. Antes, MIN() por galeria: uma foto sem caminho em disco
		// (anexo da biblioteca) zerava o caminho e a galeria inteira saia do indice, sem aviso.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT g.id AS gid, i.attachment_id, i.large_path, i.large_url, i.file_path, i.file_url
			 FROM {$tables['galleries']} g
			 INNER JOIN {$tables['gallery_items']} i ON i.gallery_id = g.id AND i.is_visible = 1
			 WHERE g.status IN ('publish','published')
			 ORDER BY g.id DESC, i.sort_order, i.id"
		);
		$skip = [];
		$scan = [ 'items' => 0, 'excluded' => 0, 'no_file' => 0, 'examples' => [] ];
		$scan['all_items'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['gallery_items']}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by   = [];
		foreach ( (array) $rows as $row ) {
			$gid = (int) $row->gid;
			if ( ! isset( $skip[ $gid ] ) ) {
				$skip[ $gid ] = $this->is_gallery_excluded( $gid );
			}
			$scan['items']++;
			if ( $skip[ $gid ] ) {
				$scan['excluded']++;
				continue;
			}
			$file = $this->row_file( $row );
			if ( '' === $file ) {
				$scan['no_file']++;
				if ( count( $scan['examples'] ) < 5 ) {
					$scan['examples'][] = [ 'gallery' => $gid, 'attachment' => (int) $row->attachment_id, 'path' => (string) ( $row->large_path ?: $row->file_path ), 'url' => (string) ( $row->large_url ?: $row->file_url ) ];
				}
			}
			if ( '' !== $file ) {
				$by[ $gid ][] = $file;
			}
		}
		$list = [];
		foreach ( $by as $gid => $files ) {
			// 'files' traz o caminho absoluto de cada foto: o motor indexa exatamente essas fotos.
			$entry = [ 'id' => (int) $gid, 'dir' => dirname( $files[0] ), 'files' => array_values( array_unique( $files ) ) ];
			if ( $this->by_name() ) {
				$entry['by_name'] = 1; // O motor aproveita a leitura da foto que so mudou de extensao.
			}
			$list[] = $entry;
		}
		$this->ensure_dirs();
		$scan['galleries'] = count( $list ); $scan['at'] = time(); update_option( self::SCAN_OPT, $scan, false );
		file_put_contents( $this->data_dir() . '/manifest.json', wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		// Apaga vetores so de galerias excluidas ou que nao existem mais (nunca por falha momentanea de pasta).
		$exist = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['galleries']}" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ex    = $this->exclusions();
		$keep  = array_values( array_filter( $exist, static function ( $id ) use ( $ex ) {
			return ! isset( $ex['galleries'][ $id ] );
		} ) );
		if ( $exist ) {
			$this->purge_orphans( $keep );
		}
		return count( $list );
	}

	/**
	 * Runs a command fully detached (low priority).
	 *
	 * @param string $cmd Shell command.
	 * @return bool
	 */
	private function spawn( string $cmd ): bool {
		if ( ! $this->exec_available() ) {
			return false;
		}
		$proc = proc_open( '/bin/sh -c ' . escapeshellarg( $cmd . ' &' ), [ [ 'file', '/dev/null', 'r' ], [ 'file', '/dev/null', 'w' ], [ 'file', '/dev/null', 'w' ] ], $pipes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_resource( $proc ) ) {
			return false;
		}
		proc_close( $proc );
		return true;
	}

	/**
	 * Starts background setup (venv, OpenCV, models).
	 *
	 * @return bool
	 */
	public function start_setup(): bool {
		$e = $this->engine();
		$this->ensure_dirs();
		@unlink( $e['data'] . '/setup.fail' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $this->queue_mode() ) {
			return false !== file_put_contents( $e['data'] . '/cmd.setup', '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $this->spawn( 'nohup nice -n 19 bash ' . escapeshellarg( $e['setup'] ) . ' ' . escapeshellarg( $e['data'] ) . ' >/dev/null 2>&1' );
	}

	/**
	 * Starts (or resumes) indexing.
	 *
	 * @return bool
	 */
	public function start_index(): bool {
		if ( ! $this->engine_ready() || $this->index_running() ) {
			return false;
		}
		$e = $this->engine();
		$s = $this->settings();
		foreach ( [ 'stop', 'pause' ] as $flag ) {
			@unlink( $e['data'] . '/' . $flag ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( 0 === $this->write_manifest() ) {
			return false;
		}
		$this->sync_runtime_files();
		if ( $this->queue_mode() ) {
			return false !== file_put_contents( $e['data'] . '/cmd.index', '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$env = 'MLGP_FACES_THREADS=' . (int) $s['threads'] . ' MLGP_FACES_MAXLOAD=' . (float) $s['max_load'];
		$cmd = $env . ' nohup nice -n 19 ' . ( $this->has_ionice() ? 'ionice -c3 ' : '' ) . escapeshellarg( $e['python'] ) . ' ' . escapeshellarg( $e['script'] ) . ' index --data ' . escapeshellarg( $e['data'] ) . ' >> ' . escapeshellarg( $e['data'] . '/index.log' ) . ' 2>&1';
		return $this->spawn( $cmd );
	}

	/**
	 * Whether ionice exists.
	 *
	 * @return bool
	 */
	private function has_ionice(): bool {
		return is_executable( '/usr/bin/ionice' ) || is_executable( '/bin/ionice' );
	}

	/**
	 * Daily cron: keeps the index up to date with new galleries/photos.
	 *
	 * @return void
	 */
	public function cron_autoindex(): void {
		$cfg = $this->settings();
		if ( empty( $cfg['enabled'] ) && ! is_dir( $this->data_dir() ) ) {
			return; // Site que nunca usou o recurso: nao cria pastas nem arquivos.
		}
		$this->purge_tmp();
		$this->kick_serve();
		if ( $this->queue_mode() ) {
			$this->sync_runtime_files(); // garante 'enabled'/env.sh tambem apos atualizar de versao anterior.
		}
		$s = $this->settings();
		if ( empty( $s['auto_index'] ) || is_file( $this->data_dir() . '/admin.halt' ) || ! $this->engine_ready() || $this->index_running() ) {
			return;
		}
		$this->start_index();
	}

	/* ---------------------------------------------------------------- exclusions */

	/**
	 * Parses the exclusions textarea.
	 *
	 * @return array{galleries:array<int,bool>,files:array<string,bool>}
	 */
	private function exclusions(): array {
		$out = [ 'galleries' => [], 'files' => [] ];
		foreach ( preg_split( '/\R/', (string) $this->settings()['exclusions'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ctype_digit( $line ) ) {
				$out['galleries'][ (int) $line ] = true;
			} elseif ( preg_match( '/^(\d+):(.+)$/', $line, $m ) ) {
				$out['files'][ (int) $m[1] . ':' . strtolower( trim( $m[2] ) ) ] = true;
			}
		}
		// Fotos que a propria pessoa bloqueou depois de se achar na busca.
		foreach ( array_keys( (array) get_option( self::BLOCK_OPT, [] ) ) as $k ) {
			$out['files'][ (string) $k ] = true;
		}
		return $out;
	}

	/**
	 * @param int $gallery_id Gallery ID.
	 * @return bool
	 */
	private function is_gallery_excluded( int $gallery_id ): bool {
		$ex = $this->exclusions();
		return isset( $ex['galleries'][ $gallery_id ] );
	}

	/* ---------------------------------------------------------------- admin */

	/**
	 * Admin submenu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_submenu_page(
			'mlgp-dashboard',
			__( 'Reconhecimento facial', 'ml-gallery-pro' ),
			__( 'Reconhecimento facial', 'ml-gallery-pro' ),
			'manage_options',
			'mlgp-faces',
			[ $this, 'render_admin' ]
		);
	}

	/**
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function admin_assets( string $hook ): void {
		if ( false === strpos( $hook, 'mlgp-faces' ) ) {
			return;
		}
		wp_enqueue_style( 'mlgp-faces-admin', MLGP_URL . 'assets/css/faces.css', [], MLGP_VERSION );
		wp_enqueue_script( 'mlgp-faces-admin', MLGP_URL . 'assets/js/faces-admin.js', [], MLGP_VERSION, true );
		wp_localize_script(
			'mlgp-faces-admin',
			'MLGPFacesAdmin',
			[
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'mlgp_admin_nonce' ),
			]
		);
	}

	/**
	 * Admin page markup (filled by faces-admin.js).
	 *
	 * @return void
	 */
	public function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Voce nao tem permissao para acessar esta pagina.', 'ml-gallery-pro' ) );
		}
		$s = $this->settings();
		?>
		<div class="wrap mlgp-faces-admin">
			<h1><?php esc_html_e( 'ML Gallery Pro - Reconhecimento facial', 'ml-gallery-pro' ); ?> <span class="mlgp-faces-ver"><?php echo esc_html( 'v' . MLGP_VERSION ); ?></span></h1>
			<?php do_action( 'mlgp_faces_admin_top' ); ?>
			<p class="description"><?php esc_html_e( 'Permite que o visitante envie uma selfie e encontre suas fotos em todos os albuns. O processamento e local (sem servico pago), os vetores ficam em arquivos e nao no banco de dados.', 'ml-gallery-pro' ); ?></p>

			<div class="mlgp-faces-card" id="mlgp-faces-status">
				<h2><?php esc_html_e( 'Estado', 'ml-gallery-pro' ); ?></h2>
				<div class="mlgp-faces-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php esc_attr_e( 'Progresso da indexacao', 'ml-gallery-pro' ); ?>"><span id="mlgp-faces-bar-fill"></span></div>
					<p class="mlgp-faces-pct" id="mlgp-faces-pct"></p>
					<dl class="mlgp-faces-prog" id="mlgp-faces-prog"></dl>
				<p id="mlgp-faces-line"><?php esc_html_e( 'Carregando...', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-faces-actions">
					<button type="button" class="button" data-faces-act="setup"><?php esc_html_e( 'Preparar motor', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button button-primary" data-faces-act="start"><?php esc_html_e( 'Iniciar / retomar indexacao', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button" data-faces-act="pause"><?php esc_html_e( 'Pausar / continuar', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button" data-faces-act="stop"><?php esc_html_e( 'Parar', 'ml-gallery-pro' ); ?></button>
				</p>
				<p class="description" id="mlgp-faces-msg"></p>
			</div>

			<div class="mlgp-faces-card" id="mlgp-faces-io">
				<h2><?php esc_html_e( 'Indexar no seu computador', 'ml-gallery-pro' ); ?></h2>
				<p class="description"><?php esc_html_e( 'O servidor não precisa indexar: gere a lista de álbuns e fotos, indexe no seu computador e importe o resultado. A busca por selfie continua rodando aqui, com baixa prioridade.', 'ml-gallery-pro' ); ?></p>
				<?php
				// phpcs:disable WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['mlgp_imp'] ) ) {
					$imp = sanitize_text_field( wp_unslash( $_GET['mlgp_imp'] ) );
					echo '<div class="notice notice-info inline"><p>' . esc_html( rawurldecode( $imp ) ) . '</p></div>';
				}
				// phpcs:enable
				?>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mlgp_faces_export' ), 'mlgp_faces_export' ) ); ?>"><?php esc_html_e( 'Baixar galerias.json', 'ml-gallery-pro' ); ?></a></p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="mlgp_faces_import">
					<?php wp_nonce_field( 'mlgp_faces_import', 'mlgp_imp_nonce' ); ?>
					<p><input type="file" name="mlgp_index_zip" accept=".zip"> <span class="description"><?php echo esc_html( sprintf( /* translators: %s size */ __( 'Limite de envio: %s. Para arquivos maiores, coloque o .zip na pasta "import" do diretório de dados e envie sem escolher arquivo.', 'ml-gallery-pro' ), size_format( wp_max_upload_size() ) ) ); ?></span></p>
					<p><label><input type="checkbox" name="mlgp_replace" value="1"> <?php esc_html_e( 'Apagar o índice antigo antes de importar (recomendado na primeira importação)', 'ml-gallery-pro' ); ?></label></p>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Importar índice (.zip)', 'ml-gallery-pro' ); ?></button></p>
				</form>
			</div>

			<form class="mlgp-faces-card" id="mlgp-faces-form">
				<h2><?php esc_html_e( 'Configuracoes', 'ml-gallery-pro' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Busca por selfie no site', 'ml-gallery-pro' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>> <?php esc_html_e( 'Ativar o shortcode [mlgp_face_search]', 'ml-gallery-pro' ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Indexar novas fotos', 'ml-gallery-pro' ); ?></th>
						<td><label><input type="checkbox" name="auto_index" value="1" <?php checked( ! empty( $s['auto_index'] ) ); ?>> <?php esc_html_e( 'Automaticamente, uma vez por dia (somente o que for novo)', 'ml-gallery-pro' ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Contato para remocao', 'ml-gallery-pro' ); ?></th>
						<td><input type="text" class="regular-text" name="contact" value="<?php echo esc_attr( (string) $s['contact'] ); ?>" placeholder="https://... ou email@..."><p class="description"><?php esc_html_e( 'Exibido ao visitante: "Nao quero ser encontrado".', 'ml-gallery-pro' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Exclusoes', 'ml-gallery-pro' ); ?></th>
						<td><textarea name="exclusions" rows="5" class="large-text code" placeholder="123&#10;456:arquivo-1001-large.webp"><?php echo esc_textarea( (string) $s['exclusions'] ); ?></textarea><p class="description"><?php esc_html_e( 'Uma por linha: ID da galeria (exclui o album inteiro) ou ID:arquivo (exclui uma foto). Valem na busca e na proxima indexacao.', 'ml-gallery-pro' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Limite por visitante', 'ml-gallery-pro' ); ?></th>
						<td><input type="number" min="1" max="60" name="limit_ip" value="<?php echo esc_attr( (string) $s['limit_ip'] ); ?>" class="small-text"> <?php esc_html_e( 'buscas a cada', 'ml-gallery-pro' ); ?> <input type="number" min="1" max="1440" name="limit_min" value="<?php echo esc_attr( (string) $s['limit_min'] ); ?>" class="small-text"> <?php esc_html_e( 'minutos', 'ml-gallery-pro' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Servidor', 'ml-gallery-pro' ); ?></th>
						<td><?php esc_html_e( 'Threads', 'ml-gallery-pro' ); ?> <input type="number" min="1" max="8" name="threads" value="<?php echo esc_attr( (string) $s['threads'] ); ?>" class="small-text"> &nbsp; <?php esc_html_e( 'Pausa se a carga passar de', 'ml-gallery-pro' ); ?> <input type="number" min="1" max="64" step="0.5" name="max_load" value="<?php echo esc_attr( (string) $s['max_load'] ); ?>" class="small-text"></td></tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Salvar', 'ml-gallery-pro' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- export / import do indice */

	/**
	 * Envia galerias.json: cada galeria publicada e os nomes de arquivo que a busca usa.
	 *
	 * @return void
	 */
	public function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'ml-gallery-pro' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'mlgp_faces_export' );
		global $wpdb;
		$tables = Installer::get_tables();
		$ids    = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['galleries']} WHERE status IN ('publish','published') ORDER BY id" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="galerias.json"' );
		echo '{"gerado_em":' . wp_json_encode( gmdate( 'c' ) ) . ',"galerias":['; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$first = true;
		foreach ( $ids as $gid ) {
			if ( $this->is_gallery_excluded( $gid ) ) {
				continue;
			}
			$g     = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, slug FROM {$tables['galleries']} WHERE id = %d", $gid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT original_name, file_name, large_path, file_path FROM {$tables['gallery_items']} WHERE gallery_id = %d AND is_visible = 1 ORDER BY sort_order, id", $gid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$fotos = [];
			foreach ( (array) $items as $it ) {
				$src     = '' !== (string) $it->large_path ? (string) $it->large_path : (string) $it->file_path;
				$fotos[] = [
					'arquivo'  => strtolower( basename( $src ) ),
					'original' => (string) $it->original_name,
					'nome'     => (string) $it->file_name,
				];
			}
			echo ( $first ? '' : ',' ) . wp_json_encode( [ 'id' => (int) $gid, 'titulo' => (string) ( $g->title ?? '' ), 'slug' => (string) ( $g->slug ?? '' ), 'fotos' => $fotos ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$first = false;
		}
		echo ']}';
		exit;
	}

	/**
	 * Valida o cabecalho de um .npy dentro de um .npz (sem pickle).
	 *
	 * @param string $head Primeiros bytes do arquivo .npy.
	 * @return array{descr:string,shape:int[]}|null
	 */
	private function npy_header( string $head ): ?array {
		if ( strlen( $head ) < 12 || "\x93NUMPY" !== substr( $head, 0, 6 ) ) {
			return null;
		}
		$major = ord( $head[6] );
		if ( 1 === $major ) {
			$len = unpack( 'v', substr( $head, 8, 2 ) )[1];
			$off = 10;
		} elseif ( 2 === $major || 3 === $major ) {
			$len = unpack( 'V', substr( $head, 8, 4 ) )[1];
			$off = 12;
		} else {
			return null;
		}
		$txt = substr( $head, $off, $len );
		if ( strlen( $txt ) < $len || ! preg_match( "/'descr':\s*'([^']+)'/", $txt, $d ) || ! preg_match( "/'fortran_order':\s*False/", $txt ) || ! preg_match( "/'shape':\s*\(([0-9,\s]*)\)/", $txt, $sh ) ) {
			return null;
		}
		$shape = array_values( array_filter( array_map( 'trim', explode( ',', $sh[1] ) ), 'strlen' ) );
		return [ 'descr' => $d[1], 'shape' => array_map( 'intval', $shape ) ];
	}

	/**
	 * Confere um <id>.npz: entradas e/r/a/p, tipos e formatos esperados.
	 *
	 * @param string $file Caminho do .npz.
	 * @return bool
	 */
	private function npz_ok( string $file ): bool {
		$z = new \ZipArchive();
		if ( true !== $z->open( $file ) ) {
			return false;
		}
		$ok  = true;
		$n   = null;
		foreach ( [ 'e', 'r', 'a', 'p' ] as $k ) {
			$st = $z->statName( $k . '.npy' );
			if ( ! $st || $st['size'] > 200 * 1024 * 1024 ) {
				$ok = false;
				break;
			}
			$h = $this->npy_header( (string) $z->getFromName( $k . '.npy', 512 ) );
			if ( ! $h ) {
				$ok = false;
				break;
			}
			if ( 'e' === $k ) {
				$ok = '<f2' === $h['descr'] && 2 === count( $h['shape'] ) && 128 === $h['shape'][1];
				$n  = $h['shape'][0] ?? null;
			} elseif ( 'r' === $k ) {
				$ok = '<f4' === $h['descr'] && 2 === count( $h['shape'] ) && 15 === $h['shape'][1] && ( $h['shape'][0] ?? -1 ) === $n;
			} elseif ( 'a' === $k ) {
				$ok = 0 === strpos( $h['descr'], '<U' ) && 1 === count( $h['shape'] ) && ( $h['shape'][0] ?? -1 ) === $n;
			} else {
				$ok = 0 === strpos( $h['descr'], '<U' ) && 1 === count( $h['shape'] );
			}
			if ( ! $ok ) {
				break;
			}
		}
		$z->close();
		return $ok;
	}

	/**
	 * Importa um .zip com idx/<id>.npz gerado no computador.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'ml-gallery-pro' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'mlgp_faces_import', 'mlgp_imp_nonce' );
		$back = admin_url( 'admin.php?page=mlgp-faces' );
		$go   = static function ( string $msg ) use ( $back ): void {
			wp_safe_redirect( add_query_arg( 'mlgp_imp', rawurlencode( $msg ), $back ) . '#mlgp-faces-io' );
			exit;
		};
		if ( ! class_exists( '\ZipArchive' ) ) {
			$go( __( 'ZipArchive não está disponível neste servidor.', 'ml-gallery-pro' ) );
		}
		if ( ! $this->ensure_dirs() ) {
			$go( __( 'Não foi possível preparar a pasta de dados.', 'ml-gallery-pro' ) );
		}
		$dir  = $this->data_dir();
		$zipf = '';
		$from = '';
		if ( ! empty( $_FILES['mlgp_index_zip']['tmp_name'] ) && is_uploaded_file( $_FILES['mlgp_index_zip']['tmp_name'] ) && UPLOAD_ERR_OK === (int) $_FILES['mlgp_index_zip']['error'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$zipf = $_FILES['mlgp_index_zip']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		} else {
			$cand = glob( $dir . '/import/*.zip' );
			if ( $cand ) {
				usort( $cand, static function ( $a, $b ) {
					return filemtime( $b ) <=> filemtime( $a );
				} );
				$zipf = $cand[0];
				$from = 'folder';
			}
		}
		if ( '' === $zipf ) {
			$go( __( 'Nenhum arquivo .zip enviado nem encontrado na pasta import.', 'ml-gallery-pro' ) );
		}
		$z = new \ZipArchive();
		if ( true !== $z->open( $zipf ) ) {
			$go( __( 'Não foi possível abrir o .zip.', 'ml-gallery-pro' ) );
		}
		$tmp = $dir . '/tmp/imp-' . wp_generate_password( 8, false );
		wp_mkdir_p( $tmp );
		$tmp_ok   = 0;
		$bad      = 0;
		$total    = 0;
		$ex       = $this->exclusions();
		$accepted = [];
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$st = $z->statIndex( $i );
			if ( ! $st || '/' === substr( $st['name'], -1 ) ) {
				continue;
			}
			$base = basename( str_replace( '\\', '/', $st['name'] ) );
			if ( ! preg_match( '/^(\d{1,12})\.npz$/', $base, $m ) ) {
				++$bad;
				continue;
			}
			$total += (int) $st['size'];
			if ( $st['size'] > 200 * 1024 * 1024 || $total > 2 * 1024 * 1024 * 1024 || isset( $ex['galleries'][ (int) $m[1] ] ) ) {
				++$bad;
				continue;
			}
			$dest = $tmp . '/' . $m[1] . '.npz';
			$in   = $z->getStream( $st['name'] );
			$out  = $in ? fopen( $dest, 'wb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $in || ! $out ) {
				++$bad;
				continue;
			}
			stream_copy_to_stream( $in, $out );
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( $this->npz_ok( $dest ) ) {
				$accepted[ (int) $m[1] ] = $dest;
			} else {
				@unlink( $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
				++$bad;
			}
		}
		$z->close();
		if ( ! $accepted ) {
			$this->rm_tree( $tmp );
			$go( __( 'Nenhum índice válido no .zip (esperado: <id>.npz com e, r, a, p).', 'ml-gallery-pro' ) );
		}
		if ( ! empty( $_POST['mlgp_replace'] ) ) {
			foreach ( (array) glob( $dir . '/idx/*.npz' ) as $old ) {
				@unlink( $old ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		foreach ( $accepted as $id => $file ) {
			if ( rename( $file, $dir . '/idx/' . $id . '.npz' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				++$tmp_ok;
			}
		}
		$this->rm_tree( $tmp );
		update_option( 'mlgp_faces_last_import', [ 'at' => time(), 'albums' => (int) $tmp_ok, 'rejected' => (int) $bad ], false );
		if ( 'folder' === $from ) {
			@unlink( $zipf ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$go( sprintf( /* translators: 1 imported 2 rejected */ __( 'Importados %1$d álbuns. Rejeitados: %2$d.', 'ml-gallery-pro' ), $tmp_ok, $bad ) );
	}

	/**
	 * Remove uma pasta temporaria (so dentro da pasta de dados).
	 *
	 * @param string $path Pasta.
	 * @return void
	 */
	private function rm_tree( string $path ): void {
		if ( 0 !== strpos( wp_normalize_path( $path ), wp_normalize_path( $this->data_dir() ) . '/tmp/imp-' ) ) {
			return;
		}
		foreach ( (array) glob( $path . '/*' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		@rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Valid removal contact (email or http(s) URL) or empty string.
	 *
	 * @return string
	 */
	private function valid_contact(): string {
		$c = trim( (string) $this->settings()['contact'] );
		if ( is_email( $c ) || ( 0 === strpos( $c, 'http' ) && false !== wp_http_validate_url( $c ) ) ) {
			return $c;
		}
		return '';
	}

	/**
	 * Admin AJAX guard.
	 *
	 * @return void
	 */
	private function admin_guard(): void {
		check_ajax_referer( 'mlgp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Sem permissao.', 'ml-gallery-pro' ) ], 403 );
		}
	}

	/**
	 * Admin status payload.
	 *
	 * @return array<string,mixed>
	 */
	private function status_payload(): array {
		$st       = $this->state();
		$data     = $this->data_dir();
		$setup_ok = is_file( $data . '/setup.ok' );
		$setting  = is_file( $data . '/setup.running' ) && ( time() - (int) filemtime( $data . '/setup.running' ) < 1800 );
		return [
			'exec'     => $this->exec_available(),
			'queue'    => $this->queue_mode(),
			'runner_ok' => $this->runner_ok(),
			'cron'     => $this->cron_line(),
			'ready'    => $this->engine_ready(),
			'preparing' => $setting,
			'setup_failed' => is_file( $data . '/setup.fail' ),
			'public_dir' => $this->dir_is_public(),
			'running'  => $this->index_running(),
			'now'      => time(),
			'state'    => $st,
			'index_mb' => $this->index_size_mb(),
			// 0.37.0: o painel mostra o que esta no indice de verdade (inclui indice feito no computador e importado).
			'index_albums' => count( (array) glob( $this->data_dir() . '/idx/*.npz' ) ),
			'imported' => get_option( 'mlgp_faces_last_import', [] ),
			'scan'     => get_option( self::SCAN_OPT, [] ),
			'enabled'  => ! empty( $this->settings()['enabled'] ),
			'serve'    => $this->serve_state(),
		];
	}

	/**
	 * Situacao do motor de busca: no ar, pronto e quanto do indice esta na memoria.
	 *
	 * @return array<string,mixed>
	 */
	private function serve_state(): array {
		$this->kick_serve();
		$up   = $this->serve_running();
		$file = $this->data_dir() . '/serve.ready';
		$d    = $up && is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : []; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return [ 'up' => $up, 'ready' => is_array( $d ) && ! empty( $d['at'] ), 'albums' => (int) ( $d['albums'] ?? 0 ), 'mem_albums' => (int) ( $d['mem_albums'] ?? 0 ), 'mem_mb' => (float) ( $d['mem_mb'] ?? 0 ) ];
	}

	/**
	 * @return float
	 */
	private function index_size_mb(): float {
		$total = 0;
		foreach ( (array) glob( $this->data_dir() . '/idx/*.npz' ) as $f ) {
			$total += (int) filesize( $f );
		}
		return round( $total / 1048576, 1 );
	}

	public function ajax_admin_status(): void {
		$this->admin_guard();
		wp_send_json_success( $this->status_payload() );
	}

	public function ajax_admin_setup(): void {
		$this->admin_guard();
		$ok = $this->start_setup();
		wp_send_json_success( [ 'message' => $ok ? __( 'Preparando o motor em segundo plano (alguns minutos).', 'ml-gallery-pro' ) : __( 'Falha ao iniciar a preparacao.', 'ml-gallery-pro' ) ] );
	}

	public function ajax_admin_start(): void {
		$this->admin_guard();
		@unlink( $this->data_dir() . '/admin.halt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		update_option( 'mlgp_faces_by_name', 1, false );
		$ok = $this->start_index();
		wp_send_json_success( [ 'message' => $ok ? __( 'Indexacao iniciada em segundo plano.', 'ml-gallery-pro' ) : __( 'Nao foi possivel iniciar (motor nao preparado, ja em execucao ou nenhuma galeria encontrada).', 'ml-gallery-pro' ) ] );
	}

	public function ajax_admin_stop(): void {
		$this->admin_guard();
		$this->ensure_dirs();
		file_put_contents( $this->data_dir() . '/admin.halt', '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $this->data_dir() . '/stop', '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@unlink( $this->data_dir() . '/pause' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		wp_send_json_success( [ 'message' => __( 'Parando apos a foto atual.', 'ml-gallery-pro' ) ] );
	}

	public function ajax_admin_pause(): void {
		$this->admin_guard();
		$file = $this->data_dir() . '/pause';
		if ( file_exists( $file ) ) {
			@unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			$msg = __( 'Indexacao continuando.', 'ml-gallery-pro' );
		} else {
			file_put_contents( $file, '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$msg = __( 'Indexacao pausada.', 'ml-gallery-pro' );
		}
		wp_send_json_success( [ 'message' => $msg ] );
	}

	public function ajax_admin_save(): void {
		$this->admin_guard();
		$old = $this->settings();
		$new = [
			'enabled'    => empty( $_POST['enabled'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'auto_index' => empty( $_POST['auto_index'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'contact'    => isset( $_POST['contact'] ) ? sanitize_text_field( wp_unslash( $_POST['contact'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'exclusions' => isset( $_POST['exclusions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclusions'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'limit_ip'   => isset( $_POST['limit_ip'] ) ? max( 1, min( 60, (int) $_POST['limit_ip'] ) ) : $old['limit_ip'], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'limit_min'  => isset( $_POST['limit_min'] ) ? max( 1, min( 1440, (int) $_POST['limit_min'] ) ) : $old['limit_min'], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'threads'    => isset( $_POST['threads'] ) ? max( 1, min( 8, (int) $_POST['threads'] ) ) : $old['threads'], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'max_load'   => isset( $_POST['max_load'] ) ? max( 1, min( 64, (float) $_POST['max_load'] ) ) : $old['max_load'], // phpcs:ignore WordPress.Security.NonceVerification.Missing
		];
		$c = $new['contact'];
		if ( $new['enabled'] && ! ( is_email( $c ) || ( 0 === strpos( $c, 'http' ) && false !== wp_http_validate_url( $c ) ) ) ) {
			$new['enabled'] = 0;
			update_option( self::OPTION, $new, false );
			wp_send_json_error( [ 'message' => __( 'Informe um e-mail ou link (https://...) de contato para remoção antes de ativar: o visitante precisa ter como pedir para não ser encontrado.', 'ml-gallery-pro' ) ] );
		}
		if ( $new['enabled'] && ! $this->dir_is_private() ) {
			$new['enabled'] = 0;
			update_option( self::OPTION, $new, false );
			wp_send_json_error( [ 'message' => __( 'Ativacao recusada: a pasta de dados faciais esta acessivel pela internet. Configure o servidor para bloquear a pasta ou mova-a para fora da pasta publica.', 'ml-gallery-pro' ) ] );
		}
		update_option( self::OPTION, $new, false );
		$this->sync_runtime_files();
		// 0.35.23: vale tambem quando o motor roda pelo cron do servidor (antes a lista de fotos so era refeita com proc_open).
		if ( is_dir( $this->data_dir() ) && is_file( $this->data_dir() . '/manifest.json' ) ) {
			$this->write_manifest();
		}
		wp_send_json_success( [ 'message' => __( 'Configuracoes salvas.', 'ml-gallery-pro' ) ] );
	}

	/* ---------------------------------------------------------------- frontend */

	/**
	 * Registers front assets (enqueued only when the shortcode renders).
	 *
	 * @return void
	 */
	public function register_front_assets(): void {
		wp_register_style( 'mlgp-faces', MLGP_URL . 'assets/css/faces.css', [], MLGP_VERSION );
		wp_register_script( 'mlgp-faces', MLGP_URL . 'assets/js/faces-frontend.js', [], MLGP_VERSION, true );
	}

	/**
	 * Shortcode [mlgp_face_search].
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		$s = $this->settings();
		if ( empty( $s['enabled'] ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="mlgp-fs-note">' . esc_html__( 'Busca facial desativada (ative em ML Gallery Pro > Reconhecimento facial).', 'ml-gallery-pro' ) . '</p>' : '';
		}
		if ( '' === $this->valid_contact() || ! $this->engine_ready() || ! $this->index_has_data() ) {
			return '<p class="mlgp-fs-note">' . esc_html__( 'A busca por rosto estará disponível em breve.', 'ml-gallery-pro' ) . '</p>';
		}
		if ( ! $this->members->can_search() ) {
			return $this->members->gate();
		}
		$this->kick_serve(); // Quem abriu a pagina ainda vai tirar a selfie: o motor se prepara enquanto isso.
		wp_enqueue_style( 'mlgp-faces' );
		wp_enqueue_script( 'mlgp-faces' );
		wp_localize_script(
			'mlgp-faces',
			'MLGPFaces',
			[
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'max'   => self::MAX_SELF,
			]
		);
		ob_start();
		?>
		<div class="mlgp-fs" data-mlgp-face-search data-mllbp-ignore="1" data-state="intro">
			<div class="mlgp-fs__stage">
				<div class="mlgp-fs__panel mlgp-fs__panel--intro">
					<div class="mlgp-fs__copy">
						<span class="mlgp-fs__eyebrow"><?php esc_html_e( 'Reconhecimento facial', 'ml-gallery-pro' ); ?></span>
						<h3 class="mlgp-fs__title"><?php esc_html_e( 'Uma selfie. Todos os álbuns.', 'ml-gallery-pro' ); ?></h3>
						<p class="mlgp-fs__lead"><?php esc_html_e( 'Tire uma selfie agora ou escolha uma foto da sua galeria, de frente e com boa luz, e a gente procura você nas fotos de todos os eventos.', 'ml-gallery-pro' ); ?></p>
						<div class="mlgp-fs__choices">
							<button type="button" class="mlgp-fs__cta" data-act="open">
								<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9 3 7.2 5H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.2L15 3H9zm3 5.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9zm0 2a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z"/></svg>
								<span><?php esc_html_e( 'Tirar selfie agora', 'ml-gallery-pro' ); ?></span>
							</button>
							<label class="mlgp-fs__cta mlgp-fs__cta--alt">
								<input type="file" accept="image/*" data-role="fallback">
								<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm0 14h16v-3.6l-3.5-3.5-4.5 4.5-2.5-2.5L4 17.5V18zM8.5 7.5a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 0 0 0-3.6z"/></svg>
								<span><?php esc_html_e( 'Escolher da galeria', 'ml-gallery-pro' ); ?></span>
							</label>
						</div>
					</div>
					<div class="mlgp-fs__art" aria-hidden="true"><i></i><i></i><i></i><i></i><b></b></div>
				</div>
				<div class="mlgp-fs__panel mlgp-fs__panel--cam" hidden>
					<div class="mlgp-fs__view">
						<video playsinline muted autoplay></video>
						<div class="mlgp-fs__oval" aria-hidden="true"></div>
						<p class="mlgp-fs__hint"><?php esc_html_e( 'Rosto dentro do oval, de frente e com boa luz', 'ml-gallery-pro' ); ?></p>
					</div>
					<div class="mlgp-fs__bar">
						<button type="button" class="mlgp-fs__ghost" data-act="cancel"><?php esc_html_e( 'Cancelar', 'ml-gallery-pro' ); ?></button>
						<button type="button" class="mlgp-fs__shutter" data-act="shoot" aria-label="<?php esc_attr_e( 'Tirar foto', 'ml-gallery-pro' ); ?>"><i></i></button>
						<span class="mlgp-fs__spacer"></span>
					</div>
				</div>
				<div class="mlgp-fs__panel mlgp-fs__panel--review" hidden>
					<div class="mlgp-fs__shot" tabindex="-1"><img alt="<?php esc_attr_e( 'Sua selfie', 'ml-gallery-pro' ); ?>"></div>
					<form class="mlgp-fs__form" novalidate>
						<label class="mlgp-fs__consent">
							<input type="checkbox" name="consent" value="1">
							<span><?php esc_html_e( 'Concordo em enviar minha foto para esta busca e declaro que ela é de mim mesmo(a) ou de pessoa que represento legalmente. A foto é usada somente para comparar rostos, não é guardada e é apagada logo após o resultado (dado biométrico, LGPD). Responsável pelo tratamento: administração do site.', 'ml-gallery-pro' ); ?></span>
						</label>
						<div class="mlgp-fs__actions">
							<button type="submit" class="mlgp-fs__cta mlgp-fs__btn"><span><?php esc_html_e( 'Buscar minhas fotos', 'ml-gallery-pro' ); ?></span></button>
							<button type="button" class="mlgp-fs__ghost" data-act="retake"><?php esc_html_e( 'Refazer foto', 'ml-gallery-pro' ); ?></button>
						</div>
					</form>
				</div>
				<div class="mlgp-fs__panel mlgp-fs__panel--busy" hidden>
					<div class="mlgp-fs__scan" aria-hidden="true"><span></span></div>
					<p><?php esc_html_e( 'Procurando você nas fotos...', 'ml-gallery-pro' ); ?></p>
				</div>
			</div>
			<p class="mlgp-fs__optout"><?php esc_html_e( 'Não quer ser encontrado(a)? Faça a busca com a sua selfie e, ao ver as fotos, bloqueie-as você mesmo(a).', 'ml-gallery-pro' ); ?></p>
			<p class="mlgp-fs__msg" role="status"></p>
			<div class="mlgp-fs__results"></div>
		</div>
		<?php
		return (string) ob_get_clean() . $this->members->area();
	}

	/**
	 * Whether at least one gallery vector file exists.
	 *
	 * @return bool
	 */
	private function index_has_data(): bool {
		return ! empty( glob( $this->data_dir() . '/idx/*.npz' ) );
	}

	/**
	 * Fixed-window rate limit per visitor.
	 *
	 * @return bool True when allowed.
	 */
	private function rate_ok(): bool {
		$s   = $this->settings();
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$ip  = (string) apply_filters( 'mlgp_faces_client_ip', $ip );
		$key = 'mlgp_fs_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) $s['limit_ip'] ) {
			return false;
		}
		set_transient( $key, $n + 1, (int) $s['limit_min'] * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Frontend selfie search.
	 *
	 * @return void
	 */
	public function ajax_search(): void {
		// Busca so para assinante ativo (cadastro com e-mail confirmado e Turnstile). Sem nonce: a protecao e a sessao + limite por visitante + aceite.
		if ( ! $this->members->can_search() ) {
			wp_send_json_error( [ 'message' => __( 'Entre na sua conta de assinante para buscar.', 'ml-gallery-pro' ) ], 401 );
		}
		$s = $this->settings();
		if ( empty( $s['enabled'] ) || '' === $this->valid_contact() || ! $this->engine_ready() || ( $this->queue_mode() && ! $this->runner_ok() ) ) {
			wp_send_json_error( [ 'message' => __( 'Busca indisponível no momento.', 'ml-gallery-pro' ) ], 503 );
		}
		if ( empty( $_POST['consent'] ) ) {
			wp_send_json_error( [ 'message' => __( 'É necessário aceitar o termo para buscar.', 'ml-gallery-pro' ) ], 400 );
		}
		if ( ! $this->rate_ok() ) {
			wp_send_json_error( [ 'message' => __( 'Muitas buscas seguidas. Tente novamente em alguns minutos.', 'ml-gallery-pro' ) ], 429 );
		}

		$this->members->log_search();
		$this->purge_tmp();
		$files = $this->collect_uploads();
		if ( is_wp_error( $files ) ) {
			wp_send_json_error( [ 'message' => $files->get_error_message() ], 400 );
		}
		$order = ( isset( $_POST['order'] ) && 'asc' === sanitize_key( wp_unslash( $_POST['order'] ) ) ) ? 'asc' : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// 0.37.3: a busca roda no motor residente e a pagina acompanha. Antes o pedido ficava preso ate o fim e, passando do
		// limite do servidor web (30 s no nginx), o visitante via erro.
		$id = $this->enqueue_search( $files );
		if ( '' === $id ) {
			$this->cleanup( $files );
			wp_send_json_error( [ 'message' => __( 'Muitas pessoas buscando agora. Tente novamente em instantes.', 'ml-gallery-pro' ) ], 503 );
		}
		set_transient( 'mlgp_fsj_' . $id, [ 'u' => get_current_user_id(), 'o' => $order, 't' => time(), 'f' => $files ], 15 * MINUTE_IN_SECONDS );
		$this->answer_job( $id, 8 );
	}

	/**
	 * Acompanha uma busca que ainda nao terminou (a pagina mostra "procurando").
	 *
	 * @return void
	 */
	public function ajax_result(): void {
		if ( ! $this->members->can_search() ) {
			wp_send_json_error( [ 'message' => __( 'Entre na sua conta de assinante para buscar.', 'ml-gallery-pro' ) ], 401 );
		}
		$id = isset( $_POST['job'] ) ? (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['job'] ) ) : ''; // phpcs:ignore WordPress.Security
		$this->answer_job( $id, 4 );
	}

	/**
	 * Espera pouco pela resposta do motor: entrega o resultado ou avisa que continua procurando.
	 *
	 * @param string $id      Busca.
	 * @param int    $seconds Espera maxima neste pedido.
	 * @return void
	 */
	private function answer_job( string $id, int $seconds ): void {
		$job = '' !== $id ? get_transient( 'mlgp_fsj_' . $id ) : false;
		// So quem fez a busca recebe o resultado dela.
		if ( ! is_array( $job ) || (int) $job['u'] !== get_current_user_id() ) {
			wp_send_json_error( [ 'message' => __( 'Esta busca terminou. Faça uma nova busca.', 'ml-gallery-pro' ) ], 410 );
		}
		$res  = $this->data_dir() . '/queue/' . $id . '.res.json';
		$end  = microtime( true ) + $seconds;
		$json = null;
		do {
			clearstatcache( true, $res );
			if ( is_file( $res ) ) {
				$json = json_decode( (string) file_get_contents( $res ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				@unlink( $res ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
				break;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $end );

		if ( null === $json && ! is_file( $res ) && time() - (int) $job['t'] < 240 ) {
			wp_send_json_success( [ 'pending' => true, 'job' => $id, 'wait' => time() - (int) $job['t'] ] );
		}
		delete_transient( 'mlgp_fsj_' . $id );
		@unlink( $this->data_dir() . '/queue/' . $id . '.req.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		$this->cleanup( (array) $job['f'] );
		if ( ! is_array( $json ) || 'internal' === ( $json['error'] ?? '' ) ) {
			wp_send_json_error( [ 'message' => __( 'A busca não terminou desta vez. Tente novamente em alguns instantes.', 'ml-gallery-pro' ) ], 200 );
		}
		if ( empty( $json['ok'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Não encontramos um rosto nítido na foto. Use uma selfie de frente, bem iluminada.', 'ml-gallery-pro' ) ], 422 );
		}
		$t0  = microtime( true );
		$out = $this->build_results( $json, (string) $job['o'] );
		if ( current_user_can( 'manage_options' ) ) {
			// So para o administrador medir: rosto da selfie, comparacao e montagem da resposta, em milissegundos.
			$out['ms'] = array_merge( array_map( 'intval', (array) ( $json['ms'] ?? [] ) ), [ (int) round( ( microtime( true ) - $t0 ) * 1000 ) ] );
		}
		wp_send_json_success( $out );
	}

	/**
	 * Entrega a selfie ao motor residente. Sem ele no ar, roda uma busca avulsa em segundo plano.
	 *
	 * @param string[] $files Selfies.
	 * @return string Identificador da busca, ou '' quando a fila esta cheia.
	 */
	private function enqueue_search( array $files ): string {
		$dir = $this->data_dir() . '/queue';
		if ( ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) || count( (array) glob( $dir . '/*.req.json' ) ) >= 20 ) {
			return '';
		}
		$id = wp_generate_password( 24, false );
		if ( ! $this->queue_mode() && ! $this->serve_running() ) {
			$this->kick_serve();
			$e = $this->engine();
			if ( $this->spawn( 'nice -n 10 ' . escapeshellarg( $e['python'] ) . ' ' . escapeshellarg( $e['script'] ) . ' search --data ' . escapeshellarg( $e['data'] ) . ' --out ' . escapeshellarg( $dir . '/' . $id . '.res.json' ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $files ) ) . ' >/dev/null 2>&1' ) ) {
				return $id;
			}
		}
		$tmp = $dir . '/' . $id . '.tmp';
		if ( false === file_put_contents( $tmp, wp_json_encode( [ 'files' => $files, 'floor' => self::MIN_SCORE, 'limit' => 400 ] ) ) || ! rename( $tmp, $dir . '/' . $id . '.req.json' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return '';
		}
		return $id;
	}

	/**
	 * O motor residente esta no ar? (ele segura a trava serve.lock enquanto roda)
	 *
	 * @return bool
	 */
	private function serve_running(): bool {
		$lock = $this->data_dir() . '/serve.lock';
		$fh   = is_file( $lock ) ? @fopen( $lock, 'c' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $fh ) {
			return false;
		}
		$free = flock( $fh, LOCK_EX | LOCK_NB );
		if ( $free ) {
			flock( $fh, LOCK_UN );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return ! $free;
	}

	/**
	 * Servidor que permite executar processos: liga o motor residente, que prepara o indice antes de alguem buscar.
	 * Onde nao permite, quem liga e o agendamento do servidor (runner.sh, 1 vez por minuto).
	 *
	 * @return void
	 */
	private function kick_serve(): void {
		if ( $this->queue_mode() || empty( $this->settings()['enabled'] ) || ! $this->engine_ready() || $this->serve_running() ) {
			return;
		}
		if ( ! is_file( $this->data_dir() . '/enabled' ) ) {
			$this->sync_runtime_files();
		}
		$this->spawn( 'nohup bash ' . escapeshellarg( MLGP_DIR . 'engine/runner.sh' ) . ' ' . escapeshellarg( $this->data_dir() ) . ' >/dev/null 2>&1' );
	}

	/**
	 * Validates and stores the uploaded selfies in the protected tmp dir.
	 *
	 * @return string[]|\WP_Error
	 */
	private function collect_uploads() {
		if ( empty( $_FILES['selfie'] ) || ! is_array( $_FILES['selfie']['name'] ) || ! is_array( $_FILES['selfie']['error'] ?? null ) || ! is_array( $_FILES['selfie']['tmp_name'] ?? null ) || ! is_array( $_FILES['selfie']['size'] ?? null ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return new \WP_Error( 'none', __( 'Envie ao menos uma selfie.', 'ml-gallery-pro' ) );
		}
		$this->ensure_dirs();
		$saved = [];
		$f     = $_FILES['selfie']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		$count = min( count( $f['name'] ), self::MAX_SELF );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! isset( $f['error'][ $i ], $f['tmp_name'][ $i ], $f['size'][ $i ] ) || ! is_string( $f['tmp_name'][ $i ] ) || UPLOAD_ERR_OK !== (int) $f['error'][ $i ] || ! is_uploaded_file( $f['tmp_name'][ $i ] ) ) {
				continue;
			}
			if ( (int) $f['size'][ $i ] > 8 * MB_IN_BYTES ) {
				$this->cleanup( $saved );
				return new \WP_Error( 'big', __( 'Foto muito grande (máximo 8 MB).', 'ml-gallery-pro' ) );
			}
			$info = @getimagesize( $f['tmp_name'][ $i ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $info || ! in_array( (int) $info[2], [ IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ], true ) || $info[0] * $info[1] > 25000000 ) {
				continue;
			}
			$ext  = IMAGETYPE_PNG === (int) $info[2] ? 'png' : ( IMAGETYPE_WEBP === (int) $info[2] ? 'webp' : 'jpg' );
			$dest = $this->data_dir() . '/tmp/selfie-' . wp_generate_password( 16, false ) . '.' . $ext;
			if ( move_uploaded_file( $f['tmp_name'][ $i ], $dest ) ) {
				$saved[] = $dest;
			}
		}
		if ( ! $saved ) {
			return new \WP_Error( 'invalid', __( 'Envie uma imagem JPG, PNG ou WEBP válida.', 'ml-gallery-pro' ) );
		}
		return $saved;
	}

	/**
	 * Shortcode [mlgp_face_highlight url=""]: home banner that points to the search page.
	 * Without url, it links to the first published page holding [mlgp_face_search].
	 *
	 * @param array<string,string>|string $atts Attributes.
	 * @return string
	 */
	public function render_highlight( $atts = [] ): string {
		global $wpdb;
		$atts = shortcode_atts( [ 'url' => '' ], (array) $atts, 'mlgp_face_highlight' );
		$url  = esc_url( (string) $atts['url'] );
		if ( '' === $url ) {
			$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[mlgp_face_search%' ORDER BY ID ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			if ( ! $id ) {
				// Paginas do ML Builder guardam o layout em post meta, nao em post_content.
				$id = (int) $wpdb->get_var( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_status = 'publish' AND p.post_type = 'page' AND m.meta_value LIKE '%mlgp_face_search%' ORDER BY p.ID ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			}
			$url = $id ? (string) get_permalink( $id ) : '';
		}
		if ( '' === $url ) {
			return '';
		}
		wp_enqueue_style( 'mlgp-faces' );
		ob_start();
		?>
		<section class="mlgp-hl" aria-label="<?php esc_attr_e( 'Reconhecimento facial nas fotos', 'ml-gallery-pro' ); ?>">
			<div class="mlgp-hl__box">
				<div class="mlgp-hl__copy">
					<span class="mlgp-hl__eyebrow"><?php esc_html_e( 'Novo · Reconhecimento facial', 'ml-gallery-pro' ); ?></span>
					<h2 class="mlgp-hl__title"><?php esc_html_e( 'Se ache por aqui, se veja por aqui.', 'ml-gallery-pro' ); ?></h2>
					<p class="mlgp-hl__lead"><?php esc_html_e( 'Tire uma selfie ou escolha uma foto e a gente encontra você nos álbuns de todos os eventos da quadra.', 'ml-gallery-pro' ); ?></p>
					<div class="mlgp-hl__row">
						<a class="mlgp-hl__cta" href="<?php echo esc_url( $url ); ?>">
							<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9 3 7.2 5H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.2L15 3H9zm3 5.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9zm0 2a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z"/></svg>
							<span><?php esc_html_e( 'Encontrar minhas fotos', 'ml-gallery-pro' ); ?></span>
						</a>
						<span class="mlgp-hl__note"><?php esc_html_e( 'Grátis · conta de assinante · sua selfie é apagada na hora', 'ml-gallery-pro' ); ?></span>
					</div>
				</div>
				<div class="mlgp-hl__art" aria-hidden="true"><b></b><i></i><i></i><i></i><i></i><em></em></div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Bloqueio feito pela propria pessoa (assinante logado): esconde da busca facial as
	 * fotos em que ela foi encontrada. Exige o token gerado pela busca (uso unico, 1 hora).
	 * As fotos continuam nos albuns; so deixam de aparecer na busca por rosto.
	 * O registro (fotos, data, codigo) fica no cadastro do assinante.
	 *
	 * @return void
	 */
	public function ajax_block(): void {
		if ( ! $this->members->can_search() ) {
			wp_send_json_error( [ 'message' => __( 'Entre na sua conta para bloquear.', 'ml-gallery-pro' ) ], 401 );
		}
		$token = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( [ 'message' => __( 'Confirme que é você nas fotos para bloquear.', 'ml-gallery-pro' ) ], 400 );
		}
		$list = '' !== $token ? get_transient( 'mlgp_fsb_' . $token ) : false;
		if ( ! is_array( $list ) || ! $list ) {
			wp_send_json_error( [ 'message' => __( 'Esta busca expirou. Faça uma nova busca para bloquear suas fotos.', 'ml-gallery-pro' ) ], 410 );
		}
		delete_transient( 'mlgp_fsb_' . $token );
		$cur = (array) get_option( self::BLOCK_OPT, [] );
		foreach ( $list as $ref ) {
			$cur[ (string) $ref ] = time();
		}
		update_option( self::BLOCK_OPT, $cur, false );
		$code = $this->members->record_block( get_current_user_id(), array_map( 'strval', $list ) );
		wp_send_json_success( [ 'count' => count( $list ), 'code' => $code ] );
	}

	/**
	 * Real public URL of a gallery: the page that hosts its album with the
	 * album-view query (?mlgp_album_view_<album>=gallery-<id>), falling back
	 * to the canonical /galeria/<slug>/ route.
	 *
	 * @param int    $gallery_id Gallery ID.
	 * @param string $slug       Gallery slug.
	 * @return string
	 */
	private function album_view_url( int $gallery_id, string $slug ): string {
		global $wpdb;
		static $pages = null;
		if ( null === $pages ) {
			$pages = [];
			$rows  = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND ( post_content LIKE '%[ml_album%' OR post_content LIKE '%[ml_gallery%' OR post_content LIKE '%[mlgp_gallery%' OR post_content LIKE '%[ml_gallery_pro%' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			foreach ( (array) $rows as $r ) {
				if ( ! preg_match_all( '/\[(ml_album|ml_gallery_pro|ml_gallery|mlgp_gallery)\b([^\]]*)\]/', (string) $r->post_content, $m, PREG_SET_ORDER ) ) {
					continue;
				}
				foreach ( $m as $sc ) {
					$at = shortcode_parse_atts( trim( $sc[2] ) );
					$at = is_array( $at ) ? $at : [];
					$is_album = 'ml_album' === $sc[1] || ( isset( $at['type'] ) && 'album' === $at['type'] );
					$aid = isset( $at['id'] ) ? (int) $at['id'] : ( isset( $at['album'] ) ? (int) $at['album'] : 0 );
					if ( $is_album && $aid > 0 && ! isset( $pages[ $aid ] ) ) {
						$pages[ $aid ] = (int) $r->ID;
					}
				}
			}
		}
		static $tree = null;
		if ( null === $tree ) {
			// A arvore de albuns uma vez so, e nao uma consulta por album achado.
			$tree = [];
			foreach ( (array) $wpdb->get_results( "SELECT item_type, item_id, album_id FROM {$wpdb->prefix}mlgp_album_items ORDER BY id ASC", ARRAY_N ) as $r ) { // phpcs:ignore WordPress.DB
				$tree[ (string) $r[0] ][ (int) $r[1] ][] = (int) $r[2];
			}
		}
		$type    = 'gallery';
		$item    = $gallery_id;
		$visited = [];
		for ( $depth = 0; $depth < 8; $depth++ ) {
			$parents = $tree[ $type ][ $item ] ?? [];
			if ( ! $parents ) {
				break;
			}
			foreach ( $parents as $aid ) {
				if ( isset( $pages[ (int) $aid ] ) ) {
					$link = get_permalink( $pages[ (int) $aid ] );
					if ( $link ) {
						return esc_url_raw( add_query_arg( 'mlgp_album_view_' . (int) $aid, 'gallery-' . $gallery_id, $link ) );
					}
				}
			}
			$next = (int) $parents[0];
			if ( isset( $visited[ $next ] ) ) {
				break;
			}
			$visited[ $next ] = true;
			$type = 'album';
			$item = $next;
		}
		return $this->repository->get_gallery_public_url_by_slug( $slug );
	}

	/**
	 * Deletes the temporary selfies.
	 *
	 * @param string[] $files Paths.
	 * @return void
	 */
	public function cleanup_public( array $files ): void {
		$this->cleanup( $files );
	}

	/**
	 * @param string[] $files Paths.
	 * @return void
	 */
	private function cleanup( array $files ): void {
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				@unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Turns engine rows into gallery-grouped results with URLs.
	 *
	 * @param array<string,mixed> $json Engine output.
	 * @return array<string,mixed>
	 */
	private function build_results( array $json, string $order = 'desc' ): array {
		global $wpdb;
		$tables = Installer::get_tables();
		$ex     = $this->exclusions();
		$rows   = isset( $json['results'] ) && is_array( $json['results'] ) ? $json['results'] : [];

		$by_gallery = [];
		foreach ( $rows as $row ) {
			$gid = (int) $row['gallery_id'];
			if ( (float) $row['score'] < self::MIN_SCORE ) {
				continue; // Abaixo de 40% de semelhanca: sempre falso positivo, nunca mostrar nem bloquear.
			}
			if ( isset( $ex['galleries'][ $gid ] ) || isset( $ex['files'][ $gid . ':' . strtolower( (string) $row['file'] ) ] ) ) {
				continue;
			}
			$by_gallery[ $gid ][] = $row;
		}

		$groups = [];
		$block  = [];
		// 0.37.3: uma consulta para todos os albuns e so as linhas das fotos achadas. Antes, cada album achado buscava e
		// conferia no disco TODAS as fotos dele (mais de 20 s com 379 albuns).
		$gals  = $this->published_galleries( array_keys( $by_gallery ) );
		$found = $this->matched_items( array_intersect_key( $by_gallery, $gals ) );
		foreach ( $by_gallery as $gid => $list ) {
			$gal = $gals[ $gid ] ?? null;
			if ( ! $gal ) {
				continue;
			}
			$items = $found[ $gid ] ?? [];
			$map   = [];
			$stems = [];
			foreach ( (array) $items as $it ) {
				// Mesma regra do manifesto: a chave e o nome do arquivo que o motor indexou.
				$file = $this->row_file( $it );
				if ( '' === $file ) {
					continue;
				}
				$aid = (int) $it->attachment_id;
				if ( $aid <= 0 && ! $it->large_url && ! $it->file_url ) {
					// Item so com caminho em disco: monta o endereco a partir do arquivo.
					$root = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) );
					$norm = wp_normalize_path( $file );
					if ( 0 === strpos( $norm, $root ) ) {
						$it->large_url = content_url( implode( '/', array_map( 'rawurlencode', explode( '/', substr( $norm, strlen( $root ) ) ) ) ) );
					}
				}
				if ( $aid > 0 ) {
					// Anexo da biblioteca: o banco guarda so o id; as URLs vem do WordPress.
					$it->large_url  = (string) ( wp_get_attachment_image_url( $aid, 'large' ) ?: wp_get_attachment_url( $aid ) );
					$it->medium_url = (string) ( wp_get_attachment_image_url( $aid, 'medium' ) ?: $it->large_url );
					$it->thumb_url  = (string) ( wp_get_attachment_image_url( $aid, 'thumbnail' ) ?: $it->medium_url );
				}
				$map[ strtolower( basename( $file ) ) ] = $it;
				// 0.37.0: o indice pode ter sido feito com outra extensao (foto convertida para WebP depois).
				if ( $this->by_name() ) {
					$stems[ strtolower( (string) pathinfo( $file, PATHINFO_FILENAME ) ) ] = $it;
				}
			}
			$photos = [];
			$shown  = [];
			foreach ( $list as $row ) {
				$name = strtolower( (string) $row['file'] );
				$it   = $map[ $name ] ?? ( $stems[ (string) pathinfo( $name, PATHINFO_FILENAME ) ] ?? null );
				if ( ! $it ) {
					continue;
				}
				// A mesma foto nao aparece duas vezes (indice com o nome antigo e com o novo).
				$oid = spl_object_id( $it );
				if ( isset( $shown[ $oid ] ) ) {
					continue;
				}
				$shown[ $oid ] = true;
				if ( in_array( $this->level( (float) $row['score'] ), [ 'alta', 'boa' ], true ) ) {
					$block[] = (int) $gid . ':' . strtolower( (string) $row['file'] );
				}
				$photos[] = [
					'score' => (float) $row['score'],
					'level' => $this->level( (float) $row['score'] ),
					'thumb' => esc_url_raw( (string) ( $it->thumb_url ?: $it->medium_url ?: $it->large_url ?: $it->file_url ) ),
					'full'  => esc_url_raw( (string) ( $it->large_url ?: $it->file_url ) ),
				];
			}
			if ( ! $photos ) {
				continue;
			}
			// Data do album: publicacao; sem ela, criacao. 0 = sem data (vai para o fim da lista).
				$raw_date = (string) ( $gal->published_at ?: $gal->created_at );
				$ts       = ( '' !== $raw_date && '0000-00-00 00:00:00' !== $raw_date ) ? (int) mysql2date( 'U', $raw_date ) : 0;
				$groups[] = [
				'id'     => (int) $gal->id,
				'title'  => (string) $gal->title,
				'url'    => $this->album_view_url( (int) $gal->id, (string) $gal->slug ),
				'ts'     => $ts,
					'date'   => $ts ? date_i18n( 'd/m/Y', $ts ) : '',
					'best'   => $photos[0]['score'],
				'photos' => $photos,
			];
		}
		$asc = ( 'asc' === $order ); // Ordem cronologica pela data do album; sem data fica no fim.
			usort( $groups, static function ( $a, $b ) use ( $asc ) {
				if ( ! $a['ts'] || ! $b['ts'] ) {
					return ( $a['ts'] ? 0 : 1 ) - ( $b['ts'] ? 0 : 1 ) ?: ( $b['best'] <=> $a['best'] );
				}
				$c = $asc ? ( $a['ts'] <=> $b['ts'] ) : ( $b['ts'] <=> $a['ts'] );
				return $c ?: ( $b['best'] <=> $a['best'] );
			return $b['best'] <=> $a['best'];
		} );

		$token = '';
		if ( $block ) {
			$token = wp_generate_password( 24, false );
			set_transient( 'mlgp_fsb_' . $token, array_values( array_unique( $block ) ), HOUR_IN_SECONDS );
		}

		return [
			'block'     => [ 'token' => $token, 'count' => count( array_unique( $block ) ) ],
			'groups'    => $groups,
			'galleries' => (int) ( $json['galleries'] ?? 0 ),
			'faces'     => (int) ( $json['faces'] ?? 0 ),
		];
	}

	/**
	 * Albuns publicados desta lista.
	 *
	 * @param int[] $ids IDs.
	 * @return array<int,object>
	 */
	private function published_galleries( array $ids ): array {
		global $wpdb;
		$t   = Installer::get_tables()['galleries'];
		$out = [];
		foreach ( array_chunk( array_filter( array_map( 'intval', $ids ) ), 500 ) as $part ) {
			foreach ( (array) $wpdb->get_results( "SELECT id, title, slug, published_at, created_at FROM {$t} WHERE id IN (" . implode( ',', $part ) . ") AND status IN ('publish','published')" ) as $g ) { // phpcs:ignore WordPress.DB
				$out[ (int) $g->id ] = $g;
			}
		}
		return $out;
	}

	/**
	 * Nomes (sem extensao, em minusculas) pelos quais uma foto do cadastro pode ter sido lida: os mesmos que a
	 * Auditoria tenta (original, sem codificacao de endereco, limpo pelo WordPress e as duas formas de acento).
	 *
	 * @param string $name Nome do arquivo.
	 * @return string[]
	 */
	private static function name_keys( string $name ): array {
		$name = (string) strtok( $name, '?#' );
		if ( '' === $name ) {
			return [];
		}
		$list = [ $name ];
		if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $name ) ) {
			$dec  = rawurldecode( $name );
			$list = [ $name, $dec, sanitize_file_name( $name ), sanitize_file_name( $dec ) ];
			if ( class_exists( '\\Normalizer' ) ) {
				foreach ( [ $name, $dec ] as $n ) {
					$list[] = (string) \Normalizer::normalize( $n, \Normalizer::FORM_C );
					$list[] = (string) \Normalizer::normalize( $n, \Normalizer::FORM_D );
				}
			}
		}
		$out = [];
		foreach ( $list as $n ) {
			$stem = (string) pathinfo( $n, PATHINFO_FILENAME );
			if ( '' !== $stem ) {
				$out[ strtolower( $stem ) ] = true;
				if ( function_exists( 'mb_strtolower' ) ) {
					$out[ mb_strtolower( $stem, 'UTF-8' ) ] = true;
				}
			}
		}
		return array_map( 'strval', array_keys( $out ) );
	}

	/**
	 * Linhas do cadastro das fotos achadas, por album, na ordem do banco. Traz a mais, nunca a menos: quem decide se a
	 * foto e a mesma continua sendo a regra unica de row_file().
	 *
	 * @param array<int,array<int,array<string,mixed>>> $by_gallery Fotos achadas por album.
	 * @return array<int,object[]>
	 */
	private function matched_items( array $by_gallery ): array {
		global $wpdb;
		$t    = Installer::get_tables()['gallery_items'];
		$want = [];
		foreach ( $by_gallery as $gid => $list ) {
			foreach ( $list as $row ) {
				foreach ( self::name_keys( (string) $row['file'] ) as $k ) {
					$want[ (int) $gid ][ $k ] = true;
				}
			}
		}
		$ids = [];
		foreach ( array_chunk( array_keys( $want ), 60 ) as $part ) {
			$last  = "SUBSTRING_INDEX(IFNULL(%s, ''), '/', -1)";
			$light = (array) $wpdb->get_results( 'SELECT id, gallery_id, attachment_id, ' . sprintf( $last, 'large_path' ) . ', ' . sprintf( $last, 'large_url' ) . ', ' . sprintf( $last, 'file_path' ) . ', ' . sprintf( $last, 'file_url' ) . " FROM {$t} WHERE gallery_id IN (" . implode( ',', array_map( 'intval', $part ) ) . ') AND is_visible = 1', ARRAY_N ); // phpcs:ignore WordPress.DB
			$att   = [];
			foreach ( $light as $r ) {
				if ( (int) $r[2] > 0 ) {
					$att[] = (int) $r[2];
				}
			}
			if ( $att ) {
				update_meta_cache( 'post', array_values( array_unique( $att ) ) );
			}
			$plain = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789._-';
			foreach ( $light as $r ) {
				if ( (int) $r[2] > 0 ) {
					$r[7] = basename( (string) get_attached_file( (int) $r[2] ) );
				}
				$w    = $want[ (int) $r[1] ];
				$prev = '';
				for ( $c = 3; isset( $r[ $c ] ); $c++ ) {
					$n = (string) $r[ $c ];
					if ( '' === $n || $n === $prev ) {
						continue;
					}
					$prev = $n;
					if ( strspn( $n, $plain ) === strlen( $n ) ) {
						// Nome simples (quase todos): uma comparacao so.
						$dot = strrpos( $n, '.' );
						if ( isset( $w[ strtolower( $dot ? substr( $n, 0, $dot ) : $n ) ] ) ) {
							$ids[] = (int) $r[0];
							continue 2;
						}
						continue;
					}
					foreach ( self::name_keys( $n ) as $k ) {
						if ( isset( $w[ $k ] ) ) {
							$ids[] = (int) $r[0];
							continue 3;
						}
					}
				}
			}
		}
		sort( $ids );
		$out = [];
		foreach ( array_chunk( $ids, 500 ) as $part ) {
			foreach ( (array) $wpdb->get_results( "SELECT gallery_id, attachment_id, large_path, large_url, medium_url, thumb_url, file_path, file_url FROM {$t} WHERE id IN (" . implode( ',', $part ) . ') ORDER BY id' ) as $it ) { // phpcs:ignore WordPress.DB
				$out[ (int) $it->gallery_id ][] = $it;
			}
		}
		return $out;
	}

	/**
	 * Similarity label. Never claims identity: look-alikes can score high.
	 *
	 * @param float $score Cosine similarity.
	 * @return string
	 */
	private function level( float $score ): string {
		if ( $score >= 0.55 ) {
			return 'alta';
		}
		if ( $score >= 0.45 ) {
			return 'boa';
		}
		return 'possivel';
	}
}
