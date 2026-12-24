<?php
/**
 * Repor fotos sumidas: recebe de volta, pela internet, so as fotos que o cadastro tem e o servidor perdeu.
 *
 * Sem senha e sem chave: o administrador abre a reposicao no painel com a lista das fotos (album, arquivo e a
 * assinatura SHA-256 de cada imagem). A porta publica so aceita um arquivo cuja assinatura esta nessa lista,
 * grava uma unica vez, no lugar exato do cadastro, e nunca por cima de arquivo que ja existe.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Audit;

use MLGP\Database\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Reposicao de fotos sumidas.
 */
final class Restore {

	public const OPT       = 'mlgp_restore';
	public const MAX_BYTES = 15728640;
	public const DAYS      = 5;

	/** @var Audit */
	private $audit;

	/**
	 * @param Audit $audit Auditoria (caminhos, desfazer, miniaturas).
	 */
	public function __construct( Audit $audit ) {
		$this->audit = $audit;
	}

	/**
	 * @return void
	 */
	public function register_rest(): void {
		register_rest_route(
			'mlgp/v1',
			'/restore',
			[
				'methods'             => 'POST',
				// Publica de proposito: quem autoriza e a assinatura do arquivo, que o administrador ja aprovou na lista.
				'permission_callback' => '__return_true',
				'callback'            => [ $this, 'receive' ],
			]
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function opt(): array {
		wp_cache_delete( self::OPT, 'options' );
		$o = get_option( self::OPT, [] );
		return is_array( $o ) ? $o : [];
	}

	/**
	 * @param string $run Rodada.
	 * @return string Pasta e nome-base dos arquivos desta reposicao.
	 */
	private function base( string $run ): string {
		return $this->audit->data_dir() . '/restore-' . $run;
	}

	/**
	 * @param array<string,mixed> $o Reposicao.
	 * @return int Fotos ja repostas (uma linha de 11 bytes por foto).
	 */
	private function done( array $o ): int {
		$file = $this->base( (string) $o['run'] ) . '.done';
		clearstatcache( true, $file );
		return is_file( $file ) ? (int) ( filesize( $file ) / 11 ) : 0;
	}

	/**
	 * Situacao para a tela e para o MCP.
	 *
	 * @return array<string,mixed>
	 */
	public function status(): array {
		$o    = $this->opt();
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$size = function_exists( 'disk_total_space' ) ? @disk_total_space( WP_CONTENT_DIR ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$out  = [ 'open' => false, 'disk_free' => false === $free ? null : (float) $free, 'disk_total' => false === $size ? null : (float) $size ];
		if ( empty( $o['run'] ) ) {
			return $out;
		}
		$out['open']  = ! empty( $o['open'] ) && (int) $o['until'] > time();
		$out['run']   = (string) $o['run'];
		$out['until'] = (int) $o['until'];
		$out['total'] = (int) $o['total'];
		$out['bytes'] = (int) $o['bytes'];
		$out['done']  = $this->done( $o );
		if ( $out['done'] > 0 ) {
			$this->audit->note_run( [ 'run' => $o['run'], 'job' => 'restore', 'gallery' => 0, 'changed' => $out['done'] ] );
		}
		return $out;
	}

	/**
	 * Fecha a porta. O que ja foi reposto fica.
	 *
	 * @return array<string,mixed>
	 */
	public function close(): array {
		$o = $this->opt();
		if ( ! empty( $o['run'] ) ) {
			$o['open'] = false;
			update_option( self::OPT, $o, false );
		}
		return $this->status();
	}

	/**
	 * Abre a reposicao: confere a lista com o cadastro e com o disco e guarda so o que falta de verdade.
	 *
	 * @param mixed $list Lista de { g: album, f: arquivo no cadastro, s: sha-256 do WebP, b: bytes }.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function open( $list ) {
		global $wpdb;
		if ( is_string( $list ) ) {
			$list = json_decode( $list, true );
		}
		if ( ! is_array( $list ) || ! $list ) {
			return new \WP_Error( 'mlgp_restore_list', __( 'A lista de fotos está vazia ou não é um arquivo válido.', 'ml-gallery-pro' ) );
		}
		$backup = get_option( Audit::OPT_BACKUP, [] );
		if ( empty( $backup['verified'] ) || (int) ( $backup['at'] ?? 0 ) < ( time() - 2 * DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'mlgp_audit_nobackup', __( 'Salve a cópia das tabelas antes de repor as fotos (a última cópia conferida tem mais de 2 dias ou não existe).', 'ml-gallery-pro' ) );
		}
		$by = [];
		foreach ( $list as $e ) {
			$g = absint( $e['g'] ?? 0 );
			$f = (string) ( $e['f'] ?? '' );
			$s = strtolower( (string) ( $e['s'] ?? '' ) );
			$b = absint( $e['b'] ?? 0 );
			if ( $g && '' !== $f && $b > 0 && $b <= self::MAX_BYTES && preg_match( '/^[a-f0-9]{64}$/', $s ) ) {
				$by[ $g ][ $f ] = [ $s, $b ];
			}
		}
		$tables = Installer::get_tables();
		$root   = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$map    = [];
		$total  = 0;
		$bytes  = 0;
		$albums = [];
		$refuse = [];
		foreach ( $by as $gid => $want ) {
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, file_path, file_url FROM {$tables['gallery_items']} WHERE gallery_id = %d ORDER BY sort_order, id", $gid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			$g_dir = '';
			foreach ( $rows as $row ) {
				$abs = Audit::abs_path( (string) $row['file_path'], (string) $row['file_url'] );
				if ( '' !== $abs ) {
					$g_dir = dirname( $abs );
					break;
				}
			}
			$taken = [];
			$seen  = [];
			foreach ( $rows as $row ) {
				$abs  = Audit::abs_path( (string) $row['file_path'], (string) $row['file_url'], $g_dir );
				$name = basename( $abs );
				if ( '' === $abs || ! isset( $want[ $name ] ) ) {
					continue;
				}
				$seen[ $name ] = true;
				if ( 0 !== strpos( $abs, $root ) || false !== strpos( $abs, '..' ) || 'missing' !== $this->audit->classify( $abs )[0] ) {
					$refuse[] = [ $gid, $name, 'a foto já está no servidor' ];
					continue;
				}
				$dir  = dirname( $abs );
				$stem = (string) pathinfo( $name, PATHINFO_FILENAME );
				$dest = $stem . '.webp';
				if ( isset( $taken[ $dir . '/' . strtolower( $dest ) ] ) ) {
					$dest = $stem . '-' . strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) . '.webp';
				}
				if ( isset( $taken[ $dir . '/' . strtolower( $dest ) ] ) || file_exists( $dir . '/' . $dest ) ) {
					$refuse[] = [ $gid, $name, 'o nome já é usado por outra foto' ];
					continue;
				}
				$taken[ $dir . '/' . strtolower( $dest ) ] = true;
				list( $sha, $b ) = $want[ $name ];
				$map[ $sha ]['b']   = $b;
				$map[ $sha ]['t'][] = [ (int) $row['id'], $name, $dir . '/' . $dest ];
				$bytes             += $b;
				$albums[ $gid ]     = ( $albums[ $gid ] ?? 0 ) + 1;
				$total++;
			}
			foreach ( array_keys( $want ) as $name ) {
				if ( ! isset( $seen[ $name ] ) ) {
					$refuse[] = [ $gid, (string) $name, 'não existe no cadastro deste álbum' ];
				}
			}
		}
		if ( ! $total ) {
			return new \WP_Error( 'mlgp_restore_none', __( 'Nenhuma foto da lista está faltando no servidor.', 'ml-gallery-pro' ), [ 'refused' => array_slice( $refuse, 0, 50 ) ] );
		}
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$need = $bytes * 2 + 1073741824;
		if ( false !== $free && $free < $need ) {
			/* translators: 1: free 2: needed */
			return new \WP_Error( 'mlgp_restore_space', sprintf( __( 'Espaço insuficiente no servidor: há %1$s livres e são necessários %2$s.', 'ml-gallery-pro' ), size_format( $free, 1 ), size_format( $need, 1 ) ) );
		}
		$run = gmdate( 'Ymd-His' ) . '-restore-' . strtolower( wp_generate_password( 6, false ) );
		if ( false === file_put_contents( $this->base( $run ) . '.json', wp_json_encode( $map ), LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new \WP_Error( 'mlgp_restore_write', __( 'Não foi possível gravar a lista no servidor.', 'ml-gallery-pro' ) );
		}
		update_option( 'mlgp_faces_by_name', 1, false );
		update_option( self::OPT, [ 'run' => $run, 'open' => true, 'until' => time() + self::DAYS * DAY_IN_SECONDS, 'total' => $total, 'bytes' => $bytes ], false );
		$out            = $this->status();
		$out['albums']  = $albums;
		$out['refused'] = $refuse;
		return $out;
	}

	/**
	 * Recebe uma foto (corpo da requisicao = arquivo WebP; cabecalho X-MLGP-SHA256 = assinatura).
	 *
	 * @param \WP_REST_Request $request Pedido.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function receive( \WP_REST_Request $request ) {
		global $wpdb;
		$no  = new \WP_Error( 'mlgp_restore_no', 'not found', [ 'status' => 404 ] );
		$sha = strtolower( (string) $request->get_header( 'x_mlgp_sha256' ) );
		$o   = $this->opt();
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $sha ) || empty( $o['open'] ) || (int) $o['until'] < time() ) {
			return $no;
		}
		$map = json_decode( (string) @file_get_contents( $this->base( (string) $o['run'] ) . '.json' ), true ); // phpcs:ignore
		if ( ! is_array( $map ) || ! isset( $map[ $sha ] ) ) {
			return $no;
		}
		$body = $request->get_body();
		if ( strlen( $body ) !== (int) $map[ $sha ]['b'] || ! hash_equals( $sha, hash( 'sha256', $body ) ) ) {
			return new \WP_Error( 'mlgp_restore_bad', 'conteúdo diferente da lista', [ 'status' => 400 ] );
		}
		$info = @getimagesizefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || empty( $info[0] ) || 'image/webp' !== (string) $info['mime'] ) {
			return new \WP_Error( 'mlgp_restore_img', 'não é uma imagem WebP', [ 'status' => 400 ] );
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		$tables = Installer::get_tables();
		$items  = [];
		foreach ( (array) $map[ $sha ]['t'] as $t ) {
			list( $id, $old, $dest ) = $t;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['gallery_items']} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
			if ( ! $row ) {
				$items[] = [ 'id' => (int) $id, 'ok' => false, 'why' => 'cadastro não existe mais' ];
				continue;
			}
			$abs = Audit::abs_path( (string) $row['file_path'], (string) $row['file_url'], dirname( (string) $dest ) );
			$now = basename( $abs );
			if ( $now !== $old && $now !== basename( $dest ) ) {
				$items[] = [ 'id' => (int) $id, 'ok' => false, 'why' => 'o cadastro mudou' ];
				continue;
			}
			$why     = $this->put( $row, (string) $dest, $body, $sha, $info, (string) $o['run'], $now === $old );
			$items[] = [ 'id' => (int) $id, 'g' => (int) $row['gallery_id'], 'ok' => '' === $why, 'why' => $why ];
		}
		$ok = ! in_array( false, array_column( $items, 'ok' ), true );
		return new \WP_REST_Response( [ 'ok' => $ok, 'items' => $items, 'done' => $this->done( $o ), 'total' => (int) $o['total'] ], $ok ? 200 : 409 );
	}

	/**
	 * Grava o arquivo, aponta o cadastro e cria a miniatura.
	 *
	 * @param array<string,mixed> $row    Item.
	 * @param string              $dest   Destino.
	 * @param string              $body   Conteudo.
	 * @param string              $sha    Assinatura.
	 * @param array<int|string,mixed> $info Dados da imagem.
	 * @param string              $run    Rodada (desfazer).
	 * @param bool                $first  O cadastro ainda aponta para o nome antigo.
	 * @return string Vazio = certo; senao, o motivo.
	 */
	private function put( array $row, string $dest, string $body, string $sha, array $info, string $run, bool $first ): string {
		global $wpdb;
		$dir = dirname( $dest );
		if ( ! wp_mkdir_p( $dir ) ) {
			return 'pasta do álbum não pode ser criada';
		}
		if ( is_file( $dest ) ) {
			if ( ! hash_equals( $sha, (string) hash_file( 'sha256', $dest ) ) ) {
				return 'já existe outro arquivo com esse nome';
			}
		} else {
			$tmp = $dir . '/.mlgp-' . wp_generate_password( 12, false ) . '.tmp';
			if ( strlen( $body ) !== (int) @file_put_contents( $tmp, $body ) ) { // phpcs:ignore
				@unlink( $tmp ); // phpcs:ignore
				return 'sem espaço ou sem permissão para gravar';
			}
			@chmod( $tmp, 0644 ); // phpcs:ignore
			// link() falha se o destino ja existe: nunca grava por cima. Sem link(), confere e renomeia.
			$put = function_exists( 'link' ) && @link( $tmp, $dest ); // phpcs:ignore
			if ( ! $put && ! file_exists( $dest ) ) {
				$put = @rename( $tmp, $dest ); // phpcs:ignore
			}
			if ( is_file( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore
			}
			if ( ! $put ) {
				return 'não foi possível gravar o arquivo';
			}
		}
		$id     = (int) $row['id'];
		$tables = Installer::get_tables();
		if ( $first ) {
			$name = basename( $dest );
			$data = [
				'file_name'  => $name,
				'file_path'  => Audit::swap_basename( (string) $row['file_path'], $name ),
				'file_url'   => Audit::swap_basename( (string) $row['file_url'], $name, true ),
				'mime_type'  => 'image/webp',
				'file_size'  => strlen( $body ),
				'width'      => (int) $info[0],
				'height'     => (int) $info[1],
				'updated_at' => current_time( 'mysql' ),
			];
			if ( ! $this->audit->log_undo( $run, $row ) || false === $wpdb->update( $tables['gallery_items'], $data, [ 'id' => $id ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return 'cadastro não gravado';
			}
		}
		$cfg = (array) get_option( 'mlgp_settings', [] );
		if ( ! $this->audit->make_thumb( $run, $id, max( 80, min( 2400, absint( $cfg['thumb_width'] ?? 360 ) ) ), max( 80, min( 2400, absint( $cfg['thumb_height'] ?? 360 ) ) ), ! empty( $cfg['thumb_crop'] ) ) ) {
			return 'miniatura não criada';
		}
		$this->variants( $id, $dest, $cfg );
		if ( $first ) {
			file_put_contents( $this->base( $run ) . '.done', sprintf( "%010d\n", $id ), FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return '';
	}

	/**
	 * Versao grande/media que o cadastro tinha e tambem sumiu: refeita a partir da foto, na mesma pasta, em WebP.
	 *
	 * @param int                 $id   Item.
	 * @param string              $file Foto.
	 * @param array<string,mixed> $cfg  Configuracoes.
	 * @return void
	 */
	private function variants( int $id, string $file, array $cfg ): void {
		global $wpdb;
		$tables = Installer::get_tables();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['gallery_items']} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		foreach ( [ 'medium' => 900, 'large' => 1600 ] as $k => $def ) {
			if ( ! $row || ( '' === (string) $row[ $k . '_path' ] && '' === (string) $row[ $k . '_url' ] ) ) {
				continue;
			}
			$abs = Audit::abs_path( (string) $row[ $k . '_path' ], (string) $row[ $k . '_url' ], dirname( $file ) );
			if ( '' === $abs || is_file( $abs ) || 0 !== strpos( $abs, trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) ) ) {
				continue;
			}
			$name = (string) pathinfo( $abs, PATHINFO_FILENAME ) . '.webp';
			$dest = dirname( $abs ) . '/' . $name;
			if ( ! is_file( $dest ) ) {
				$ed = wp_get_image_editor( $file );
				if ( is_wp_error( $ed ) || ! wp_mkdir_p( dirname( $dest ) ) ) {
					continue;
				}
				$ed->resize( max( 120, absint( $cfg[ $k . '_width' ] ?? $def ) ), max( 120, absint( $cfg[ $k . '_height' ] ?? $def ) ), false );
				$ed->set_quality( $this->audit->quality() );
				$saved = $ed->save( $dest, 'image/webp' );
				if ( is_wp_error( $saved ) ) {
					continue;
				}
			}
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$tables['gallery_items'],
				[
					$k . '_path' => Audit::swap_basename( (string) $row[ $k . '_path' ], $name ),
					$k . '_url'  => Audit::swap_basename( (string) $row[ $k . '_url' ], $name, true ),
				],
				[ 'id' => $id ]
			);
		}
	}
}
