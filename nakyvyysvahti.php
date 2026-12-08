<?php
/**
 * Plugin Name:       Näkyvyysvahti
 * Plugin URI:        https://nakyvyysvahti.fi
 * Description:       Adds an llms.txt file, schema.org company markup, FAQ markup, meta descriptions, page titles, contact details and AI crawler rules to your site. Edit them here or let the Näkyvyysvahti service keep them up to date.
 * Version:           0.7.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Näkyvyysvahti
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nakyvyysvahti
 *
 * @package Nakyvyysvahti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NAKYVYYSVAHTI_VERSION', '0.7.0' );
define( 'NAKYVYYSVAHTI_KORJAUKSET', 'nakyvyysvahti_korjaukset' );
define( 'NAKYVYYSVAHTI_OPTION', 'nakyvyysvahti_asetukset' );
define( 'NAKYVYYSVAHTI_MAX_LENGTH', 20000 );
define( 'NAKYVYYSVAHTI_KUVAUS_MAX', 300 );
define( 'NAKYVYYSVAHTI_OTSIKKO_MAX', 120 );
define( 'NAKYVYYSVAHTI_SIVUT_MAX', 100 );
// A description shorter than this is too short for search results: one from the theme is replaced.
define( 'NAKYVYYSVAHTI_KUVAUS_MIN', 50 );

/**
 * AI crawlers that the robots.txt rules allow.
 *
 * @return string[]
 */
function nakyvyysvahti_botit() {
	return array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'Google-Extended' );
}

/**
 * Stored settings with defaults.
 *
 * @return array{jsonld:string,llms_txt:string,robots:bool,kuvaus:string,ukk_sivu:int,sivut:array,yhteystiedot:array}
 */
function nakyvyysvahti_asetukset() {
	$oletus = array(
		'jsonld'       => '',
		'llms_txt'     => '',
		'robots'       => false,
		'kuvaus'       => '',
		'ukk_sivu'     => 0,
		'sivut'        => array(),
		// Contact details shown at the bottom of every page: nimi, osoite, puhelin, sahkoposti. Empty = not shown.
		'yhteystiedot' => array(),
	);
	$tallennettu = get_option( NAKYVYYSVAHTI_OPTION, array() );
	return wp_parse_args( is_array( $tallennettu ) ? $tallennettu : array(), $oletus );
}

/**
 * Re-encodes JSON-LD so that nothing but JSON data can reach the page.
 *
 * @param mixed $data Decoded JSON-LD (array) or a JSON string.
 * @return string|null Encoded JSON, empty string for no markup, null when invalid.
 */
function nakyvyysvahti_koodaa_jsonld( $data ) {
	if ( is_string( $data ) ) {
		$data = trim( $data );
		if ( '' === $data ) {
			return '';
		}
		// Accept markup pasted with its script tags.
		$data = preg_replace( '#^<script[^>]*>|</script>$#i', '', $data );
		$data = json_decode( trim( $data ), true );
	}
	if ( ! is_array( $data ) ) {
		return null;
	}
	if ( array() === $data ) {
		return '';
	}
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( false === $json || strlen( $json ) > NAKYVYYSVAHTI_MAX_LENGTH ) {
		return null;
	}
	return $json;
}

/**
 * Cleans the front page description: one line of plain text, at most NAKYVYYSVAHTI_KUVAUS_MAX characters.
 *
 * @param string $teksti Raw text.
 * @return string
 */
function nakyvyysvahti_puhdista_kuvaus( $teksti ) {
	$teksti = sanitize_text_field( $teksti );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $teksti, 0, NAKYVYYSVAHTI_KUVAUS_MAX );
	}
	return substr( $teksti, 0, NAKYVYYSVAHTI_KUVAUS_MAX );
}

/**
 * Returns the ID if it belongs to a page, otherwise 0.
 *
 * @param mixed $id Page ID.
 * @return int
 */
function nakyvyysvahti_sivun_id( $id ) {
	$id = absint( $id );
	return ( $id > 0 && 'page' === get_post_type( $id ) ) ? $id : 0;
}

/**
 * Cleans a page title.
 *
 * @param string $teksti Raw text.
 * @return string
 */
function nakyvyysvahti_puhdista_otsikko( $teksti ) {
	$teksti = sanitize_text_field( $teksti );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $teksti, 0, NAKYVYYSVAHTI_OTSIKKO_MAX );
	}
	return substr( $teksti, 0, NAKYVYYSVAHTI_OTSIKKO_MAX );
}

/**
 * Validates page-specific titles and descriptions: { "page ID": { "otsikko": "...", "kuvaus": "..." } }.
 * Entries whose ID is not a page are dropped.
 *
 * @param mixed $syote Raw value.
 * @return array<int,array{otsikko:string,kuvaus:string}>|null Null when the value is not an object of such entries.
 */
function nakyvyysvahti_puhdista_sivut( $syote ) {
	if ( ! is_array( $syote ) || count( $syote ) > NAKYVYYSVAHTI_SIVUT_MAX ) {
		return null;
	}
	$pituus = function ( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	};
	$tulos  = array();
	foreach ( $syote as $id => $arvot ) {
		if ( ! is_array( $arvot ) ) {
			return null;
		}
		$otsikko = isset( $arvot['otsikko'] ) ? $arvot['otsikko'] : '';
		$kuvaus  = isset( $arvot['kuvaus'] ) ? $arvot['kuvaus'] : '';
		if ( ! is_string( $otsikko ) || ! is_string( $kuvaus ) || $pituus( $otsikko ) > NAKYVYYSVAHTI_OTSIKKO_MAX || $pituus( $kuvaus ) > NAKYVYYSVAHTI_KUVAUS_MAX ) {
			return null;
		}
		$sivu = nakyvyysvahti_sivun_id( $id );
		if ( 0 === $sivu ) {
			continue;
		}
		$rivi = array(
			'otsikko' => nakyvyysvahti_puhdista_otsikko( $otsikko ),
			'kuvaus'  => nakyvyysvahti_puhdista_kuvaus( $kuvaus ),
		);
		if ( '' !== $rivi['otsikko'] || '' !== $rivi['kuvaus'] ) {
			$tulos[ $sivu ] = $rivi;
		}
	}
	return $tulos;
}

/**
 * Validates contact details: { "nimi", "osoite", "puhelin", "sahkoposti" }, each plain text. An empty object removes them.
 *
 * @param mixed $syote Raw value.
 * @return array<string,string>|null Null when the value is not such an object.
 */
function nakyvyysvahti_puhdista_yhteystiedot( $syote ) {
	if ( ! is_array( $syote ) ) {
		return null;
	}
	$tulos = array();
	foreach ( array( 'nimi', 'osoite', 'puhelin', 'sahkoposti' ) as $avain ) {
		$arvo = isset( $syote[ $avain ] ) ? $syote[ $avain ] : '';
		if ( ! is_string( $arvo ) || strlen( $arvo ) > 400 ) {
			return null;
		}
		$arvo = 'sahkoposti' === $avain ? sanitize_email( $arvo ) : sanitize_text_field( $arvo );
		if ( '' !== $arvo ) {
			$tulos[ $avain ] = $arvo;
		}
	}
	// A name alone is not contact details.
	if ( ! isset( $tulos['osoite'] ) && ! isset( $tulos['puhelin'] ) && ! isset( $tulos['sahkoposti'] ) ) {
		return array();
	}
	return $tulos;
}

/**
 * Tells whether an SEO plugin that manages titles and descriptions is active. Its settings always win.
 *
 * @return bool
 */
function nakyvyysvahti_seo_lisaosa() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
}

/**
 * Title and description set for the page being viewed, if any.
 *
 * @return array{otsikko:string,kuvaus:string}|null
 */
function nakyvyysvahti_tama_sivu() {
	$a = nakyvyysvahti_asetukset();
	if ( ! is_array( $a['sivut'] ) || array() === $a['sivut'] ) {
		return null;
	}
	foreach ( $a['sivut'] as $id => $rivi ) {
		if ( is_array( $rivi ) && is_page( (int) $id ) ) {
			return $rivi;
		}
	}
	return null;
}

/**
 * Question and answer pairs from page content. A question is a heading that ends with a question mark,
 * and its answer is the text up to the next heading. In a details block the summary is the question.
 *
 * @param string $sisalto Page content.
 * @return array<int,array{kysymys:string,vastaus:string}>
 */
function nakyvyysvahti_ukk_parit( $sisalto ) {
	$parit  = array();
	$teksti = function ( $html ) {
		// A space before each block element keeps the words of two paragraphs apart once the tags are removed.
		$html   = preg_replace( '#<(?=/?(?:p|div|li|ul|ol|br|h[1-6]|details|summary|blockquote|table|tr|td|th|figure)\b)#i', ' <', (string) $html );
		$siisti = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $siisti ) );
	};
	$lisaa  = function ( $kysymys, $vastaus ) use ( &$parit, $teksti ) {
		$kysymys = $teksti( $kysymys );
		$vastaus = $teksti( $vastaus );
		if ( '?' !== substr( $kysymys, -1 ) || '' === $vastaus || count( $parit ) >= 50 ) {
			return false;
		}
		$parit[] = array(
			'kysymys' => $kysymys,
			'vastaus' => $vastaus,
		);
		return true;
	};

	// A details block that holds a question is taken out, so that it does not end up in the answer of a heading above it.
	$sisalto = preg_replace_callback(
		'#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#is',
		function ( $osuma ) use ( $lisaa ) {
			return $lisaa( $osuma[1], $osuma[2] ) ? '' : $osuma[0];
		},
		strip_shortcodes( (string) $sisalto )
	);
	$osat    = is_string( $sisalto ) ? preg_split( '#(<h[1-6][^>]*>.*?</h[1-6]>)#is', $sisalto, -1, PREG_SPLIT_DELIM_CAPTURE ) : false;
	if ( ! is_array( $osat ) ) {
		return $parit;
	}
	// Headings are at the odd indexes, and the text after each heading follows it.
	$maara = count( $osat );
	for ( $i = 1; $i < $maara; $i += 2 ) {
		$lisaa( $osat[ $i ], isset( $osat[ $i + 1 ] ) ? $osat[ $i + 1 ] : '' );
	}
	return $parit;
}

/**
 * Sanitizes the settings array. Runs for the settings page and for every update_option call.
 *
 * @param mixed $syote Raw value.
 * @return array
 */
function nakyvyysvahti_puhdista( $syote ) {
	$nykyinen = nakyvyysvahti_asetukset();
	if ( ! is_array( $syote ) ) {
		return $nykyinen;
	}
	$tulos = array(
		'jsonld'       => $nykyinen['jsonld'],
		'llms_txt'     => '',
		'robots'       => ! empty( $syote['robots'] ),
		'kuvaus'       => '',
		'ukk_sivu'     => isset( $syote['ukk_sivu'] ) ? nakyvyysvahti_sivun_id( $syote['ukk_sivu'] ) : 0,
		// Page titles and descriptions are not edited on the settings page. They are kept, unless removed one by one.
		'sivut'        => $nykyinen['sivut'],
		// Contact details are kept, unless removed with their checkbox.
		'yhteystiedot' => $nykyinen['yhteystiedot'],
	);

	if ( isset( $syote['yhteystiedot'] ) ) {
		$yhteys = nakyvyysvahti_puhdista_yhteystiedot( $syote['yhteystiedot'] );
		if ( null !== $yhteys ) {
			$tulos['yhteystiedot'] = $yhteys;
		}
	}
	if ( ! empty( $syote['yhteystiedot_poista'] ) ) {
		$tulos['yhteystiedot'] = array();
	}

	// A direct update_option call with the whole array (as the REST endpoint does) keeps its validated pages.
	if ( isset( $syote['sivut'] ) ) {
		$sivut = nakyvyysvahti_puhdista_sivut( $syote['sivut'] );
		if ( null !== $sivut ) {
			$tulos['sivut'] = $sivut;
		}
	}

	if ( isset( $syote['sivut_poista'] ) && is_array( $syote['sivut_poista'] ) && is_array( $tulos['sivut'] ) ) {
		foreach ( $syote['sivut_poista'] as $id ) {
			unset( $tulos['sivut'][ absint( $id ) ] );
		}
	}

	if ( isset( $syote['kuvaus'] ) && is_string( $syote['kuvaus'] ) ) {
		$tulos['kuvaus'] = nakyvyysvahti_puhdista_kuvaus( $syote['kuvaus'] );
	}

	if ( isset( $syote['jsonld'] ) ) {
		$json = nakyvyysvahti_koodaa_jsonld( $syote['jsonld'] );
		if ( null === $json ) {
			add_settings_error(
				NAKYVYYSVAHTI_OPTION,
				'nakyvyysvahti_jsonld',
				__( 'The company markup was not saved: it is not valid JSON or it is longer than 20,000 characters.', 'nakyvyysvahti' )
			);
		} else {
			$tulos['jsonld'] = $json;
		}
	}

	if ( isset( $syote['llms_txt'] ) && is_string( $syote['llms_txt'] ) ) {
		$tulos['llms_txt'] = substr( sanitize_textarea_field( $syote['llms_txt'] ), 0, NAKYVYYSVAHTI_MAX_LENGTH );
	}

	return $tulos;
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'nakyvyysvahti',
			NAKYVYYSVAHTI_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'nakyvyysvahti_puhdista',
				'show_in_rest'      => false,
			)
		);
	}
);

/* REST API. Only administrators (manage_options) may read or change the settings. */

/**
 * Permission check for the REST routes.
 *
 * @return bool
 */
function nakyvyysvahti_oikeus() {
	return current_user_can( 'manage_options' );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'nakyvyysvahti/v1',
			'/asetukset',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => 'nakyvyysvahti_rest_lue',
					'permission_callback' => 'nakyvyysvahti_oikeus',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => 'nakyvyysvahti_rest_tallenna',
					'permission_callback' => 'nakyvyysvahti_oikeus',
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => 'nakyvyysvahti_rest_poista',
					'permission_callback' => 'nakyvyysvahti_oikeus',
				),
			)
		);
		register_rest_route(
			'nakyvyysvahti/v1',
			'/korjaa',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'nakyvyysvahti_rest_korjaa',
				'permission_callback' => 'nakyvyysvahti_oikeus',
			)
		);
	}
);

/**
 * What is currently installed, without the content itself.
 *
 * @return array
 */
function nakyvyysvahti_tila() {
	$a = nakyvyysvahti_asetukset();
	return array(
		'versio'                  => NAKYVYYSVAHTI_VERSION,
		'jsonld'                  => '' !== $a['jsonld'],
		'llms_txt'                => '' !== $a['llms_txt'],
		'robots'                  => (bool) $a['robots'],
		'kuvaus'                  => '' !== $a['kuvaus'],
		'ukk_sivu'                => (int) $a['ukk_sivu'],
		'sivut'                   => is_array( $a['sivut'] ) ? count( $a['sivut'] ) : 0,
		'seo_lisaosa'             => nakyvyysvahti_seo_lisaosa(),
		'yhteystiedot'            => is_array( $a['yhteystiedot'] ) && array() !== $a['yhteystiedot'],
		// With plain permalinks WordPress does not handle /llms.txt or /robots.txt.
		'kestolinkit'             => '' !== (string) get_option( 'permalink_structure' ),
		// A robots.txt file on the server is served instead of the one WordPress generates, so the crawler rules do not show.
		'robots_tiedosto'         => file_exists( ABSPATH . 'robots.txt' ),
		// 0.7.0: fixes the site owner approves in the service. See nakyvyysvahti_rest_korjaa().
		'kestolinkit_mahdollinen' => nakyvyysvahti_kestolinkit_mahdollinen(),
		'robots_kirjoitettava'    => nakyvyysvahti_robots_kirjoitettava(),
		'robots_korjattu'         => nakyvyysvahti_robots_korjattu(),
		'hakukoneet'              => (bool) nakyvyysvahti_korjaukset()['hakukoneet'],
	);
}

/*
 * 0.7.0: three site settings the owner can let the Näkyvyysvahti service change, one at a time and only after
 * approving each in the service. Every change is checked and can be undone.
 *  - kestolinkit: plain permalinks (?page_id=1) are switched to Post name, so /llms.txt, /robots.txt and the sitemap work.
 *  - robots_tiedosto: a robots.txt file on the server gets the AI crawler rules. The old content is kept for undo.
 *  - hakukoneet: Googlebot and Bingbot are allowed even if something else blocks them.
 */

/**
 * State of the approved fixes.
 *
 * @return array{hakukoneet:bool,kestolinkit_ennen:?string,robots_varmuus:?string}
 */
function nakyvyysvahti_korjaukset() {
	$tallennettu = get_option( NAKYVYYSVAHTI_KORJAUKSET, array() );
	return wp_parse_args(
		is_array( $tallennettu ) ? $tallennettu : array(),
		array(
			'hakukoneet'        => false,
			'kestolinkit_ennen' => null,
			'robots_varmuus'    => null,
		)
	);
}

/**
 * Search engine crawlers that the hakukoneet fix allows.
 *
 * @return string[]
 */
function nakyvyysvahti_hakukoneet() {
	return array( 'Googlebot', 'Bingbot' );
}

/**
 * Loads the admin helpers that permalink and .htaccess functions need outside wp-admin, such as in a REST request.
 */
function nakyvyysvahti_lataa_hallinta() {
	if ( ! function_exists( 'got_url_rewrite' ) && file_exists( ABSPATH . 'wp-admin/includes/misc.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}
	if ( ! function_exists( 'get_home_path' ) && file_exists( ABSPATH . 'wp-admin/includes/file.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
}

/**
 * Whether the server can serve pretty permalinks, as WordPress itself judges it on the Permalinks screen.
 *
 * @return bool
 */
function nakyvyysvahti_kestolinkit_mahdollinen() {
	nakyvyysvahti_lataa_hallinta();
	return function_exists( 'got_url_rewrite' ) ? (bool) got_url_rewrite() : false;
}

/**
 * Whether a robots.txt file on the server exists and can be changed.
 *
 * @return bool
 */
function nakyvyysvahti_robots_kirjoitettava() {
	$polku = ABSPATH . 'robots.txt';
	return file_exists( $polku ) && wp_is_writable( $polku );
}

/**
 * Whether the robots.txt file on the server has this plugin's rules.
 *
 * @return bool
 */
function nakyvyysvahti_robots_korjattu() {
	$polku = ABSPATH . 'robots.txt';
	return file_exists( $polku ) && false !== strpos( (string) file_get_contents( $polku ), '# Näkyvyysvahti: AI search crawlers' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
}

/**
 * Crawler rules this plugin adds to robots.txt: AI crawlers, and search engines when that fix is on.
 *
 * @return string
 */
function nakyvyysvahti_bottisaannot() {
	$botit = nakyvyysvahti_botit();
	if ( nakyvyysvahti_korjaukset()['hakukoneet'] ) {
		$botit = array_merge( $botit, nakyvyysvahti_hakukoneet() );
	}
	$lisays = "\n# Näkyvyysvahti: AI search crawlers\n";
	foreach ( $botit as $botti ) {
		$lisays .= "User-agent: {$botti}\nAllow: /\nDisallow: /wp-admin/\n\n";
	}
	return $lisays . "# Näkyvyysvahti: end\n";
}

/**
 * Writes the robots.txt file on the server: the saved original plus this plugin's rules.
 *
 * @param string $alkuperainen Content before this plugin changed the file.
 * @return bool
 */
function nakyvyysvahti_kirjoita_robots( $alkuperainen ) {
	return false !== file_put_contents( ABSPATH . 'robots.txt', rtrim( (string) $alkuperainen ) . "\n" . nakyvyysvahti_bottisaannot() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the site owner approved this change; the old content is kept for undo.
}

/**
 * Whether a page of the site answers at its permalink. Used to check that pretty permalinks work before keeping them.
 *
 * @return bool
 */
function nakyvyysvahti_sivu_vastaa() {
	$sivut   = get_posts(
		array(
			'post_type'   => array( 'page', 'post' ),
			'post_status' => 'publish',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$osoite  = $sivut ? get_permalink( $sivut[0] ) : home_url( '/llms.txt' );
	$vastaus = wp_remote_get(
		add_query_arg( 'nakyvyysvahti', time(), $osoite ),
		array(
			'timeout'     => 10,
			'redirection' => 2,
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // Loopback request to the site itself, as in WordPress Site Health.
		)
	);
	return ! is_wp_error( $vastaus ) && 200 === (int) wp_remote_retrieve_response_code( $vastaus );
}

/**
 * Sets the permalink structure and writes the rewrite rules (.htaccess on Apache when it is writable).
 *
 * @param string $rakenne Permalink structure, '' for plain.
 */
function nakyvyysvahti_aseta_kestolinkit( $rakenne ) {
	global $wp_rewrite;
	nakyvyysvahti_lataa_hallinta();
	$wp_rewrite->set_permalink_structure( $rakenne );
	flush_rewrite_rules( true );
}

/**
 * POST /nakyvyysvahti/v1/korjaa
 *
 * @param WP_REST_Request $pyynto Request with toiminto (kestolinkit, robots_tiedosto or hakukoneet) and peru (true to undo).
 * @return WP_REST_Response|WP_Error
 */
function nakyvyysvahti_rest_korjaa( WP_REST_Request $pyynto ) {
	$params   = $pyynto->get_json_params();
	$toiminto = is_array( $params ) && isset( $params['toiminto'] ) ? (string) $params['toiminto'] : '';
	$peru     = is_array( $params ) && ! empty( $params['peru'] );
	$k        = nakyvyysvahti_korjaukset();
	$virhe    = function ( $koodi, $viesti ) {
		return new WP_Error( $koodi, $viesti, array( 'status' => 409 ) );
	};

	if ( 'kestolinkit' === $toiminto ) {
		if ( $peru ) {
			if ( null !== $k['kestolinkit_ennen'] ) {
				nakyvyysvahti_aseta_kestolinkit( $k['kestolinkit_ennen'] );
				$k['kestolinkit_ennen'] = null;
			}
		} elseif ( '' === (string) get_option( 'permalink_structure' ) ) {
			if ( ! nakyvyysvahti_kestolinkit_mahdollinen() ) {
				return $virhe( 'nakyvyysvahti_ei_tuettu', __( 'The server does not support pretty permalinks.', 'nakyvyysvahti' ) );
			}
			nakyvyysvahti_aseta_kestolinkit( '/%postname%/' );
			// Kept only when pages still open. Otherwise the old setting comes back at once.
			if ( ! nakyvyysvahti_sivu_vastaa() ) {
				nakyvyysvahti_aseta_kestolinkit( '' );
				return $virhe( 'nakyvyysvahti_ei_toimi', __( 'Pages did not open with pretty permalinks, so the old setting was restored.', 'nakyvyysvahti' ) );
			}
			$k['kestolinkit_ennen'] = '';
		}
	} elseif ( 'hakukoneet' === $toiminto ) {
		$k['hakukoneet'] = ! $peru;
		update_option( NAKYVYYSVAHTI_KORJAUKSET, $k, false );
		if ( null !== $k['robots_varmuus'] && ! nakyvyysvahti_kirjoita_robots( $k['robots_varmuus'] ) ) {
			return $virhe( 'nakyvyysvahti_ei_kirjoitettava', __( 'The robots.txt file could not be changed.', 'nakyvyysvahti' ) );
		}
	} elseif ( 'robots_tiedosto' === $toiminto ) {
		$polku = ABSPATH . 'robots.txt';
		if ( $peru ) {
			if ( null !== $k['robots_varmuus'] ) {
				if ( ! nakyvyysvahti_robots_kirjoitettava() || false === file_put_contents( $polku, $k['robots_varmuus'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- restores the owner's own file.
					return $virhe( 'nakyvyysvahti_ei_kirjoitettava', __( 'The robots.txt file could not be restored.', 'nakyvyysvahti' ) );
				}
				$k['robots_varmuus'] = null;
			}
		} elseif ( null === $k['robots_varmuus'] ) {
			if ( ! nakyvyysvahti_robots_kirjoitettava() ) {
				return $virhe( 'nakyvyysvahti_ei_kirjoitettava', __( 'There is no robots.txt file on the server, or it cannot be changed.', 'nakyvyysvahti' ) );
			}
			$alkuperainen = (string) file_get_contents( $polku ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			if ( ! nakyvyysvahti_kirjoita_robots( $alkuperainen ) ) {
				return $virhe( 'nakyvyysvahti_ei_kirjoitettava', __( 'The robots.txt file could not be changed.', 'nakyvyysvahti' ) );
			}
			$k['robots_varmuus'] = $alkuperainen;
		}
	} else {
		return new WP_Error( 'nakyvyysvahti_toiminto', __( 'toiminto must be kestolinkit, robots_tiedosto or hakukoneet.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
	}
	update_option( NAKYVYYSVAHTI_KORJAUKSET, $k, false );
	nakyvyysvahti_tyhjenna_valimuisti();
	return rest_ensure_response( nakyvyysvahti_tila() );
}

/**
 * Empties the page cache of common caching plugins, so visitors and crawlers see the new markup at once
 * instead of an old cached copy of the page.
 */
function nakyvyysvahti_tyhjenna_valimuisti() {
	do_action( 'litespeed_purge_all' );
	do_action( 'breeze_clear_all_cache' );
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache();
	}
}

add_action( 'add_option_' . NAKYVYYSVAHTI_OPTION, 'nakyvyysvahti_tyhjenna_valimuisti' );
add_action( 'update_option_' . NAKYVYYSVAHTI_OPTION, 'nakyvyysvahti_tyhjenna_valimuisti' );

/**
 * GET /nakyvyysvahti/v1/asetukset
 *
 * @return WP_REST_Response
 */
function nakyvyysvahti_rest_lue() {
	return rest_ensure_response( nakyvyysvahti_tila() );
}

/**
 * POST /nakyvyysvahti/v1/asetukset
 *
 * @param WP_REST_Request $pyynto Request with any of jsonld (object), llms_txt (string), robots (bool), kuvaus (string), ukk_sivu (page ID, 0 for none), sivut (object of page ID => otsikko, kuvaus; replaces all), yhteystiedot (object of nimi, osoite, puhelin, sahkoposti; empty object removes).
 * @return WP_REST_Response|WP_Error
 */
function nakyvyysvahti_rest_tallenna( WP_REST_Request $pyynto ) {
	$a      = nakyvyysvahti_asetukset();
	$params = $pyynto->get_json_params();
	if ( ! is_array( $params ) ) {
		return new WP_Error( 'nakyvyysvahti_virheellinen', __( 'The request body must be a JSON object.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
	}

	if ( array_key_exists( 'jsonld', $params ) ) {
		$json = is_array( $params['jsonld'] ) ? nakyvyysvahti_koodaa_jsonld( $params['jsonld'] ) : null;
		if ( null === $json ) {
			return new WP_Error( 'nakyvyysvahti_jsonld', __( 'jsonld must be a JSON object of at most 20,000 characters.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['jsonld'] = $json;
	}

	if ( array_key_exists( 'llms_txt', $params ) ) {
		if ( ! is_string( $params['llms_txt'] ) || strlen( $params['llms_txt'] ) > NAKYVYYSVAHTI_MAX_LENGTH ) {
			return new WP_Error( 'nakyvyysvahti_llms', __( 'llms_txt must be text of at most 20,000 characters.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['llms_txt'] = sanitize_textarea_field( $params['llms_txt'] );
	}

	if ( array_key_exists( 'robots', $params ) ) {
		$a['robots'] = (bool) $params['robots'];
	}

	if ( array_key_exists( 'kuvaus', $params ) ) {
		$pituus = ! is_string( $params['kuvaus'] ) ? -1 : ( function_exists( 'mb_strlen' ) ? mb_strlen( $params['kuvaus'] ) : strlen( $params['kuvaus'] ) );
		if ( $pituus < 0 || $pituus > NAKYVYYSVAHTI_KUVAUS_MAX ) {
			return new WP_Error( 'nakyvyysvahti_kuvaus', __( 'kuvaus must be text of at most 300 characters.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['kuvaus'] = nakyvyysvahti_puhdista_kuvaus( $params['kuvaus'] );
	}

	if ( array_key_exists( 'sivut', $params ) ) {
		$sivut = nakyvyysvahti_puhdista_sivut( $params['sivut'] );
		if ( null === $sivut ) {
			return new WP_Error( 'nakyvyysvahti_sivut', __( 'sivut must be an object of page IDs with otsikko (at most 120 characters) and kuvaus (at most 300 characters).', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['sivut'] = $sivut;
	}

	if ( array_key_exists( 'yhteystiedot', $params ) ) {
		$yhteys = nakyvyysvahti_puhdista_yhteystiedot( $params['yhteystiedot'] );
		if ( null === $yhteys ) {
			return new WP_Error( 'nakyvyysvahti_yhteystiedot', __( 'yhteystiedot must be an object with nimi, osoite, puhelin and sahkoposti as text.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['yhteystiedot'] = $yhteys;
	}

	if ( array_key_exists( 'ukk_sivu', $params ) ) {
		$id = $params['ukk_sivu'];
		if ( ! is_int( $id ) || $id < 0 || ( $id > 0 && 0 === nakyvyysvahti_sivun_id( $id ) ) ) {
			return new WP_Error( 'nakyvyysvahti_ukk', __( 'ukk_sivu must be the ID of a page, or 0.', 'nakyvyysvahti' ), array( 'status' => 400 ) );
		}
		$a['ukk_sivu'] = $id;
	}

	update_option( NAKYVYYSVAHTI_OPTION, $a, false );
	return rest_ensure_response( nakyvyysvahti_tila() );
}

/**
 * DELETE /nakyvyysvahti/v1/asetukset
 *
 * @return WP_REST_Response
 */
function nakyvyysvahti_rest_poista() {
	delete_option( NAKYVYYSVAHTI_OPTION );
	return rest_ensure_response( nakyvyysvahti_tila() );
}

/* Company schema.org markup in the head of the front page. */

add_action(
	'wp_head',
	function () {
		if ( ! is_front_page() && ! is_home() ) {
			return;
		}
		$a    = nakyvyysvahti_asetukset();
		$data = '' === $a['jsonld'] ? null : json_decode( $a['jsonld'], true );
		if ( ! is_array( $data ) ) {
			return;
		}
		// Encoded again on output with JSON_HEX_TAG, so the content cannot close the script tag.
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	},
	5
);

/*
 * Meta description on the front page and FAQ markup on the FAQ page. WordPress itself adds neither.
 * To avoid a second copy next to one from a theme or an SEO plugin, the head is collected first and
 * each tag is added only when the head does not have it yet.
 */

/**
 * Tells whether a piece of head markup already has a meta description.
 *
 * @param string $head Markup printed inside the head element.
 * @return bool
 */
function nakyvyysvahti_on_kuvaus( $head ) {
	return 1 === preg_match( '/<meta\b[^>]*\bname\s*=\s*(["\']?)description\1[\s\/>]/i', (string) $head );
}

/**
 * Replaces a meta description that is too short to be useful (under NAKYVYYSVAHTI_KUVAUS_MIN characters)
 * with this plugin's longer one. Only when exactly one description tag is found. SEO plugins are never overridden.
 *
 * @param string $head   Markup printed inside the head element.
 * @param string $kuvaus This plugin's description.
 * @return string|null The changed head, or null when nothing is replaced.
 */
function nakyvyysvahti_korvaa_lyhyt_kuvaus( $head, $kuvaus ) {
	$pituus = function ( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	};
	if ( nakyvyysvahti_seo_lisaosa() || $pituus( $kuvaus ) < NAKYVYYSVAHTI_KUVAUS_MIN ) {
		return null;
	}
	$maara = preg_match_all( '/<meta\b[^>]*\bname\s*=\s*(["\']?)description\1[\s\/>][^>]*>/i', (string) $head, $osumat );
	if ( 1 !== $maara ) {
		return null;
	}
	$tagi    = $osumat[0][0];
	$sisalto = preg_match( '/\bcontent\s*=\s*(["\'])(.*?)\1/is', $tagi, $c ) ? trim( html_entity_decode( $c[2], ENT_QUOTES, 'UTF-8' ) ) : '';
	if ( $pituus( $sisalto ) >= NAKYVYYSVAHTI_KUVAUS_MIN ) {
		return null;
	}
	$uusi = '<meta name="description" content="' . esc_attr( $kuvaus ) . '" />';
	return str_replace( $tagi, $uusi, (string) $head );
}

/**
 * What this plugin would add to the head of the current page.
 *
 * @return array{kuvaus:string,ukk:array}
 */
function nakyvyysvahti_head_lisaykset() {
	$a      = nakyvyysvahti_asetukset();
	$kuvaus = is_front_page() ? $a['kuvaus'] : '';
	if ( '' === $kuvaus && ! nakyvyysvahti_seo_lisaosa() ) {
		$sivu   = nakyvyysvahti_tama_sivu();
		$kuvaus = $sivu ? $sivu['kuvaus'] : '';
	}
	$ukk = array();
	$id  = (int) $a['ukk_sivu'];
	if ( $id > 0 && is_page( $id ) ) {
		$sivu = get_post( $id );
		$ukk  = $sivu ? nakyvyysvahti_ukk_parit( $sivu->post_content ) : array();
		// One question is not a FAQ.
		if ( count( $ukk ) < 2 ) {
			$ukk = array();
		}
	}
	return array(
		'kuvaus' => $kuvaus,
		'ukk'    => $ukk,
	);
}

add_action(
	'wp_head',
	function () {
		global $nakyvyysvahti_head;
		$nakyvyysvahti_head = null;
		$lisaykset          = nakyvyysvahti_head_lisaykset();
		if ( '' === $lisaykset['kuvaus'] && array() === $lisaykset['ukk'] ) {
			return;
		}
		$lisaykset['taso']  = ob_get_level();
		$nakyvyysvahti_head = $lisaykset;
		ob_start();
	},
	PHP_INT_MIN
);

add_action(
	'wp_head',
	function () {
		global $nakyvyysvahti_head;
		if ( ! is_array( $nakyvyysvahti_head ) ) {
			return;
		}
		$lisaykset          = $nakyvyysvahti_head;
		$nakyvyysvahti_head = null;
		// Something else opened a buffer inside the head and left it open. Leave the output alone.
		if ( ob_get_level() !== $lisaykset['taso'] + 1 ) {
			return;
		}
		$head     = (string) ob_get_contents();
		$korvattu = '' !== $lisaykset['kuvaus'] ? nakyvyysvahti_korvaa_lyhyt_kuvaus( $head, $lisaykset['kuvaus'] ) : null;
		if ( null === $korvattu ) {
			ob_end_flush();
		} else {
			// A too short description from the theme was replaced. The rest of the head is printed unchanged.
			ob_end_clean();
			echo $korvattu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup printed by wp_head, only the description tag is replaced with an escaped one.
		}
		if ( null === $korvattu && '' !== $lisaykset['kuvaus'] && ! nakyvyysvahti_on_kuvaus( $head ) ) {
			echo '<meta name="description" content="' . esc_attr( $lisaykset['kuvaus'] ) . '" />' . "\n";
		}
		if ( array() !== $lisaykset['ukk'] && false === stripos( (string) $head, 'FAQPage' ) ) {
			$kysymykset = array();
			foreach ( $lisaykset['ukk'] as $pari ) {
				$kysymykset[] = array(
					'@type'          => 'Question',
					'name'           => $pari['kysymys'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $pari['vastaus'],
					),
				);
			}
			$data = array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $kysymykset,
			);
			// JSON_HEX_TAG keeps the content from closing the script tag.
			echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
		}
	},
	PHP_INT_MAX
);

/* Page title in the browser tab and search results, for pages that have one set. An SEO plugin's title always wins. */

add_filter(
	'document_title_parts',
	function ( $osat ) {
		if ( nakyvyysvahti_seo_lisaosa() || ! is_array( $osat ) ) {
			return $osat;
		}
		$sivu = nakyvyysvahti_tama_sivu();
		if ( $sivu && '' !== $sivu['otsikko'] ) {
			$osat['title'] = $sivu['otsikko'];
		}
		return $osat;
	},
	20
);

/* Contact details at the bottom of every page, after the customer approved them in the service or saved them here. */

/**
 * Contact details as HTML: name, address, phone and email on their own lines. Phone and email are links.
 *
 * @param array<string,string> $y Contact details.
 * @return string Empty when there is nothing to show.
 */
function nakyvyysvahti_yhteystiedot_html( $y ) {
	if ( ! is_array( $y ) || ( empty( $y['osoite'] ) && empty( $y['puhelin'] ) && empty( $y['sahkoposti'] ) ) ) {
		return '';
	}
	$rivit = array();
	if ( ! empty( $y['nimi'] ) ) {
		$rivit[] = '<strong>' . esc_html( $y['nimi'] ) . '</strong>';
	}
	if ( ! empty( $y['osoite'] ) ) {
		$rivit[] = esc_html( $y['osoite'] );
	}
	if ( ! empty( $y['puhelin'] ) ) {
		$numero  = preg_replace( '/[^0-9+]/', '', $y['puhelin'] );
		$numero  = 0 === strpos( $numero, '0' ) ? '+358' . substr( $numero, 1 ) : $numero;
		$rivit[] = esc_html__( 'Phone', 'nakyvyysvahti' ) . ': <a href="' . esc_attr( 'tel:' . $numero ) . '">' . esc_html( $y['puhelin'] ) . '</a>';
	}
	if ( ! empty( $y['sahkoposti'] ) ) {
		$rivit[] = esc_html__( 'Email', 'nakyvyysvahti' ) . ': <a href="' . esc_url( 'mailto:' . $y['sahkoposti'] ) . '">' . esc_html( $y['sahkoposti'] ) . '</a>';
	}
	return '<div class="nakyvyysvahti-yhteystiedot" style="clear:both;text-align:center;padding:1.5em 1em;font-size:0.9em;line-height:1.6"><address style="font-style:normal">' . implode( '<br />', $rivit ) . "</address></div>\n";
}

add_action(
	'wp_footer',
	function () {
		$a = nakyvyysvahti_asetukset();
		echo nakyvyysvahti_yhteystiedot_html( $a['yhteystiedot'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped in nakyvyysvahti_yhteystiedot_html().
	},
	5
);

/* AI crawler rules in the virtual robots.txt that WordPress generates. */

add_filter(
	'robots_txt',
	function ( $sisalto, $julkinen ) {
		$a = nakyvyysvahti_asetukset();
		if ( ! $a['robots'] || ! $julkinen ) {
			return $sisalto;
		}
		return $sisalto . nakyvyysvahti_bottisaannot();
	},
	20,
	2
);

/* llms.txt at the site root. */

add_action(
	'init',
	function () {
		$polku = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$juuri = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
		if ( $polku !== $juuri ) {
			return;
		}
		$a = nakyvyysvahti_asetukset();
		if ( '' === $a['llms_txt'] ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		// Plain text response: tags are stripped, HTML entities would corrupt the file.
		echo wp_strip_all_tags( $a['llms_txt'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
);

/* Settings page: Settings → Näkyvyysvahti. */

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'Näkyvyysvahti', 'nakyvyysvahti' ),
			__( 'Näkyvyysvahti', 'nakyvyysvahti' ),
			'manage_options',
			'nakyvyysvahti',
			'nakyvyysvahti_asetussivu'
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $linkit ) {
		array_unshift(
			$linkit,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=nakyvyysvahti' ) ) . '">' . esc_html__( 'Settings', 'nakyvyysvahti' ) . '</a>'
		);
		return $linkit;
	}
);

/**
 * Renders the settings page.
 */
function nakyvyysvahti_asetussivu() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$a      = nakyvyysvahti_asetukset();
	$data   = '' === $a['jsonld'] ? null : json_decode( $a['jsonld'], true );
	$jsonld = is_array( $data ) ? wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
	$nimi   = NAKYVYYSVAHTI_OPTION;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Näkyvyysvahti', 'nakyvyysvahti' ); ?></h1>
		<p>
			<?php esc_html_e( 'These settings help AI search engines such as ChatGPT and Perplexity read your site. You can edit them here. If your site is connected to the Näkyvyysvahti service, the service fills them in for you.', 'nakyvyysvahti' ); ?>
		</p>
		<?php if ( '' === (string) get_option( 'permalink_structure' ) ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php esc_html_e( 'Your site uses plain permalinks, so WordPress does not serve /llms.txt or /robots.txt. Choose another structure, for example Post name.', 'nakyvyysvahti' ); ?>
					<a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>"><?php esc_html_e( 'Open permalink settings', 'nakyvyysvahti' ); ?></a>
				</p>
			</div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'nakyvyysvahti' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="nakyvyysvahti-llms"><?php esc_html_e( 'llms.txt', 'nakyvyysvahti' ); ?></label></th>
					<td>
						<textarea id="nakyvyysvahti-llms" name="<?php echo esc_attr( $nimi ); ?>[llms_txt]" rows="12" class="large-text code"><?php echo esc_textarea( $a['llms_txt'] ); ?></textarea>
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL of the llms.txt file. */
								esc_html__( 'A plain-text summary of your company for AI tools. Served at %s. Leave empty to turn it off.', 'nakyvyysvahti' ),
								'<code>' . esc_html( home_url( '/llms.txt' ) ) . '</code>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="nakyvyysvahti-jsonld"><?php esc_html_e( 'Company markup (JSON-LD)', 'nakyvyysvahti' ); ?></label></th>
					<td>
						<textarea id="nakyvyysvahti-jsonld" name="<?php echo esc_attr( $nimi ); ?>[jsonld]" rows="12" class="large-text code"><?php echo esc_textarea( $jsonld ); ?></textarea>
						<p class="description"><?php esc_html_e( 'schema.org data as JSON. Added to the head of your front page. Leave empty to turn it off.', 'nakyvyysvahti' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="nakyvyysvahti-kuvaus"><?php esc_html_e( 'Front page description', 'nakyvyysvahti' ); ?></label></th>
					<td>
						<textarea id="nakyvyysvahti-kuvaus" name="<?php echo esc_attr( $nimi ); ?>[kuvaus]" rows="3" maxlength="<?php echo esc_attr( NAKYVYYSVAHTI_KUVAUS_MAX ); ?>" class="large-text"><?php echo esc_textarea( $a['kuvaus'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One or two sentences about what your company does. Added to your front page as the meta description, unless your theme or an SEO plugin already adds one. Leave empty to turn it off.', 'nakyvyysvahti' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="nakyvyysvahti-ukk"><?php esc_html_e( 'FAQ page', 'nakyvyysvahti' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => esc_attr( $nimi ) . '[ukk_sivu]',
								'id'                => 'nakyvyysvahti-ukk',
								'selected'          => (int) $a['ukk_sivu'],
								'show_option_none'  => esc_html__( 'No FAQ page', 'nakyvyysvahti' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'The page that has your questions and answers. The plugin adds FAQPage markup to it from the page text: each heading that ends with a question mark is a question, and the text under it is the answer. A details block works the same way. Nothing is added if the page already has FAQPage markup or has fewer than two questions.', 'nakyvyysvahti' ); ?></p>
					</td>
				</tr>
				<?php if ( is_array( $a['sivut'] ) && array() !== $a['sivut'] ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Page titles and descriptions', 'nakyvyysvahti' ); ?></th>
					<td>
						<?php foreach ( $a['sivut'] as $id => $rivi ) : ?>
							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $nimi ); ?>[sivut_poista][]" value="<?php echo esc_attr( (string) $id ); ?>" />
									<?php esc_html_e( 'Remove', 'nakyvyysvahti' ); ?>
								</label>
								<strong><?php echo esc_html( get_the_title( (int) $id ) ); ?></strong><br />
								<?php echo esc_html( $rivi['otsikko'] ); ?><br />
								<span class="description"><?php echo esc_html( $rivi['kuvaus'] ); ?></span>
							</p>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Set by the Näkyvyysvahti service after you approved them. The title replaces the page name in the browser tab and search results, and the description is added as the meta description unless the page already has one. Neither is used when an SEO plugin such as Yoast or Rank Math is active.', 'nakyvyysvahti' ); ?></p>
					</td>
				</tr>
				<?php endif; ?>
				<?php if ( is_array( $a['yhteystiedot'] ) && array() !== $a['yhteystiedot'] ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Contact details', 'nakyvyysvahti' ); ?></th>
					<td>
						<p>
							<?php
							foreach ( array( 'nimi', 'osoite', 'puhelin', 'sahkoposti' ) as $avain ) {
								if ( ! empty( $a['yhteystiedot'][ $avain ] ) ) {
									echo esc_html( $a['yhteystiedot'][ $avain ] ) . '<br />';
								}
							}
							?>
						</p>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $nimi ); ?>[yhteystiedot_poista]" value="1" />
							<?php esc_html_e( 'Remove', 'nakyvyysvahti' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Set by the Näkyvyysvahti service after you approved them. Shown at the bottom of every page, so that visitors and AI search engines find how to reach you.', 'nakyvyysvahti' ); ?></p>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'AI crawlers', 'nakyvyysvahti' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $nimi ); ?>[robots]" value="1" <?php checked( $a['robots'] ); ?> />
							<?php esc_html_e( 'Allow AI search crawlers in robots.txt', 'nakyvyysvahti' ); ?>
						</label>
						<p class="description">
							<?php
							printf(
								/* translators: %s: comma-separated list of crawler names. */
								esc_html__( 'Adds Allow rules for: %s.', 'nakyvyysvahti' ),
								esc_html( implode( ', ', nakyvyysvahti_botit() ) )
							);
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
