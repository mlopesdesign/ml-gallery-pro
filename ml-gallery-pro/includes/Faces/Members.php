<?php
/**
 * Cadastro de assinantes para a busca facial: usuario WordPress (role subscriber),
 * e-mail de ativacao, Cloudflare Turnstile, aceites (LGPD), area do assinante
 * (bloqueio/desbloqueio e codigo) e mensagens de aniversario.
 *
 * Tudo com recursos nativos do WP: wp_insert_user, user meta, wp_mail, wp-cron,
 * admin-post e o registro/login nativos (register_form, registration_errors, user_register).
 *
 * @package MLGP
 */

namespace MLGP\Faces;

defined( 'ABSPATH' ) || exit;

final class Members {

	public const OPTION = 'mlgp_members_settings';
	public const CRON   = 'mlgp_members_birthdays';
	public const TERMS  = '2026-12';
	private const CODE  = 'mlgp_m_public';

	/** @var bool Neste pedido, alguém da equipe trocou a senha ou saiu. */
	private $staff_proved = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		// Admin (menu/Assinantes) sempre disponivel para configurar; o resto so age em sites que usam o recurso.
		if ( is_admin() ) {
			add_action( 'admin_menu', [ $this, 'register_menu' ], 31 );
			add_action( 'admin_post_mlgp_members_save', [ $this, 'save_settings' ] );
			add_action( 'admin_post_mlgp_members_csv', [ $this, 'export_csv' ] );
		}
		if ( ! $this->in_use() ) {
			return; // Site sem o recurso: nenhum filtro de login/cadastro/perfil/e-mail e nenhum cron.
		}
		// Cadastro e login 100% nativos do WordPress (wp-login.php?action=register).
		add_action( 'login_form_register', [ $this, 'trim_register_fields' ] );
		add_action( 'register_form', [ $this, 'register_fields' ] );
		add_filter( 'registration_errors', [ $this, 'register_validate' ], 10, 3 );
		add_action( 'user_register', [ $this, 'register_save' ], 10, 1 );
		add_action( 'login_enqueue_scripts', [ $this, 'login_assets' ] );
		add_filter( 'login_headerurl', [ $this, 'login_header_url' ] );
		add_filter( 'login_headertext', [ $this, 'login_header_text' ] );
		add_action( 'after_password_reset', [ $this, 'activated' ], 10, 1 );
		add_filter( 'login_redirect', [ $this, 'login_redirect' ], 10, 3 );
		add_filter( 'wp_new_user_notification_email', [ $this, 'mail_links' ], 20, 2 );
		add_filter( 'retrieve_password_message', [ $this, 'mail_text' ], 20, 4 );
		add_action( 'after_password_reset', [ $this, 'remember_staff_reset' ], 10, 1 );
		add_action( 'wp_logout', [ $this, 'remember_staff_logout' ], 10, 1 );
		add_action( 'login_form_rp', [ $this, 'explain_dead_reset_link' ] );
		add_action( 'login_form_resetpass', [ $this, 'explain_dead_reset_link' ] ); // com "key" no endereço o WordPress chama de resetpass.
		add_filter( 'authenticate', [ $this, 'block_pending' ], 30 );
		add_filter( 'registration_redirect', [ $this, 'registration_redirect' ] );
		add_filter( 'login_url', [ $this, 'login_url_filter' ], 20 );
		add_action( 'delete_user', [ $this, 'user_deleted' ] );
		foreach ( [ 'login', 'register', 'lost', 'code' ] as $a ) {
			add_action( 'wp_ajax_nopriv_mlgp_m_' . $a, [ $this, 'ajax_' . $a ] );
			add_action( 'wp_ajax_mlgp_m_' . $a, [ $this, 'ajax_' . $a ] );
		}
		add_action( 'admin_post_mlgp_member_unblock', [ $this, 'handle_unblock' ] );
		add_action( 'admin_post_mlgp_member_prefs', [ $this, 'handle_prefs' ] );
		add_action( 'admin_post_mlgp_member_logout', [ $this, 'handle_logout' ] );
		add_action( 'admin_post_nopriv_mlgp_member_logout', [ $this, 'handle_logged_out' ] );
		// Campos no perfil nativo do WP (Meu perfil / Usuarios > Editar).
		add_action( 'show_user_profile', [ $this, 'profile_fields' ] );
		add_action( 'edit_user_profile', [ $this, 'profile_fields' ] );
		add_action( 'user_profile_update_errors', [ $this, 'profile_validate' ], 10, 3 );
		add_action( 'personal_options_update', [ $this, 'profile_save' ] );
		add_action( 'edit_user_profile_update', [ $this, 'profile_save' ] );
		add_action( 'template_redirect', [ $this, 'handle_links' ] );
		add_action( self::CRON, [ $this, 'cron_birthdays' ] );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * O recurso esta em uso neste site? (busca facial ligada ou chaves Turnstile salvas).
	 *
	 * @return bool
	 */
	private function in_use(): bool {
		$f = get_option( Faces::OPTION, [] );
		return ( is_array( $f ) && ! empty( $f['enabled'] ) ) || $this->turnstile_ready();
	}

	/* ------------------------------------------------------------------ */
	/* Configuracoes                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		$saved = get_option( self::OPTION, [] );
		$saved = is_array( $saved ) ? $saved : [];
		return array_merge(
			[
				'ts_site'        => '',
				'ts_secret'      => '',
				'invite_days'    => 7,
				'bday_subject'   => 'Feliz aniversário, {nome}!',
				'bday_body'      => "Olá, {nome}!\n\nHoje é o seu dia e a família Cacique de Ramos manda um abraço enorme. Parabéns e muita saúde, alegria e samba no pé!\n\nG.R.E.S. Cacique de Ramos",
				'invite_subject' => '{nome}, vem comemorar o aniversário do Cacique!',
				'invite_body'    => "Olá, {nome}!\n\nFalta uma semana para o seu aniversário e queremos você com a gente para comemorar o aniversário do Cacique de Ramos. Venha celebrar na nossa quadra!\n\nG.R.E.S. Cacique de Ramos",
			],
			$saved
		);
	}

	private function turnstile_ready(): bool {
		$s = $this->settings();
		return '' !== trim( (string) $s['ts_site'] ) && '' !== trim( (string) $s['ts_secret'] );
	}

	/* ------------------------------------------------------------------ */
	/* Estado do usuario                                                  */
	/* ------------------------------------------------------------------ */

	private function is_member(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$id = get_current_user_id();
		if ( '1' === (string) get_user_meta( $id, 'mlgp_pending', true ) ) {
			return false;
		}
		// Busca biometrica so com aceite do termo (ou administrador).
		$t = get_user_meta( $id, 'mlgp_terms', true );
		return current_user_can( 'manage_options' ) || ( is_array( $t ) && ! empty( $t['t'] ) );
	}

	/**
	 * Impede login de conta ainda nao ativada por e-mail.
	 *
	 * @param mixed $user Usuario ou erro.
	 * @return mixed
	 */
	public function block_pending( $user ) {
		if ( $user instanceof \WP_User && '1' === (string) get_user_meta( $user->ID, 'mlgp_pending', true ) ) {
			return new \WP_Error( 'mlgp_pending', __( '<strong>Conta não ativada.</strong> Abra o e-mail que enviamos, clique no link para definir sua senha e depois entre.', 'ml-gallery-pro' ) );
		}
		return $user;
	}

	/**
	 * Usado pelo Faces: a busca so funciona para assinante ativo.
	 *
	 * @return bool
	 */
	public function can_search(): bool {
		return $this->is_member();
	}

	/**
	 * Registra a busca no cadastro do assinante.
	 *
	 * @return void
	 */
	public function log_search(): void {
		$id = get_current_user_id();
		if ( $id ) {
			update_user_meta( $id, 'mlgp_searches', (int) get_user_meta( $id, 'mlgp_searches', true ) + 1 );
			update_user_meta( $id, 'mlgp_last_search', time() );
		}
	}

	/**
	 * Registra bloqueio no cadastro (fotos, data e codigo estavel por assinante).
	 *
	 * @param int      $user_id Usuario.
	 * @param string[] $refs    Referencias 'galeria:arquivo'.
	 * @return string Codigo de bloqueio.
	 */
	public function record_block( int $user_id, array $refs ): string {
		$cur = get_user_meta( $user_id, 'mlgp_blocked', true );
		$cur = is_array( $cur ) ? $cur : [];
		foreach ( $refs as $r ) {
			$cur[ (string) $r ] = time();
		}
		update_user_meta( $user_id, 'mlgp_blocked', $cur );
		update_user_meta( $user_id, 'mlgp_block_at', time() );
		$code = (string) get_user_meta( $user_id, 'mlgp_block_code', true );
		if ( '' === $code ) {
			$alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
			$raw   = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$raw .= $alpha[ random_int( 0, strlen( $alpha ) - 1 ) ];
			}
			$code = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4 );
			update_user_meta( $user_id, 'mlgp_block_code', $code );
		}
		return $code;
	}

	/* ------------------------------------------------------------------ */
	/* Frontend                                                           */
	/* ------------------------------------------------------------------ */

	private function msg_text( string $k ): string {
		$m = [
			'ok'      => __( 'Cadastro feito. Enviamos um e-mail de confirmação: abra e clique no link para ativar a conta.', 'ml-gallery-pro' ),
			'active'  => __( 'Conta ativada! Entre com seu e-mail e senha para usar a busca.', 'ml-gallery-pro' ),
			'badlink' => __( 'Link inválido ou vencido. Na tela de entrar, use "Perdeu a senha?" com seu e-mail.', 'ml-gallery-pro' ),
			'ts'      => __( 'Não foi possível confirmar que você não é um robô. Tente de novo.', 'ml-gallery-pro' ),
			'fields'  => __( 'Preencha nome, e-mail, senha (mínimo 8 caracteres) e data de nascimento válidos.', 'ml-gallery-pro' ),
			'terms'   => __( 'Para se cadastrar é preciso aceitar o termo de uso dos dados.', 'ml-gallery-pro' ),
			'guardian' => __( 'Menores de 18 anos precisam da autorização de pai, mãe ou responsável (marque a caixa).', 'ml-gallery-pro' ),
			'exists'  => __( 'Este e-mail já tem cadastro. Use "Entrar".', 'ml-gallery-pro' ),
			'unb'     => __( 'Pronto. Suas fotos voltaram a aparecer na busca por rosto.', 'ml-gallery-pro' ),
			'prefs'   => __( 'Preferências salvas.', 'ml-gallery-pro' ),
			'unsub'   => __( 'Pronto. Você não receberá mais mensagens de aniversário.', 'ml-gallery-pro' ),
			'expired' => __( 'Sessão expirada. Recarregue a página e tente de novo.', 'ml-gallery-pro' ),
			'off'     => __( 'Cadastro indisponível no momento.', 'ml-gallery-pro' ),
			'closed'  => __( 'A entrada por aqui está indisponível no momento. Fale com a administração do site.', 'ml-gallery-pro' ),
		];
		return $m[ $k ] ?? '';
	}

	private function back_url(): string {
		$u = isset( $_POST['mlgp_back'] ) ? esc_url_raw( wp_unslash( $_POST['mlgp_back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$u = wp_validate_redirect( $u, home_url( '/' ) );
		return $u;
	}

	private function go( string $url, string $code ): void {
		wp_safe_redirect( add_query_arg( 'mlgp_m', $code, remove_query_arg( 'mlgp_m', $url ) ) . '#mlgp-conta' );
		exit;
	}

	private function current_url(): string {
		$p = get_permalink();
		return $p ? $p : home_url( '/' );
	}

	/**
	 * O endereço de login reservado só aparece na própria tela de login e para quem trabalha no site.
	 *
	 * @return bool
	 */
	private function may_show_login_address(): bool {
		return did_action( 'login_init' ) || ( function_exists( 'wp_get_current_user' ) && current_user_can( 'edit_posts' ) );
	}

	/**
	 * Base da URL de login: respeita a URL personalizada do ML Login Secury
	 * (o wp-login.php direto responde 403 nesse modo).
	 *
	 * @return string
	 */
	private function login_base(): string {
		$mls = get_option( 'mls_settings', [] );
		// A opção continua salva com o ML Login Secury desativado; o endereço só existe com ele ligado.
		if ( function_exists( 'mls_get_custom_slug' ) && is_array( $mls ) && 'custom' === ( $mls['login_mode'] ?? '' ) ) {
			$slug = trim( (string) ( $mls['login_custom_slug'] ?? '' ), '/' );
			if ( '' !== $slug ) {
				return home_url( '/' . $slug );
			}
		}
		return $this->native_login_url();
	}

	/**
	 * URL de login nativa do WP, sem passar pelo proprio filtro login_url.
	 * 0.35.1: antes login_base() chamava wp_login_url(), que dispara login_url_filter(),
	 * que chama login_base() de novo: recursao infinita (admin lento e erro critico).
	 *
	 * @return string
	 */
	private function native_login_url(): string {
		remove_filter( 'login_url', [ $this, 'login_url_filter' ], 20 );
		$url = wp_login_url();
		add_filter( 'login_url', [ $this, 'login_url_filter' ], 20 );
		return $url;
	}

	/**
	 * Bloco exibido no lugar da busca para quem nao e assinante ativo.
	 *
	 * @return string
	 */
	public function gate(): string {
		wp_enqueue_style( 'mlgp-faces' );
		wp_enqueue_script( 'mlgp-faces-modal', MLGP_URL . 'assets/js/faces-modal.js', [], MLGP_VERSION, true );
		$popup = $this->turnstile_ready(); // Sem as chaves, "Entrar" leva para a página de login do site.
		if ( $popup ) {
			wp_enqueue_script( 'mlgp-turnstile-ex', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', [], null, [ 'strategy' => 'defer', 'in_footer' => true ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
		$back  = $this->current_url();
		$native = $this->native_login_url();
		if ( $popup ) {
			$login = '#mlgp-entrar';
		} elseif ( $this->login_base() === $native ) {
			$login = add_query_arg( 'redirect_to', $back, $native );
		} else {
			$login = add_query_arg( 'mlgp_m', 'closed', $back ) . '#mlgp-conta'; // Endereço de login reservado: não vai para a página.
		}
		$can   = (bool) get_option( 'users_can_register' ) && $this->turnstile_ready();
		$note  = isset( $_GET['mlgp_m'] ) ? $this->msg_text( sanitize_key( wp_unslash( $_GET['mlgp_m'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		?>
		<div class="mlgp-fs mlgp-mb" id="mlgp-conta" data-mllbp-ignore="1">
			<div class="mlgp-mb__box">
				<span class="mlgp-fs__eyebrow"><?php esc_html_e( 'Reconhecimento facial', 'ml-gallery-pro' ); ?></span>
				<p class="mlgp-mb__beta" role="note"><strong><?php esc_html_e( 'Recurso experimental', 'ml-gallery-pro' ); ?></strong> · <?php esc_html_e( 'ainda em testes: se algo não funcionar, tente de novo mais tarde.', 'ml-gallery-pro' ); ?></p>
				<h3 class="mlgp-fs__title"><?php esc_html_e( 'Se ache por aqui, se veja por aqui.', 'ml-gallery-pro' ); ?></h3>
				<p class="mlgp-fs__lead"><?php esc_html_e( 'Para buscar suas fotos nos álbuns, entre na sua conta de assinante ou crie uma conta gratuita.', 'ml-gallery-pro' ); ?></p>
				<?php if ( '' !== $note ) : ?><p class="mlgp-mb__note" role="status"><?php echo esc_html( $note ); ?></p><?php endif; ?>
				<div class="mlgp-mb__actions">
					<a class="mlgp-mb__go mlgp-mb__go--main"<?php echo $popup ? ' data-mlgp-open="login"' : ''; ?> href="<?php echo esc_url( $login ); ?>"><?php esc_html_e( 'Entrar', 'ml-gallery-pro' ); ?></a>
					<?php if ( $can ) : ?>
						<a class="mlgp-mb__go" data-mlgp-open="register" href="#mlgp-cadastro"><?php esc_html_e( 'Criar conta grátis', 'ml-gallery-pro' ); ?></a>
					<?php endif; ?>
				</div>
				<p class="mlgp-mb__small"><?php esc_html_e( 'Entre com seu usuário ou e-mail. Para criar a conta você confirma o e-mail e define sua senha pelo link que enviamos.', 'ml-gallery-pro' ); ?></p>
				<?php if ( ! $can && current_user_can( 'manage_options' ) ) : ?>
					<p class="mlgp-mb__note"><?php esc_html_e( 'Admin: para liberar o cadastro, ative "Qualquer pessoa pode se registrar" em Configurações > Geral e coloque as chaves do Turnstile em ML Gallery Pro > Assinantes.', 'ml-gallery-pro' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
		if ( ! $popup ) {
			return (string) ob_get_clean();
		}
		?>
		<div class="mlgp-md" hidden data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-back="<?php echo esc_url( $back ); ?>" data-ts="<?php echo esc_attr( (string) $this->settings()['ts_site'] ); ?>">
			<div class="mlgp-md__shade" data-mlgp-close></div>
			<div class="mlgp-md__box" role="dialog" aria-modal="true" aria-labelledby="mlgp-md-t" tabindex="-1">
				<button type="button" class="mlgp-md__x" data-mlgp-close aria-label="<?php esc_attr_e( 'Fechar', 'ml-gallery-pro' ); ?>">&times;</button>
				<div class="mlgp-md__tabs" role="tablist">
					<button type="button" role="tab" data-mlgp-tab="login"><?php esc_html_e( 'Entrar', 'ml-gallery-pro' ); ?></button>
					<?php if ( $can ) : ?><button type="button" role="tab" data-mlgp-tab="register"><?php esc_html_e( 'Criar conta', 'ml-gallery-pro' ); ?></button><?php endif; ?>
				</div>
				<form class="mlgp-md__p" data-mlgp-panel="login" novalidate>
					<h3 id="mlgp-md-t"><?php esc_html_e( 'Entrar', 'ml-gallery-pro' ); ?></h3>
					<label><?php esc_html_e( 'Usuário ou e-mail', 'ml-gallery-pro' ); ?><input type="text" name="log" autocomplete="username" required></label>
					<label><?php esc_html_e( 'Senha', 'ml-gallery-pro' ); ?><input type="password" name="pwd" autocomplete="current-password" required></label>
					<label class="mlgp-md__chk"><input type="checkbox" name="rememberme" value="forever"><span><?php esc_html_e( 'Lembrar de mim', 'ml-gallery-pro' ); ?></span></label>
					<div class="mlgp-md__ts"></div>
					<p class="mlgp-md__msg" role="alert"></p>
					<button type="submit" class="mlgp-md__go"><?php esc_html_e( 'Entrar', 'ml-gallery-pro' ); ?></button>
					<p class="mlgp-md__alt"><a href="#" data-mlgp-tab="lost"><?php esc_html_e( 'Esqueci a senha', 'ml-gallery-pro' ); ?></a></p>
					<p class="mlgp-md__alt"><?php esc_html_e( 'Equipe do site: entre pela página de administração.', 'ml-gallery-pro' ); ?></p>
				</form>
				<?php if ( $can ) : ?>
				<form class="mlgp-md__p" data-mlgp-panel="register" novalidate>
					<h3><?php esc_html_e( 'Criar conta grátis', 'ml-gallery-pro' ); ?></h3>
					
					<input type="hidden" name="mlgp_back" value="<?php echo esc_url( $back ); ?>">
					<p class="mlgp-hp" aria-hidden="true"><label>Site<input type="text" name="mlgp_hp" tabindex="-1" autocomplete="off"></label></p>
					<label><?php esc_html_e( 'Nome completo', 'ml-gallery-pro' ); ?><input type="text" name="mlgp_name" autocomplete="name" required></label>
					<label><?php esc_html_e( 'E-mail', 'ml-gallery-pro' ); ?><input type="email" name="user_email" autocomplete="email" required></label>
					<label><?php esc_html_e( 'Nome de usuário', 'ml-gallery-pro' ); ?><input type="text" name="user_login" autocomplete="username" required></label>
					<label><?php esc_html_e( 'Crie sua senha (mínimo 8 caracteres)', 'ml-gallery-pro' ); ?><input type="password" name="mlgp_pass" autocomplete="new-password" minlength="8" required></label>
					<label><?php esc_html_e( 'Data de nascimento', 'ml-gallery-pro' ); ?><input type="date" name="mlgp_birth" autocomplete="bday" required></label>
					<label class="mlgp-md__chk"><input type="checkbox" name="mlgp_terms" value="1"><span><?php esc_html_e( 'Concordo com o uso dos meus dados para a busca por rosto e a gestão do meu cadastro. Minha selfie é usada só para comparar rostos e apagada logo depois (dado biométrico, LGPD).', 'ml-gallery-pro' ); ?></span></label>
					<label class="mlgp-md__chk"><input type="checkbox" name="mlgp_comms" value="1"><span><?php /* translators: %s: nome do site */ echo esc_html( sprintf( __( 'Quero receber mensagens de aniversário e convites de %s por e-mail (opcional).', 'ml-gallery-pro' ), get_bloginfo( 'name' ) ) ); ?></span></label>
					<label class="mlgp-md__chk"><input type="checkbox" name="mlgp_guardian" value="1"><span><?php esc_html_e( 'Tenho menos de 18 anos e meu responsável autoriza este cadastro.', 'ml-gallery-pro' ); ?></span></label>
					<div class="mlgp-md__ts"></div>
					<p class="mlgp-md__msg" role="alert"></p>
					<button type="submit" class="mlgp-md__go"><?php esc_html_e( 'Criar conta', 'ml-gallery-pro' ); ?></button>
				</form>
				<?php endif; ?>
				<form class="mlgp-md__p" data-mlgp-panel="lost" novalidate>
					<h3><?php esc_html_e( 'Esqueci a senha', 'ml-gallery-pro' ); ?></h3>
					<p class="mlgp-md__note"><?php esc_html_e( 'Informe seu usuário ou e-mail. Enviamos um link para criar uma nova senha.', 'ml-gallery-pro' ); ?></p>
					<label><?php esc_html_e( 'Usuário ou e-mail', 'ml-gallery-pro' ); ?><input type="text" name="user_login" autocomplete="username" required></label>
					<div class="mlgp-md__ts"></div>
					<p class="mlgp-md__msg" role="alert"></p>
					<button type="submit" class="mlgp-md__go"><?php esc_html_e( 'Enviar link', 'ml-gallery-pro' ); ?></button>
					<p class="mlgp-md__alt"><a href="#" data-mlgp-tab="login"><?php esc_html_e( 'Voltar', 'ml-gallery-pro' ); ?></a></p>
				</form>
				<div class="mlgp-md__p mlgp-md__done" data-mlgp-panel="done">
					<h3><?php esc_html_e( 'Confira seu e-mail', 'ml-gallery-pro' ); ?></h3>
					<p class="mlgp-md__note"></p>
					<button type="button" class="mlgp-md__go" data-mlgp-close><?php esc_html_e( 'Fechar', 'ml-gallery-pro' ); ?></button>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Pop-up de entrar / criar conta (AJAX, sem sair da pagina)          */
	/* ------------------------------------------------------------------ */

	/**
	 * Texto simples de um WP_Error (sem HTML e sem o prefixo "Erro:").
	 *
	 * @param \WP_Error $e Erro.
	 * @return string
	 */
	private function err_text( \WP_Error $e ): string {
		$out = [];
		foreach ( $e->get_error_messages() as $m ) {
			$m = trim( preg_replace( '/^\s*(Erro|Error)\s*:\s*/iu', '', wp_strip_all_tags( $m ) ) );
			if ( '' !== $m ) {
				$out[] = $m;
			}
		}
		return implode( ' ', array_unique( $out ) );
	}

	/** Tentativas por conta e por endereço, e a janela em segundos. */
	private const TRIES_ACCOUNT = 8;
	private const TRIES_IP      = 60;
	private const TRIES_WINDOW  = 900;

	/**
	 * Conta uma tentativa e diz se ainda está dentro do limite. A soma é feita pelo banco, em uma
	 * operação só, para valer também com pedidos simultâneos.
	 *
	 * @param string $what O que está sendo contado.
	 * @param string $who  Conta ou endereço.
	 * @param int    $max  Máximo na janela.
	 * @return bool
	 */
	private function within_limit( string $what, string $who, int $max ): bool {
		global $wpdb;
		$name = $this->limit_name( $what, $who );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1", $name ) );
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( 1 === $n ) { // Começo de janela: limpa as que já venceram.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like( 'mlgp_rl_' ) . '%', 'mlgp_rl_' . time() ) );
		}
		// phpcs:enable
		return $n >= 1 && $n <= $max; // Sem conseguir contar, não libera.
	}

	private function limit_name( string $what, string $who ): string {
		$end = ( intdiv( time(), self::TRIES_WINDOW ) + 1 ) * self::TRIES_WINDOW;
		return 'mlgp_rl_' . $end . '_' . substr( hash_hmac( 'sha256', $what . '|' . $who, wp_salt() ), 0, 32 );
	}

	/**
	 * A mesma conta soma junto, tanto pelo usuário quanto pelo e-mail.
	 *
	 * @param string $login Usuário ou e-mail digitado.
	 * @return string
	 */
	private function account_key( string $login ): string {
		$u = get_user_by( 'login', $login );
		$u = $u ? $u : get_user_by( 'email', $login );
		return $u ? 'id:' . $u->ID : 'txt:' . strtolower( $login );
	}

	/**
	 * Conferências comuns das janelas "Entrar" e "Esqueci a senha": chaves, limite por endereço e robô.
	 *
	 * @param string $what Janela.
	 * @return void Responde e encerra quando não passa.
	 */
	private function guard_public( string $what ): void {
		nocache_headers();
		if ( ! $this->turnstile_ready() ) {
			wp_send_json_error( [ 'message' => __( 'Indisponível por aqui. Use a página de login do site.', 'ml-gallery-pro' ) ], 403 );
		}
		if ( ! $this->within_limit( $what . '-ip', $this->visitor(), self::TRIES_IP ) ) {
			wp_send_json_error( [ 'message' => $this->wait_text() ], 429 );
		}
		if ( ! check_ajax_referer( self::CODE, 'code', false ) ) {
			wp_send_json_error( [ 'message' => $this->msg_text( 'expired' ) ], 403 );
		}
		if ( ! $this->turnstile_ok() ) {
			wp_send_json_error( [ 'message' => $this->msg_text( 'ts' ) ], 403 );
		}
	}

	/**
	 * Código de segurança das janelas públicas, pedido na hora do envio: a página pode estar guardada em cache.
	 *
	 * @return void
	 */
	public function ajax_code(): void {
		nocache_headers();
		wp_send_json_success( [ 'code' => wp_create_nonce( self::CODE ) ] );
	}

	/**
	 * Endereço do visitante para o limite. Em IPv6 uma casa tem milhões de endereços, então vale a rede (/64).
	 *
	 * @return string
	 */
	private function visitor(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$ip = (string) apply_filters( 'mlgp_faces_client_ip', $ip );
		return false !== strpos( $ip, ':' ) && filter_var( $ip, FILTER_VALIDATE_IP ) ? bin2hex( substr( (string) inet_pton( $ip ), 0, 8 ) ) : $ip;
	}

	private function wait_text(): string {
		return __( 'Muitas tentativas seguidas. Espere 15 minutos e tente de novo.', 'ml-gallery-pro' );
	}

	/**
	 * Entrar pela janela da busca: só contas de visitante. Quem trabalha no site usa a página de administração.
	 *
	 * @param mixed $user Usuário ou erro.
	 * @return mixed
	 */
	public function visitors_only( $user ) {
		if ( $user instanceof \WP_User ) {
			foreach ( [ 'edit_posts', 'upload_files', 'list_users', 'manage_options' ] as $cap ) {
				if ( $user->has_cap( $cap ) ) {
					return new \WP_Error( 'mlgp_login', $this->bad_login_text() );
				}
			}
		}
		return $user;
	}

	private function bad_login_text(): string {
		return __( 'Usuário ou senha incorretos.', 'ml-gallery-pro' );
	}

	/**
	 * @return void
	 */
	public function ajax_login(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$login = isset( $_POST['log'] ) && is_string( $_POST['log'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['log'] ) ) ) : '';
		$pass  = isset( $_POST['pwd'] ) && is_string( $_POST['pwd'] ) ? wp_unslash( $_POST['pwd'] ) : '';
		if ( '' === $login || '' === $pass ) {
			wp_send_json_error( [ 'message' => __( 'Informe usuário e senha.', 'ml-gallery-pro' ) ] );
		}
		$this->guard_public( 'login' );
		$account = $this->account_key( $login );
		if ( ! $this->within_limit( 'login', $account, self::TRIES_ACCOUNT ) ) {
			wp_send_json_error( [ 'message' => $this->wait_text() ], 429 );
		}
		add_filter( 'authenticate', [ $this, 'visitors_only' ], PHP_INT_MAX );
		$u = wp_signon( [ 'user_login' => $login, 'user_password' => $pass, 'remember' => ! empty( $_POST['rememberme'] ) ], is_ssl() );
		remove_filter( 'authenticate', [ $this, 'visitors_only' ], PHP_INT_MAX );
		// phpcs:enable
		if ( is_wp_error( $u ) ) {
			// Conta por ativar só recebe a orientação depois de a senha conferir (block_pending).
			wp_send_json_error( [ 'message' => 'mlgp_pending' === $u->get_error_code() ? $this->err_text( $u ) : $this->bad_login_text() ] );
		}
		global $wpdb;
		$wpdb->delete( $wpdb->options, [ 'option_name' => $this->limit_name( 'login', $account ) ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( [ 'message' => 'ok' ] );
	}

	/**
	 * Cadastro: reaproveita o registro nativo (registration_errors, user_register, e-mail de senha).
	 *
	 * @return void
	 */
	public function ajax_register(): void {
		if ( ! get_option( 'users_can_register' ) || ! $this->turnstile_ready() ) {
			wp_send_json_error( [ 'message' => __( 'Cadastro indisponível no momento.', 'ml-gallery-pro' ) ] );
		}
		$this->trim_register_fields();
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		$login = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ), true ) : '';
		$mail  = isset( $_POST['user_email'] ) && is_string( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		// phpcs:enable
		$pass = isset( $_POST['mlgp_pass'] ) && is_string( $_POST['mlgp_pass'] ) ? wp_unslash( $_POST['mlgp_pass'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		if ( strlen( $pass ) < 8 ) {
			wp_send_json_error( [ 'message' => __( 'A senha precisa ter pelo menos 8 caracteres.', 'ml-gallery-pro' ) ] );
		}
		// 0.35.10: senha escolhida no cadastro, sem e-mail de confirmacao (o SMTP do host recusa envios).
		add_filter( 'wp_send_new_user_notification_to_user', '__return_false' );
		$r = register_new_user( $login, $mail );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( [ 'message' => $this->err_text( $r ) ] );
		}
		$uid = (int) $r;
		wp_set_password( $pass, $uid );
		delete_user_meta( $uid, 'mlgp_pending' );
		update_user_meta( $uid, 'mlgp_activated', time() );
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true );
		wp_send_json_success(
			[
				'message' => __( 'Cadastro feito! Você já está dentro.', 'ml-gallery-pro' ),
				'reload'  => true,
			]
		);
	}

	/**
	 * @return void
	 */
	public function ajax_lost(): void {
		$login = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $login ) {
			wp_send_json_error( [ 'message' => __( 'Informe seu usuário ou e-mail.', 'ml-gallery-pro' ) ] );
		}
		$this->guard_public( 'lost' );
		if ( $this->within_limit( 'lost', $this->account_key( $login ), 3 ) ) {
			retrieve_password( $login );
		}
		// Mesma resposta exista ou nao a conta (nao revela cadastros).
		wp_send_json_success( [ 'message' => __( 'Se existir uma conta com esses dados, enviamos o link para criar uma nova senha. Olhe também o spam.', 'ml-gallery-pro' ) ] );
	}

	/**
	 * Area do assinante (abaixo da busca).
	 *
	 * @return string
	 */
	public function area(): string {
		if ( ! $this->is_member() ) {
			return '';
		}
		$u     = wp_get_current_user();
		$id    = $u->ID;
		$back  = $this->current_url();
		$blk   = get_user_meta( $id, 'mlgp_blocked', true );
		$blk   = is_array( $blk ) ? $blk : [];
		$code  = (string) get_user_meta( $id, 'mlgp_block_code', true );
		$comms = '1' === (string) get_user_meta( $id, 'mlgp_comms', true );
		$note  = isset( $_GET['mlgp_m'] ) ? $this->msg_text( sanitize_key( wp_unslash( $_GET['mlgp_m'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		?>
		<div class="mlgp-fs mlgp-mb mlgp-mb--area" id="mlgp-conta" data-mllbp-ignore="1">
			<div class="mlgp-mb__box">
				<p class="mlgp-mb__beta" role="note"><strong><?php esc_html_e( 'Recurso experimental', 'ml-gallery-pro' ); ?></strong> · <?php esc_html_e( 'ainda em testes.', 'ml-gallery-pro' ); ?></p>
				<h4><?php echo esc_html( sprintf( /* translators: %s name */ __( 'Minha área · %s', 'ml-gallery-pro' ), $u->display_name ) ); ?></h4>
				<?php if ( '' !== $note ) : ?><p class="mlgp-mb__note" role="status"><?php echo esc_html( $note ); ?></p><?php endif; ?>
				<?php if ( $blk ) : ?>
					<p><?php echo esc_html( sprintf( /* translators: %d photos */ _n( '%d foto sua está bloqueada na busca por rosto.', '%d fotos suas estão bloqueadas na busca por rosto.', count( $blk ), 'ml-gallery-pro' ), count( $blk ) ) ); ?></p>
					<?php if ( '' !== $code ) : ?><p><?php esc_html_e( 'Seu código de bloqueio:', 'ml-gallery-pro' ); ?> <strong class="mlgp-fs__code"><?php echo esc_html( $code ); ?></strong></p><?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="mlgp_member_unblock">
						<input type="hidden" name="mlgp_back" value="<?php echo esc_url( $back ); ?>">
						<?php wp_nonce_field( 'mlgp_member_unb', 'mlgp_nonce' ); ?>
						<button type="submit" class="mlgp-fs__btn mlgp-mb__btn"><?php esc_html_e( 'Desbloquear minhas fotos', 'ml-gallery-pro' ); ?></button>
					</form>
				<?php else : ?>
					<p><?php esc_html_e( 'Você não bloqueou nenhuma foto. Se quiser sumir da busca por rosto, faça a busca e use "Bloquear minhas fotos".', 'ml-gallery-pro' ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mlgp-mb__form">
					<input type="hidden" name="action" value="mlgp_member_prefs">
					<input type="hidden" name="mlgp_back" value="<?php echo esc_url( $back ); ?>">
					<?php wp_nonce_field( 'mlgp_member_pref', 'mlgp_nonce' ); ?>
					<label class="mlgp-mb__chk"><input type="checkbox" name="comms" value="1" <?php checked( $comms ); ?>><span><?php /* translators: %s: nome do site */ echo esc_html( sprintf( __( 'Receber mensagens de aniversário e convites de %s por e-mail.', 'ml-gallery-pro' ), get_bloginfo( 'name' ) ) ); ?></span></label>
					<button type="submit" class="mlgp-fs__btn mlgp-mb__btn"><?php esc_html_e( 'Salvar', 'ml-gallery-pro' ); ?></button>
				</form>
				<p class="mlgp-mb__small"><a href="<?php echo esc_url( $this->logout_url( $back ) ); ?>"><?php esc_html_e( 'Sair', 'ml-gallery-pro' ); ?></a> · <?php esc_html_e( 'Para excluir seus dados, peça pela página de contato do site.', 'ml-gallery-pro' ); ?></p>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Acoes                                                              */
	/* ------------------------------------------------------------------ */

	private function turnstile_ok(): bool {
		$s   = $this->settings();
		$tok = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $tok || ! $this->turnstile_ready() ) {
			return false;
		}
		$r = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			[
				'timeout' => 10,
				'body'    => [
					'secret'   => (string) $s['ts_secret'],
					'response' => $tok,
					'remoteip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				],
			]
		);
		if ( is_wp_error( $r ) ) {
			return false;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return is_array( $j ) && ! empty( $j['success'] );
	}

	/**
	 * Carrega o script do Turnstile na tela de cadastro do WordPress.
	 *
	 * @return void
	 */
	public function login_assets(): void {
		// 0.35.7: visual premium em toda a tela nativa (login, cadastro, senha). Folha propria, escopo body.login.
		wp_enqueue_style( 'mlgp-faces-login', MLGP_URL . 'assets/css/faces-login.css', [ 'login' ], MLGP_VERSION );
		// 0.35.22: textos da tela (so aqui dentro, nunca no resto do site).
		add_filter( 'the_privacy_policy_link', [ $this, 'login_privacy_link' ] );
		add_filter( 'gettext', [ $this, 'login_missing_translation' ], 10, 2 );
		$logo = '';
		$id   = (int) get_theme_mod( 'custom_logo' );
		if ( $id ) {
			$logo = (string) wp_get_attachment_image_url( $id, 'medium' );
		}
		if ( '' === $logo ) {
			$logo = (string) get_site_icon_url( 256 );
		}
		if ( '' !== $logo ) {
			// Logo do proprio site no lugar do logo do WordPress.
			wp_add_inline_style( 'mlgp-faces-login', 'body.login #login h1 a{font-size:0;line-height:0;min-height:148px;background:url("' . esc_url( $logo ) . '") center/contain no-repeat!important;width:100%!important}' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_REQUEST['action'] ) && 'register' === $_REQUEST['action'] && $this->turnstile_ready() ) {
			wp_enqueue_script( 'mlgp-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, [ 'strategy' => 'defer' ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/**
	 * Titulo da pagina de privacidade escrito todo em maiusculas aparece igual aos outros links da tela.
	 *
	 * @param string $link HTML do link.
	 * @return string
	 */
	public function login_privacy_link( $link ) {
		return (string) preg_replace_callback(
			'/>([^<]+)<\/a>/u',
			static function ( array $m ): string {
				$t = $m[1];
				if ( ! function_exists( 'mb_strtoupper' ) || false === strpos( $t, ' ' ) || mb_strtoupper( $t, 'UTF-8' ) !== $t ) {
					return $m[0];
				}
				return '>' . mb_substr( $t, 0, 1, 'UTF-8' ) . mb_strtolower( mb_substr( $t, 1, null, 'UTF-8' ), 'UTF-8' ) . '</a>';
			},
			(string) $link
		);
	}

	/**
	 * Ajuda do "Lembrar-me" que o WordPress ainda nao traduziu. Se a traducao oficial chegar, ela vale.
	 *
	 * @param string $translation Texto traduzido.
	 * @param string $text        Texto original.
	 * @return string
	 */
	public function login_missing_translation( $translation, $text ) {
		if ( $translation === $text && 0 === strpos( (string) $text, 'Selecting "Remember Me" increases the length' ) && 0 === strpos( determine_locale(), 'pt_' ) ) {
			return 'Com "Lembrar-me" marcado, você fica conectado por mais tempo neste dispositivo. Para sua segurança, use só em dispositivos pessoais.';
		}
		return $translation;
	}
	/**
	 * Logo da tela de login aponta para o site e mostra o nome dele (em vez de "Powered by WordPress").
	 *
	 * @return string
	 */
	public function login_header_url(): string {
		return home_url( '/' );
	}

	/**
	 * @return string
	 */
	public function login_header_text(): string {
		return get_bloginfo( 'name' );
	}

	/**
	 * Campos extras dentro do formulario de cadastro nativo do WordPress.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		$s    = $this->settings();
		$back = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$v    = static function ( $k ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? esc_attr( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		};
		?>
		<input type="hidden" name="mlgp_back" value="<?php echo esc_url( $back ); ?>">
		<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Site<input type="text" name="mlgp_hp" tabindex="-1" autocomplete="off"></label></p>
		<p>
			<label for="mlgp_name"><?php esc_html_e( 'Nome completo', 'ml-gallery-pro' ); ?></label>
			<input type="text" name="mlgp_name" id="mlgp_name" class="input" value="<?php echo $v( 'mlgp_name' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" autocomplete="name" required>
		</p>
		<p>
			<label for="mlgp_birth"><?php esc_html_e( 'Data de nascimento', 'ml-gallery-pro' ); ?></label>
			<input type="date" name="mlgp_birth" id="mlgp_birth" class="input" value="<?php echo $v( 'mlgp_birth' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" autocomplete="bday" required>
		</p>
		<p><label class="mlgp-chk"><input type="checkbox" name="mlgp_terms" value="1" required><?php esc_html_e( 'Concordo com o uso dos meus dados para a busca por rosto e a gestão do meu cadastro. Minha selfie é usada só para comparar rostos e apagada logo depois (dado biométrico, LGPD).', 'ml-gallery-pro' ); ?></label></p>
		<p><label class="mlgp-chk"><input type="checkbox" name="mlgp_comms" value="1"><?php /* translators: %s: nome do site */ echo esc_html( sprintf( __( 'Quero receber mensagens de aniversário e convites de %s por e-mail (opcional).', 'ml-gallery-pro' ), get_bloginfo( 'name' ) ) ); ?></label></p>
		<p><label class="mlgp-chk"><input type="checkbox" name="mlgp_guardian" value="1"><?php esc_html_e( 'Tenho menos de 18 anos e meu responsável autoriza este cadastro.', 'ml-gallery-pro' ); ?></label></p>
		<div class="mlgp-lg__mail" role="note">
			<span><strong><?php esc_html_e( 'Você não cria a senha agora.', 'ml-gallery-pro' ); ?></strong><?php esc_html_e( 'Depois de enviar, mandamos um e-mail com um link para você criar sua senha e ativar a conta. Se não chegar, olhe também o spam.', 'ml-gallery-pro' ); ?></span>
		</div>
		<?php if ( $this->turnstile_ready() ) : ?>
			<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( (string) $s['ts_site'] ); ?>" data-language="pt-br" data-size="flexible" style="margin:0 0 16px"></div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Teclado do celular costuma deixar espaco no fim do nome de usuario/e-mail; o core compara o valor
	 * cru com a versao sanitizada (validate_username) e recusa com 'caracteres nao permitidos'.
	 * Remove espacos e caracteres invisiveis nas pontas antes do core validar.
	 *
	 * @return void
	 */
	public function trim_register_fields(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		foreach ( [ 'user_login', 'user_email' ] as $k ) {
			if ( isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ) {
				$_POST[ $k ] = addslashes( trim( preg_replace( '/^[\s\x{200B}-\x{200D}\x{FEFF}\x{00A0}]+|[\s\x{200B}-\x{200D}\x{FEFF}\x{00A0}]+$/u', '', stripslashes( $_POST[ $k ] ) ) ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Valida os campos extras e o Turnstile no registro nativo.
	 *
	 * @param \WP_Error $errors Erros.
	 * @return \WP_Error
	 */
	public function register_validate( $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST['mlgp_hp'] ) ) {
			$errors->add( 'mlgp_bot', __( '<strong>Erro:</strong> não foi possível concluir o cadastro.', 'ml-gallery-pro' ) );
			return $errors;
		}
		if ( ! $this->turnstile_ready() ) {
			$errors->add( 'mlgp_off', __( '<strong>Erro:</strong> cadastro indisponível no momento.', 'ml-gallery-pro' ) );
			return $errors;
		}
		if ( ! $this->turnstile_ok() ) {
			$errors->remove( 'email_exists' );
			$errors->remove( 'username_exists' );
			$errors->add( 'mlgp_ts', __( '<strong>Erro:</strong> não foi possível confirmar que você não é um robô. Tente de novo.', 'ml-gallery-pro' ) );
		}
		$name = isset( $_POST['mlgp_name'] ) && is_string( $_POST['mlgp_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['mlgp_name'] ) ) ) : '';
		if ( mb_strlen( $name ) < 3 || mb_strlen( $name ) > 100 ) {
			$errors->add( 'mlgp_name', __( '<strong>Erro:</strong> informe seu nome completo.', 'ml-gallery-pro' ) );
		}
		$birth = sanitize_text_field( wp_unslash( $_POST['mlgp_birth'] ?? '' ) );
		$dt    = \DateTime::createFromFormat( '!Y-m-d', $birth );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $birth || $dt > new \DateTime( 'today' ) || (int) $dt->format( 'Y' ) < 1900 ) {
			$errors->add( 'mlgp_birth', __( '<strong>Erro:</strong> informe uma data de nascimento válida.', 'ml-gallery-pro' ) );
		} elseif ( (int) $dt->diff( new \DateTime( 'today' ) )->y < 18 && empty( $_POST['mlgp_guardian'] ) ) {
			$errors->add( 'mlgp_guardian', __( '<strong>Erro:</strong> menores de 18 anos precisam da autorização do responsável (marque a caixa).', 'ml-gallery-pro' ) );
		}
		if ( empty( $_POST['mlgp_terms'] ) ) {
			$errors->add( 'mlgp_terms', __( '<strong>Erro:</strong> aceite o termo de uso dos dados para se cadastrar.', 'ml-gallery-pro' ) );
		}
		// phpcs:enable
		return $errors;
	}

	/**
	 * Grava os dados do cadastro (usuario ja criado pelo WordPress, com e-mail de senha nativo).
	 * A conta fica pendente ate a pessoa definir a senha pelo link do e-mail (prova do e-mail).
	 *
	 * @param int $uid Usuario.
	 * @return void
	 */
	public function register_save( $uid ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['mlgp_birth'] ) || empty( $_POST['mlgp_terms'] ) ) {
			return; // usuario criado por outro caminho (admin, etc.).
		}
		$uid   = (int) $uid;
		$name  = trim( sanitize_text_field( wp_unslash( $_POST['mlgp_name'] ?? '' ) ) );
		$birth = sanitize_text_field( wp_unslash( $_POST['mlgp_birth'] ?? '' ) );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$dt    = \DateTime::createFromFormat( '!Y-m-d', $birth );
		$age   = $dt ? (int) $dt->diff( new \DateTime( 'today' ) )->y : 99;
		$back  = isset( $_POST['mlgp_back'] ) ? esc_url_raw( wp_unslash( $_POST['mlgp_back'] ) ) : '';
		wp_update_user( [ 'ID' => $uid, 'display_name' => $name, 'first_name' => $name, 'nickname' => $name, 'role' => 'subscriber' ] );
		update_user_meta( $uid, 'mlgp_birth', $birth );
		update_user_meta( $uid, 'mlgp_pending', '1' );
		update_user_meta( $uid, 'mlgp_terms', [ 'v' => self::TERMS, 't' => time(), 'ip' => hash( 'sha256', $ip . wp_salt() ), 'guardian' => $age < 18 ? 1 : 0 ] );
		update_user_meta( $uid, 'mlgp_comms', ! empty( $_POST['mlgp_comms'] ) ? '1' : '0' );
		update_user_meta( $uid, 'mlgp_comms_t', time() );
		update_user_meta( $uid, 'mlgp_return', wp_validate_redirect( $back, home_url( '/' ) ) );
		update_user_meta( $uid, 'show_admin_bar_front', 'false' );
		// phpcs:enable
	}

	/**
	 * Senha definida pelo link do e-mail: conta ativada.
	 *
	 * @param \WP_User $user Usuario.
	 * @return void
	 */
	public function activated( $user ): void {
		if ( $user instanceof \WP_User && '1' === (string) get_user_meta( $user->ID, 'mlgp_pending', true ) ) {
			delete_user_meta( $user->ID, 'mlgp_pending' );
			update_user_meta( $user->ID, 'mlgp_activated', time() );
		}
	}

	/**
	 * "Sair" da área do assinante, sem passar pela página de login do site.
	 *
	 * @param string $back Destino.
	 * @return string
	 */
	private function logout_url( string $back ): string {
		return wp_nonce_url( add_query_arg( [ 'action' => 'mlgp_member_logout', 'back' => rawurlencode( $back ) ], admin_url( 'admin-post.php' ) ), 'mlgp_member_logout' );
	}

	/**
	 * Encerra a sessão e volta para a página da busca.
	 *
	 * @return void
	 */
	public function handle_logout(): void {
		check_admin_referer( 'mlgp_member_logout' );
		$back = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : '';
		wp_logout();
		wp_safe_redirect( wp_validate_redirect( $back, home_url( '/' ) ) );
		exit;
	}

	/**
	 * "Sair" clicado com a sessão já encerrada (outra aba): só volta para a página.
	 *
	 * @return void
	 */
	public function handle_logged_out(): void {
		$back = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( wp_validate_redirect( $back, home_url( '/' ) ) );
		exit;
	}

	/**
	 * Links dos e-mails nativos do WP (definir senha) passam pela URL de login personalizada.
	 *
	 * @param array              $mail E-mail.
	 * @param \WP_User|null|mixed $user Destinatário.
	 * @return array
	 */
	public function mail_links( $mail, $user = null ) {
		if ( is_array( $mail ) && isset( $mail['message'] ) ) {
			$mail['message'] = $this->fix_login_links( (string) $mail['message'], $user );
		}
		return $mail;
	}

	/**
	 * Mesmo ajuste para o e-mail de redefinicao de senha.
	 *
	 * @param string             $msg   Mensagem.
	 * @param string             $key   Chave.
	 * @param string             $login Usuário.
	 * @param \WP_User|null|mixed $user  Destinatário.
	 * @return string
	 */
	public function mail_text( $msg, $key = '', $login = '', $user = null ) {
		return $this->fix_login_links( (string) $msg, $user );
	}

	private function fix_login_links( string $text, $user = null ): string {
		$base = $this->login_base();
		if ( $base === $this->native_login_url() ) {
			return $text;
		}
		// Quem não trabalha no site não recebe o endereço reservado: o link normal de nova senha já é aceito.
		if ( $this->reset_link_is_open() && ! ( $user instanceof \WP_User && user_can( $user, 'edit_posts' ) ) ) {
			$home = home_url( '/' );
			// Só o endereço inteiro: um endereço curto como "wp" não pode cortar "wp-login.php".
			return (string) preg_replace_callback( '~' . preg_quote( $base, '~' ) . '(?![\w/-])~i', static function () use ( $home ) {
				return $home;
			}, $text );
		}
		return str_replace( [ network_site_url( 'wp-login.php', 'login' ), site_url( 'wp-login.php', 'login' ) ], $base, $text );
	}

	/**
	 * O ML Login Secury 2.4.0 ou mais novo deixa o link de nova senha abrir sem o endereço reservado.
	 * Nas versões antigas o link normal dá 403, então o e-mail continua como antes.
	 */
	private function reset_link_is_open(): bool {
		return function_exists( 'mls_core_is_harmless_login_action' );
	}

	/**
	 * Telas do wp-login.php que o ML Login Secury deixa abrir sem passar pelo endereço reservado.
	 *
	 * @return string Ação, ou vazio.
	 */
	private function open_screen(): string {
		$action = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return did_action( 'login_init' ) && in_array( $action, [ 'rp', 'resetpass', 'logout', 'postpass' ], true ) ? $action : '';
	}

	/**
	 * Quem provou ter a chave e trabalha no site continua com o link de entrada depois de trocar a senha.
	 *
	 * @param \WP_User $user Usuário.
	 * @return void
	 */
	public function remember_staff_reset( $user ): void {
		$this->staff_proved = $user instanceof \WP_User && user_can( $user, 'edit_posts' );
	}

	/**
	 * Depois de sair, o WordPress já não sabe quem era: guarda se era da equipe.
	 *
	 * @param int $uid Usuário que saiu.
	 * @return void
	 */
	public function remember_staff_logout( $uid ): void {
		$this->staff_proved = user_can( (int) $uid, 'edit_posts' );
	}

	/**
	 * Link de nova senha vencido: o WordPress mandaria para uma tela que o endereço reservado bloqueia.
	 *
	 * @return void
	 */
	public function explain_dead_reset_link(): void {
		// Quem veio pelo endereço reservado (cookie do ML Login Secury) segue com a tela normal do WordPress.
		if ( isset( $_COOKIE['mls_cx'] ) || ! $this->reset_link_is_open() || $this->login_base() === $this->native_login_url() ) {
			return;
		}
		$key   = '';
		$login = '';
		$jar   = 'wp-resetpass-' . COOKIEHASH;
		if ( isset( $_GET['key'], $_GET['login'] ) && is_string( $_GET['key'] ) && is_string( $_GET['login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$key   = wp_unslash( $_GET['key'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$login = wp_unslash( $_GET['login'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_COOKIE[ $jar ] ) && is_string( $_COOKIE[ $jar ] ) && strpos( $_COOKIE[ $jar ], ':' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			list( $login, $key ) = explode( ':', wp_unslash( $_COOKIE[ $jar ] ), 2 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( '' !== $key && ! is_wp_error( check_password_reset_key( $key, $login ) ) ) {
			return;
		}
		wp_die(
			esc_html__( 'Este link não vale mais. Volte ao site e peça um novo em "Esqueci minha senha".', 'ml-gallery-pro' ) . '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Voltar ao site', 'ml-gallery-pro' ) . '</a></p>',
			esc_html__( 'Link vencido', 'ml-gallery-pro' ),
			[ 'response' => 200 ]
		);
	}

	/**
	 * Depois de cadastrar volta para a pagina da busca com o aviso de confirmar o e-mail.
	 *
	 * @param string $url Destino.
	 * @return string
	 */
	public function registration_redirect( $url ) {
		$back = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$back = wp_validate_redirect( $back, '' );
		return '' !== $back ? add_query_arg( 'mlgp_m', 'ok', $back ) . '#mlgp-conta' : $url;
	}

	/**
	 * Links "Fazer login" do wp-login.php passam pela URL de login personalizada.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function login_url_filter( $url ) {
		$base = $this->login_base();
		if ( $base === $this->native_login_url() ) {
			return $url;
		}
		// Nas telas abertas a qualquer um o visitante não recebe o endereço reservado.
		$screen = $this->reset_link_is_open() ? $this->open_screen() : '';
		if ( '' !== $screen && ! $this->staff_proved && ! current_user_can( 'edit_posts' ) ) {
			// Na saída o ML Login Secury troca o endereço normal pela página inicial.
			return 'logout' === $screen ? $url : home_url( '/' );
		}
		if ( ! $this->may_show_login_address() ) {
			return $url;
		}
		$pos = strpos( (string) $url, '?' );
		return false === $pos ? $base : $base . substr( $url, $pos );
	}

	/**
	 * Conta excluida: remove os bloqueios dela da lista global.
	 *
	 * @param int $uid Usuario.
	 * @return void
	 */
	public function user_deleted( $uid ): void {
		$blk = get_user_meta( (int) $uid, 'mlgp_blocked', true );
		if ( is_array( $blk ) && $blk ) {
			$cur = (array) get_option( Faces::BLOCK_OPT, [] );
			foreach ( array_keys( $blk ) as $ref ) {
				unset( $cur[ (string) $ref ] );
			}
			update_option( Faces::BLOCK_OPT, $cur, false );
		}
	}

	/**
	 * Assinante entra e volta para a pagina da busca (nao para o wp-admin).
	 *
	 * @param string $to   Destino.
	 * @param string $req  Pedido.
	 * @param mixed  $user Usuario.
	 * @return string
	 */
	public function login_redirect( $to, $req, $user ) {
		if ( $user instanceof \WP_User && ! user_can( $user, 'edit_posts' ) && '' !== (string) get_user_meta( $user->ID, 'mlgp_birth', true ) ) {
			$ret = (string) get_user_meta( $user->ID, 'mlgp_return', true );
			$ok  = '' !== $req && false === strpos( (string) $req, 'wp-admin' );
			return $ok ? $req : ( '' !== $ret ? $ret : home_url( '/' ) );
		}
		return $to;
	}

	/**
	 * Link de cancelamento de mensagens de aniversario.
	 *
	 * @return void
	 */
	public function handle_links(): void {
		if ( ! empty( $_GET['mlgp_unsub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$parts = explode( '.', sanitize_text_field( wp_unslash( $_GET['mlgp_unsub'] ) ), 2 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$uid   = (int) $parts[0];
			if ( $uid && hash_equals( $this->unsub_token( $uid ), (string) ( $parts[1] ?? '' ) ) ) {
				update_user_meta( $uid, 'mlgp_comms', '0' );
				update_user_meta( $uid, 'mlgp_comms_t', time() );
				$this->go( home_url( '/' ), 'unsub' );
			}
		}
	}

	private function unsub_token( int $uid ): string {
		return substr( hash_hmac( 'sha256', 'unsub|' . $uid, wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * Desbloqueio pelo proprio assinante.
	 *
	 * @return void
	 */
	public function handle_unblock(): void {
		$back = $this->back_url();
		if ( ! $this->is_member() || ! isset( $_POST['mlgp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mlgp_nonce'] ) ), 'mlgp_member_unb' ) ) {
			$this->go( $back, 'expired' );
		}
		$id  = get_current_user_id();
		$blk = get_user_meta( $id, 'mlgp_blocked', true );
		$blk = is_array( $blk ) ? $blk : [];
		$cur = (array) get_option( Faces::BLOCK_OPT, [] );
		$mine = array_map( 'strval', array_keys( $blk ) );
		$keep = [];
		foreach ( get_users( [ 'meta_key' => 'mlgp_blocked', 'fields' => 'ID', 'exclude' => [ $id ], 'number' => 5000 ] ) as $other ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$ob = get_user_meta( (int) $other, 'mlgp_blocked', true );
			if ( is_array( $ob ) ) {
				$keep = array_merge( $keep, array_map( 'strval', array_keys( $ob ) ) );
			}
		}
		foreach ( $mine as $ref ) {
			if ( ! in_array( $ref, $keep, true ) ) {
				unset( $cur[ $ref ] );
			}
		}
		update_option( Faces::BLOCK_OPT, $cur, false );
		delete_user_meta( $id, 'mlgp_blocked' );
		update_user_meta( $id, 'mlgp_unblock_at', time() );
		$this->go( $back, 'unb' );
	}

	/**
	 * Preferencias (aceite de comunicacao).
	 *
	 * @return void
	 */
	public function handle_prefs(): void {
		$back = $this->back_url();
		if ( ! $this->is_member() || ! isset( $_POST['mlgp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mlgp_nonce'] ) ), 'mlgp_member_pref' ) ) {
			$this->go( $back, 'expired' );
		}
		$id = get_current_user_id();
		update_user_meta( $id, 'mlgp_comms', ! empty( $_POST['comms'] ) ? '1' : '0' );
		update_user_meta( $id, 'mlgp_comms_t', time() );
		$this->go( $back, 'prefs' );
	}

	/* ------------------------------------------------------------------ */
	/* Perfil nativo do WordPress                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Data valida (Y-m-d, nao futura, >= 1900) ou string vazia.
	 *
	 * @param string $birth Data.
	 * @return bool
	 */
	private function birth_valid( string $birth ): bool {
		$dt = \DateTime::createFromFormat( '!Y-m-d', $birth );
		return $dt && $dt->format( 'Y-m-d' ) === $birth && $dt <= new \DateTime( 'today' ) && (int) $dt->format( 'Y' ) >= 1900;
	}

	/**
	 * Secao "Reconhecimento facial" no perfil: nascimento e aceite de comunicacao editaveis;
	 * termo e bloqueio somente leitura.
	 *
	 * @param \WP_User $user Usuario editado.
	 * @return void
	 */
	public function profile_fields( $user ): void {
		if ( ! ( $user instanceof \WP_User ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$id    = (int) $user->ID;
		$own   = get_current_user_id() === $id;
		$birth = (string) get_user_meta( $id, 'mlgp_birth', true );
		$terms = get_user_meta( $id, 'mlgp_terms', true );
		$terms = is_array( $terms ) ? $terms : [];
		$comms = '1' === (string) get_user_meta( $id, 'mlgp_comms', true );
		$blk   = get_user_meta( $id, 'mlgp_blocked', true );
		$blk   = is_array( $blk ) ? $blk : [];
		$code  = (string) get_user_meta( $id, 'mlgp_block_code', true );
		wp_nonce_field( 'mlgp_profile_' . $id, 'mlgp_profile_nonce' );
		?>
		<h2><?php esc_html_e( 'Reconhecimento facial (ML Gallery Pro)', 'ml-gallery-pro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="mlgp_birth"><?php esc_html_e( 'Data de nascimento', 'ml-gallery-pro' ); ?></label></th>
				<td>
					<input type="date" name="mlgp_birth" id="mlgp_birth" value="<?php echo esc_attr( $birth ); ?>" max="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" min="1900-01-01">
					<p class="description"><?php esc_html_e( 'Usada apenas para o e-mail de aniversário (se houver aceite) e para a regra de menores. Não é necessária para a busca por selfie.', 'ml-gallery-pro' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'E-mails de aniversário e convites', 'ml-gallery-pro' ); ?></th>
				<td>
					<?php if ( $own ) : ?>
						<label><input type="checkbox" name="mlgp_comms" value="1" <?php checked( $comms ); ?>> <?php esc_html_e( 'Aceito receber o e-mail de aniversário e o convite de 1 semana antes.', 'ml-gallery-pro' ); ?></label>
					<?php else : ?>
						<?php echo $comms ? esc_html__( 'Aceitou receber.', 'ml-gallery-pro' ) : esc_html__( 'Não aceitou receber.', 'ml-gallery-pro' ); ?>
						<p class="description"><?php esc_html_e( 'O aceite só pode ser alterado pela própria pessoa.', 'ml-gallery-pro' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Termo de uso dos dados', 'ml-gallery-pro' ); ?></th>
				<td>
					<?php
					if ( ! empty( $terms['t'] ) ) {
						echo esc_html( sprintf( /* translators: 1 version 2 date */ __( 'Aceito (versão %1$s) em %2$s.', 'ml-gallery-pro' ), (string) ( $terms['v'] ?? '' ), wp_date( 'd/m/Y H:i', (int) $terms['t'] ) ) );
					} else {
						esc_html_e( 'Sem aceite registrado (administradores pesquisam sem o termo).', 'ml-gallery-pro' );
					}
					?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Fotos bloqueadas', 'ml-gallery-pro' ); ?></th>
				<td>
					<?php
					echo esc_html( (string) count( $blk ) );
					if ( '' !== $code ) {
						echo ' · ' . esc_html__( 'código', 'ml-gallery-pro' ) . ' <code>' . esc_html( $code ) . '</code>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Valida a data enviada no perfil (se vazia, apenas nao altera).
	 *
	 * @param \WP_Error $errors Erros.
	 * @param bool      $update Atualizacao.
	 * @param object    $user   Usuario em edicao.
	 * @return void
	 */
	public function profile_validate( $errors, $update = true, $user = null ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['mlgp_profile_nonce'] ) ) {
			return;
		}
		$birth = isset( $_POST['mlgp_birth'] ) && is_string( $_POST['mlgp_birth'] ) ? sanitize_text_field( wp_unslash( $_POST['mlgp_birth'] ) ) : '';
		// phpcs:enable
		if ( '' !== $birth && ! $this->birth_valid( $birth ) ) {
			$errors->add( 'mlgp_birth', __( '<strong>Erro:</strong> informe uma data de nascimento válida.', 'ml-gallery-pro' ) );
		}
	}

	/**
	 * Salva nascimento (e aceite, so o proprio usuario) vindos do perfil.
	 *
	 * @param int $uid Usuario.
	 * @return void
	 */
	public function profile_save( $uid ): void {
		$uid = (int) $uid;
		if ( ! current_user_can( 'edit_user', $uid ) || ! isset( $_POST['mlgp_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mlgp_profile_nonce'] ) ), 'mlgp_profile_' . $uid ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$birth = isset( $_POST['mlgp_birth'] ) && is_string( $_POST['mlgp_birth'] ) ? sanitize_text_field( wp_unslash( $_POST['mlgp_birth'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $birth ) {
			delete_user_meta( $uid, 'mlgp_birth' );
		} elseif ( $this->birth_valid( $birth ) ) {
			update_user_meta( $uid, 'mlgp_birth', $birth );
		}
		if ( get_current_user_id() === $uid ) {
			$new = ! empty( $_POST['mlgp_comms'] ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $new !== (string) get_user_meta( $uid, 'mlgp_comms', true ) ) {
				update_user_meta( $uid, 'mlgp_comms', $new );
				update_user_meta( $uid, 'mlgp_comms_t', time() );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Aniversarios                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Diario: envia parabens no dia e convite N dias antes, so para quem aceitou.
	 *
	 * @return void
	 */
	public function cron_birthdays(): void {
		// Minimizacao (LGPD): contas nunca ativadas em 3 dias sao apagadas.
		foreach ( get_users( [ 'meta_key' => 'mlgp_pending', 'meta_value' => '1', 'role' => 'subscriber', 'fields' => 'all', 'number' => 200 ] ) as $pu ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			if ( strtotime( $pu->user_registered . ' UTC' ) < time() - 3 * DAY_IN_SECONDS ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $pu->ID );
			}
		}
		$s     = $this->settings();
		$today = new \DateTime( 'today', wp_timezone() );
		$ahead = ( clone $today )->modify( '+' . max( 1, (int) $s['invite_days'] ) . ' days' );
		$year  = $today->format( 'Y' );
		$users = get_users(
			[
				'role'       => 'subscriber',
				'meta_query' => [
					'relation' => 'AND',
					[ 'key' => 'mlgp_comms', 'value' => '1' ],
					[ 'key' => 'mlgp_birth', 'compare' => 'EXISTS' ],
					[ 'key' => 'mlgp_pending', 'compare' => 'NOT EXISTS' ],
				],
				'fields'     => [ 'ID', 'user_email', 'display_name' ],
				'number'     => 2000,
			]
		);
		$sent = 0;
		foreach ( $users as $u ) {
			if ( $sent >= 80 ) {
				break;
			}
			$b = (string) get_user_meta( $u->ID, 'mlgp_birth', true );
			$m = substr( $b, 5, 5 ); // mm-dd.
			if ( '02-29' === $m ) { // ano nao bissexto: comemora em 28/02.
				$m = ( '1' === $today->format( 'L' ) ) ? '02-29' : '02-28';
				$m2 = ( '1' === $ahead->format( 'L' ) ) ? '02-29' : '02-28';
			} else {
				$m2 = $m;
			}
			$type = '';
			if ( $m === $today->format( 'm-d' ) ) {
				$type = 'bday';
			} elseif ( $m2 === $ahead->format( 'm-d' ) ) {
				$type = 'invite';
			}
			if ( '' === $type ) {
				continue;
			}
			$mark = 'mlgp_sent_' . $type . '_' . $year;
			if ( get_user_meta( $u->ID, $mark, true ) ) {
				continue;
			}
			update_user_meta( $u->ID, $mark, time() ); // marca antes: nunca envia duas vezes.
			$first = trim( (string) strtok( (string) $u->display_name, ' ' ) );
			$subj  = str_replace( '{nome}', $first, (string) $s[ 'bday' === $type ? 'bday_subject' : 'invite_subject' ] );
			$body  = str_replace( '{nome}', $first, (string) $s[ 'bday' === $type ? 'bday_body' : 'invite_body' ] );
			$body .= "\n\n--\nNão quer receber estas mensagens? " . add_query_arg( 'mlgp_unsub', $u->ID . '.' . $this->unsub_token( (int) $u->ID ), home_url( '/' ) );
			wp_mail( $u->user_email, $subj, $body );
			++$sent;
		}
	}

	/* ------------------------------------------------------------------ */
	/* Admin                                                              */
	/* ------------------------------------------------------------------ */

	public function register_menu(): void {
		add_submenu_page( 'mlgp-dashboard', __( 'Assinantes', 'ml-gallery-pro' ), __( 'Assinantes', 'ml-gallery-pro' ), 'manage_options', 'mlgp-members', [ $this, 'render_admin' ] );
	}

	public function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sem permissão.', 403 );
		}
		check_admin_referer( 'mlgp_members_save' );
		$old = $this->settings();
		$new = [
			'ts_site'        => sanitize_text_field( wp_unslash( $_POST['ts_site'] ?? '' ) ),
			'ts_secret'      => '' !== trim( (string) ( $_POST['ts_secret'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_POST['ts_secret'] ) ) : (string) $old['ts_secret'],
			'invite_days'    => max( 1, min( 30, (int) ( $_POST['invite_days'] ?? 7 ) ) ),
			'bday_subject'   => sanitize_text_field( wp_unslash( $_POST['bday_subject'] ?? '' ) ),
			'bday_body'      => sanitize_textarea_field( wp_unslash( $_POST['bday_body'] ?? '' ) ),
			'invite_subject' => sanitize_text_field( wp_unslash( $_POST['invite_subject'] ?? '' ) ),
			'invite_body'    => sanitize_textarea_field( wp_unslash( $_POST['invite_body'] ?? '' ) ),
		];
		update_option( self::OPTION, $new, false );
		wp_safe_redirect( admin_url( 'admin.php?page=mlgp-members&saved=1' ) );
		exit;
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	private function rows(): array {
		$users = get_users(
			[
				'role'       => 'subscriber',
				'meta_key'   => 'mlgp_birth', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_compare' => 'EXISTS',
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'number'     => 5000,
			]
		);
		$out = [];
		foreach ( $users as $u ) {
			$t   = get_user_meta( $u->ID, 'mlgp_terms', true );
			$blk = get_user_meta( $u->ID, 'mlgp_blocked', true );
			$f   = static function ( $ts ) {
				return $ts ? wp_date( 'd/m/Y H:i', (int) $ts ) : '';
			};
			$out[] = [
				'Nome'              => (string) $u->display_name,
				'E-mail'            => (string) $u->user_email,
				'Nascimento'        => (string) get_user_meta( $u->ID, 'mlgp_birth', true ),
				'Cadastro'          => $f( strtotime( (string) $u->user_registered ) ),
				'Ativou o e-mail'   => '1' === (string) get_user_meta( $u->ID, 'mlgp_pending', true ) ? 'Não' : 'Sim',
				'Aceite do termo'   => is_array( $t ) ? $f( $t['t'] ?? 0 ) . ' (v' . ( $t['v'] ?? '' ) . ')' : 'Não',
				'Aceita mensagens'  => '1' === (string) get_user_meta( $u->ID, 'mlgp_comms', true ) ? 'Sim' : 'Não',
				'Buscas'            => (string) (int) get_user_meta( $u->ID, 'mlgp_searches', true ),
				'Última busca'      => $f( get_user_meta( $u->ID, 'mlgp_last_search', true ) ),
				'Fotos bloqueadas'  => is_array( $blk ) ? (string) count( $blk ) : '0',
				'Bloqueou em'       => $f( get_user_meta( $u->ID, 'mlgp_block_at', true ) ),
				'Código de bloqueio' => (string) get_user_meta( $u->ID, 'mlgp_block_code', true ),
			];
		}
		return $out;
	}

	public function export_csv(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sem permissão.', 403 );
		}
		check_admin_referer( 'mlgp_members_csv' );
		$rows = $this->rows();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="assinantes-busca-facial.csv"' );
		$o = fopen( 'php://output', 'w' );
		fwrite( $o, "\xEF\xBB\xBF" );
		if ( $rows ) {
			fputcsv( $o, array_keys( $rows[0] ), ';', '"', '' );
			foreach ( $rows as $r ) {
				fputcsv( $o, array_map( static function ( $v ) {
					return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; // evita injecao de formula.
				}, $r ), ';', '"', '' );
			}
		}
		fclose( $o ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = $this->settings();
		$rows = $this->rows();
		?>
		<div class="wrap mlgp-shell mlgp-members">
			<?php \MLGP\Admin\Admin::render_brand( __( 'Assinantes da busca facial', 'ml-gallery-pro' ), __( 'Cadastro de quem usa a busca por selfie, chaves do antirrobô e mensagens de aniversário.', 'ml-gallery-pro' ) ); ?>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?><div class="notice notice-success"><p><?php esc_html_e( 'Salvo.', 'ml-gallery-pro' ); ?></p></div><?php endif; ?>
			<form class="mlgp-panel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mlgp_members_save">
				<?php wp_nonce_field( 'mlgp_members_save' ); ?>
				<h2><?php esc_html_e( 'Cloudflare Turnstile (antispam do cadastro)', 'ml-gallery-pro' ); ?></h2>
				<table class="form-table">
					<tr><th><label for="ts_site"><?php esc_html_e( 'Chave do site', 'ml-gallery-pro' ); ?></label></th><td><input id="ts_site" name="ts_site" type="text" class="regular-text" value="<?php echo esc_attr( (string) $s['ts_site'] ); ?>"></td></tr>
					<tr><th><label for="ts_secret"><?php esc_html_e( 'Chave secreta', 'ml-gallery-pro' ); ?></label></th><td><input id="ts_secret" name="ts_secret" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== (string) $s['ts_secret'] ? esc_attr__( 'já salva (deixe em branco para manter)', 'ml-gallery-pro' ) : ''; ?>"></td></tr>
				</table>
				<h2><?php esc_html_e( 'Mensagens de aniversário (só para quem aceitou receber)', 'ml-gallery-pro' ); ?></h2>
				<p><?php esc_html_e( 'Use {nome} para o primeiro nome. Enviadas por e-mail (WP Mail SMTP, se ativo) uma vez por ano, nas rotinas diárias do WordPress.', 'ml-gallery-pro' ); ?></p>
				<table class="form-table">
					<tr><th><?php esc_html_e( 'Convite: dias antes', 'ml-gallery-pro' ); ?></th><td><input name="invite_days" type="number" min="1" max="30" value="<?php echo esc_attr( (string) (int) $s['invite_days'] ); ?>"></td></tr>
					<tr><th><?php esc_html_e( 'Convite: assunto', 'ml-gallery-pro' ); ?></th><td><input name="invite_subject" type="text" class="large-text" value="<?php echo esc_attr( (string) $s['invite_subject'] ); ?>"></td></tr>
					<tr><th><?php esc_html_e( 'Convite: texto', 'ml-gallery-pro' ); ?></th><td><textarea name="invite_body" rows="5" class="large-text"><?php echo esc_textarea( (string) $s['invite_body'] ); ?></textarea></td></tr>
					<tr><th><?php esc_html_e( 'Parabéns: assunto', 'ml-gallery-pro' ); ?></th><td><input name="bday_subject" type="text" class="large-text" value="<?php echo esc_attr( (string) $s['bday_subject'] ); ?>"></td></tr>
					<tr><th><?php esc_html_e( 'Parabéns: texto', 'ml-gallery-pro' ); ?></th><td><textarea name="bday_body" rows="5" class="large-text"><?php echo esc_textarea( (string) $s['bday_body'] ); ?></textarea></td></tr>
				</table>
				<?php submit_button( __( 'Salvar', 'ml-gallery-pro' ) ); ?>
			</form>
			<div class="mlgp-panel mlgp-members__list">
			<h2><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Assinantes (%d)', 'ml-gallery-pro' ), count( $rows ) ) ); ?></h2>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mlgp_members_csv' ), 'mlgp_members_csv' ) ); ?>"><?php esc_html_e( 'Exportar CSV', 'ml-gallery-pro' ); ?></a></p>
			<?php if ( $rows ) : ?>
				<table class="widefat striped"><thead><tr>
				<?php foreach ( array_keys( $rows[0] ) as $h ) : ?><th><?php echo esc_html( $h ); ?></th><?php endforeach; ?>
				</tr></thead><tbody>
				<?php foreach ( $rows as $r ) : ?><tr><?php foreach ( $r as $v ) : ?><td><?php echo esc_html( $v ); ?></td><?php endforeach; ?></tr><?php endforeach; ?>
				</tbody></table>
			<?php else : ?>
				<p><?php esc_html_e( 'Nenhum assinante ainda.', 'ml-gallery-pro' ); ?></p>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
