<?php
/**
 * Auditoria banco x disco: confere cada foto cadastrada com o arquivo real, corrige o que so mudou de nome
 * (extensao, maiuscula/minuscula), converte JPG/PNG para WebP sem apagar o original e desfaz tudo o que fez.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Audit;

use MLGP\Database\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Auditoria e correcao de caminhos das fotos.
 */
final class Audit {

	public const OPT_STATE  = 'mlgp_audit_state';
	public const OPT_REPORT = 'mlgp_audit_report';
	public const OPT_BACKUP = 'mlgp_audit_backup';
	public const OPT_RUNS   = 'mlgp_audit_runs';
	public const OPT_DIR    = 'mlgp_audit_dir';
	public const NONCE      = 'mlgp_admin_nonce';
	public const BUDGET     = 8.0;

	/** Ordem de preferencia quando o mesmo nome existe em mais de um formato. */
	private const EXT_ORDER = [ 'webp', 'jpg', 'jpeg', 'png', 'gif', 'avif' ];

	/** Campos conferidos em cada item: letra => [ coluna do caminho, coluna do endereco ]. */
	private const FIELDS = [
		'f' => [ 'file_path', 'file_url' ],
		't' => [ 'thumb_path', 'thumb_url' ],
		'm' => [ 'medium_path', 'medium_url' ],
		'l' => [ 'large_path', 'large_url' ],
	];

	/** Colunas que a correcao pode alterar (e que o desfazer devolve). Ordem, legenda, tags e capa nunca entram. */
	private const TOUCHED = [ 'file_name', 'file_path', 'file_url', 'thumb_path', 'thumb_url', 'medium_path', 'medium_url', 'large_path', 'large_url', 'mime_type', 'file_size', 'width', 'height' ];

	/** @var array<string,array{names:array<string,bool>,lower:array<string,string>,stems:array<string,string[]>}> */
	private $ls_cache = [];

	/** @var float */
	private $t0 = 0.0;

	/** @var int Ultimo item gravado no registro de desfazer (guardado no estado entre requisicoes). */
	private $last_logged = 0;

	/** @var Restore|null */
	private $restore = null;

	/**
	 * Liga menus, AJAX, REST e downloads.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ], 30 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_assets' ] );
		add_action( 'wp_ajax_mlgp_audit', [ $this, 'ajax' ] );
		add_action( 'rest_api_init', [ $this, 'register_rest' ] );
		add_action( 'rest_api_init', [ $this->restore(), 'register_rest' ] );
		add_action( 'admin_post_mlgp_audit_download', [ $this, 'handle_download' ] );
		add_action( 'admin_post_nopriv_mlgp_audit_download', [ $this, 'handle_download' ] );
	}

	/**
	 * @return Restore
	 */
	private function restore(): Restore {
		if ( null === $this->restore ) {
			$this->restore = new Restore( $this );
		}
		return $this->restore;
	}

	/* ------------------------------------------------------------------ */
	/* Pasta de dados                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Pasta de trabalho da auditoria (nome que nao da para adivinhar; arquivos so saem por download autorizado).
	 *
	 * @return string
	 */
	public function data_dir(): string {
		$up  = wp_upload_dir( null, false );
		// O nome fica guardado numa opcao: se as chaves do wp-config mudarem, a pasta (copias e desfazer) continua a mesma.
		$name = (string) get_option( self::OPT_DIR, '' );
		if ( ! preg_match( '/^[a-z0-9]{20}$/', $name ) ) {
			$name = strtolower( wp_generate_password( 20, false ) );
			update_option( self::OPT_DIR, $name, false );
		}
		$dir = trailingslashit( (string) $up['basedir'] ) . 'mlgp-audit-' . $name;
		foreach ( [ '', '/scan', '/undo' ] as $sub ) {
			if ( ! is_dir( $dir . $sub ) ) {
				wp_mkdir_p( $dir . $sub );
			}
			if ( ! is_file( $dir . $sub . '/index.html' ) ) {
				file_put_contents( $dir . $sub . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/* ------------------------------------------------------------------ */
	/* Caminhos                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Caminho absoluto que o cadastro aponta (sem conferir se existe).
	 *
	 * @param string $path  Caminho salvo (absoluto, "wp-content/..." ou relativo a pasta do album).
	 * @param string $url   Endereco salvo.
	 * @param string $g_dir Pasta do album (para caminho relativo curto, ex.: "thumbs/thumbs_x.jpg").
	 * @return string
	 */
	public static function abs_path( string $path, string $url, string $g_dir = '' ): string {
		$path = wp_normalize_path( trim( $path ) );
		if ( '' !== $path ) {
			if ( path_is_absolute( $path ) && ( '' === trim( $url ) || is_dir( dirname( $path ) ) ) ) {
				return $path;
			}
			if ( 0 === strpos( $path, 'wp-content/' ) ) {
				return wp_normalize_path( trailingslashit( dirname( WP_CONTENT_DIR ) ) . $path );
			}
		}
		$url = (string) strtok( trim( $url ), '?#' );
		$pos = strpos( $url, '/wp-content/' );
		if ( '' !== $url && false !== $pos ) {
			$rel = rawurldecode( substr( $url, $pos + strlen( '/wp-content/' ) ) );
			if ( false === strpos( $rel, '..' ) ) {
				return wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . $rel );
			}
		}
		if ( '' !== $path && ! path_is_absolute( $path ) && '' !== $g_dir && false === strpos( $path, '..' ) ) {
			return wp_normalize_path( trailingslashit( $g_dir ) . ltrim( $path, '/' ) );
		}
		return path_is_absolute( $path ) ? $path : '';
	}

	/**
	 * Conteudo de uma pasta, com indices por nome em minusculas e por nome sem extensao.
	 *
	 * @param string $dir Pasta.
	 * @return array{names:array<string,bool>,lower:array<string,string>,stems:array<string,string[]>}
	 */
	private function ls( string $dir ): array {
		if ( isset( $this->ls_cache[ $dir ] ) ) {
			return $this->ls_cache[ $dir ];
		}
		$out = [ 'names' => [], 'lower' => [], 'stems' => [] ];
		if ( '' !== $dir && is_dir( $dir ) ) {
			$list = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			foreach ( (array) $list as $name ) {
				if ( '.' === $name || '..' === $name || ! is_string( $name ) ) {
					continue;
				}
				$out['names'][ $name ]               = true;
				$out['lower'][ self::lower( $name ) ] = $name;
				$dot = strrpos( $name, '.' );
				if ( false !== $dot && $dot > 0 ) {
					$out['stems'][ self::lower( substr( $name, 0, $dot ) ) ][] = $name;
				}
			}
		}
		if ( count( $this->ls_cache ) > 40 ) {
			$this->ls_cache = [];
		}
		$this->ls_cache[ $dir ] = $out;
		return $out;
	}

	/**
	 * @param string $s Texto.
	 * @return string
	 */
	private static function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	/**
	 * @param string $name Nome de arquivo.
	 * @return string Extensao em minusculas.
	 */
	private static function ext( string $name ): string {
		return strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	}

	/**
	 * Escolhe, entre arquivos de mesmo nome, o formato preferido (WebP primeiro).
	 *
	 * @param string[] $names Arquivos com o mesmo nome e extensoes diferentes.
	 * @return string
	 */
	private static function pick( array $names ): string {
		foreach ( self::EXT_ORDER as $want ) {
			foreach ( $names as $n ) {
				if ( self::ext( $n ) === $want ) {
					return $n;
				}
			}
		}
		return '';
	}

	/**
	 * Confere um arquivo cadastrado com a pasta real.
	 *
	 * @param string $abs Caminho absoluto que o cadastro aponta.
	 * @return array{0:string,1:string} [ classe, nome real ] - classe: ok | ext | case | missing.
	 */
	public function classify( string $abs ): array {
		if ( '' === $abs ) {
			return [ 'missing', '' ];
		}
		$name = basename( $abs );
		$ls   = $this->ls( dirname( $abs ) );
		if ( isset( $ls['names'][ $name ] ) ) {
			return [ 'ok', $name ];
		}
		$tries = [ $name, rawurldecode( $name ), sanitize_file_name( $name ), sanitize_file_name( rawurldecode( $name ) ) ];
		if ( class_exists( '\Normalizer' ) ) {
			$tries[] = (string) \Normalizer::normalize( $name, \Normalizer::FORM_C );
			$tries[] = (string) \Normalizer::normalize( $name, \Normalizer::FORM_D );
		}
		foreach ( array_unique( $tries ) as $try ) {
			if ( '' === $try ) {
				continue;
			}
			if ( isset( $ls['names'][ $try ] ) ) {
				return [ 'case', $try ];
			}
			$low = self::lower( $try );
			if ( isset( $ls['lower'][ $low ] ) ) {
				return [ 'case', $ls['lower'][ $low ] ];
			}
		}
		foreach ( array_unique( $tries ) as $try ) {
			$dot = strrpos( $try, '.' );
			if ( false === $dot || 0 === $dot ) {
				continue;
			}
			$stem = self::lower( substr( $try, 0, $dot ) );
			if ( ! empty( $ls['stems'][ $stem ] ) ) {
				$real = self::pick( $ls['stems'][ $stem ] );
				if ( '' !== $real ) {
					return [ 'ext', $real ];
				}
			}
		}
		return [ 'missing', '' ];
	}

	/**
	 * Arquivo real de uma foto quando o cadastro aponta para um nome que mudou (extensao ou maiusculas).
	 * Usado pela leitura do reconhecimento facial.
	 *
	 * @param string $path Caminho salvo.
	 * @param string $url  Endereco salvo.
	 * @return string Caminho absoluto existente, ou ''.
	 */
	public static function find_real_file( string $path, string $url ): string {
		static $self = null;
		if ( null === $self ) {
			$self = new self();
		}
		$abs = self::abs_path( $path, $url );
		if ( '' === $abs ) {
			return '';
		}
		list( $class, $real ) = $self->classify( $abs );
		if ( 'missing' === $class || '' === $real ) {
			return '';
		}
		$file = trailingslashit( dirname( $abs ) ) . $real;
		return is_file( $file ) ? $file : '';
	}

	/* ------------------------------------------------------------------ */
	/* Estado                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array<string,mixed>
	 */
	private function state(): array {
		$s = get_option( self::OPT_STATE, [] );
		return is_array( $s ) ? $s : [];
	}

	/**
	 * @param array<string,mixed> $s Estado.
	 * @return void
	 */
	private function save_state( array $s ): void {
		$s['updated'] = time();
		update_option( self::OPT_STATE, $s, false );
	}

	/**
	 * @return bool
	 */
	private function time_left(): bool {
		return ( microtime( true ) - $this->t0 ) < self::BUDGET;
	}

	/**
	 * @param string $file Arquivo JSON.
	 * @return array<string,mixed>
	 */
	private function read_json( string $file ): array {
		if ( ! is_file( $file ) ) {
			return [];
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $data ) ? $data : [];
	}

	/**
	 * @param string              $file Arquivo.
	 * @param array<string,mixed> $data Dados.
	 * @return bool
	 */
	private function write_json( string $file, array $data ): bool {
		return false !== file_put_contents( $file, wp_json_encode( $data ), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Resumo para a tela e para o MCP.
	 *
	 * @return array<string,mixed>
	 */
	public function status(): array {
		$restore = $this->restore()->status();
		$state  = $this->state();
		$report = get_option( self::OPT_REPORT, [] );
		$backup = get_option( self::OPT_BACKUP, [] );
		$runs   = get_option( self::OPT_RUNS, [] );
		return [
			'version' => MLGP_VERSION,
			'now'     => time(),
			'job'     => $state,
			'report'  => is_array( $report ) ? $report : [],
			'backup'  => is_array( $backup ) ? $backup : [],
			'runs'    => is_array( $runs ) ? array_values( $runs ) : [],
			'webp'    => $this->webp_supported(),
			'restore' => $restore,
		];
	}

	/**
	 * @return bool
	 */
	private function webp_supported(): bool {
		return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Operacoes                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Executa uma operacao (mesma porta para a tela, para o REST e para o MCP).
	 *
	 * @param string              $op   Operacao.
	 * @param array<string,mixed> $args Argumentos.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function run( string $op, array $args = [] ) {
		$this->t0 = microtime( true );
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		switch ( $op ) {
			case 'status':
				return $this->status();
			case 'start':
				return $this->start( sanitize_key( (string) ( $args['job'] ?? '' ) ), $args );
			case 'step':
				return $this->step();
			case 'cancel':
				$s = $this->state();
				if ( ! empty( $s['job'] ) && empty( $s['finished'] ) ) {
					$s['finished']  = true;
					$s['cancelled'] = true;
					$this->save_state( $s );
				}
				return $this->status();
			case 'missing':
				return $this->missing_list( absint( $args['gallery_id'] ?? 0 ) );
			case 'gallery':
				return $this->gallery_report( absint( $args['gallery_id'] ?? 0 ) );
			case 'restore_open':
				return $this->restore()->open( $args['list'] ?? '' );
			case 'restore_close':
				$this->restore()->close();
				return $this->status();
			case 'token':
				return $this->make_token( sanitize_key( (string) ( $args['what'] ?? '' ) ) );
		}
		return new \WP_Error( 'mlgp_audit_op', __( 'Operação desconhecida.', 'ml-gallery-pro' ) );
	}

	/**
	 * Inicia um trabalho: scan | backup | fix | convert | undo.
	 *
	 * @param string              $job  Trabalho.
	 * @param array<string,mixed> $args Argumentos.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function start( string $job, array $args ) {
		global $wpdb;
		$this->ls_cache = [];
		$cur = $this->state();
		if ( ! empty( $cur['job'] ) && empty( $cur['finished'] ) && ( time() - (int) ( $cur['updated'] ?? 0 ) ) < 120 ) {
			return new \WP_Error( 'mlgp_audit_busy', __( 'Já existe um trabalho em andamento. Aguarde terminar ou cancele.', 'ml-gallery-pro' ) );
		}
		$tables = Installer::get_tables();
		$gid    = absint( $args['gallery_id'] ?? 0 );
		$state  = [
			'job'      => $job,
			'started'  => time(),
			'finished' => false,
			'gallery'  => $gid,
			'pos'      => 0,
			'done'     => 0,
			'changed'  => 0,
			'errors'   => 0,
			'message'  => '',
		];
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['galleries']} ORDER BY id" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		if ( $gid > 0 ) {
			if ( ! in_array( $gid, $ids, true ) ) {
				return new \WP_Error( 'mlgp_audit_gallery', __( 'Galeria não encontrada.', 'ml-gallery-pro' ) );
			}
			$ids = [ $gid ];
		}
		switch ( $job ) {
			case 'scan':
				$state['ids']   = $ids;
				$state['total'] = count( $ids );
				$state['phase'] = 'scan';
				if ( 0 === $gid ) {
					foreach ( (array) glob( $this->data_dir() . '/scan/g*.json' ) as $old ) {
						@unlink( $old ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
					}
				}
				break;
			case 'backup':
				$state['tables'] = array_values( array_unique( array_values( $tables ) ) );
				$state['total']  = count( $state['tables'] );
				$state['last']   = 0;
				$state['rows']   = [];
				$state['file']   = 'tabelas-ml-gallery-pro-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 8, false ) . ( function_exists( 'gzopen' ) ? '.sql.gz' : '.sql' );
				break;
			case 'fix':
			case 'convert':
			case 'thumbs':
				$report = get_option( self::OPT_REPORT, [] );
				if ( empty( $report['finished'] ) ) {
					return new \WP_Error( 'mlgp_audit_noscan', __( 'Rode a conferência banco x disco antes de corrigir.', 'ml-gallery-pro' ) );
				}
				if ( ! empty( $report['stale'] ) ) {
					return new \WP_Error( 'mlgp_audit_noscan', __( 'Houve um desfazer depois da última conferência. Rode a conferência banco x disco de novo antes de corrigir.', 'ml-gallery-pro' ) );
				}
				$backup = get_option( self::OPT_BACKUP, [] );
				if ( empty( $backup['verified'] ) || (int) ( $backup['at'] ?? 0 ) < ( time() - 2 * DAY_IN_SECONDS ) ) {
					return new \WP_Error( 'mlgp_audit_nobackup', __( 'Salve a cópia das tabelas antes de corrigir (a última cópia conferida tem mais de 2 dias ou não existe).', 'ml-gallery-pro' ) );
				}
				if ( 'fix' !== $job && ! $this->webp_supported() ) {
					return new \WP_Error( 'mlgp_audit_nowebp', __( 'Este servidor não gera WebP (falta suporte no GD/Imagick).', 'ml-gallery-pro' ) );
				}
				$state['ids']   = $ids;
				$state['total'] = count( $ids );
				$state['inner'] = 0;
				$state['run']   = gmdate( 'Ymd-His' ) . '-' . $job . ( $gid ? '-g' . $gid : '' ) . '-' . strtolower( wp_generate_password( 4, false ) );
				$state['last_logged'] = 0;
				// Alguem mandou corrigir: a partir daqui o reconhecimento facial tambem acha a foto pelo nome sem extensao.
				update_option( 'mlgp_faces_by_name', 1, false );
				// A rodada entra na lista de desfazer ANTES da primeira alteracao (cancelar no meio nao esconde o desfazer).
				$this->note_run( $state );
				break;
			case 'undo':
				$run  = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) ( $args['run'] ?? '' ) );
				$file = $this->data_dir() . '/undo/' . $run . '.jsonl';
				$runs = get_option( self::OPT_RUNS, [] );
				$runs = is_array( $runs ) ? $runs : [];
				if ( '' === $run || ! isset( $runs[ $run ] ) ) {
					return new \WP_Error( 'mlgp_audit_norun', __( 'Não há correção registrada com esse código para desfazer.', 'ml-gallery-pro' ) );
				}
				if ( ! empty( $runs[ $run ]['undone'] ) ) {
					return new \WP_Error( 'mlgp_audit_undone', __( 'Esta correção já foi desfeita.', 'ml-gallery-pro' ) );
				}
				// A lista esta na ordem em que as rodadas foram feitas: so a mais recente ainda ativa pode ser desfeita.
				$after = false;
				foreach ( $runs as $key => $other ) {
					if ( (string) $key === $run ) {
						$after = true;
						continue;
					}
					if ( $after && empty( $other['undone'] ) && (int) $other['changed'] > 0 ) {
						return new \WP_Error( 'mlgp_audit_order', __( 'Desfaça primeiro a correção mais recente.', 'ml-gallery-pro' ) );
					}
				}
				if ( ! is_file( $file ) ) {
					// Rodada que nao chegou a alterar nada: nao ha o que devolver.
					$runs[ $run ]['undone'] = true;
					update_option( self::OPT_RUNS, $runs, false );
					return $this->status();
				}
				$state['run']   = $run;
				$state['total'] = (int) filesize( $file );
				break;
			default:
				return new \WP_Error( 'mlgp_audit_job', __( 'Trabalho desconhecido.', 'ml-gallery-pro' ) );
		}
		$this->save_state( $state );
		return $this->step();
	}

	/**
	 * Avanca o trabalho atual por alguns segundos.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	private function step() {
		$s = $this->state();
		if ( empty( $s['job'] ) || ! empty( $s['finished'] ) ) {
			return $this->status();
		}
		switch ( $s['job'] ) {
			case 'scan':
				$s = $this->step_scan( $s );
				break;
			case 'backup':
				$s = $this->step_backup( $s );
				break;
			case 'fix':
				$s = $this->step_fix( $s );
				break;
			case 'convert':
				$s = $this->step_convert( $s );
				break;
			case 'thumbs':
				$s = $this->step_thumbs( $s );
				break;
			case 'undo':
				$s = $this->step_undo( $s );
				break;
		}
		// Um pedido de cancelar que chegou durante este passo nao pode ser apagado pela gravacao abaixo.
		wp_cache_delete( self::OPT_STATE, 'options' );
		$now = $this->state();
		if ( ! empty( $now['cancelled'] ) && ( $now['started'] ?? 0 ) === ( $s['started'] ?? 1 ) ) {
			$s['finished']  = true;
			$s['cancelled'] = true;
		}
		if ( in_array( $s['job'], [ 'fix', 'convert', 'thumbs' ], true ) ) {
			$this->note_run( $s );
		}
		$this->save_state( $s );
		return $this->status();
	}

	/* ------------------------------------------------------------------ */
	/* Conferencia                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Confere uma galeria inteira e grava o resultado.
	 *
	 * @param int $gid Galeria.
	 * @return array<string,mixed>
	 */
	public function scan_gallery( int $gid ): array {
		global $wpdb;
		$tables = Installer::get_tables();
		$g      = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, slug, status FROM {$tables['galleries']} WHERE id = %d", $gid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, file_name, file_path, file_url, thumb_path, thumb_url, medium_path, medium_url, large_path, large_url, mime_type, is_visible FROM {$tables['gallery_items']} WHERE gallery_id = %d ORDER BY sort_order, id", $gid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		$res    = [
			'g'       => $gid,
			'title'   => (string) ( $g['title'] ?? '' ),
			'slug'    => (string) ( $g['slug'] ?? '' ),
			'status'  => (string) ( $g['status'] ?? '' ),
			'n'       => count( $rows ),
			'at'      => time(),
			'c'       => [ 'ok' => 0, 'ext' => 0, 'case' => 0, 'dup' => 0, 'moved' => 0, 'missing' => 0 ],
			'aux'     => [ 't_ok' => 0, 't_ext' => 0, 't_case' => 0, 't_missing' => 0, 't_none' => 0, 'l_ok' => 0, 'l_ext' => 0, 'l_case' => 0, 'l_missing' => 0, 'm_ok' => 0, 'm_ext' => 0, 'm_case' => 0, 'm_missing' => 0 ],
			'fmt'     => [ 'f_webp' => 0, 'f_other' => 0, 't_webp' => 0, 't_other' => 0, 'l_webp' => 0, 'l_other' => 0, 'm_webp' => 0, 'm_other' => 0 ],
			'fix'     => [],
			'missing' => [],
			'dup'     => [],
			'conv'    => [],
			'thumbs'  => [],
			'orphans' => [],
			'orphan_n' => 0,
			'dirs'    => [],
		];
		$g_dir = '';
		foreach ( $rows as $row ) {
			$abs = self::abs_path( (string) $row['file_path'], (string) $row['file_url'] );
			if ( '' !== $abs ) {
				$g_dir = dirname( $abs );
				break;
			}
		}
		$used = [];
		// Fotos cujo cadastro ja bate com o disco: um segundo registro que so "acharia" o mesmo arquivo trocando a
		// extensao e uma repeticao da mesma foto, nao um nome a corrigir (corrigir criaria duas fotos iguais no album).
		$claimed = [];
		foreach ( $rows as $row ) {
			$abs = self::abs_path( (string) $row['file_path'], (string) $row['file_url'], $g_dir );
			if ( '' !== $abs && isset( $this->ls( dirname( $abs ) )['names'][ basename( $abs ) ] ) ) {
				$claimed[ dirname( $abs ) ][ basename( $abs ) ] = (int) $row['id'];
			}
		}
		foreach ( $rows as $row ) {
			$id      = (int) $row['id'];
			$f_there = false;
			$t_there = false;
			foreach ( self::FIELDS as $key => $cols ) {
				$path = (string) $row[ $cols[0] ];
				$url  = (string) $row[ $cols[1] ];
				if ( '' === $path && '' === $url ) {
					if ( 't' === $key ) {
						$res['aux']['t_none']++;
					}
					if ( 'f' === $key ) {
						$res['c']['missing']++;
						$res['missing'][] = [ $id, (string) $row['file_name'], '' ];
					}
					continue;
				}
				$abs                  = self::abs_path( $path, $url, $g_dir );
				list( $class, $real ) = $this->classify( $abs );
				$dir                  = '' !== $abs ? dirname( $abs ) : '';
				// Caminho certo mas endereco apontando para outro nome (a foto da 404 no site): tambem e nome a corrigir.
				if ( 'ok' === $class && '' !== $path && '' !== $url && false !== strpos( $url, '/' ) ) {
					$uname = rawurldecode( wp_basename( (string) strtok( $url, '?#' ) ) );
					if ( '' !== $uname && $uname !== $real && ! isset( $this->ls( $dir )['names'][ $uname ] ) && self::lower( (string) pathinfo( $uname, PATHINFO_FILENAME ) ) === self::lower( (string) pathinfo( $real, PATHINFO_FILENAME ) ) ) {
						$class = 'case';
					}
				}
				if ( 'f' === $key && 'case' === $class && basename( $abs ) === $real ) {
					// So o endereco muda: nao e repeticao.
					$claimed[ $dir ][ $real ] = $id;
				} elseif ( 'f' === $key && ( 'ext' === $class || 'case' === $class ) ) {
					if ( isset( $claimed[ $dir ][ $real ] ) ) {
						$res['c']['dup']++;
						$res['dup'][] = [ $id, basename( $abs ), $real, (int) $claimed[ $dir ][ $real ] ];
						continue;
					}
					$claimed[ $dir ][ $real ] = $id;
				}
				if ( '' !== $dir ) {
					$res['dirs'][ $dir ] = true;
					if ( '' !== $real ) {
						$used[ $dir ][ $real ] = true;
					}
				}
				if ( 'f' === $key ) {
					$res['c'][ $class ]++;
				} else {
					$res['aux'][ $key . '_' . $class ]++;
				}
				if ( 'ext' === $class || 'case' === $class ) {
					$res['fix'][] = [ $id, $key, $class, basename( $abs ), $real ];
				} elseif ( 'missing' === $class && 'f' === $key ) {
					$res['missing'][] = [ $id, basename( $abs ), $dir ];
				}
				if ( 'missing' !== $class ) {
					$f_there = $f_there || 'f' === $key;
					$t_there = $t_there || 't' === $key;
				}
				if ( 'missing' !== $class ) {
					$is_webp = 'webp' === self::ext( $real );
					$res['fmt'][ $key . ( $is_webp ? '_webp' : '_other' ) ]++;
					if ( ! $is_webp && in_array( self::ext( $real ), [ 'jpg', 'jpeg', 'png' ], true ) ) {
						$res['conv'][] = [ $id, $key, $real ];
					}
				}
			}
			// A foto existe e a miniatura nao: da para criar.
			if ( $f_there && ! $t_there ) {
				$res['thumbs'][] = [ $id ];
			}
		}
		// Arquivos na pasta do album que nenhum registro usa (fotos soltas, sem as variacoes -thumb/-large).
		foreach ( array_keys( $res['dirs'] ) as $dir ) {
			if ( 'thumbs' === basename( $dir ) ) {
				continue;
			}
			$ls = $this->ls( $dir );
			foreach ( array_keys( $ls['names'] ) as $name ) {
				$name = (string) $name;
				if ( isset( $used[ $dir ][ $name ] ) || ! in_array( self::ext( $name ), [ 'webp', 'jpg', 'jpeg', 'png', 'gif', 'avif' ], true ) ) {
					continue;
				}
				if ( preg_match( '/-(thumb|medium|large)\.[a-z0-9]+$/i', $name ) ) {
					continue;
				}
				// O mesmo nome em outro formato ja usado pelo cadastro (ex.: .jpg original ao lado do .webp) nao e foto perdida.
				$stem  = self::lower( (string) pathinfo( $name, PATHINFO_FILENAME ) );
				$twin  = false;
				foreach ( (array) ( $ls['stems'][ $stem ] ?? [] ) as $sib ) {
					if ( isset( $used[ $dir ][ $sib ] ) ) {
						$twin = true;
						break;
					}
				}
				if ( $twin ) {
					continue;
				}
				$res['orphan_n']++;
				if ( count( $res['orphans'] ) < 200 ) {
					$res['orphans'][] = $name;
				}
			}
		}
		$res['dirs'] = array_keys( $res['dirs'] );
		// Reconferencia de um album so (depois de corrigir): mantem o que a busca nas outras pastas ja tinha achado.
		$file = $this->data_dir() . '/scan/g' . $gid . '.json';
		$old  = $this->read_json( $file );
		if ( ! empty( $old['moved'] ) ) {
			$found = [];
			foreach ( (array) $old['moved'] as $m ) {
				$found[ (int) $m[0] ] = (array) ( $m[3] ?? [] );
			}
			$keep  = [];
			$moved = [];
			foreach ( $res['missing'] as $m ) {
				if ( isset( $found[ (int) $m[0] ] ) ) {
					$m[3]    = $found[ (int) $m[0] ];
					$moved[] = $m;
				} else {
					$keep[] = $m;
				}
			}
			if ( $moved ) {
				$res['moved']        = $moved;
				$res['missing']      = $keep;
				$res['c']['moved']   = count( $moved );
				$res['c']['missing'] = count( $keep );
			}
		}
		$this->write_json( $file, $res );
		return $res;
	}

	/**
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_scan( array $s ): array {
		$ids = (array) $s['ids'];
		if ( 'scan' === $s['phase'] ) {
			while ( $s['pos'] < count( $ids ) && $this->time_left() ) {
				$this->scan_gallery( (int) $ids[ $s['pos'] ] );
				$s['pos']++;
				$s['done'] = $s['pos'];
			}
			if ( $s['pos'] >= count( $ids ) ) {
				$s['phase']  = 'locate';
				$s['pos']    = 0;
				$s['locdir'] = null;
			}
			return $s;
		}
		if ( 'locate' === $s['phase'] ) {
			$s = $this->step_locate( $s );
			if ( 'locate' === $s['phase'] ) {
				return $s;
			}
		}
		// Fecha o relatorio.
		$this->build_report( 0 === (int) $s['gallery'] );
		$s['finished'] = true;
		$s['message']  = __( 'Conferência concluída.', 'ml-gallery-pro' );
		return $s;
	}

	/**
	 * Procura as fotos sumidas em todas as outras pastas do armazenamento (so informa onde achou; nao corrige sozinho,
	 * porque nomes iguais existem em albuns diferentes).
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_locate( array $s ): array {
		$dir   = $this->data_dir();
		$cache = $dir . '/locate.json';
		if ( null === $s['locdir'] ) {
			$want = [];
			$home = [];
			foreach ( (array) glob( $dir . '/scan/g*.json' ) as $file ) {
				$r = $this->read_json( $file );
				foreach ( (array) ( $r['missing'] ?? [] ) as $m ) {
					$stem = self::lower( (string) pathinfo( (string) $m[1], PATHINFO_FILENAME ) );
					if ( '' !== $stem ) {
						$want[ $stem ][] = [ (int) $r['g'], (int) $m[0] ];
					}
				}
				foreach ( (array) ( $r['dirs'] ?? [] ) as $d ) {
					$home[ $d ] = (int) $r['g'];
				}
			}
			$base = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . 'ml-gallery' );
			$subs = [];
			foreach ( (array) @scandir( $base ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( '.' !== $name && '..' !== $name && is_dir( $base . '/' . $name ) ) {
					$subs[] = $base . '/' . $name;
				}
			}
			$this->write_json( $cache, [ 'want' => $want, 'home' => $home, 'subs' => $subs, 'found' => [], 'unused' => [] ] );
			$s['locdir'] = 0;
			$s['total']  = count( $subs );
			$s['done']   = 0;
			if ( ! $want ) {
				$s['locdir'] = count( $subs );
			}
		}
		$data = $this->read_json( $cache );
		$subs = (array) ( $data['subs'] ?? [] );
		$want = (array) ( $data['want'] ?? [] );
		$home = (array) ( $data['home'] ?? [] );
		while ( $s['locdir'] < count( $subs ) && $this->time_left() ) {
			$sub = (string) $subs[ $s['locdir'] ];
			if ( ! isset( $home[ $sub ] ) ) {
				$data['unused'][] = basename( $sub );
			}
			$ls = $this->ls( $sub );
			foreach ( $ls['stems'] as $stem => $names ) {
				if ( ! isset( $want[ $stem ] ) ) {
					continue;
				}
				foreach ( $want[ $stem ] as $ref ) {
					// A propria pasta do album ja foi conferida; so interessa outra pasta.
					if ( isset( $home[ $sub ] ) && (int) $home[ $sub ] === (int) $ref[0] ) {
						continue;
					}
					if ( count( $data['found'][ (string) $ref[1] ] ?? [] ) < 5 ) {
						$data['found'][ (string) $ref[1] ][] = basename( $sub ) . '/' . self::pick( $names );
					}
				}
			}
			$s['locdir']++;
			$s['done'] = $s['locdir'];
		}
		$this->write_json( $cache, $data );
		if ( $s['locdir'] >= count( $subs ) ) {
			// Marca nas galerias quais sumidas apareceram em outra pasta.
			$found = (array) ( $data['found'] ?? [] );
			if ( $found ) {
				foreach ( (array) glob( $dir . '/scan/g*.json' ) as $file ) {
					$r     = $this->read_json( $file );
					$moved = [];
					$keep  = [];
					foreach ( (array) ( $r['missing'] ?? [] ) as $m ) {
						if ( isset( $found[ (string) $m[0] ] ) ) {
							$m[3]    = array_slice( array_values( array_unique( $found[ (string) $m[0] ] ) ), 0, 5 );
							$moved[] = $m;
						} else {
							$keep[] = $m;
						}
					}
					if ( $moved ) {
						$r['moved']        = $moved;
						$r['missing']      = $keep;
						$r['c']['moved']   = count( $moved );
						$r['c']['missing'] = count( $keep );
						$this->write_json( $file, $r );
					}
				}
			}
			$s['phase'] = 'report';
		}
		return $s;
	}

	/**
	 * Soma as galerias conferidas num relatorio unico.
	 *
	 * @param bool $full Conferencia do site inteiro.
	 * @return array<string,mixed>
	 */
	private function build_report( bool $full ): array {
		global $wpdb;
		$tables = Installer::get_tables();
		$rep    = [
			'finished'   => true,
			'at'         => time(),
			'full'       => $full,
			'galleries'  => 0,
			'db_rows'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['gallery_items']}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			'db_galleries' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['galleries']}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			'rows'       => 0,
			'c'          => [ 'ok' => 0, 'ext' => 0, 'case' => 0, 'dup' => 0, 'moved' => 0, 'missing' => 0 ],
			'aux'        => [],
			'fmt'        => [ 'f_webp' => 0, 'f_other' => 0, 't_webp' => 0, 't_other' => 0, 'l_webp' => 0, 'l_other' => 0, 'm_webp' => 0, 'm_other' => 0 ],
			'fix'        => 0,
			'conv'       => 0,
			'thumbs'     => 0,
			'orphans'    => 0,
			'unused_dirs' => [],
			'albums'     => [],
		];
		foreach ( (array) glob( $this->data_dir() . '/scan/g*.json' ) as $file ) {
			$r = $this->read_json( $file );
			if ( ! $r ) {
				continue;
			}
			$rep['galleries']++;
			$rep['rows'] += (int) $r['n'];
			foreach ( $rep['c'] as $k => $v ) {
				$rep['c'][ $k ] += (int) ( $r['c'][ $k ] ?? 0 );
			}
			foreach ( (array) $r['aux'] as $k => $v ) {
				$rep['aux'][ $k ] = (int) ( $rep['aux'][ $k ] ?? 0 ) + (int) $v;
			}
			foreach ( $rep['fmt'] as $k => $v ) {
				$rep['fmt'][ $k ] += (int) ( $r['fmt'][ $k ] ?? 0 );
			}
			$rep['fix']     += count( (array) $r['fix'] );
			$rep['conv']    += count( (array) $r['conv'] );
			$rep['thumbs']  += count( (array) ( $r['thumbs'] ?? [] ) );
			$rep['orphans'] += (int) $r['orphan_n'];
			$bad = (int) $r['c']['ext'] + (int) $r['c']['case'] + (int) ( $r['c']['dup'] ?? 0 ) + (int) $r['c']['moved'] + (int) $r['c']['missing'];
			if ( $bad > 0 || count( (array) $r['fix'] ) > 0 || (int) $r['orphan_n'] > 0 ) {
				$rep['albums'][] = [
					'g'       => (int) $r['g'],
					'title'   => (string) $r['title'],
					'status'  => (string) $r['status'],
					'n'       => (int) $r['n'],
					'ext'     => (int) $r['c']['ext'],
					'case'    => (int) $r['c']['case'],
					'dup'     => (int) ( $r['c']['dup'] ?? 0 ),
					'moved'   => (int) $r['c']['moved'],
					'missing' => (int) $r['c']['missing'],
					'fix'     => count( (array) $r['fix'] ),
					'orphans' => (int) $r['orphan_n'],
				];
			}
		}
		$loc                = $this->read_json( $this->data_dir() . '/locate.json' );
		$rep['unused_dirs'] = array_slice( (array) ( $loc['unused'] ?? [] ), 0, 300 );
		$rep['closes']      = ( array_sum( $rep['c'] ) === $rep['rows'] ) && ( ! $full || $rep['rows'] === $rep['db_rows'] );
		usort(
			$rep['albums'],
			static function ( $a, $b ) {
				return ( $b['missing'] + $b['ext'] + $b['case'] + $b['dup'] + $b['moved'] ) <=> ( $a['missing'] + $a['ext'] + $a['case'] + $a['dup'] + $a['moved'] );
			}
		);
		if ( ! $full ) {
			$old = get_option( self::OPT_REPORT, [] );
			if ( is_array( $old ) && ! empty( $old['full'] ) ) {
				$rep['full'] = true;
				if ( ! empty( $old['stale'] ) ) {
					$rep['stale'] = true;
				}
				$rep['closes'] = ( array_sum( $rep['c'] ) === $rep['rows'] ) && $rep['rows'] === $rep['db_rows'];
			}
		}
		update_option( self::OPT_REPORT, $rep, false );
		return $rep;
	}

	/**
	 * @param int $gid Galeria.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function gallery_report( int $gid ) {
		$r = $this->read_json( $this->data_dir() . '/scan/g' . $gid . '.json' );
		if ( ! $r ) {
			return new \WP_Error( 'mlgp_audit_gallery', __( 'Galeria ainda não conferida.', 'ml-gallery-pro' ) );
		}
		$r['fix']     = array_slice( (array) $r['fix'], 0, 500 );
		$r['conv']    = count( (array) $r['conv'] );
		$r['thumbs']  = count( (array) ( $r['thumbs'] ?? [] ) );
		$r['missing'] = array_slice( (array) $r['missing'], 0, 2000 );
		$r['dup']     = array_slice( (array) ( $r['dup'] ?? [] ), 0, 2000 );
		return $r;
	}

	/**
	 * Lista de fotos sumidas, por album.
	 *
	 * @param int $gid Galeria (0 = todas).
	 * @return array<string,mixed>
	 */
	private function missing_list( int $gid ): array {
		$out   = [];
		$files = $gid > 0 ? [ $this->data_dir() . '/scan/g' . $gid . '.json' ] : (array) glob( $this->data_dir() . '/scan/g*.json' );
		foreach ( $files as $file ) {
			$r = $this->read_json( (string) $file );
			if ( ! $r || ( empty( $r['missing'] ) && empty( $r['moved'] ) && empty( $r['dup'] ) ) ) {
				continue;
			}
			$out[] = [
				'g'       => (int) $r['g'],
				'title'   => (string) $r['title'],
				'n'       => (int) $r['n'],
				'missing' => array_map(
					static function ( $m ) {
						return [ 'id' => (int) $m[0], 'file' => (string) $m[1] ];
					},
					(array) $r['missing']
				),
				'moved'   => array_map(
					static function ( $m ) {
						return [ 'id' => (int) $m[0], 'file' => (string) $m[1], 'found' => (array) ( $m[3] ?? [] ) ];
					},
					(array) ( $r['moved'] ?? [] )
				),
				'dup'     => array_map(
					static function ( $m ) {
						return [ 'id' => (int) $m[0], 'file' => (string) $m[1], 'same_as' => (string) $m[2], 'same_id' => (int) $m[3] ];
					},
					(array) ( $r['dup'] ?? [] )
				),
			];
		}
		return [ 'albums' => $out ];
	}

	/* ------------------------------------------------------------------ */
	/* Copia das tabelas                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string $file Arquivo.
	 * @param string $mode Modo.
	 * @return resource|false
	 */
	private function sql_open( string $file, string $mode ) {
		return '.gz' === substr( $file, -3 ) ? gzopen( $file, $mode ) : fopen( $file, $mode ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * @param resource $fh   Ponteiro.
	 * @param string   $file Arquivo.
	 * @param string   $data Texto.
	 * @return void
	 */
	private function sql_write( $fh, string $file, string $data ): void {
		if ( '.gz' === substr( $file, -3 ) ) {
			gzwrite( $fh, $data );
		} else {
			fwrite( $fh, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * @param resource $fh   Ponteiro.
	 * @param string   $file Arquivo.
	 * @return void
	 */
	private function sql_close( $fh, string $file ): void {
		if ( '.gz' === substr( $file, -3 ) ) {
			gzclose( $fh );
		} else {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Exporta as tabelas do plugin (estrutura e dados), em partes, e confere o arquivo no fim.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_backup( array $s ): array {
		global $wpdb;
		$file   = $this->data_dir() . '/' . $s['file'];
		$tables = (array) $s['tables'];
		$fh     = $this->sql_open( $file, 0 === (int) $s['pos'] && 0 === (int) $s['last'] && empty( $s['rows'] ) ? 'wb' : 'ab' );
		if ( ! $fh ) {
			$s['finished'] = true;
			$s['errors']   = 1;
			$s['message']  = __( 'Não foi possível gravar o arquivo da cópia.', 'ml-gallery-pro' );
			return $s;
		}
		if ( 0 === (int) $s['pos'] && 0 === (int) $s['last'] && empty( $s['rows'] ) ) {
			$this->sql_write( $fh, $file, '-- ML Gallery Pro ' . MLGP_VERSION . ' - copia das tabelas - ' . gmdate( 'c' ) . "\n-- Site: " . home_url() . "\nSET NAMES utf8mb4;\n" );
		}
		while ( $s['pos'] < count( $tables ) && $this->time_left() ) {
			$table = (string) $tables[ $s['pos'] ];
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( null === $exists || 0 !== strcasecmp( (string) $exists, $table ) ) {
				$s['rows'][ $table ] = [ 'db' => 0, 'file' => 0, 'absent' => true ];
				$s['pos']++;
				$s['last'] = 0;
				continue;
			}
			if ( ! isset( $s['rows'][ $table ] ) ) {
				$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
				$this->sql_write( $fh, $file, "\n-- TABELA {$table}\nDROP TABLE IF EXISTS `{$table}`;\n" . (string) ( $create[1] ?? '' ) . ";\n" );
				$s['rows'][ $table ] = [ 'db' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'file' => 0 ]; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
				$s['last']           = 0;
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id > %d ORDER BY id LIMIT 400", (int) $s['last'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			if ( ! $rows ) {
				$s['pos']++;
				$s['done'] = $s['pos'];
				$s['last'] = 0;
				continue;
			}
			$buf = '';
			foreach ( $rows as $row ) {
				$vals = [];
				foreach ( $row as $v ) {
					$vals[] = null === $v ? 'NULL' : "'" . $wpdb->remove_placeholder_escape( esc_sql( (string) $v ) ) . "'";
				}
				$buf      .= "INSERT INTO `{$table}` (`" . implode( '`,`', array_keys( $row ) ) . '`) VALUES (' . str_replace( [ "\r", "\n" ], [ '\\r', '\\n' ], implode( ',', $vals ) ) . ");\n";
				$s['last'] = (int) $row['id'];
				$s['rows'][ $table ]['file']++;
			}
			$this->sql_write( $fh, $file, $buf );
		}
		$this->sql_close( $fh, $file );
		if ( $s['pos'] < count( $tables ) ) {
			return $s;
		}
		// A conferencia roda numa requisicao propria (arquivo grande: ler e assinar leva tempo).
		if ( empty( $s['verify'] ) ) {
			$s['verify'] = 1;
			return $s;
		}
		// Conferencia: abre o arquivo, conta as linhas de cada tabela e procura sinal de texto estragado.
		$seen    = [];
		$creates = 0;
		$broken  = false;
		$fh      = $this->sql_open( $file, 'rb' );
		$ok      = (bool) $fh;
		if ( $fh ) {
			$gz = '.gz' === substr( $file, -3 );
			while ( false !== ( $line = $gz ? gzgets( $fh ) : fgets( $fh ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition,Generic.CodeAnalysis.AssignmentInCondition
				if ( 0 === strncmp( $line, 'INSERT INTO `', 13 ) ) {
					$end = strpos( $line, '`', 13 );
					$t   = substr( $line, 13, $end - 13 );
					$seen[ $t ] = ( $seen[ $t ] ?? 0 ) + 1;
					if ( ! $broken && preg_match( '/\{[0-9a-f]{64}\}/', $line ) ) {
						$broken = true;
					}
				} elseif ( 0 === strncmp( $line, 'CREATE TABLE', 12 ) ) {
					$creates++;
				}
			}
			$this->sql_close( $fh, $file );
		}
		$present = 0;
		foreach ( $s['rows'] as $table => $info ) {
			if ( ! empty( $info['absent'] ) ) {
				continue;
			}
			$present++;
			if ( (int) ( $seen[ $table ] ?? 0 ) !== (int) $info['db'] ) {
				$ok = false;
			}
			$s['rows'][ $table ]['read'] = (int) ( $seen[ $table ] ?? 0 );
		}
		$core = Installer::get_tables();
		foreach ( [ $core['galleries'], $core['gallery_items'] ] as $must ) {
			if ( ! isset( $s['rows'][ $must ] ) || ! empty( $s['rows'][ $must ]['absent'] ) ) {
				$ok = false;
			}
		}
		if ( $broken || $creates !== $present ) {
			$ok = false;
		}
		update_option(
			self::OPT_BACKUP,
			[
				'file'     => $s['file'],
				'at'       => time(),
				'bytes'    => (int) filesize( $file ),
				'sha256'   => (string) hash_file( 'sha256', $file ),
				'rows'     => $s['rows'],
				'verified' => $ok,
			],
			false
		);
		$s['finished'] = true;
		$s['errors']   = $ok ? 0 : 1;
		$s['message']  = $ok ? __( 'Cópia das tabelas salva e conferida.', 'ml-gallery-pro' ) : __( 'A cópia foi gravada, mas a contagem não bateu com o banco. Nada será corrigido com ela.', 'ml-gallery-pro' );
		return $s;
	}

	/* ------------------------------------------------------------------ */
	/* Correcao                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Troca so o nome do arquivo no fim de um caminho ou endereco, mantendo o estilo que ja estava salvo.
	 *
	 * @param string $value Caminho ou endereco salvo.
	 * @param string $new   Nome novo.
	 * @return string
	 */
	public static function swap_basename( string $value, string $new, bool $is_url = false ): string {
		if ( '' === $value ) {
			return '';
		}
		$tail = '';
		if ( $is_url && preg_match( '/[?#].*$/', $value, $m ) ) {
			$tail  = $m[0];
			$value = substr( $value, 0, -strlen( $tail ) );
		}
		$pos = strrpos( $value, '/' );
		$old = false === $pos ? $value : substr( $value, $pos + 1 );
		// Endereco que ja estava codificado (%20) continua codificado.
		if ( $is_url && rawurldecode( $old ) !== $old ) {
			$new = rawurlencode( $new );
		}
		return ( false === $pos ? '' : substr( $value, 0, $pos + 1 ) ) . $new . $tail;
	}

	/**
	 * Grava no arquivo de desfazer os valores atuais de um item (uma vez por item e por rodada).
	 *
	 * @param string              $run Rodada.
	 * @param array<string,mixed> $row Linha atual do banco.
	 * @return bool
	 */
	public function log_undo( string $run, array $row ): bool {
		// Foto e miniatura do mesmo item vem uma logo depois da outra: so a primeira (valores originais) entra no registro.
		if ( (int) $row['id'] === $this->last_logged ) {
			return true;
		}
		$old = [ 'id' => (int) $row['id'] ];
		foreach ( array_merge( self::TOUCHED, [ 'updated_at' ] ) as $col ) {
			$old[ $col ] = $row[ $col ];
		}
		$json = wp_json_encode( $old );
		if ( false === $json || false === file_put_contents( $this->data_dir() . '/undo/' . $run . '.jsonl', $json . "\n", FILE_APPEND | LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		$this->last_logged = (int) $row['id'];
		return true;
	}

	/**
	 * Aplica num item a troca de nome de um campo, conferindo que o arquivo novo abre.
	 *
	 * @param string $run   Rodada (para desfazer).
	 * @param int    $id    Item.
	 * @param string $key   Campo (f, t, m, l).
	 * @param string $old   Nome antigo.
	 * @param string $real  Nome real no disco.
	 * @param string $g_dir Pasta do album.
	 * @return bool Mudou.
	 */
	private function apply_rename( string $run, int $id, string $key, string $old, string $real, string $g_dir ): bool {
		global $wpdb;
		$tables = Installer::get_tables();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['gallery_items']} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		if ( ! $row || ! isset( self::FIELDS[ $key ] ) ) {
			return false;
		}
		list( $pcol, $ucol ) = self::FIELDS[ $key ];
		$abs                 = self::abs_path( (string) $row[ $pcol ], (string) $row[ $ucol ], $g_dir );
		// O cadastro pode ter mudado desde a conferencia: so segue se ainda aponta para o nome antigo.
		if ( '' === $abs || basename( $abs ) !== $old ) {
			return false;
		}
		$file = trailingslashit( dirname( $abs ) ) . $real;
		$info = is_file( $file ) ? @getimagesize( $file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || empty( $info[0] ) ) {
			return false;
		}
		$data = [
			$pcol => self::swap_basename( (string) $row[ $pcol ], $real ),
			$ucol => self::swap_basename( (string) $row[ $ucol ], $real, true ),
		];
		if ( 'f' === $key ) {
			$data['file_name'] = $real;
			$data['mime_type'] = (string) $info['mime'];
			$data['file_size'] = (int) filesize( $file );
			$data['width']     = (int) $info[0];
			$data['height']    = (int) $info[1];
		}
		if ( ! $this->log_undo( $run, $row ) ) {
			return false;
		}
		$data['updated_at'] = current_time( 'mysql' );
		return false !== $wpdb->update( $tables['gallery_items'], $data, [ 'id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Registra a rodada na lista de correcoes que podem ser desfeitas.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return void
	 */
	public function note_run( array $s ): void {
		$runs = get_option( self::OPT_RUNS, [] );
		$runs = is_array( $runs ) ? $runs : [];
		$runs[ $s['run'] ] = [
			'run'     => $s['run'],
			'job'     => $s['job'],
			'gallery' => (int) $s['gallery'],
			'at'      => (int) ( $runs[ $s['run'] ]['at'] ?? time() ),
			'changed' => (int) $s['changed'],
			'undone'  => ! empty( $runs[ $s['run'] ]['undone'] ),
		];
		update_option( self::OPT_RUNS, array_slice( $runs, -40, null, true ), false );
	}

	/**
	 * Corrige os registros que so mudaram de nome (extensao, maiusculas), galeria por galeria.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_fix( array $s ): array {
		$ids               = (array) $s['ids'];
		$this->last_logged = (int) ( $s['last_logged'] ?? 0 );
		while ( $s['pos'] < count( $ids ) && $this->time_left() ) {
			$gid  = (int) $ids[ $s['pos'] ];
			$r    = $this->read_json( $this->data_dir() . '/scan/g' . $gid . '.json' );
			$list = (array) ( $r['fix'] ?? [] );
			$dirs = (array) ( $r['dirs'] ?? [] );
			$g_dir = '';
			foreach ( $dirs as $d ) {
				if ( 'thumbs' !== basename( (string) $d ) ) {
					$g_dir = (string) $d;
					break;
				}
			}
			while ( $s['inner'] < count( $list ) && $this->time_left() ) {
				$f = $list[ $s['inner'] ];
				if ( $this->apply_rename( (string) $s['run'], (int) $f[0], (string) $f[1], (string) $f[3], (string) $f[4], $g_dir ) ) {
					$s['changed']++;
				} else {
					$s['errors']++;
				}
				$s['inner']++;
				$s['last_logged'] = $this->last_logged;
			}
			if ( $s['inner'] < count( $list ) ) {
				return $s;
			}
			if ( $list ) {
				$this->ls_cache = [];
				$this->scan_gallery( $gid );
			}
			$s['inner'] = 0;
			$s['pos']++;
			$s['done'] = $s['pos'];
		}
		if ( $s['pos'] >= count( $ids ) ) {
			$this->build_report( false );
			$s['finished'] = true;
			/* translators: 1: changed 2: skipped */
			$s['message'] = sprintf( __( 'Correção concluída: %1$d registros apontados para o arquivo certo; %2$d deixados como estavam.', 'ml-gallery-pro' ), (int) $s['changed'], (int) $s['errors'] );
		}
		return $s;
	}

	/**
	 * Gera o WebP de fotos e miniaturas que ainda estao em JPG/PNG, confere que abre e so entao troca no banco.
	 * O original nunca e apagado.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_convert( array $s ): array {
		global $wpdb;
		$tables  = Installer::get_tables();
		$ids     = (array) $s['ids'];
		$quality = (int) apply_filters( 'mlgp_audit_webp_quality', $this->quality() );
		$this->last_logged = (int) ( $s['last_logged'] ?? 0 );
		while ( $s['pos'] < count( $ids ) && $this->time_left() ) {
			$gid  = (int) $ids[ $s['pos'] ];
			$r    = $this->read_json( $this->data_dir() . '/scan/g' . $gid . '.json' );
			$list = (array) ( $r['conv'] ?? [] );
			$g_dir = '';
			foreach ( (array) ( $r['dirs'] ?? [] ) as $d ) {
				if ( 'thumbs' !== basename( (string) $d ) ) {
					$g_dir = (string) $d;
					break;
				}
			}
			while ( $s['inner'] < count( $list ) && $this->time_left() ) {
				$c   = $list[ $s['inner'] ];
				$key = (string) $c[1];
				// Imagem que derrubou o PHP na tentativa anterior (memoria): pula e segue, em vez de travar o trabalho nela.
				$mark = $s['pos'] * 1000000 + $s['inner'];
				if ( (int) ( $s['trying'] ?? -1 ) === $mark ) {
					$s['inner']++;
					$s['errors']++;
					unset( $s['trying'] );
					continue;
				}
				wp_cache_delete( self::OPT_STATE, 'options' );
				$now = $this->state();
				if ( ! empty( $now['cancelled'] ) ) {
					$s['finished']  = true;
					$s['cancelled'] = true;
					return $s;
				}
				$s['trying']      = $mark;
				$s['last_logged'] = $this->last_logged;
				$this->save_state( $s );
				unset( $s['trying'] );
				$s['inner']++;
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['gallery_items']} WHERE id = %d", (int) $c[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
				if ( ! $row || ! isset( self::FIELDS[ $key ] ) ) {
					$s['errors']++;
					continue;
				}
				list( $pcol, $ucol ) = self::FIELDS[ $key ];
				$abs                 = self::abs_path( (string) $row[ $pcol ], (string) $row[ $ucol ], $g_dir );
				if ( '' === $abs || basename( $abs ) !== (string) $c[2] || ! is_file( $abs ) ) {
					$s['errors']++;
					continue;
				}
				$src  = @getimagesize( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$stem = (string) pathinfo( $abs, PATHINFO_FILENAME );
				$dest = trailingslashit( dirname( $abs ) ) . $stem . '.webp';
				if ( ! $src ) {
					$s['errors']++;
					continue;
				}
				// Um WebP de mesmo nome que ja existe pode ser OUTRA foto (x.jpg e x.png no mesmo album). So e reaproveitado
				// quando nenhum registro do album o usa e ele tem o mesmo tamanho (sobra de uma conversao desfeita).
				// Foto de celular em pe guarda a posicao no EXIF; o WebP nao leva o EXIF, entao a imagem e girada antes.
				$exif   = function_exists( 'exif_read_data' ) && IMAGETYPE_JPEG === (int) $src[2] ? @exif_read_data( $abs ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$ori    = is_array( $exif ) ? (int) ( $exif['Orientation'] ?? 1 ) : 1;
				$want_w = $ori >= 5 ? (int) $src[1] : (int) $src[0];
				$want_h = $ori >= 5 ? (int) $src[0] : (int) $src[1];
				$reuse  = false;
				if ( is_file( $dest ) ) {
					$like  = '%/' . $wpdb->esc_like( basename( $dest ) );
					$users = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['gallery_items']} WHERE gallery_id = %d AND id <> %d AND ( file_path LIKE %s OR thumb_path LIKE %s OR medium_path LIKE %s OR large_path LIKE %s )", $gid, (int) $row['id'], $like, $like, $like, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
					$have  = @getimagesize( $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( 0 === $users && $have && IMAGETYPE_WEBP === (int) $have[2] && (int) $have[0] === $want_w && (int) $have[1] === $want_h ) {
						$reuse = true;
					} else {
						$dest = trailingslashit( dirname( $abs ) ) . $stem . '-' . self::ext( $abs ) . '.webp';
						if ( is_file( $dest ) ) {
							$s['errors']++;
							continue;
						}
					}
				}
				if ( $reuse ) {
					$out  = $have;
					$real = basename( $dest );
					$data = [
						$pcol => self::swap_basename( (string) $row[ $pcol ], $real ),
						$ucol => self::swap_basename( (string) $row[ $ucol ], $real, true ),
					];
					if ( 'f' === $key ) {
						$data['file_name'] = $real;
						$data['mime_type'] = 'image/webp';
						$data['file_size'] = (int) filesize( $dest );
						$data['width']     = (int) $out[0];
						$data['height']    = (int) $out[1];
					}
					if ( ! $this->log_undo( (string) $s['run'], $row ) ) {
						$s['errors']++;
						continue;
					}
					$data['updated_at'] = current_time( 'mysql' );
					if ( false !== $wpdb->update( $tables['gallery_items'], $data, [ 'id' => (int) $row['id'] ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$s['changed']++;
					} else {
						$s['errors']++;
					}
					$s['last_logged'] = $this->last_logged;
					continue;
				}
				$editor = wp_get_image_editor( $abs );
				if ( is_wp_error( $editor ) ) {
					$s['errors']++;
					continue;
				}
				if ( $ori > 1 && ( ! method_exists( $editor, 'maybe_exif_rotate' ) || true !== $editor->maybe_exif_rotate() ) ) {
					$s['errors']++;
					continue;
				}
				$editor->set_quality( $quality );
				$saved = $editor->save( $dest, 'image/webp' );
				if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
					$s['errors']++;
					continue;
				}
				$dest = (string) $saved['path'];
				$out  = @getimagesize( $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				// So troca no banco se o WebP abre e tem o mesmo tamanho da imagem de origem.
				if ( ! $out || IMAGETYPE_WEBP !== (int) $out[2] || (int) $out[0] !== $want_w || (int) $out[1] !== $want_h || (int) filesize( $dest ) <= 0 ) {
					@unlink( $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
					$s['errors']++;
					continue;
				}
				$real = basename( $dest );
				$data = [
					$pcol => self::swap_basename( (string) $row[ $pcol ], $real ),
					$ucol => self::swap_basename( (string) $row[ $ucol ], $real, true ),
				];
				if ( 'f' === $key ) {
					$data['file_name'] = $real;
					$data['mime_type'] = 'image/webp';
					$data['file_size'] = (int) filesize( $dest );
					$data['width']     = (int) $out[0];
					$data['height']    = (int) $out[1];
				}
				if ( ! $this->log_undo( (string) $s['run'], $row ) ) {
					$s['errors']++;
					continue;
				}
				$data['updated_at'] = current_time( 'mysql' );
				if ( false !== $wpdb->update( $tables['gallery_items'], $data, [ 'id' => (int) $row['id'] ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$s['changed']++;
				} else {
					$s['errors']++;
				}
				$s['last_logged'] = $this->last_logged;
			}
			if ( $s['inner'] < count( $list ) ) {
				return $s;
			}
			if ( $list ) {
				$this->ls_cache = [];
				$this->scan_gallery( $gid );
			}
			$s['inner'] = 0;
			$s['pos']++;
			$s['done'] = $s['pos'];
		}
		if ( $s['pos'] >= count( $ids ) ) {
			$this->build_report( false );
			$s['finished'] = true;
			/* translators: 1: converted 2: failed */
			$s['message'] = sprintf( __( 'Conversão concluída: %1$d imagens em WebP no banco; %2$d não puderam ser convertidas e ficaram como estavam. Nenhum original foi apagado.', 'ml-gallery-pro' ), (int) $s['changed'], (int) $s['errors'] );
		}
		return $s;
	}

	/**
	 * Cria a miniatura das fotos que existem no servidor e estao sem miniatura (ou com a miniatura quebrada).
	 * Se a miniatura ja esta na pasta "thumbs" do album, so aponta o cadastro para ela.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_thumbs( array $s ): array {
		global $wpdb;
		$tables            = Installer::get_tables();
		$ids               = (array) $s['ids'];
		$this->last_logged = (int) ( $s['last_logged'] ?? 0 );
		// Mesmas medidas de Storage::image_processing_settings() (Media/Storage.php).
		$cfg  = (array) get_option( 'mlgp_settings', [] );
		$tw   = max( 80, min( 2400, absint( $cfg['thumb_width'] ?? 360 ) ) );
		$th   = max( 80, min( 2400, absint( $cfg['thumb_height'] ?? 360 ) ) );
		$crop = ! empty( $cfg['thumb_crop'] );
		while ( $s['pos'] < count( $ids ) && $this->time_left() ) {
			$gid  = (int) $ids[ $s['pos'] ];
			$r    = $this->read_json( $this->data_dir() . '/scan/g' . $gid . '.json' );
			$list = (array) ( $r['thumbs'] ?? [] );
			while ( $s['inner'] < count( $list ) && $this->time_left() ) {
				$mark = $s['pos'] * 1000000 + $s['inner'];
				if ( (int) ( $s['trying'] ?? -1 ) === $mark ) {
					$s['inner']++;
					$s['errors']++;
					unset( $s['trying'] );
					continue;
				}
				wp_cache_delete( self::OPT_STATE, 'options' );
				$now = $this->state();
				if ( ! empty( $now['cancelled'] ) ) {
					$s['finished']  = true;
					$s['cancelled'] = true;
					return $s;
				}
				$s['trying'] = $mark;
				$this->save_state( $s );
				unset( $s['trying'] );
				$id = (int) $list[ $s['inner'] ][0];
				$s['inner']++;
				$s[ $this->make_thumb( (string) $s['run'], $id, $tw, $th, $crop ) ? 'changed' : 'errors' ]++;
				$s['last_logged'] = $this->last_logged;
			}
			if ( $s['inner'] < count( $list ) ) {
				return $s;
			}
			if ( $list ) {
				$this->ls_cache = [];
				$this->scan_gallery( $gid );
			}
			$s['inner'] = 0;
			$s['pos']++;
			$s['done'] = $s['pos'];
		}
		if ( $s['pos'] >= count( $ids ) ) {
			$this->build_report( false );
			$s['finished'] = true;
			/* translators: 1: created 2: failed */
			$s['message'] = sprintf( __( 'Miniaturas concluídas: %1$d fotos com miniatura no cadastro; %2$d não puderam ser feitas e ficaram como estavam.', 'ml-gallery-pro' ), (int) $s['changed'], (int) $s['errors'] );
		}
		return $s;
	}

	/**
	 * Cria (ou acha) a miniatura de um item e grava no cadastro.
	 *
	 * @param string $run  Rodada.
	 * @param int    $id   Item.
	 * @param int    $tw   Largura.
	 * @param int    $th   Altura.
	 * @param bool   $crop Cortar no tamanho exato.
	 * @return bool
	 */
	public function make_thumb( string $run, int $id, int $tw, int $th, bool $crop ): bool {
		global $wpdb;
		$tables = Installer::get_tables();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['gallery_items']} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return false;
		}
		$abs = self::abs_path( (string) $row['file_path'], (string) $row['file_url'] );
		if ( '' === $abs || ! is_file( $abs ) ) {
			return false;
		}
		$url  = (string) $row['file_url'];
		$base = strrpos( $url, '/' );
		if ( false === $base ) {
			return false;
		}
		// Se a miniatura cadastrada voltou a existir, nao mexe.
		$cur = self::abs_path( (string) $row['thumb_path'], (string) $row['thumb_url'], dirname( $abs ) );
		if ( '' !== $cur && is_file( $cur ) ) {
			return true;
		}
		$dir  = trailingslashit( dirname( $abs ) ) . 'thumbs';
		$name = 'thumbs_' . preg_replace( '/\.[^.]*$/', '', wp_basename( $abs ) ) . '.webp';
		list( $class, $real ) = $this->classify( $dir . '/' . $name );
		if ( 'missing' !== $class ) {
			// Duas fotos de mesmo nome (x.jpg e x.png) no album: a miniatura ja usada por outra foto nao e reaproveitada.
			$users = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$tables['gallery_items']} WHERE gallery_id = %d AND id <> %d AND ( thumb_path LIKE %s OR thumb_url LIKE %s )", // phpcs:ignore WordPress.DB.PreparedSQL
					(int) $row['gallery_id'],
					$id,
					'%/' . $wpdb->esc_like( $real ),
					'%/' . $wpdb->esc_like( rawurlencode( $real ) )
				)
			);
			if ( $users > 0 ) {
				$name  = 'thumbs_' . preg_replace( '/\.[^.]*$/', '', wp_basename( $abs ) ) . '-' . self::ext( $abs ) . '.webp';
				$class = is_file( $dir . '/' . $name ) ? 'ok' : 'missing';
				$real  = $name;
			}
		}
		if ( 'missing' !== $class ) {
			$name = $real;
		} else {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
			$editor = wp_get_image_editor( $abs );
			if ( is_wp_error( $editor ) ) {
				return false;
			}
			if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
				$editor->maybe_exif_rotate();
			}
			// Foto menor que a miniatura: resize devolve erro e a imagem segue no tamanho dela.
			$editor->resize( $tw, $th, $crop );
			$editor->set_quality( $this->quality() );
			if ( is_file( $dir . '/' . $name ) ) {
				return false; // Nunca gravar por cima de arquivo que ja existe.
			}
			$saved = $editor->save( $dir . '/' . $name, 'image/webp' );
			unset( $this->ls_cache[ $dir ] ); // A pasta mudou: a proxima foto precisa ver o arquivo novo.
			if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
				return false;
			}
			$name = wp_basename( (string) $saved['path'] );
		}
		$info = @getimagesize( $dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || empty( $info[0] ) || ! $this->log_undo( $run, $row ) ) {
			return false;
		}
		$file_name = substr( $url, $base + 1 );
		$data      = [
			'thumb_path' => $dir . '/' . $name,
			'thumb_url'  => substr( $url, 0, $base + 1 ) . 'thumbs/' . ( rawurldecode( $file_name ) !== $file_name ? rawurlencode( $name ) : $name ),
			'updated_at' => current_time( 'mysql' ),
		];
		return false !== $wpdb->update( $tables['gallery_items'], $data, [ 'id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Qualidade de imagem configurada no plugin (a mesma usada no envio de fotos).
	 *
	 * @return int
	 */
	public function quality(): int {
		// Mesma regra de Storage::image_quality() (Media/Storage.php): opcao mlgp_settings, padrao 82, entre 30 e 100.
		$settings = (array) get_option( 'mlgp_settings', [] );
		$quality  = isset( $settings['image_quality'] ) ? absint( $settings['image_quality'] ) : 82;
		return max( 30, min( 100, $quality ) );
	}

	/**
	 * Desfaz uma rodada: devolve cada item ao que estava gravado antes.
	 *
	 * @param array<string,mixed> $s Estado.
	 * @return array<string,mixed>
	 */
	private function step_undo( array $s ): array {
		global $wpdb;
		$tables = Installer::get_tables();
		$file   = $this->data_dir() . '/undo/' . $s['run'] . '.jsonl';
		$fh     = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			$s['finished'] = true;
			$s['errors']   = 1;
			return $s;
		}
		fseek( $fh, (int) $s['pos'] );
		// Se uma requisicao do corrigir morreu no meio, o mesmo item pode ter duas linhas vizinhas: vale a primeira (a original).
		$prev = (int) ( $s['prev_id'] ?? 0 );
		while ( $this->time_left() && false !== ( $line = fgets( $fh ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition,Generic.CodeAnalysis.AssignmentInCondition
			$s['pos'] = ftell( $fh );
			$old      = json_decode( $line, true );
			if ( ! is_array( $old ) || empty( $old['id'] ) ) {
				continue;
			}
			$id = (int) $old['id'];
			if ( $id === $prev ) {
				continue;
			}
			$prev = $id;
			unset( $old['id'] );
			$data = [];
			foreach ( array_merge( self::TOUCHED, [ 'updated_at' ] ) as $col ) {
				if ( array_key_exists( $col, $old ) ) {
					$data[ $col ] = $old[ $col ];
				}
			}
			if ( false !== $wpdb->update( $tables['gallery_items'], $data, [ 'id' => $id ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$s['changed']++;
			} else {
				$s['errors']++;
			}
		}
		$eof = feof( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$s['done']    = (int) $s['pos'];
		$s['prev_id'] = $prev;
		if ( $eof ) {
			$runs = get_option( self::OPT_RUNS, [] );
			if ( is_array( $runs ) && isset( $runs[ $s['run'] ] ) ) {
				$runs[ $s['run'] ]['undone'] = true;
				update_option( self::OPT_RUNS, $runs, false );
			}
			$s['finished'] = true;
			/* translators: %d: items */
			$s['message'] = sprintf( __( 'Desfeito: %d registros voltaram ao que eram. Rode a conferência de novo para atualizar os números.', 'ml-gallery-pro' ), (int) $s['changed'] );
			$report = get_option( self::OPT_REPORT, [] );
			if ( is_array( $report ) ) {
				$report['stale'] = true;
				update_option( self::OPT_REPORT, $report, false );
			}
		}
		return $s;
	}

	/* ------------------------------------------------------------------ */
	/* Downloads                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Cria um codigo de uso unico (15 minutos) para baixar a copia das tabelas ou a lista de sumidas sem navegador.
	 *
	 * @param string $what backup | missing.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function make_token( string $what ) {
		if ( ! in_array( $what, [ 'backup', 'missing' ], true ) ) {
			return new \WP_Error( 'mlgp_audit_what', __( 'Pedido desconhecido.', 'ml-gallery-pro' ) );
		}
		$token = wp_generate_password( 48, false );
		set_transient( 'mlgp_audit_tk_' . hash( 'sha256', $token ), $what, 15 * MINUTE_IN_SECONDS );
		return [ 'url' => add_query_arg( [ 'action' => 'mlgp_audit_download', 'what' => $what, 'tk' => $token ], admin_url( 'admin-post.php' ) ) ];
	}

	/**
	 * Entrega a copia das tabelas ou a lista de fotos sumidas (CSV).
	 *
	 * @return void
	 */
	public function handle_download(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$what  = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : '';
		$token = isset( $_GET['tk'] ) ? sanitize_text_field( wp_unslash( $_GET['tk'] ) ) : '';
		// phpcs:enable
		$allowed = false;
		if ( '' !== $token ) {
			$key = 'mlgp_audit_tk_' . hash( 'sha256', $token );
			if ( get_transient( $key ) === $what && delete_transient( $key ) ) {
				$allowed = true;
			}
		} elseif ( current_user_can( 'manage_options' ) && check_admin_referer( 'mlgp_audit_download' ) ) {
			$allowed = true;
		}
		if ( ! $allowed ) {
			wp_die( esc_html__( 'Sem permissão.', 'ml-gallery-pro' ), '', [ 'response' => 403 ] );
		}
		nocache_headers();
		if ( 'backup' === $what ) {
			$backup = get_option( self::OPT_BACKUP, [] );
			$file   = is_array( $backup ) && ! empty( $backup['file'] ) ? $this->data_dir() . '/' . basename( (string) $backup['file'] ) : '';
			if ( '' === $file || ! is_file( $file ) ) {
				wp_die( esc_html__( 'Ainda não existe cópia das tabelas.', 'ml-gallery-pro' ), '', [ 'response' => 404 ] );
			}
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . basename( $file ) . '"' );
			header( 'Content-Length: ' . filesize( $file ) );
			while ( ob_get_level() ) {
				ob_end_clean();
			}
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			exit;
		}
		if ( 'missing' === $what ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="fotos-sumidas-por-album.csv"' );
			$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fputcsv( $out, [ 'ID do álbum', 'Álbum', 'Fotos no álbum', 'ID da foto', 'Arquivo', 'Situação', 'Achada em outra pasta' ], ';' );
			$list = $this->missing_list( 0 );
			// Texto que comeca com = + - @ viraria formula ao abrir no Excel.
			$safe = static function ( $v ) {
				$v = (string) $v;
				return ( '' !== $v && false !== strpos( '=+-@', $v[0] ) ) ? "'" . $v : $v;
			};
			foreach ( $list['albums'] as $a ) {
				$a['title'] = $safe( $a['title'] );
				foreach ( [ 'missing', 'moved', 'dup' ] as $k ) {
					foreach ( $a[ $k ] as $i => $m ) {
						$a[ $k ][ $i ]['file'] = $safe( $m['file'] );
					}
				}
				foreach ( $a['missing'] as $m ) {
					fputcsv( $out, [ $a['g'], $a['title'], $a['n'], $m['id'], $m['file'], 'sumida', '' ], ';' );
				}
				foreach ( $a['moved'] as $m ) {
					fputcsv( $out, [ $a['g'], $a['title'], $a['n'], $m['id'], $m['file'], 'mesmo nome em outra pasta (conferir)', implode( ' | ', $m['found'] ) ], ';' );
				}
				foreach ( $a['dup'] as $m ) {
					fputcsv( $out, [ $a['g'], $a['title'], $a['n'], $m['id'], $m['file'], 'registro repetido da foto ' . $m['same_as'] . ' (item ' . $m['same_id'] . ')', '' ], ';' );
				}
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			exit;
		}
		wp_die( esc_html__( 'Pedido desconhecido.', 'ml-gallery-pro' ), '', [ 'response' => 400 ] );
	}

	/* ------------------------------------------------------------------ */
	/* Portas: AJAX e REST (MCP)                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return void
	 */
	public function ajax(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Você não tem permissão para esta operação.', 'ml-gallery-pro' ) ], 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$args = [
			'job'        => isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '',
			'gallery_id' => isset( $_POST['gallery_id'] ) ? absint( wp_unslash( $_POST['gallery_id'] ) ) : 0,
			'run'        => isset( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '',
			'what'       => isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '',
			'list'       => isset( $_POST['list'] ) ? (string) wp_unslash( $_POST['list'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON conferido campo a campo em Restore::open().
		];
		$res = $this->run( $op, $args );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( [ 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ], 400 );
		}
		wp_send_json_success( $res );
	}

	/**
	 * Porta para o MCP e automacoes: POST /wp-json/mlgp/v1/audit { op, job, gallery_id, run, what }.
	 *
	 * @return void
	 */
	public function register_rest(): void {
		register_rest_route(
			'mlgp/v1',
			'/audit',
			[
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function ( \WP_REST_Request $request ) {
					$op   = sanitize_key( (string) ( $request->get_param( 'op' ) ?: 'status' ) );
					$args = [
						'job'        => sanitize_key( (string) $request->get_param( 'job' ) ),
						'gallery_id' => absint( $request->get_param( 'gallery_id' ) ),
						'run'        => sanitize_text_field( (string) $request->get_param( 'run' ) ),
						'what'       => sanitize_key( (string) $request->get_param( 'what' ) ),
						'list'       => $request->get_param( 'list' ),
					];
					$res = $this->run( $op, $args );
					return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
				},
			]
		);
	}

	/* ------------------------------------------------------------------ */
	/* Tela                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * @return void
	 */
	public function register_menu(): void {
		add_submenu_page(
			'mlgp-dashboard',
			__( 'Auditoria banco x disco', 'ml-gallery-pro' ),
			__( 'Auditoria', 'ml-gallery-pro' ),
			'manage_options',
			'mlgp-audit',
			[ $this, 'render_admin' ]
		);
	}

	/**
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function admin_assets( string $hook ): void {
		if ( false === strpos( $hook, 'mlgp-audit' ) ) {
			return;
		}
		wp_enqueue_style( 'mlgp-audit-admin', MLGP_URL . 'assets/css/audit.css', [], MLGP_VERSION );
		wp_enqueue_script( 'mlgp-audit-admin', MLGP_URL . 'assets/js/audit-admin.js', [], MLGP_VERSION, true );
		wp_localize_script(
			'mlgp-audit-admin',
			'MLGPAudit',
			[
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'backup'   => wp_nonce_url( admin_url( 'admin-post.php?action=mlgp_audit_download&what=backup' ), 'mlgp_audit_download' ),
				'missing'  => wp_nonce_url( admin_url( 'admin-post.php?action=mlgp_audit_download&what=missing' ), 'mlgp_audit_download' ),
				'editUrl'  => admin_url( 'admin.php?page=mlgp-galleries&gallery_id=' ),
			]
		);
	}

	/**
	 * Marcacao da tela (preenchida por audit-admin.js).
	 *
	 * @return void
	 */
	public function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'ml-gallery-pro' ) );
		}
		?>
		<div class="wrap mlgp-audit">
			<h1><?php esc_html_e( 'ML Gallery Pro - Auditoria banco x disco', 'ml-gallery-pro' ); ?> <span class="mlgp-audit-ver"><?php echo esc_html( 'v' . MLGP_VERSION ); ?></span></h1>
			<p class="description"><?php esc_html_e( 'Confere cada foto cadastrada com o arquivo que existe de verdade no servidor. A correção só troca o nome do arquivo no cadastro: ordem, legenda, tags, capa e álbum não mudam, nenhuma foto é apagada e tudo pode ser desfeito.', 'ml-gallery-pro' ); ?></p>

			<div class="mlgp-audit-card" id="mlgp-audit-job" aria-live="polite">
				<h2><?php esc_html_e( 'Andamento', 'ml-gallery-pro' ); ?></h2>
				<div class="mlgp-audit-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php esc_attr_e( 'Progresso do trabalho', 'ml-gallery-pro' ); ?>"><span id="mlgp-audit-fill"></span></div>
				<p class="mlgp-audit-line" id="mlgp-audit-line"><?php esc_html_e( 'Carregando...', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-audit-msg" id="mlgp-audit-msg" hidden></p>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( '1. Conferir', 'ml-gallery-pro' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Só leitura. Nada é alterado.', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-audit-actions">
					<button type="button" class="button button-primary" data-audit="scan"><?php esc_html_e( 'Conferir banco x disco', 'ml-gallery-pro' ); ?></button>
					<a class="button" id="mlgp-audit-missing" href="#" hidden><?php esc_html_e( 'Baixar lista de fotos sumidas (CSV)', 'ml-gallery-pro' ); ?></a>
					<button type="button" class="button mlgp-audit-cancel" data-audit="cancel" hidden><?php esc_html_e( 'Cancelar', 'ml-gallery-pro' ); ?></button>
				</p>
				<div id="mlgp-audit-summary" class="mlgp-audit-summary"></div>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( '2. Proteger', 'ml-gallery-pro' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Salva uma cópia das tabelas do ML Gallery Pro e confere se ela abre. A correção só é liberada com uma cópia conferida.', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-audit-actions">
					<button type="button" class="button" data-audit="backup"><?php esc_html_e( 'Salvar cópia das tabelas', 'ml-gallery-pro' ); ?></button>
					<a class="button" id="mlgp-audit-backup-dl" href="#" hidden><?php esc_html_e( 'Baixar a cópia', 'ml-gallery-pro' ); ?></a>
				</p>
				<p class="mlgp-audit-note" id="mlgp-audit-backup"></p>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( '3. Corrigir', 'ml-gallery-pro' ); ?></h2>
				<p class="description" id="mlgp-audit-sim"></p>
				<p class="mlgp-audit-actions">
					<label class="screen-reader-text" for="mlgp-audit-gallery"><?php esc_html_e( 'Álbum', 'ml-gallery-pro' ); ?></label>
					<select id="mlgp-audit-gallery"><option value="0"><?php esc_html_e( 'Escolha um álbum para testar', 'ml-gallery-pro' ); ?></option></select>
					<button type="button" class="button" data-audit="fix-one"><?php esc_html_e( 'Corrigir só este álbum', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button button-primary" data-audit="fix-all"><?php esc_html_e( 'Corrigir todos, em lotes', 'ml-gallery-pro' ); ?></button>
				</p>
				<p class="mlgp-audit-actions">
					<button type="button" class="button" data-audit="convert-one"><?php esc_html_e( 'Converter JPG/PNG deste álbum para WebP', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button" data-audit="convert-all"><?php esc_html_e( 'Converter JPG/PNG de todos para WebP', 'ml-gallery-pro' ); ?></button>
				</p>
				<p class="mlgp-audit-actions">
					<button type="button" class="button" data-audit="thumbs-one"><?php esc_html_e( 'Criar miniaturas que faltam neste álbum', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button" data-audit="thumbs-all"><?php esc_html_e( 'Criar miniaturas que faltam em todos', 'ml-gallery-pro' ); ?></button>
				</p>
				<p class="mlgp-audit-note"><?php esc_html_e( 'A conversão cria o WebP ao lado do original, confere que abre e só então troca no cadastro. O original fica onde está.', 'ml-gallery-pro' ); ?></p>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( '4. Repor fotos sumidas', 'ml-gallery-pro' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Devolve ao lugar certo as fotos que o cadastro tem e o servidor perdeu. Escolha a lista (.json) feita no computador que tem as cópias: só as fotos dessa lista são aceitas, cada uma volta para o álbum e a posição dela, e nada que já existe é trocado.', 'ml-gallery-pro' ); ?></p>
				<p class="mlgp-audit-actions">
					<label class="screen-reader-text" for="mlgp-restore-file"><?php esc_html_e( 'Lista de fotos (.json)', 'ml-gallery-pro' ); ?></label>
					<input type="file" id="mlgp-restore-file" accept=".json">
					<button type="button" class="button button-primary" data-audit="restore-open"><?php esc_html_e( 'Começar a receber', 'ml-gallery-pro' ); ?></button>
					<button type="button" class="button" data-audit="restore-close" hidden><?php esc_html_e( 'Encerrar o recebimento', 'ml-gallery-pro' ); ?></button>
				</p>
				<p class="mlgp-audit-note" id="mlgp-restore-note"></p>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( '5. Desfazer', 'ml-gallery-pro' ); ?></h2>
				<div id="mlgp-audit-runs" class="mlgp-audit-runs"></div>
			</div>

			<div class="mlgp-audit-card">
				<h2><?php esc_html_e( 'Álbuns com diferença', 'ml-gallery-pro' ); ?></h2>
				<div id="mlgp-audit-albums" class="mlgp-audit-albums"></div>
			</div>
		</div>
		<?php
	}
}
