<?php
/**
 * Cores de fabrica das galerias.
 *
 * Instalacao nova nasce na paleta oficial ML Lopes Design. Site que ja usava o plugin antes da 0.38.0 continua
 * exatamente com as cores que tinha: elas sao gravadas uma unica vez, na atualizacao, na opcao mlgp_site_colors.
 *
 * @package MLGalleryPro
 */

namespace MLGP\Core;

defined( 'ABSPATH' ) || exit;

final class Colors {

	public const OPTION = 'mlgp_site_colors';

	/** Cores de fabrica usadas nas configuracoes (paleta oficial). */
	private const FACTORY = [
		'ink'    => '#1F1F1F',
		'line'   => '#F2F2F2',
		'accent' => '#E8711A',
		'shadow' => '#1F1F1F',
	];

	/** Folhas publicas que usam as variaveis --mlgp-l-*. */
	private const HANDLES = [ 'mlgp-frontend', 'mlgp-faces', 'mlgp-faces-login' ];

	/** @var bool */
	private static $printed = false;

	/**
	 * @return void
	 */
	public static function hooks(): void {
		add_filter( 'style_loader_tag', [ self::class, 'print_saved' ], 10, 2 );
	}

	/**
	 * @return array<string,string>
	 */
	private static function saved(): array {
		$s = get_option( self::OPTION, [] );
		return is_array( $s ) ? $s : [];
	}

	/**
	 * Cor de fabrica deste site.
	 *
	 * @param string $name ink | line | accent | shadow.
	 * @return string
	 */
	public static function get( string $name ): string {
		$s = self::saved();
		return (string) ( $s[ '@' . $name ] ?? self::FACTORY[ $name ] ?? '#1F1F1F' );
	}

	/**
	 * @return array<string,string>
	 */
	public static function for_admin(): array {
		return [ 'ink' => self::get( 'ink' ), 'line' => self::get( 'line' ), 'accent' => self::get( 'accent' ) ];
	}

	/**
	 * Site que ja usava o plugin: grava as cores que ele mostra hoje.
	 *
	 * @return void
	 */
	public static function keep_current(): void {
		if ( ! self::saved() ) {
			update_option( self::OPTION, self::before_038(), true );
		}
	}

	/**
	 * Site com cores gravadas: elas entram logo depois da folha do plugin.
	 *
	 * @param string $tag    Marcacao da folha.
	 * @param string $handle Folha.
	 * @return string
	 */
	public static function print_saved( $tag, $handle ) {
		if ( self::$printed || ! in_array( $handle, self::HANDLES, true ) ) {
			return $tag;
		}
		$css = '';
		foreach ( self::saved() as $name => $value ) {
			if ( preg_match( '/^[a-z0-9\-]+$/', (string) $name ) && preg_match( '/^(#[0-9a-fA-F]{3,8}|rgba?\([0-9.,]+\))$/', (string) $value ) ) {
				$css .= '--mlgp-l-' . $name . ':' . $value . ';';
			}
		}
		if ( '' === $css ) {
			return $tag;
		}
		self::$printed = true;
		return $tag . '<style id="mlgp-site-colors">:root{' . $css . "}</style>\n";
	}

	/**
	 * Cores que o plugin usava ate a 0.37 (so para gravar nos sites que ja existiam; instalacao nova nao usa).
	 *
	 * @return array<string,string>
	 */
	private static function before_038(): array {
		return [
			'@ink'    => '#172033',
			'@line'   => '#d7e0ea',
			'@accent' => '#1f6f7a',
			'@shadow' => '#111827',
			'000' => '#000',
			'0b0b0c' => '#0b0b0c',
			'0b1220' => '#0b1220',
			'0b5f58' => '#0b5f58',
			'0c0c0c' => '#0c0c0c',
			'0f172a' => '#0f172a',
			'0f766e' => '#0f766e',
			'101012' => '#101012',
			'111c31' => '#111c31',
			'115e59' => '#115e59',
			'172033' => '#172033',
			'1a0a0c' => '#1a0a0c',
			'1a7f37' => '#1a7f37',
			'1c1c1f' => '#1c1c1f',
			'2a0d10' => '#2a0d10',
			'3a0e12' => '#3a0e12',
			'3ecf6e' => '#3ecf6e',
			'555' => '#555',
			'5d6b80' => '#5d6b80',
			'6e7781' => '#6e7781',
			'7a0d12' => '#7a0d12',
			'7be29e' => '#7be29e',
			'94a3b8' => '#94a3b8',
			'9a6700' => '#9a6700',
			'b32d2e' => '#b32d2e',
			'b45309' => '#b45309',
			'd71920' => '#d71920',
			'ddd' => '#ddd',
			'e11d48' => '#e11d48',
			'eef3f9' => '#eef3f9',
			'f1f5f9' => '#f1f5f9',
			'f4f7fb' => '#f4f7fb',
			'f4f8fc' => '#f4f8fc',
			'f7f9fc' => '#f7f9fc',
			'f8fafc' => '#f8fafc',
			'f9fbfd' => '#f9fbfd',
			'fafcff' => '#fafcff',
			'fbfdff' => '#fbfdff',
			'ff7b80' => '#ff7b80',
			'ffc107' => '#ffc107',
			'fff-on' => '#fff',
			'rgba-0-0-0-0p45' => 'rgba(0,0,0,0.45)',
			'rgba-0-0-0-p55' => 'rgba(0,0,0,.55)',
			'rgba-0-0-0-p58' => 'rgba(0,0,0,.58)',
			'rgba-0-0-0-p6' => 'rgba(0,0,0,.6)',
			'rgba-0-0-0-p78' => 'rgba(0,0,0,.78)',
			'rgba-0-0-0-p8' => 'rgba(0,0,0,.8)',
			'rgba-0-0-0-p9' => 'rgba(0,0,0,.9)',
			'rgba-12-18-29-0p92' => 'rgba(12,18,29,0.92)',
			'rgba-127-127-127-p12' => 'rgba(127,127,127,.12)',
			'rgba-15-118-110-0p12' => 'rgba(15,118,110,0.12)',
			'rgba-15-118-110-0p18' => 'rgba(15,118,110,0.18)',
			'rgba-15-118-110-0p22' => 'rgba(15,118,110,0.22)',
			'rgba-15-23-42-0p08' => 'rgba(15,23,42,0.08)',
			'rgba-15-23-42-0p88' => 'rgba(15,23,42,0.88)',
			'rgba-17-24-39-0p05' => 'rgba(17,24,39,0.05)',
			'rgba-215-224-234-1' => 'rgba(215,224,234,1)',
			'rgba-215-25-32-p18' => 'rgba(215,25,32,.18)',
			'rgba-215-25-32-p2' => 'rgba(215,25,32,.2)',
			'rgba-215-25-32-p55' => 'rgba(215,25,32,.55)',
			'rgba-215-25-32-p8' => 'rgba(215,25,32,.8)',
			'rgba-215-25-32-p85' => 'rgba(215,25,32,.85)',
			'rgba-217-119-6-0p12' => 'rgba(217,119,6,0.12)',
			'rgba-240-249-251-0p92' => 'rgba(240,249,251,0.92)',
			'rgba-248-250-252-0p6' => 'rgba(248,250,252,0.6)',
			'rgba-255-193-7-p16' => 'rgba(255,193,7,.16)',
			'rgba-255-255-255-0' => 'rgba(255,255,255,0)',
			'rgba-255-255-255-0p1' => 'rgba(255,255,255,0.1)',
			'rgba-255-255-255-0p14' => 'rgba(255,255,255,0.14)',
			'rgba-255-255-255-0p16' => 'rgba(255,255,255,0.16)',
			'rgba-255-255-255-0p2' => 'rgba(255,255,255,0.2)',
			'rgba-255-255-255-0p22' => 'rgba(255,255,255,0.22)',
			'rgba-255-255-255-0p25' => 'rgba(255,255,255,0.25)',
			'rgba-255-255-255-0p55' => 'rgba(255,255,255,0.55)',
			'rgba-255-255-255-0p78' => 'rgba(255,255,255,0.78)',
			'rgba-255-255-255-0p84' => 'rgba(255,255,255,0.84)',
			'rgba-255-255-255-0p94' => 'rgba(255,255,255,0.94)',
			'rgba-255-255-255-0p96' => 'rgba(255,255,255,0.96)',
			'rgba-255-255-255-1' => 'rgba(255,255,255,1)',
			'rgba-255-255-255-p07' => 'rgba(255,255,255,.07)',
			'rgba-255-255-255-p08' => 'rgba(255,255,255,.08)',
			'rgba-255-255-255-p1' => 'rgba(255,255,255,.1)',
			'rgba-255-255-255-p12' => 'rgba(255,255,255,.12)',
			'rgba-255-255-255-p2' => 'rgba(255,255,255,.2)',
			'rgba-255-255-255-p25' => 'rgba(255,255,255,.25)',
			'rgba-255-255-255-p28' => 'rgba(255,255,255,.28)',
			'rgba-255-255-255-p3' => 'rgba(255,255,255,.3)',
			'rgba-255-255-255-p35' => 'rgba(255,255,255,.35)',
			'rgba-255-255-255-p4' => 'rgba(255,255,255,.4)',
			'rgba-255-255-255-p55' => 'rgba(255,255,255,.55)',
			'rgba-255-255-255-p6' => 'rgba(255,255,255,.6)',
			'rgba-255-255-255-p65' => 'rgba(255,255,255,.65)',
			'rgba-255-255-255-p66' => 'rgba(255,255,255,.66)',
			'rgba-255-255-255-p78' => 'rgba(255,255,255,.78)',
			'rgba-255-255-255-p8' => 'rgba(255,255,255,.8)',
			'rgba-255-255-255-p82' => 'rgba(255,255,255,.82)',
			'rgba-255-255-255-p85' => 'rgba(255,255,255,.85)',
			'rgba-62-207-110-p1' => 'rgba(62,207,110,.1)',
			'rgba-9-14-24-0' => 'rgba(9,14,24,0)',
			'rgba-9-14-24-0p82' => 'rgba(9,14,24,0.82)',
			'rgba-9-14-24-0p88' => 'rgba(9,14,24,0.88)',
		];
	}
}
