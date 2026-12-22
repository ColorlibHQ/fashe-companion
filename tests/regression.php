<?php
/**
 * Regression test. Not part of the release zip.
 *
 *   wp eval-file wp-content/plugins/fashe-companion/tests/regression.php
 *
 * Needs a throwaway site with the Fashe theme, Elementor and this plugin.
 * Checks marked [fix] fail on 1.2.
 */

define( 'LAB_SLUG', 'fashe-companion' );
defined( 'ABSPATH' ) || exit;

global $lab_failed, $lab_total; // WP-CLI includes this file inside a function.
$lab_failed = 0;
$lab_total  = 0;

function lab_check( $label, $ok, $got = '' ) {
	global $lab_failed, $lab_total;
	++$lab_total;
	$lab_failed += $ok ? 0 : 1;
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . $label . ( $ok || '' === $got ? '' : '  got: ' . substr( trim( is_string( $got ) ? $got : wp_json_encode( $got ) ), 0, 200 ) ) . "\n";
}

// Render one widget the way a page does.
function lab_widget( $type, $settings ) {
	$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance( array( 'id' => 'lab' . wp_rand( 1000, 9999 ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ) );
	ob_start();
	$element->print_element();
	return ob_get_clean();
}

// Answer every request here and count them.
$lab_requests = 0;
$lab_answer   = array( 'code' => 400, 'body' => '' );
add_filter( 'pre_http_request', static function () use ( &$lab_requests, &$lab_answer ) {
	++$lab_requests;
	return array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $lab_answer['code'], 'message' => '' ), 'body' => $lab_answer['body'] );
} );
$lab_instagram = static function ( $token, $calls ) use ( &$lab_requests ) {
	$api = Wpzoom_Instagram_Widget_API::getInstance();
	$api->set_access_token( $token );
	$lab_requests = 0;
	for ( $i = 0; $i < $calls; $i++ ) {
		$result = $api->get_items( '6', '400' );
	}
	return array( $lab_requests, $result );
};

list( $lab_n, $lab_r ) = $lab_instagram( '', 2 );
lab_check( '[fix] Instagram: no request without a token', 0 === $lab_n && false === $lab_r, $lab_n );
list( $lab_n, $lab_r ) = $lab_instagram( 'lab-error-' . wp_rand(), 3 );
lab_check( '[fix] Instagram: an error is remembered', 1 === $lab_n && false === $lab_r, $lab_n );
$lab_answer = array( 'code' => 200, 'body' => wp_json_encode( array( 'data' => array( array( 'link' => 'https://example.com/', 'user' => array( 'username' => 'lab' ), 'images' => array( 'low_resolution' => array( 'url' => 'https://example.com/a.jpg' ), 'standard_resolution' => array( 'url' => 'https://example.com/b.jpg' ), 'thumbnail' => array( 'url' => 'https://example.com/c.jpg' ) ), 'likes' => array( 'count' => 1 ), 'comments' => array( 'count' => 2 ) ) ) ) ) );
list( $lab_n, $lab_r ) = $lab_instagram( 'lab-good-' . wp_rand(), 3 );
lab_check( '[fix] Instagram: pictures are fetched once', 1 === $lab_n, $lab_n );
lab_check( 'Instagram: pictures are returned', is_array( $lab_r ) && 'lab' === $lab_r['username'] && 1 === count( $lab_r['items'] ), $lab_r );

// Demo data.
$lab_demo = dirname( __DIR__ ) . '/inc/demo-data/';
$lab_demo = is_dir( $lab_demo ) ? $lab_demo : WP_PLUGIN_DIR . '/' . LAB_SLUG . '/inc/demo-data/';
$lab_name = strtok( LAB_SLUG, '-' );
$lab_dat  = unserialize( file_get_contents( $lab_demo . $lab_name . '-customizer.dat' ), array( 'allowed_classes' => false ) );
lab_check( 'demo: the Customizer file can be read', is_array( $lab_dat ) && $lab_name === $lab_dat['template'] );
lab_check( '[fix] demo: no Instagram token and no map key', '' === $lab_dat['mods'][ $lab_name . '_igaccess_token' ] && '' === $lab_dat['mods'][ $lab_name . '_map_apikey' ] );
$lab_xml = file_get_contents( $lab_demo . $lab_name . '-demo.xml' );
lab_check( '[fix] demo: no private mail address', ! preg_match( '/@(gmail|msn)\.com/', $lab_xml ) );
preg_match_all( '#<wp:meta_key><!\[CDATA\[_mail\]\]></wp:meta_key>\s*<wp:meta_value><!\[CDATA\[(.*?)\]\]></wp:meta_value>#s', $lab_xml, $lab_m );
$lab_to = array();
foreach ( $lab_m[1] as $lab_v ) {
	$lab_v    = @unserialize( $lab_v, array( 'allowed_classes' => false ) );
	$lab_to[] = is_array( $lab_v ) ? $lab_v['recipient'] : 'unreadable';
}
lab_check( '[fix] demo: every contact form writes to the site administrator', $lab_to && array( '[_site_admin_email]' ) === array_values( array_unique( $lab_to ) ) );
lab_check( '[fix] demo: no contact form sends from a foreign domain', ! preg_match( '/wordpress@(?!example\.com)/', $lab_xml ) );
lab_check( '[fix] demo: no Instagram posts of a person', ! preg_match( '#cdninstagram|instagram\.com/p/#', $lab_xml ) );

// The import gives those forms a sender on this site's domain.
if ( ! class_exists( 'WPCF7_ContactFormTemplate' ) ) {
	eval( 'class WPCF7_ContactFormTemplate { static function from_email() { return "wordpress@this-site.test"; } }' );
}
$lab_id   = wp_insert_post( array( 'post_type' => 'wpcf7_contact_form', 'post_title' => 'Lab', 'post_status' => 'publish' ) );
$lab_mail = array( 'sender' => '[your-name] <wordpress@example.com>', 'body' => "It's a \\ \"test\"" );
update_post_meta( $lab_id, '_mail', wp_slash( $lab_mail ) );
if ( function_exists( $lab_name . '_set_demo_form_sender' ) ) {
	call_user_func( $lab_name . '_set_demo_form_sender' );
}
$lab_mail['sender'] = '[your-name] <' . WPCF7_ContactFormTemplate::from_email() . '>';
lab_check( '[fix] demo: the imported form gets a sender of this site, and nothing else changes', $lab_mail === get_post_meta( $lab_id, '_mail', true ), get_post_meta( $lab_id, '_mail', true ) );
wp_delete_post( $lab_id, true );

// Text that looks like a tag stays text. The browser decodes an attribute or a localized value once.
$lab_text = 'See &lt;em data-marker="1"&gt;us&lt;/em&gt; <b>now</b> &amp; "here"';
wp_scripts()->registered['fashe-map-custom'] = new _WP_Dependency( 'fashe-map-custom', 'x.js', array(), '1', null );
lab_widget( 'fashe-contact', array( 'map_markertext' => $lab_text, 'map_lat' => '1', 'map_lng' => '1' ) );
$lab_js = json_decode( preg_replace( '/^.*?= |;\s*$/s', '', (string) wp_scripts()->get_data( 'fashe-map-custom', 'data' ) ), true );
lab_check( '[fix] map: text that looks like a tag stays text', false === strpos( $lab_js['map_markertext'], '<em' ), $lab_js );
lab_check( 'map: simple formatting is kept', false !== strpos( $lab_js['map_markertext'], '<b>now</b>' ), $lab_js );
wp_scripts()->registered['fashe-map-custom']->extra = array();
lab_widget( 'fashe-contact', array( 'map_markertext' => '', 'map_lat' => '1', 'map_lng' => '1' ) );
lab_check( '[fix] map: the script gets its data without a marker text too', false !== strpos( (string) wp_scripts()->get_data( 'fashe-map-custom', 'data' ), 'fashemapmarkertext' ) );

$lab_url = static function ( $url ) {
	preg_match( '/data-videourl="([^"]*)"/', lab_widget( 'fashe-banner-video', array( 'bannervideo_videourl' => array( 'url' => $url ) ) ), $m );
	return html_entity_decode( $m[1] ?? '', ENT_QUOTES );
};
$lab_got = $lab_url( 'https://example.com/?a=1&quot; data-marker=&quot;1' );
lab_check( '[fix] video: the address cannot end the attribute that the theme builds', false === strpos( $lab_got, '"' ), $lab_got );
foreach ( array( 'https://www.youtube.com/embed/abc?rel=0&start=5', '//player.vimeo.com/video/1', '#' ) as $lab_u ) {
	lab_check( "video: $lab_u reaches the script unchanged", $lab_u === $lab_url( $lab_u ), $lab_url( $lab_u ) );
}

// The theme's Bootstrap 5 reads other attributes than Bootstrap 4 did.
$lab_html = lab_widget( 'fashe-banner-video', array( 'bannervideo_videourl' => array( 'url' => '#' ) ) );
lab_check( '[fix] video: the window opens and closes with Bootstrap 4 and 5', false !== strpos( $lab_html, 'data-target="#modal-video-01" data-bs-toggle="modal" data-bs-target="#modal-video-01"' ) && 3 === substr_count( $lab_html, 'data-dismiss="modal" data-bs-dismiss="modal"' ) );
$lab_src = file_get_contents( WP_PLUGIN_DIR . '/fashe-companion/inc/elementor-widgets/widgets/fashe-our-products.php' );
lab_check( '[fix] products: so do the tabs', 4 === substr_count( $lab_src, 'data-toggle="tab" data-bs-toggle="tab"' ) );

// Drafts. The Elementor editor renders widgets in an admin request.
$lab_ids = array();
foreach ( array( 'draft', 'publish' ) as $lab_status ) {
	$lab_ids[] = wp_insert_post( array( 'post_title' => "Lab $lab_status post", 'post_content' => 'x', 'post_status' => $lab_status ) );
}
set_current_screen( 'dashboard' );
ob_start();
fashe_blog_section( 20 );
$lab_html = ob_get_clean();
lab_check( '[fix] blog section: no drafts in the editor', false === strpos( $lab_html, 'Lab draft post' ) );
lab_check( 'blog section: published posts are listed', false !== strpos( $lab_html, 'Lab publish post' ) );
array_map( static function ( $id ) { wp_delete_post( $id, true ); }, $lab_ids );

// Slick must not take options from the page.
foreach ( array( 'fashe-slider' => 'slick1', 'fashe-feature-products' => 'slick2' ) as $lab_file => $lab_class ) {
	$lab_src = file_get_contents( WP_PLUGIN_DIR . "/fashe-companion/inc/elementor-widgets/widgets/$lab_file.php" );
	lab_check( "[fix] $lab_file: the slider ignores data-slick", false !== strpos( $lab_src, "$('.$lab_class').removeAttr('data-slick').slick(" ) );
}

echo "\n" . ( $lab_total - $lab_failed ) . " of $lab_total checks passed\n";
exit( $lab_failed ? 1 : 0 );
