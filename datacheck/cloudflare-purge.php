<?php
/**
 * Pulsante "Svuota cache Cloudflare" nella barra di amministrazione.
 *
 * Usa le credenziali già salvate nel plug-in Cloudflare ufficiale: se il plug-in
 * non è attivo o non è collegato a un account, il pulsante non compare.
 * Se c'è SpinupWP la voce va nel suo menu "Cache", altrimenti è una voce a sé.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plug-in Cloudflare presente e collegato, e utente autorizzato.
 */
function datacheck_cf_available() {
	if ( ! current_user_can( apply_filters( 'spinupwp_purge_cache_capability', 'manage_options' ) ) ) {
		return false;
	}
	if ( ! defined( 'CLOUDFLARE_PLUGIN_DIR' ) || ! class_exists( '\Cloudflare\APO\WordPress\WordPressClientAPI' ) ) {
		return false;
	}
	try {
		$store = new \Cloudflare\APO\WordPress\DataStore( new \Cloudflare\APO\Integration\DefaultLogger( false ) );
		return '' !== (string) $store->getClientV4APIKey();
	} catch ( \Throwable $e ) {
		return false;
	}
}

/**
 * Svuota tutta la cache della zona. Restituisce true se Cloudflare conferma.
 */
function datacheck_cf_purge_everything() {
	try {
		$config  = new \Cloudflare\APO\Integration\DefaultConfig( file_get_contents( CLOUDFLARE_PLUGIN_DIR . 'config.json' ) );
		$logger  = new \Cloudflare\APO\Integration\DefaultLogger( false );
		$store   = new \Cloudflare\APO\WordPress\DataStore( $logger );
		$wp_api  = new \Cloudflare\APO\WordPress\WordPressAPI( $store );
		$context = new \Cloudflare\APO\Integration\DefaultIntegration( $config, $wp_api, $store, $logger );
		$client  = new \Cloudflare\APO\WordPress\WordPressClientAPI( $context );

		$domains = $wp_api->getDomainList();
		$zone    = ! empty( $domains ) ? $client->getZoneTag( $domains[0] ) : null;
		return $zone ? (bool) $client->zonePurgeCache( $zone ) : false;
	} catch ( \Throwable $e ) {
		error_log( 'DataCheck - svuotamento Cloudflare: ' . $e->getMessage() );
		return false;
	}
}

// Voce nella barra di amministrazione (dopo SpinupWP, che usa priorità 100)
add_action( 'admin_bar_menu', function ( $wp_admin_bar ) {
	if ( ! datacheck_cf_available() ) {
		return;
	}

	$res   = filter_input( INPUT_GET, 'datacheck_cf_purged' );
	$title = 'Svuota cache Cloudflare';
	if ( '1' === $res ) {
		$title .= ' ✓';
	} elseif ( '0' === $res ) {
		$title .= ' ✗ (errore)';
	}

	$node = array(
		'id'    => 'datacheck-purge-cloudflare',
		'title' => $title,
		'href'  => wp_nonce_url( add_query_arg( 'datacheck_action', 'purge-cloudflare', admin_url() ), 'datacheck-purge-cloudflare' ),
	);
	if ( $wp_admin_bar->get_node( 'spinupwp' ) ) {
		$node['parent'] = 'spinupwp';
	}
	$wp_admin_bar->add_node( $node );
}, 101 );

// Clic sulla voce
add_action( 'admin_init', function () {
	if ( 'purge-cloudflare' !== filter_input( INPUT_GET, 'datacheck_action' ) || ! datacheck_cf_available() ) {
		return;
	}
	check_admin_referer( 'datacheck-purge-cloudflare' );

	$ok   = datacheck_cf_purge_everything();
	$back = wp_get_referer() ?: admin_url();
	wp_safe_redirect( add_query_arg( 'datacheck_cf_purged', (int) $ok, remove_query_arg( 'datacheck_cf_purged', $back ) ) );
	exit;
} );

// Esito nella bacheca
add_action( 'admin_notices', function () {
	$res = filter_input( INPUT_GET, 'datacheck_cf_purged' );
	if ( '1' === $res ) {
		echo '<div class="notice notice-success is-dismissible"><p>Cache di Cloudflare svuotata.</p></div>';
	} elseif ( '0' === $res ) {
		echo '<div class="notice notice-error is-dismissible"><p>Svuotamento della cache di Cloudflare non riuscito: controlla il collegamento in Impostazioni &rarr; Cloudflare.</p></div>';
	}
} );
