<?php
/**
 * Plugin Name:       J-Fakturácia
 * Plugin URI:        https://github.com/Aveyona/jupiter
 * Description:       Doklady pre WooCommerce: faktúry, zálohové faktúry a dobropisy z objednávok (PDF s QR PAY by square, e-mail, Môj účet), prijaté faktúry, dodávatelia, banka Fio s párovaním úhrad, export a Pohoda, prechod z Woo Faktura a e-faktúra cez digitálneho poštára (Peppol, SAPI-SK). Súčasť rodiny Jupiter.
 * Version:           0.15.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Aveyona, s. r. o.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       j-invoices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JINV_VERSION', '0.15.0' );
define( 'JINV_DB_VERSION', 6 );
define( 'JINV_FILE', __FILE__ );
define( 'JINV_DIR', plugin_dir_path( __FILE__ ) );
define( 'JINV_URL', plugin_dir_url( __FILE__ ) );

// Kompatibilita s HPOS (tabuľky objednávok) a s blokovou pokladňou WooCommerce.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', JINV_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', JINV_FILE, true );
	}
} );

require_once JINV_DIR . 'includes/db.php';
require_once JINV_DIR . 'includes/settings.php';
require_once JINV_DIR . 'includes/create.php';
require_once JINV_DIR . 'includes/documents.php';
require_once JINV_DIR . 'includes/paybysquare.php';
require_once JINV_DIR . 'includes/pdf.php';
require_once JINV_DIR . 'includes/email.php';
require_once JINV_DIR . 'includes/account.php';
require_once JINV_DIR . 'includes/export.php';
require_once JINV_DIR . 'includes/view.php';
require_once JINV_DIR . 'includes/admin.php';
require_once JINV_DIR . 'includes/order.php';
require_once JINV_DIR . 'includes/checkout.php';
require_once JINV_DIR . 'includes/checkout-blocks.php';
require_once JINV_DIR . 'includes/import.php';
require_once JINV_DIR . 'includes/help.php';
require_once JINV_DIR . 'includes/received.php';
require_once JINV_DIR . 'includes/payments.php';
require_once JINV_DIR . 'includes/partners.php';
require_once JINV_DIR . 'includes/bank.php';
require_once JINV_DIR . 'includes/companies.php';
require_once JINV_DIR . 'includes/efaktura.php';
require_once JINV_DIR . 'includes/efaktura-receive.php';

register_activation_hook( __FILE__, 'jinv_install' );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'jinv_bank_cron' );
} );

/**
 * 0.12: úhrady dobierkou mali spôsob „V hotovosti“ (J-Účtovníctvo ich účtovalo do pokladne) → „Dobierkou“;
 * token Fio API sa zašifruje.
 */
function jinv_upgrade_5() {
	global $wpdb;
	$ids = (array) $wpdb->get_col( 'SELECT id FROM ' . jinv_table( 'payments' ) . " WHERE source = 'cod' AND method = 'cash'" ); // phpcs:ignore
	if ( $ids ) {
		$wpdb->query( 'UPDATE ' . jinv_table( 'payments' ) . " SET method = 'cod' WHERE source = 'cod' AND method = 'cash'" ); // phpcs:ignore
		foreach ( $ids as $pid ) {
			$doc = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT doc_id FROM ' . jinv_table( 'payments' ) . ' WHERE id = %d', $pid ) ); // phpcs:ignore
			do_action( 'jinv_payment_added', (int) $pid, $doc, 0, array( 'moved' => true ) );
		}
	}
	if ( function_exists( 'jinv_bank_encrypt_tokens' ) ) {
		jinv_bank_encrypt_tokens();
	}
}
add_action( 'plugins_loaded', function () {
	if ( (int) get_option( 'jinv_db_version' ) < JINV_DB_VERSION ) {
		$was = (int) get_option( 'jinv_db_version' );
		jinv_install();
		if ( $was && $was < 3 ) {
			jinv_partners_from_received(); // dodávatelia z doterajších prijatých faktúr
		}
		if ( $was && $was < 5 ) {
			jinv_upgrade_5();
		}
	}
} );

// Zápis do J-Pomocník (prehľad doplnkov Jupiter).
add_filter( 'jupiter_plugins', function ( $plugins ) {
	if ( isset( $plugins['j-invoices'] ) ) {
		$plugins['j-invoices']['status'] = 'dev';
	}
	return $plugins;
} );
