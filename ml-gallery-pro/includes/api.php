<?php
/**
 * Porta oficial do ML Gallery Pro para outros plugins e temas.
 *
 * So leitura. Use estas funcoes em vez de ler as tabelas mlgp_* direto: quando uma coluna mudar, elas continuam iguais.
 * Confira antes com function_exists( 'mlgp_get_galleries' ). Ver tambem mlgp_get_gallery_url() e mlgp_get_gallery_shortcode().
 *
 * @package MLGalleryPro
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mlgp_get_galleries' ) ) {

	/**
	 * Versao desta porta. So aumenta quando entra campo novo; nada do que existe muda de nome.
	 *
	 * @return int
	 */
	function mlgp_api_version(): int {
		return 1;
	}

	/**
	 * Nomes das tabelas: galleries, albums, gallery_items, album_items.
	 *
	 * @return array<string,string>
	 */
	function mlgp_tables(): array {
		return \MLGP\Database\Installer::get_tables();
	}

	/**
	 * Galerias.
	 *
	 * @param bool $only_published So as publicadas (padrao).
	 * @return array<int,array<string,mixed>>
	 */
	function mlgp_get_galleries( bool $only_published = true ): array {
		$list = ( new \MLGP\Database\Repository() )->get_galleries();
		return $only_published ? array_values( array_filter( $list, 'mlgp_is_published' ) ) : $list;
	}

	/**
	 * Uma galeria.
	 *
	 * @param int $gallery_id Galeria.
	 * @return array<string,mixed>|null
	 */
	function mlgp_get_gallery( int $gallery_id ): ?array {
		return ( new \MLGP\Database\Repository() )->get_gallery( $gallery_id );
	}

	/**
	 * Fotos visiveis de uma galeria, na ordem dela.
	 *
	 * @param int $gallery_id Galeria.
	 * @return array<int,array<string,mixed>>
	 */
	function mlgp_get_gallery_photos( int $gallery_id ): array {
		return ( new \MLGP\Database\Repository() )->get_gallery_items( $gallery_id );
	}

	/**
	 * Albuns.
	 *
	 * @param bool $only_published So os publicados (padrao).
	 * @return array<int,array<string,mixed>>
	 */
	function mlgp_get_albums( bool $only_published = true ): array {
		$list = ( new \MLGP\Database\Repository() )->get_albums();
		return $only_published ? array_values( array_filter( $list, 'mlgp_is_published' ) ) : $list;
	}

	/**
	 * O que ha dentro de um album (item_type: gallery ou album; item_id), na ordem dele.
	 *
	 * @param int $album_id Album.
	 * @return array<int,array<string,mixed>>
	 */
	function mlgp_get_album_contents( int $album_id ): array {
		return ( new \MLGP\Database\Repository() )->get_album_items( $album_id );
	}

	/**
	 * A galeria ou o album esta publicado?
	 *
	 * @param array<string,mixed> $item Galeria ou album.
	 * @return bool
	 */
	function mlgp_is_published( array $item ): bool {
		return in_array( (string) ( $item['status'] ?? '' ), [ 'publish', 'published' ], true );
	}
}
