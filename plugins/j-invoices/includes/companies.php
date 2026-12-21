<?php
/**
 * Viac firiem v jednom Jupiteri.
 *
 * Doklady zostávajú v tých istých tabuľkách – každý riadok má stĺpec `company` (číslo firmy, predvolene 1)
 * s indexom. Firma č. 1 je doterajšia firma (nastavenia v jinv_settings), ďalšie majú vlastné nastavenia
 * (jinv_settings_c{N}) aj vlastné číselné rady. Adresár partnerov je spoločný.
 *
 * Aktívna firma:
 *  - pri práci s konkrétnym dokladom alebo objednávkou sa firma prepne dočasne (jinv_company_run),
 *  - v administrácii podľa prepínača používateľa (user meta jinv_company),
 *  - inak (e-shop, cron) firma e-shopu (jinv_shop_company).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Druhy firiem. */
function jinv_company_types() {
	return array(
		'sro'  => 's. r. o. / a. s. (podvojné účtovníctvo)',
		'szco' => 'Živnosť – SZČO (daňová evidencia)',
		'other' => 'Iná organizácia (OZ, nadácia…)',
	);
}

/** Zoznam firiem: [ id => [ name, type, active ] ]. Firma 1 existuje vždy. */
function jinv_companies( $only_active = false ) {
	$list = get_option( 'jinv_companies', array() );
	$list = is_array( $list ) ? $list : array();
	if ( empty( $list[1] ) ) {
		$s        = (array) get_option( 'jinv_settings', array() );
		$list[1]  = array( 'name' => ! empty( $s['company'] ) ? (string) $s['company'] : get_bloginfo( 'name' ), 'type' => 'sro', 'active' => 1 );
	}
	ksort( $list );
	if ( $only_active ) {
		$list = array_filter( $list, fn( $c ) => ! empty( $c['active'] ) );
	}
	return $list;
}

function jinv_company_exists( $id ) {
	return isset( jinv_companies()[ (int) $id ] );
}

function jinv_company_name( $id = null ) {
	$id = null === $id ? jinv_company() : (int) $id;
	$c  = jinv_companies()[ $id ] ?? null;
	return $c ? (string) $c['name'] : 'Firma ' . $id;
}

function jinv_company_type( $id = null ) {
	$id = null === $id ? jinv_company() : (int) $id;
	return (string) ( jinv_companies()[ $id ]['type'] ?? 'sro' );
}

/** Uloží firmu (nová: $id = 0). Vráti ID. */
function jinv_company_save( array $in, $id = 0 ) {
	$list = jinv_companies();
	$name = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
	if ( '' === $name ) {
		return new WP_Error( 'jinv_company', 'Chýba názov firmy.' );
	}
	$type = isset( jinv_company_types()[ $in['type'] ?? '' ] ) ? $in['type'] : 'sro';
	$id   = (int) $id;
	if ( ! $id ) {
		$id = max( array_keys( $list ) ) + 1;
		// Nová firma: postup fakturácie ako firma 1, údaje dodávateľa prázdne.
		$base = (array) get_option( 'jinv_settings', array() );
		foreach ( array( 'company', 'street', 'city', 'zip', 'ico', 'dic', 'icdph', 'register', 'iban', 'swift', 'bank', 'email', 'phone', 'web', 'logo', 'signature', 'next_issued', 'next_proforma', 'next_creditnote' ) as $k ) {
			unset( $base[ $k ] );
		}
		$base['company']   = $name;
		$base['vat_payer'] = 0;
		$base['country']   = 'Slovensko';
		update_option( 'jinv_settings_c' . $id, $base, false );
	}
	$list[ $id ] = array( 'name' => $name, 'type' => $type, 'active' => isset( $in['active'] ) ? ( $in['active'] ? 1 : 0 ) : 1 );
	if ( 1 === $id ) {
		$list[1]['active'] = 1; // firma 1 sa nevypína
	}
	update_option( 'jinv_companies', $list, false );
	return $id;
}

/** Firma, ktorá fakturuje objednávky e-shopu. */
function jinv_shop_company() {
	$id = (int) get_option( 'jinv_shop_company', 1 );
	return jinv_company_exists( $id ) ? $id : 1;
}

/** Aktívna firma. */
function jinv_company() {
	global $jinv_company_stack;
	if ( ! empty( $jinv_company_stack ) ) {
		return (int) end( $jinv_company_stack );
	}
	if ( is_admin() && ! wp_doing_cron() && function_exists( 'wp_get_current_user' ) && get_current_user_id() ) {
		$u = (int) get_user_meta( get_current_user_id(), 'jinv_company', true );
		if ( $u && jinv_company_exists( $u ) ) {
			return $u;
		}
	}
	return jinv_shop_company();
}

/** Spustí $fn s dočasne prepnutou firmou (napr. pri doklade inej firmy alebo objednávke e-shopu). */
function jinv_company_run( $id, callable $fn ) {
	global $jinv_company_stack;
	$jinv_company_stack   = is_array( $jinv_company_stack ) ? $jinv_company_stack : array();
	$jinv_company_stack[] = jinv_company_exists( $id ) ? (int) $id : 1;
	try {
		return $fn();
	} finally {
		array_pop( $jinv_company_stack );
	}
}

/** Prepne firmu natrvalo pre zvyšok požiadavky (napr. otvorený doklad inej firmy). */
function jinv_company_push( $id ) {
	global $jinv_company_stack;
	$jinv_company_stack   = is_array( $jinv_company_stack ) ? $jinv_company_stack : array();
	$jinv_company_stack[] = jinv_company_exists( $id ) ? (int) $id : 1;
}
function jinv_company_pop() {
	global $jinv_company_stack;
	if ( ! empty( $jinv_company_stack ) ) {
		array_pop( $jinv_company_stack );
	}
}

/** Kľúč voľby nastavení aktívnej (alebo zadanej) firmy. */
function jinv_settings_key( $id = null ) {
	$id = null === $id ? jinv_company() : (int) $id;
	return 1 === $id ? 'jinv_settings' : 'jinv_settings_c' . $id;
}

/** SQL podmienka na firmu, napr. " AND company = 2" (s aliasom "i."). */
function jinv_company_sql( $id = null, $alias = '' ) {
	$id = null === $id ? jinv_company() : (int) $id;
	return ' AND ' . $alias . 'company = ' . (int) $id;
}

/** Je zapnutých viac firiem? (prepínač a stĺpce sa zobrazujú až vtedy) */
function jinv_multi_company() {
	return count( jinv_companies( true ) ) > 1;
}

/* ---------------------------------------------------------------- Administrácia */

add_action( 'admin_post_jinv_company_switch', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	check_admin_referer( 'jinv_company_switch' );
	$id = (int) ( $_POST['company'] ?? 1 ); // phpcs:ignore
	if ( jinv_company_exists( $id ) ) {
		update_user_meta( get_current_user_id(), 'jinv_company', $id );
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? remove_query_arg( array( 'edit', 'view', 'jinv_msg' ), $back ) : admin_url( 'admin.php?page=j-invoices' ) );
	exit;
} );

add_action( 'admin_post_jinv_company_save', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	check_admin_referer( 'jinv_company_save' );
	$in = wp_unslash( $_POST );
	if ( isset( $in['shop_company'] ) ) {
		$sc = (int) $in['shop_company'];
		if ( jinv_company_exists( $sc ) ) {
			update_option( 'jinv_shop_company', $sc, false );
		}
		wp_safe_redirect( jinv_admin_url( array( 'tab' => 'companies', 'jinv_msg' => 'csaved' ) ) );
		exit;
	}
	$id = jinv_company_save( array(
		'name'   => $in['name'] ?? '',
		'type'   => $in['type'] ?? 'sro',
		'active' => ! empty( $in['active'] ) || empty( $in['id'] ),
	), (int) ( $in['id'] ?? 0 ) );
	if ( is_wp_error( $id ) ) {
		set_transient( 'jinv_err_' . get_current_user_id(), $id->get_error_message(), 60 );
		wp_safe_redirect( jinv_admin_url( array( 'tab' => 'companies', 'jinv_msg' => 'err' ) ) );
		exit;
	}
	if ( empty( $in['id'] ) ) {
		update_user_meta( get_current_user_id(), 'jinv_company', $id ); // novú firmu hneď nastaviť
		wp_safe_redirect( jinv_admin_url( array( 'tab' => 'settings', 'jinv_msg' => 'cnew' ) ) );
		exit;
	}
	wp_safe_redirect( jinv_admin_url( array( 'tab' => 'companies', 'jinv_msg' => 'csaved' ) ) );
	exit;
} );

/** Prepínač firmy v hlavičke stránok J-Fakturácie. */
function jinv_render_company_switch() {
	$list = jinv_companies( true );
	if ( count( $list ) < 2 ) {
		return;
	}
	$cur = jinv_company();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-company-switch">
		<?php wp_nonce_field( 'jinv_company_switch' ); ?>
		<input type="hidden" name="action" value="jinv_company_switch">
		<label>Firma
			<select name="company" onchange="this.form.submit()">
				<?php foreach ( $list as $id => $c ) : ?>
					<option value="<?php echo (int) $id; ?>" <?php selected( $cur, $id ); ?>><?php echo esc_html( $c['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<noscript><button class="button">Prepnúť</button></noscript>
	</form>
	<?php
}

/** Stránka Firmy. */
function jinv_render_companies() {
	$list = jinv_companies();
	$shop = jinv_shop_company();
	global $wpdb;
	$counts = array();
	foreach ( (array) $wpdb->get_results( 'SELECT company, kind, COUNT(*) n FROM ' . jinv_table() . ' GROUP BY company, kind', ARRAY_A ) as $r ) { // phpcs:ignore
		$counts[ (int) $r['company'] ][ $r['kind'] ] = (int) $r['n'];
	}
	$edit = isset( $_GET['company'] ) ? (int) $_GET['company'] : 0; // phpcs:ignore
	?>
	<div class="jinv-panel">
		<h2>Firmy</h2>
		<p>Jupiter môže viesť doklady viacerých firiem (napr. s. r. o. a živnosť). Každá firma má vlastné údaje na faktúrach, číselné rady, e-faktúru a doklady; adresár dodávateľov a odberateľov je spoločný. Firmu prepínate hore na stránkach J-Fakturácie.</p>
		<table class="widefat striped jinv-table">
			<thead><tr><th>#</th><th>Firma</th><th>Druh</th><th class="n">Vydané</th><th class="n">Prijaté</th><th>Stav</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $list as $id => $c ) : ?>
				<tr>
					<td><?php echo (int) $id; ?></td>
					<td><strong><?php echo esc_html( $c['name'] ); ?></strong><?php echo $id === $shop ? ' <span class="jinv-st jinv-st-paid">e-shop</span>' : ''; ?><?php echo jinv_company() === $id ? ' <span class="description">(vybraná)</span>' : ''; ?></td>
					<td><?php echo esc_html( jinv_company_types()[ $c['type'] ] ?? $c['type'] ); ?></td>
					<td class="n"><?php echo (int) ( ( $counts[ $id ]['issued'] ?? 0 ) + ( $counts[ $id ]['proforma'] ?? 0 ) + ( $counts[ $id ]['creditnote'] ?? 0 ) ); ?></td>
					<td class="n"><?php echo (int) ( $counts[ $id ]['received'] ?? 0 ); ?></td>
					<td><?php echo ! empty( $c['active'] ) ? 'aktívna' : 'vypnutá'; ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( jinv_admin_url( array( 'tab' => 'companies', 'company' => $id ) ) ); ?>">Upraviť</a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php $e = $edit && isset( $list[ $edit ] ) ? $list[ $edit ] : null; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-panel">
		<?php wp_nonce_field( 'jinv_company_save' ); ?>
		<input type="hidden" name="action" value="jinv_company_save">
		<input type="hidden" name="id" value="<?php echo (int) $edit; ?>">
		<h2><?php echo $e ? 'Upraviť firmu ' . esc_html( $e['name'] ) : 'Pridať firmu'; ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><label for="jc-name">Názov</label></th><td><input id="jc-name" name="name" class="regular-text" required value="<?php echo esc_attr( $e['name'] ?? '' ); ?>" placeholder="napr. Róbert Žiak – živnosť"></td></tr>
			<tr><th><label for="jc-type">Druh</label></th><td><select id="jc-type" name="type"><?php foreach ( jinv_company_types() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $e['type'] ?? 'szco', $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></td></tr>
			<?php if ( $e && 1 !== $edit ) : ?>
				<tr><th>Stav</th><td><label><input type="checkbox" name="active" value="1" <?php checked( ! empty( $e['active'] ) ); ?>> aktívna (vypnutá firma sa nezobrazuje v prepínači; doklady ostávajú)</label></td></tr>
			<?php endif; ?>
		</table>
		<p><button class="button button-primary"><?php echo $e ? 'Uložiť' : 'Pridať firmu'; ?></button>
		<?php if ( ! $e ) : ?><span class="description">Po pridaní sa firma vyberie a otvoria sa jej Nastavenia (údaje na faktúre, IČO, DIČ, IBAN, číslovanie).</span><?php endif; ?></p>
	</form>

	<?php if ( count( $list ) > 1 ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-panel">
			<?php wp_nonce_field( 'jinv_company_save' ); ?>
			<input type="hidden" name="action" value="jinv_company_save">
			<h2>Firma e-shopu</h2>
			<p>Objednávky WooCommerce (faktúry, zálohové faktúry, dobropisy, platby) vystavuje firma:
				<select name="shop_company"><?php foreach ( $list as $id => $c ) : ?><option value="<?php echo (int) $id; ?>" <?php selected( $shop, $id ); ?>><?php echo esc_html( $c['name'] ); ?></option><?php endforeach; ?></select>
				<button class="button">Uložiť</button>
			</p>
		</form>
	<?php endif; ?>
	<?php
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'j-invoices', 'Firmy', 'Firmy', 'manage_woocommerce', 'j-invoices-companies', function () {
		jinv_render_admin( 'companies' );
	}, 90 );
}, 20 );

/** Firma dokladov objednávky: firma jej doterajších dokladov, inak firma e-shopu. */
function jinv_order_company( $order_id ) {
	global $wpdb;
	$c = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT company FROM ' . jinv_table() . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', (int) $order_id ) ); // phpcs:ignore
	return $c && jinv_company_exists( $c ) ? $c : jinv_shop_company();
}

/** Firma dokladu podľa ID (0 = doklad neexistuje). */
function jinv_doc_company( $id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT company FROM ' . jinv_table() . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
}

/**
 * Akcia alebo stránka s konkrétnym dokladom (náhľad, PDF, úhrada, úprava prijatej faktúry…) beží pod firmou dokladu,
 * aj keď je v prepínači vybraná iná – napr. odkaz z J-Účtovníctva alebo z objednávky.
 */
add_action( 'admin_init', function () {
	// phpcs:disable WordPress.Security.NonceVerification
	$doc    = 0;
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
	if ( in_array( $action, array( 'jinv_action', 'jinv_pdf', 'jinv_pay_add', 'jinv_received_save', 'jinv_received_action', 'jinv_received_file', 'jinv_efa_xml' ), true ) ) {
		// pri vystavení k objednávke je id číslo objednávky – firmu určí jinv_create_doc
		$do  = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : '';
		$doc = 0 === strpos( $do, 'create' ) ? 0 : (int) ( $_REQUEST['id'] ?? 0 );
	} elseif ( isset( $_GET['page'] ) && in_array( $_GET['page'], array( 'j-invoices', 'j-invoices-received' ), true ) ) {
		$doc = (int) ( $_GET['view'] ?? ( $_GET['edit'] ?? 0 ) );
	}
	// phpcs:enable
	if ( $doc && ( $c = jinv_doc_company( $doc ) ) && jinv_company_exists( $c ) ) {
		jinv_company_push( $c );
	}
}, 1 );
