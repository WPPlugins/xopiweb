<?php
/**
 * Plugin Name:       Xopiweb – Visibilité IA et SEO
 * Plugin URI:        https://xopiweb.com/
 * Description:       Applies the corrections selected in Xopiweb (robots.txt, llms.txt, title, description, structured data, Open Graph) so that Google and AI assistants can read and understand your website.
 * Version:           1.0.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Xopiweb
 * Author URI:        https://xopiweb.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       xopiweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'XOPIWEB_VERSION', '1.0.0' );
define( 'XOPIWEB_PAGE', 'xopiweb' );
if ( ! defined( 'XOPIWEB_API' ) ) {
	define( 'XOPIWEB_API', 'https://xopiweb.com' );
}

/* ---------------------------------------------------------------------------------------------------------
 * Configuration : lue sur Xopiweb (adresse publique du site), gardée 5 minutes, dernière version conservée
 * en secours si Xopiweb ne répond pas. Aucune donnée du site n'est envoyée à Xopiweb.
 * ------------------------------------------------------------------------------------------------------- */

function xopiweb_cle() {
	$cle = (string) get_option( 'xopiweb_cle', '' );
	return preg_match( '/^xw[A-Za-z0-9_-]{10,40}$/', $cle ) ? $cle : '';
}

function xopiweb_config( $forcer = false ) {
	static $memo = null;
	if ( null !== $memo && ! $forcer ) {
		return $memo;
	}
	$cle = xopiweb_cle();
	if ( ! $cle ) {
		return $memo = array();
	}
	$cache = $forcer ? false : get_transient( 'xopiweb_config' );
	if ( is_array( $cache ) ) {
		return $memo = $cache;
	}
	$reponse = wp_remote_get(
		XOPIWEB_API . '/api/correction?site=' . rawurlencode( $cle ),
		array( 'timeout' => 8, 'headers' => array( 'Accept' => 'application/json' ), 'user-agent' => 'Xopiweb-WordPress/' . XOPIWEB_VERSION )
	);
	$config = null;
	if ( ! is_wp_error( $reponse ) && 200 === (int) wp_remote_retrieve_response_code( $reponse ) ) {
		$json = json_decode( wp_remote_retrieve_body( $reponse ), true );
		if ( is_array( $json ) ) {
			$config = $json;
			update_option( 'xopiweb_config_secours', $config, false );
			xopiweb_creer_brouillons( $config );
			update_option( 'xopiweb_synchro', time(), false );
		}
	}
	if ( null === $config ) {
		$config = get_option( 'xopiweb_config_secours', array() );
		$config = is_array( $config ) ? $config : array();
	}
	set_transient( 'xopiweb_config', $config, 5 * MINUTE_IN_SECONDS );
	return $memo = $config;
}

/* ---------------------------------------------------------------------------------------------------------
 * Contenus rédigés dans Xopiweb : créés en BROUILLON, jamais publiés automatiquement. Vous les relisez,
 * complétez les repères « [À compléter : …] » et les publiez vous-même. Un brouillon supprimé n'est pas recréé.
 * ------------------------------------------------------------------------------------------------------- */

function xopiweb_creer_brouillons( $config ) {
	if ( empty( $config['brouillons'] ) || ! is_array( $config['brouillons'] ) ) {
		return;
	}
	$crees = get_option( 'xopiweb_brouillons', array() );
	$crees = is_array( $crees ) ? $crees : array();
	$auteur = (int) get_option( 'xopiweb_auteur', 0 );
	if ( ! $auteur ) {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$auteur = $admins ? (int) $admins[0] : 0;
	}
	foreach ( $config['brouillons'] as $b ) {
		$id = isset( $b['id'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) $b['id'] ) : '';
		if ( ! $id || isset( $crees[ $id ] ) || empty( $b['titre'] ) || empty( $b['html'] ) ) {
			continue;
		}
		$post = wp_insert_post(
			array(
				'post_title'   => sanitize_text_field( (string) $b['titre'] ),
				'post_content' => wp_kses_post( (string) $b['html'] ),
				'post_excerpt' => sanitize_text_field( isset( $b['extrait'] ) ? (string) $b['extrait'] : '' ),
				'post_status'  => 'draft',
				'post_type'    => 'post',
				'post_author'  => $auteur,
			),
			true
		);
		if ( is_wp_error( $post ) ) {
			continue;
		}
		if ( ! empty( $b['faq'] ) && is_array( $b['faq'] ) ) {
			update_post_meta( $post, '_xopiweb_faq', array_slice( $b['faq'], 0, 8 ) );
		}
		$crees[ $id ] = (int) $post;
	}
	update_option( 'xopiweb_brouillons', $crees, false );
}

// Données structurées FAQ des contenus Xopiweb publiés : mêmes questions et réponses que celles visibles dans la page.
add_action(
	'wp_head',
	function () {
		if ( ! is_singular() ) {
			return;
		}
		$faq = get_post_meta( get_the_ID(), '_xopiweb_faq', true );
		if ( empty( $faq ) || ! is_array( $faq ) ) {
			return;
		}
		$entites = array();
		foreach ( $faq as $x ) {
			if ( ! empty( $x['q'] ) && ! empty( $x['r'] ) ) {
				$entites[] = array( '@type' => 'Question', 'name' => wp_strip_all_tags( (string) $x['q'] ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( (string) $x['r'] ) ) );
			}
		}
		if ( $entites ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entites ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
		}
	},
	5
);

function xopiweb_accueil() {
	$c = xopiweb_config();
	return isset( $c['accueil'] ) && is_array( $c['accueil'] ) ? $c['accueil'] : array();
}

// La page d'accueil analysée par Xopiweb (chemin enregistré), quelle que soit la réglage des permaliens.
function xopiweb_est_accueil() {
	if ( is_admin() ) {
		return false;
	}
	$c      = xopiweb_config();
	$chemin = isset( $c['chemin'] ) ? (string) $c['chemin'] : '/';
	$actuel = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	// Accueil à la racine : on s'en remet à WordPress (avec des permaliens simples, toutes les pages ont le chemin « / »).
	if ( '/' === $chemin || '' === untrailingslashit( $chemin ) ) {
		return is_front_page() || ( is_home() && ! is_paged() );
	}
	return untrailingslashit( $actuel ) === untrailingslashit( $chemin );
}

function xopiweb_extension_seo() {
	return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/* ---------------------------------------------------------------------------------------------------------
 * Fichiers : robots.txt (si WordPress le produit lui-même) et llms.txt
 * ------------------------------------------------------------------------------------------------------- */

add_filter(
	'robots_txt',
	function ( $sortie, $public ) {
		$c = xopiweb_config();
		return ( ! empty( $c['robots'] ) && is_string( $c['robots'] ) ) ? $c['robots'] : $sortie;
	},
	999,
	2
);

add_action(
	'parse_request',
	function () {
		$chemin = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '/llms.txt' !== $chemin ) {
			return;
		}
		$c = xopiweb_config();
		if ( empty( $c['llms'] ) || ! is_string( $c['llms'] ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Xopiweb: 1' );
		echo $c['llms']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fichier texte brut.
		exit;
	},
	0
);

/* ---------------------------------------------------------------------------------------------------------
 * Page d'accueil : titre, description, langue, extraits, balises de l'en-tête, données structurées
 * ------------------------------------------------------------------------------------------------------- */

function xopiweb_titre( $titre ) {
	$a = xopiweb_accueil();
	return ( xopiweb_est_accueil() && ! empty( $a['titre'] ) ) ? $a['titre'] : $titre;
}
add_filter( 'pre_get_document_title', 'xopiweb_titre', 999 );
add_filter( 'wpseo_title', 'xopiweb_titre', 999 );
add_filter( 'rank_math/frontend/title', 'xopiweb_titre', 999 );
add_filter( 'aioseo_title', 'xopiweb_titre', 999 );

function xopiweb_description( $d ) {
	$a = xopiweb_accueil();
	return ( xopiweb_est_accueil() && ! empty( $a['description'] ) ) ? $a['description'] : $d;
}
add_filter( 'wpseo_metadesc', 'xopiweb_description', 999 );
add_filter( 'rank_math/frontend/description', 'xopiweb_description', 999 );
add_filter( 'aioseo_description', 'xopiweb_description', 999 );

add_filter(
	'language_attributes',
	function ( $sortie ) {
		$a = xopiweb_accueil();
		if ( ! xopiweb_est_accueil() || empty( $a['langue'] ) ) {
			return $sortie;
		}
		$langue = preg_replace( '/[^A-Za-z-]/', '', (string) $a['langue'] );
		$sortie = preg_replace( '/\s*lang="[^"]*"/', '', $sortie );
		return trim( $sortie . ' lang="' . esc_attr( $langue ) . '"' );
	},
	999
);

add_filter(
	'wp_robots',
	function ( $robots ) {
		$a = xopiweb_accueil();
		if ( xopiweb_est_accueil() && ! empty( $a['extraits'] ) ) {
			unset( $robots['nosnippet'] );
			$robots['max-snippet'] = '-1';
		}
		return $robots;
	},
	999
);

add_action(
	'wp_head',
	function () {
		$cle = xopiweb_cle();
		if ( ! $cle ) {
			return;
		}
		echo '<meta name="xopiweb-site" content="' . esc_attr( $cle ) . '">' . "\n";
		echo '<meta name="xopiweb-version" content="' . esc_attr( XOPIWEB_VERSION ) . '">' . "\n";
		if ( ! xopiweb_est_accueil() ) {
			return;
		}
		$a   = xopiweb_accueil();
		$seo = xopiweb_extension_seo();
		if ( ! empty( $a['description'] ) && ! $seo ) {
			echo '<meta name="description" content="' . esc_attr( $a['description'] ) . '">' . "\n";
		}
		if ( ! empty( $a['viewport'] ) ) {
			echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
		}
		if ( ! empty( $a['canonique'] ) && ! $seo && ! is_singular() ) {
			echo '<link rel="canonical" href="' . esc_url( $a['canonique'] ) . '">' . "\n";
		}
		if ( ! empty( $a['auteur'] ) ) {
			echo '<meta name="author" content="' . esc_attr( $a['auteur'] ) . '">' . "\n";
		}
		if ( ! empty( $a['og'] ) && is_array( $a['og'] ) ) {
			foreach ( array( 'titre' => 'og:title', 'description' => 'og:description', 'image' => 'og:image' ) as $champ => $propriete ) {
				if ( ! empty( $a['og'][ $champ ] ) ) {
					$valeur = 'image' === $champ ? esc_url( $a['og'][ $champ ] ) : esc_attr( $a['og'][ $champ ] );
					echo '<meta property="' . esc_attr( $propriete ) . '" content="' . $valeur . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé ci-dessus.
				}
			}
		}
		if ( ! empty( $a['jsonld'] ) && is_array( $a['jsonld'] ) ) {
			foreach ( $a['jsonld'] as $bloc ) {
				if ( is_array( $bloc ) ) {
					echo '<script type="application/ld+json">' . wp_json_encode( $bloc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
				}
			}
		}
	},
	1
);

/* ---------------------------------------------------------------------------------------------------------
 * Relecture immédiate demandée par Xopiweb après une correction (au plus une fois toutes les 10 secondes).
 * Le point d'accès ne reçoit aucune donnée : il relit seulement la configuration publique sur Xopiweb.
 * Il est public à dessein : le serveur Xopiweb l'appelle sans identifiant, et il ne peut rien modifier d'autre
 * que relire la configuration validée par le propriétaire du site (les brouillons éventuels restent non publiés).
 * ------------------------------------------------------------------------------------------------------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'xopiweb/v1',
			'/rafraichir',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					if ( ! xopiweb_cle() ) {
						return new WP_REST_Response( array( 'ok' => false, 'raison' => 'cle_absente' ), 200 );
					}
					if ( get_transient( 'xopiweb_rafraichi' ) ) {
						return new WP_REST_Response( array( 'ok' => true, 'attente' => true ), 200 );
					}
					set_transient( 'xopiweb_rafraichi', 1, 10 );
					delete_transient( 'xopiweb_config' );
					$c = xopiweb_config( true );
					return new WP_REST_Response(
						array(
							'ok'         => true,
							'version'    => isset( $c['version'] ) ? $c['version'] : null,
							'extension'  => XOPIWEB_VERSION,
							'robots_reel' => file_exists( ABSPATH . 'robots.txt' ),
							'llms_reel'  => file_exists( ABSPATH . 'llms.txt' ),
						),
						200
					);
				},
			)
		);
	}
);

/* ---------------------------------------------------------------------------------------------------------
 * Réglages : Réglages > Xopiweb
 * ------------------------------------------------------------------------------------------------------- */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Xopiweb', 'Xopiweb', 'manage_options', XOPIWEB_PAGE, 'xopiweb_page_reglages' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $liens ) {
		array_unshift( $liens, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . XOPIWEB_PAGE ) ) . '">' . esc_html__( 'Réglages', 'xopiweb' ) . '</a>' );
		return $liens;
	}
);

function xopiweb_page_reglages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['xopiweb_cle'] ) && check_admin_referer( 'xopiweb_reglages' ) ) {
		$cle = sanitize_text_field( wp_unslash( $_POST['xopiweb_cle'] ) );
		update_option( 'xopiweb_cle', preg_match( '/^xw[A-Za-z0-9_-]{10,40}$/', $cle ) ? $cle : '' );
		delete_transient( 'xopiweb_config' );
		xopiweb_config( true );
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Enregistré. Revenez sur Xopiweb : le branchement est détecté en quelques secondes.', 'xopiweb' ) . '</p></div>';
	}
	$c      = xopiweb_config();
	$a      = xopiweb_accueil();
	$synchro = (int) get_option( 'xopiweb_synchro', 0 );
	$actives = array();
	if ( ! empty( $c['robots'] ) ) {
		$actives[] = 'robots.txt';
	}
	if ( ! empty( $c['llms'] ) ) {
		$actives[] = 'llms.txt';
	}
	foreach ( array( 'titre' => 'titre', 'description' => 'description', 'canonique' => 'adresse canonique', 'langue' => 'langue', 'viewport' => 'affichage mobile', 'og' => 'Open Graph', 'jsonld' => 'données structurées', 'extraits' => 'extraits autorisés', 'auteur' => 'auteur' ) as $k => $nom ) {
		if ( ! empty( $a[ $k ] ) ) {
			$actives[] = $nom;
		}
	}
	?>
	<div class="wrap">
		<h1>Xopiweb</h1>
		<p><?php esc_html_e( 'Cette extension applique sur votre site les corrections que vous choisissez dans Xopiweb, puis Xopiweb relance l\'analyse pour vous montrer le score remonter.', 'xopiweb' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'xopiweb_reglages' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="xopiweb_cle"><?php esc_html_e( 'Clé du site', 'xopiweb' ); ?></label></th>
					<td>
						<input name="xopiweb_cle" id="xopiweb_cle" type="text" class="regular-text code" value="<?php echo esc_attr( xopiweb_cle() ); ?>" placeholder="xw…" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Copiez la clé affichée dans Xopiweb, rubrique « Correction en direct ».', 'xopiweb' ); ?> <a href="<?php echo esc_url( XOPIWEB_API . '/?prestation=correction' ); ?>" target="_blank" rel="noopener">xopiweb.com</a></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Enregistrer', 'xopiweb' ) ); ?>
		</form>
		<h2><?php esc_html_e( 'État', 'xopiweb' ); ?></h2>
		<p>
			<?php
			echo esc_html( xopiweb_cle() ? ( $synchro ? sprintf( /* translators: %s: date */ __( 'Branché. Dernière lecture de la configuration : %s.', 'xopiweb' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $synchro ) ) : __( 'Clé enregistrée, configuration pas encore lue.', 'xopiweb' ) ) : __( 'Pas encore branché.', 'xopiweb' ) );
			?>
		</p>
		<p><?php echo esc_html( $actives ? __( 'Corrections actives : ', 'xopiweb' ) . implode( ', ', $actives ) . '.' : __( 'Aucune correction active.', 'xopiweb' ) ); ?></p>
		<?php if ( file_exists( ABSPATH . 'robots.txt' ) && ! empty( $c['robots'] ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Un fichier robots.txt est présent à la racine du site : il passe avant celui de WordPress. Renommez-le pour que la correction du robots.txt s\'applique.', 'xopiweb' ); ?></p></div>
		<?php endif; ?>
		<?php if ( file_exists( ABSPATH . 'llms.txt' ) && ! empty( $c['llms'] ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Un fichier llms.txt est déjà présent à la racine du site : il reste celui servi aux visiteurs.', 'xopiweb' ); ?></p></div>
		<?php endif; ?>
	</div>
	<?php
}

register_uninstall_hook( __FILE__, 'xopiweb_desinstaller' );
function xopiweb_desinstaller() {
	delete_option( 'xopiweb_cle' );
	delete_option( 'xopiweb_config_secours' );
	delete_option( 'xopiweb_synchro' );
	delete_option( 'xopiweb_brouillons' );
	delete_transient( 'xopiweb_config' );
}
