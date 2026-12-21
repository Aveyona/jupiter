<?php
/** Administrácia J-Fakturácia: zoznam vydaných faktúr, náhľad faktúry, nastavenia. Menu je pod Marketingom (J-Pomocník ho zaradí). */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_menu_page( 'J-Fakturácia', 'J-Fakturácia', 'manage_woocommerce', 'j-invoices', 'jinv_render_admin', 'dashicons-media-spreadsheet', 58 );
	add_submenu_page( 'j-invoices', 'Vydané faktúry', 'Vydané faktúry', 'manage_woocommerce', 'j-invoices', 'jinv_render_admin' );
	add_submenu_page( 'j-invoices', 'Prijaté faktúry', 'Prijaté faktúry', 'manage_woocommerce', 'j-invoices-received', function () {
		jinv_render_admin( 'received' );
	} );
	add_submenu_page( 'j-invoices', 'Nastavenia', 'Nastavenia', 'manage_woocommerce', 'j-invoices-settings', function () {
		jinv_render_admin( 'settings' );
	} );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( (string) $hook, 'j-invoices' ) ) {
		wp_enqueue_style( 'j-invoices-admin', JINV_URL . 'assets/admin.css', array(), JINV_VERSION );
		wp_add_inline_style( 'j-invoices-admin', jinv_invoice_css() );
	}
} );

/** Adresa stránky J-Fakturácie; 'tab' => received|settings vyberie samostatnú stránku. */
function jinv_admin_url( $args = array() ) {
	$pages = array( 'received' => 'j-invoices-received', 'settings' => 'j-invoices-settings', 'partners' => 'j-invoices-partners', 'bank' => 'j-invoices-bank', 'efaktura' => 'j-invoices-efaktura', 'companies' => 'j-invoices-companies' );
	$page  = 'j-invoices';
	if ( isset( $args['tab'] ) ) {
		$page = isset( $pages[ $args['tab'] ] ) ? $pages[ $args['tab'] ] : 'j-invoices';
		unset( $args['tab'] );
	}
	return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
}

// Akcie s faktúrou: uhradená / storno / vystaviť k objednávke.
add_action( 'admin_post_jinv_action', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	$do = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : ''; // phpcs:ignore
	$id = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0; // phpcs:ignore
	check_admin_referer( 'jinv_' . $do . '_' . $id );
	$msg = '';
	$create = array( 'create' => 'issued', 'create_proforma' => 'proforma', 'create_creditnote' => 'creditnote' );
	if ( isset( $create[ $do ] ) ) {
		$r   = jinv_create_doc( $id, $create[ $do ] );
		$msg = is_wp_error( $r ) ? 'err' : 'created';
		if ( is_wp_error( $r ) ) {
			set_transient( 'jinv_err_' . get_current_user_id(), $r->get_error_message(), 60 );
		}
		$id = is_wp_error( $r ) ? 0 : (int) $r;
	} elseif ( 'regen' === $do ) {
		$r   = jinv_regenerate_doc( $id );
		$msg = is_wp_error( $r ) ? 'err' : 'regenerated';
		if ( is_wp_error( $r ) ) {
			set_transient( 'jinv_err_' . get_current_user_id(), $r->get_error_message(), 60 );
		} else {
			$id = (int) $r;
		}
	} elseif ( 'send' === $do ) {
		$r   = jinv_send_doc( $id );
		$msg = is_wp_error( $r ) ? 'senderr' : 'sent';
		if ( is_wp_error( $r ) ) {
			set_transient( 'jinv_err_' . get_current_user_id(), $r->get_error_message(), 60 );
		}
	} elseif ( 'remind' === $do ) {
		$r   = jinv_send_doc( $id, '', true );
		$msg = is_wp_error( $r ) ? 'senderr' : 'reminded';
		if ( is_wp_error( $r ) ) {
			set_transient( 'jinv_err_' . get_current_user_id(), $r->get_error_message(), 60 );
		}
	} elseif ( 'paid' === $do ) {
		jinv_pay_full( $id );
		$msg = 'paid';
	} elseif ( 'unpaid' === $do ) {
		jinv_unpay( $id );
		$msg = 'unpaid';
	} elseif ( 'cancel' === $do ) {
		$inv = jinv_get( $id );
		// Úhrady z banky stornovaného dokladu sa uvoľnia – pohyb sa znova ponúkne na spárovanie (napr. s novou faktúrou).
		foreach ( jinv_payments( $id ) as $pay ) {
			if ( 'bank' === $pay['source'] ) {
				jinv_delete_payment( (int) $pay['id'] );
			}
		}
		jinv_update( $id, array( 'status' => 'cancelled' ) );
		do_action( 'jinv_document_cancelled', $id, $inv );
		if ( $inv && $inv['order_id'] && ( $o = wc_get_order( $inv['order_id'] ) ) ) {
			$meta = jinv_kinds()[ $inv['kind'] ][1] ?? '';
			if ( $meta && (string) $o->get_meta( $meta ) === (string) $inv['number'] ) {
				$o->delete_meta_data( $meta );
				$o->save();
			}
			$o->add_order_note( sprintf( 'J-Fakturácia: stornovaný doklad – %s č. %s.', mb_strtolower( jinv_kind_label( $inv['kind'] ) ), $inv['number'] ) );
		}
		$msg = 'cancelled';
	}
	$back = isset( $_REQUEST['back'] ) ? esc_url_raw( wp_unslash( $_REQUEST['back'] ) ) : ''; // phpcs:ignore
	wp_safe_redirect( $back ? add_query_arg( 'jinv_msg', $msg, $back ) : jinv_admin_url( array( 'view' => $id, 'jinv_msg' => $msg ) ) );
	exit;
} );

function jinv_action_url( $do, $id, $back = '' ) {
	$url = admin_url( 'admin-post.php?action=jinv_action&do=' . $do . '&id=' . (int) $id . ( $back ? '&back=' . rawurlencode( $back ) : '' ) );
	return wp_nonce_url( $url, 'jinv_' . $do . '_' . (int) $id );
}

function jinv_status_badge( array $inv ) {
	$st = jinv_display_status( $inv );
	$l  = jinv_statuses();
	return '<span class="jinv-st jinv-st-' . esc_attr( $st ) . '">' . esc_html( isset( $l[ $st ] ) ? $l[ $st ] : $st ) . '</span>';
}

/** Každá podpoložka J-Fakturácie je samostatná stránka: issued (Vydané faktúry), received (Prijaté faktúry), settings (Nastavenia). */
function jinv_render_admin( $tab = 'issued' ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$tab    = in_array( $tab, array( 'issued', 'received', 'settings', 'partners', 'bank', 'efaktura', 'companies' ), true ) ? $tab : 'issued';
	$titles = array( 'issued' => 'Vydané faktúry', 'received' => 'Prijaté faktúry', 'settings' => 'Nastavenia', 'partners' => 'Dodávatelia', 'bank' => 'Banka', 'efaktura' => 'E-faktúra', 'companies' => 'Firmy' );
	$view = isset( $_GET['view'] ) ? (int) $_GET['view'] : 0; // phpcs:ignore
	$msgs = array(
		'created'   => 'Doklad je vystavený.',
		'regenerated' => 'Doklad je pregenerovaný podľa aktuálnej objednávky.',
		'paid'      => 'Doklad je označený ako uhradený.',
		'reminded'  => 'Upomienka je odoslaná zákazníkovi.',
		'unpaid'    => 'Doklad je znova neuhradený.',
		'cancelled' => 'Doklad je stornovaný.',
		'sent'      => 'Doklad je odoslaný zákazníkovi e-mailom.',
		'senderr'   => 'E-mail sa nepodarilo odoslať.' . ( ( $e2 = get_transient( 'jinv_err_' . get_current_user_id() ) ) ? ' ' . $e2 : '' ),
		'err'       => 'Doklad sa nepodarilo vystaviť.' . ( ( $e = get_transient( 'jinv_err_' . get_current_user_id() ) ) ? ' ' . $e : '' ),
		'rsaved'    => 'Prijatá faktúra je uložená.',
		'rpaid'     => 'Prijatá faktúra je označená ako uhradená.',
		'runpaid'   => 'Prijatá faktúra je znova neuhradená.',
		'rdelete'   => 'Prijatá faktúra je zmazaná.',
		'psaved'    => 'Dodávateľ je uložený.',
		'payadded'  => 'Úhrada je zapísaná.',
		'paydeleted' => 'Úhrada je zmazaná.',
		'bsaved'    => 'Účet je uložený.',
		'bremoved'  => 'Účet je odpojený, token je zmazaný.',
		'bpair'     => 'Pohyb je spárovaný – úhrada je zapísaná.',
		'bignore'   => 'Pohyb je označený ako ignorovaný.',
		'bunpair'   => 'Spárovanie je zrušené.',
		'bunignore' => 'Pohyb je späť na spárovanie.',
		'csaved'    => 'Firma je uložená.',
		'cnew'      => 'Firma je pridaná a vybraná – doplňte jej údaje na faktúrach a číslovanie.',
		'efasaved'  => 'Nastavenia e-faktúry sú uložené.',
		'efaok'     => 'Spojenie s digitálnym poštárom je v poriadku.',
		'efaerr'    => 'Spojenie s digitálnym poštárom sa nepodarilo overiť – podrobnosti nižšie.',
		'efaoff'    => 'Digitálny poštár je odpojený, tajný kľúč je zmazaný.',
		'payerr'    => 'Úhradu sa nepodarilo zapísať.' . ( ( $e3 = get_transient( 'jinv_err_' . get_current_user_id() ) ) ? ' ' . $e3 : '' ),
	);
	$msg  = isset( $_GET['jinv_msg'] ) ? sanitize_key( $_GET['jinv_msg'] ) : ''; // phpcs:ignore
	?>
	<div class="wrap jinv">
		<h1><?php echo esc_html( $titles[ $tab ] ); ?><?php echo jinv_multi_company() && 'companies' !== $tab ? ' <span class="jinv-company-name">· ' . esc_html( jinv_company_name() ) . '</span>' : ''; ?> <span class="jinv-ver">J-Fakturácia v<?php echo esc_html( JINV_VERSION ); ?></span></h1>
		<?php jinv_render_company_switch(); ?>
		<?php if ( isset( $msgs[ $msg ] ) ) : ?><div class="notice notice-<?php echo in_array( $msg, array( 'err', 'senderr', 'payerr', 'efaerr' ), true ) ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $msgs[ $msg ] ); ?></p></div><?php endif; ?>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore ?><div class="notice notice-success is-dismissible"><p>Nastavenia sú uložené.</p></div><?php endif; ?>
		<?php
		if ( 'settings' === $tab ) {
			jinv_render_settings();
		} elseif ( 'received' === $tab ) {
			jinv_render_received();
		} elseif ( 'partners' === $tab ) {
			jinv_render_partners();
		} elseif ( 'bank' === $tab ) {
			jinv_render_bank();
		} elseif ( 'efaktura' === $tab ) {
			jinv_render_efaktura();
		} elseif ( 'companies' === $tab ) {
			jinv_render_companies();
		} elseif ( $view ) {
			jinv_render_view( $view );
		} else {
			jinv_render_list();
		}
		?>
	</div>
	<?php
}

function jinv_render_list() {
	$year = isset( $_GET['year'] ) ? (int) $_GET['year'] : 0; // phpcs:ignore
	$st   = isset( $_GET['st'] ) ? sanitize_key( $_GET['st'] ) : ''; // phpcs:ignore
	$q    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
	$pg   = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore
	$kinds = array( 'issued' => 'Faktúry', 'proforma' => 'Zálohové faktúry', 'creditnote' => 'Dobropisy' );
	$kind  = isset( $_GET['doc'] ) && isset( $kinds[ $_GET['doc'] ] ) ? sanitize_key( $_GET['doc'] ) : 'issued'; // phpcs:ignore
	$res  = jinv_list( array( 'kind' => $kind, 'year' => $year, 'status' => $st, 's' => $q, 'limit' => 50, 'offset' => ( $pg - 1 ) * 50 ) );
	$s    = jinv_settings();
	$miss = array();
	foreach ( array( 'company' => 'obchodné meno', 'ico' => 'IČO', 'iban' => 'IBAN' ) as $k => $l ) {
		if ( empty( $s[ $k ] ) ) {
			$miss[] = $l;
		}
	}
	?>
	<?php if ( jinv_woo_faktura_active() ) : ?><div class="notice notice-info"><p><strong>Režim prechodu:</strong> beží doplnok Woo Faktura, preto J-Fakturácia faktúry automaticky nevystavuje a do pokladne nepridáva firemné polia (vystavuje Woo Faktura). Doklady z Woo Faktury prevezmeš v <a href="<?php echo esc_url( admin_url( 'admin.php?page=j-invoices-settings&section=import' ) ); ?>">Nastavenia → Importy údajov</a>.</p></div><?php endif; ?>
	<?php if ( $miss ) : ?><div class="notice notice-warning"><p>V nastaveniach chýba: <strong><?php echo esc_html( implode( ', ', $miss ) ); ?></strong>. <a href="<?php echo esc_url( jinv_admin_url( array( 'tab' => 'settings' ) ) ); ?>">Doplniť údaje dodávateľa →</a></p></div><?php endif; ?>
	<form method="get" class="jinv-filter">
		<input type="hidden" name="page" value="j-invoices">
		<?php if ( true ) : ?><select name="doc"><?php foreach ( $kinds as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $kind, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select><?php endif; ?>
		<input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="Číslo, odberateľ, e-mail">
		<select name="year"><option value="0">Všetky roky</option><?php for ( $y = (int) current_time( 'Y' ); $y >= (int) current_time( 'Y' ) - 5; $y-- ) : ?><option value="<?php echo (int) $y; ?>" <?php selected( $year, $y ); ?>><?php echo (int) $y; ?></option><?php endfor; ?></select>
		<select name="st"><option value="">Všetky stavy</option><?php foreach ( array( 'issued' => 'Vystavená', 'overdue' => 'Po splatnosti', 'paid' => 'Uhradená', 'cancelled' => 'Stornovaná' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $st, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<button class="button">Filtrovať</button>
	</form>
	<table class="widefat striped jinv-table">
		<thead><tr><th>Číslo</th><th>Odberateľ</th><th>Objednávka</th><th>Vystavená</th><th>Splatnosť</th><th class="n">Suma</th><th>Stav</th></tr></thead>
		<tbody>
		<?php if ( ! $res['rows'] ) : ?>
			<tr><td colspan="7">Zatiaľ žiadne doklady tohto druhu. Vznikajú automaticky z objednávok (prevod na účet: zálohová faktúra pri objednávke a faktúra po zaplatení; ostatné platby: faktúra po vybavení) alebo ich vystavíš v detaile objednávky (box Doklady).</td></tr>
		<?php endif; ?>
		<?php foreach ( $res['rows'] as $r ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( jinv_admin_url( array( 'view' => $r['id'] ) ) ); ?>"><strong><?php echo esc_html( $r['number'] ); ?></strong></a></td>
				<td><?php echo esc_html( $r['customer_name'] ); ?><br><small><?php echo esc_html( $r['customer_email'] ); ?></small></td>
				<td><?php if ( $r['order_id'] && ( $o = wc_get_order( $r['order_id'] ) ) ) : ?><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">#<?php echo esc_html( $o->get_order_number() ); ?></a><?php else : ?>—<?php endif; ?></td>
				<td><?php echo esc_html( jinv_date( $r['issue_date'] ) ); ?></td>
				<td><?php echo esc_html( jinv_date( $r['due_date'] ) ); ?></td>
				<td class="n"><?php echo esc_html( jinv_money( $r['total'], $r['currency'] ) ); ?></td>
				<td><?php echo jinv_status_badge( $r ); // phpcs:ignore ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $res['total'] > 50 ) : ?>
		<p class="jinv-pages"><?php echo paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pg, 'total' => (int) ceil( $res['total'] / 50 ) ) ); // phpcs:ignore ?></p>
	<?php endif; ?>
	<?php
}

/** Sú v evidencii aj zálohové faktúry alebo dobropisy (napr. po importe)? */
function jinv_has_other_kinds() {
	global $wpdb;
	return (bool) $wpdb->get_var( 'SELECT 1 FROM ' . jinv_table() . " WHERE kind IN ('proforma','creditnote')" . jinv_company_sql() . ' LIMIT 1' ); // phpcs:ignore
}

function jinv_render_view( $id ) {
	$inv = jinv_get( $id );
	if ( ! $inv ) {
		echo '<p>Faktúra neexistuje.</p>';
		return;
	}
	$back = jinv_admin_url( array( 'view' => $id ) );
	$wf   = 'woo-faktura' === $inv['source'];
	$wf_f = $wf && $inv['file'] && jinv_wf_file_path( $inv['file'] );
	$o    = $inv['order_id'] ? wc_get_order( $inv['order_id'] ) : null;
	?>
	<p class="jinv-actions">
		<a class="button" href="<?php echo esc_url( jinv_admin_url( array( 'doc' => $inv['kind'] ) ) ); ?>">← Späť na zoznam</a>
		<?php if ( ! $wf || $wf_f ) : ?>
			<a class="button button-primary" target="_blank" href="<?php echo esc_url( jinv_pdf_url( $id ) ); ?>"><?php echo $wf ? 'Pôvodné PDF (Woo Faktura)' : 'Otvoriť PDF'; ?></a>
			<a class="button" href="<?php echo esc_url( jinv_pdf_url( $id, true ) ); ?>">Stiahnuť PDF</a>
		<?php endif; ?>
		<?php if ( 'cancelled' !== $inv['status'] && $inv['customer_email'] && ( ! $wf || $wf_f ) ) : ?>
			<a class="button" href="<?php echo esc_url( jinv_action_url( 'send', $id, $back ) ); ?>" onclick="return confirm('Poslať doklad <?php echo esc_js( $inv['number'] ); ?> e-mailom na <?php echo esc_js( $inv['customer_email'] ); ?>?');"><?php echo $inv['sent_at'] ? 'Poslať znova e-mailom' : 'Poslať e-mailom'; ?></a>
		<?php endif; ?>
		<?php if ( 'cancelled' !== $inv['status'] && $o && in_array( $inv['kind'], array( 'issued', 'proforma' ), true ) ) : ?>
			<a class="button" href="<?php echo esc_url( jinv_action_url( 'regen', $id, '' ) ); ?>" onclick="return confirm('<?php echo esc_js( jinv_regen_confirm( $inv ) ); ?>');" title="Vytvorí doklad znova z aktuálnej objednávky">Pregenerovať</a>
		<?php endif; ?>
		<?php if ( 'overdue' === jinv_display_status( $inv ) && $inv['customer_email'] ) : ?><a class="button" href="<?php echo esc_url( jinv_action_url( 'remind', $id, $back ) ); ?>" onclick="return confirm('Poslať upomienku k dokladu <?php echo esc_js( $inv['number'] ); ?> na <?php echo esc_js( $inv['customer_email'] ); ?>?');"><?php echo ! empty( $inv['data']['reminded'] ) ? 'Poslať upomienku znova' : 'Poslať upomienku'; ?></a><?php endif; ?>
		<?php if ( 'issued' === $inv['status'] ) : ?><a class="button" href="<?php echo esc_url( jinv_action_url( 'paid', $id, $back ) ); ?>">Označiť ako uhradený</a><?php endif; ?>
		<?php if ( 'paid' === $inv['status'] ) : ?><a class="button" href="<?php echo esc_url( jinv_action_url( 'unpaid', $id, $back ) ); ?>">Zrušiť úhradu</a><?php endif; ?>
		<?php if ( 'cancelled' !== $inv['status'] ) : ?><a class="button jinv-danger" href="<?php echo esc_url( jinv_action_url( 'cancel', $id, $back ) ); ?>" onclick="return confirm('Stornovať doklad <?php echo esc_js( $inv['number'] ); ?>? Číslo ostane obsadené.');">Stornovať</a><?php endif; ?>
		<?php if ( $o ) : ?><a class="button-link" href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">Objednávka #<?php echo esc_html( $o->get_order_number() ); ?></a><?php endif; ?>
		<?php echo jinv_status_badge( $inv ); // phpcs:ignore ?>
	</p>
	<p class="jinv-note">
		<?php if ( $wf ) : ?>
			Doklad je prevzatý z Woo Faktury – platný je pôvodný PDF doklad. <?php echo $wf_f ? '' : 'PDF sa nezachovalo – náhľad nižšie je zostavený z aktuálnych údajov objednávky.'; ?>
		<?php else : ?>
			<?php echo $inv['sent_at'] ? 'Odoslané zákazníkovi ' . esc_html( date_i18n( 'j. n. Y H:i', strtotime( $inv['sent_at'] ) ) ) . '.' : 'Zákazníkovi zatiaľ neodoslané.'; ?>
		<?php endif; ?>
	</p>
	<?php
	if ( 'creditnote' !== $inv['kind'] ) {
		jinv_render_payments_box( $inv, $back );
	}
	?>
	<?php
	// Prevzatý doklad s PDF: zobrazí sa pôvodné PDF (platný doklad), nie náhľad zostavený z dnešných údajov.
	if ( $wf_f ) {
		echo '<iframe class="jinv-pdf" src="' . esc_url( jinv_pdf_url( $id ) ) . '" title="' . esc_attr( $inv['number'] ) . '"></iframe>';
		return;
	}
	echo jinv_render_invoice_html( $inv ); // phpcs:ignore
}

function jinv_render_settings() {
	$s        = jinv_settings();
	$sections = jinv_settings_sections();
	$section  = isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : 'dodavatel'; // phpcs:ignore
	if ( ! isset( $sections[ $section ] ) ) {
		$section = 'dodavatel';
	}
	?>
	<nav class="jinv-tabs" aria-label="Nastavenia">
		<?php foreach ( $sections as $key => $sec ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=j-invoices-settings&section=' . $key ) ); ?>" class="<?php echo $key === $section ? 'is-active' : ''; ?>"><?php echo esc_html( $sec[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
	if ( 'import' === $section ) {
		jinv_render_import();
		return;
	}
	$all = jinv_setting_fields();
	if ( 'doklady' === $section ) {
		jinv_render_presets( $s );
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-settings">
		<?php wp_nonce_field( 'jinv_settings' ); ?>
		<input type="hidden" name="action" value="jinv_save_settings">
		<input type="hidden" name="section" value="<?php echo esc_attr( $section ); ?>">
		<?php foreach ( $sections[ $section ][1] as $title ) : ?>
			<?php if ( empty( $all[ $title ] ) ) { continue; } ?>
			<div class="jinv-panel">
				<h2><?php echo esc_html( $title ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $all[ $title ] as $k => $f ) : ?>
						<tr>
							<th><label for="jinv-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
							<td>
								<?php if ( 'select' === $f[1] ) : ?>
									<select id="jinv-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $k ); ?>"><?php foreach ( $f[3] as $ov => $ol ) : ?><option value="<?php echo esc_attr( $ov ); ?>" <?php selected( (string) $s[ $k ], (string) $ov ); ?>><?php echo esc_html( $ol ); ?></option><?php endforeach; ?></select>
								<?php elseif ( 'checkbox' === $f[1] ) : ?>
									<label><input id="jinv-<?php echo esc_attr( $k ); ?>" type="checkbox" name="<?php echo esc_attr( $k ); ?>" value="1" <?php checked( ! empty( $s[ $k ] ) ); ?>> áno</label>
								<?php else : ?>
									<input id="jinv-<?php echo esc_attr( $k ); ?>" type="<?php echo esc_attr( 'int' === $f[1] ? 'number' : $f[1] ); ?>" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( (string) $s[ $k ] ); ?>" class="<?php echo in_array( $f[1], array( 'number', 'int' ), true ) ? 'small-text' : 'regular-text'; ?>"<?php echo 'int' === $f[1] ? ' min="0"' : ''; ?>>
								<?php endif; ?>
								<?php if ( $f[2] ) : ?><p class="description"><?php echo esc_html( $f[2] ); ?></p><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>
		<?php endforeach; ?>
		<?php if ( 'doklady' === $section ) : ?>
			<p class="description">Ukážka čísla ďalšej faktúry: <strong><?php echo esc_html( 'order' === $s['numbering'] ? 'ako objednávka (napr. ' . ( ( $lo = wc_get_orders( array( 'limit' => 1, 'type' => 'shop_order' ) ) ) ? $lo[0]->get_order_number() : '1234' ) . ')' : jinv_next_number( 'issued', null, (int) current_time( 'Y' ) )[0] ); ?></strong>. Zmena platí pre nové doklady, vystavené ostávajú nezmenené.</p>
			<p>Ukážka PDF z poslednej objednávky (nič sa neuloží ani neodošle): <a class="button" target="_blank" href="<?php echo esc_url( jinv_pdf_sample_url( 'issued' ) ); ?>">Faktúra</a> <a class="button" target="_blank" href="<?php echo esc_url( jinv_pdf_sample_url( 'proforma' ) ); ?>">Zálohová faktúra s QR</a></p>
		<?php endif; ?>
		<?php submit_button( 'Uložiť nastavenia' ); ?>
	</form>
	<?php
}

/** Text potvrdenia pred pregenerovaním podľa nastavení. */
function jinv_regen_confirm( array $inv ) {
	$what = mb_strtolower( jinv_kind_label( $inv['kind'] ) );
	$num  = 'new' === jinv_opt( 'regen_number' ) ? 'dostane nové číslo a pôvodná č. ' . $inv['number'] . ' sa stornuje' : 'ponechá si číslo ' . $inv['number'];
	$date = 'keep' === jinv_opt( 'regen_date' ) ? 'pôvodný dátum vystavenia' : 'dnešný dátum vystavenia';
	return 'Pregenerovať ' . $what . ' podľa aktuálnej objednávky? Doklad ' . $num . ', ' . $date . '. E-mail zákazníkovi sa nepošle.';
}

/** Box „Odporúčané nastavenia“ – predvoľby postupu fakturácie jedným klikom. */
function jinv_render_presets( array $s ) {
	$presets = jinv_presets();
	if ( ! $presets ) {
		return;
	}
	$done   = isset( $_GET['preset_done'] ) ? sanitize_key( wp_unslash( $_GET['preset_done'] ) ) : ''; // phpcs:ignore
	$fields = array();
	foreach ( jinv_setting_fields() as $group ) {
		$fields += $group;
	}
	if ( $done && isset( $presets[ $done ] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>Nastavené: <strong>' . esc_html( $presets[ $done ]['label'] ) . '</strong>. Hodnoty nižšie sú už uložené – skontroluj ich.</p></div>';
	}
	echo '<div class="jinv-presets"><h2>Odporúčané nastavenia</h2><p class="description">Nastaví postup fakturácie naraz. Prepíšu sa len uvedené hodnoty, údaje dodávateľa a ostatné nastavenia ostanú.</p>';
	foreach ( $presets as $key => $p ) {
		$lines = array();
		foreach ( (array) ( $p['values'] ?? array() ) as $k => $v ) {
			if ( ! isset( $fields[ $k ] ) ) {
				continue;
			}
			$f       = $fields[ $k ];
			$shown   = isset( $f[3] ) && is_array( $f[3] ) && isset( $f[3][ $v ] ) ? $f[3][ $v ] : ( 'checkbox' === $f[1] ? ( $v ? 'áno' : 'nie' ) : (string) $v );
			$lines[] = $f[0] . ': ' . $shown;
		}
		$active = isset( $s['preset'] ) && $s['preset'] === $key;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jinv-preset' . ( $active ? ' is-active' : '' ) . '">';
		wp_nonce_field( 'jinv_preset' );
		echo '<input type="hidden" name="action" value="jinv_apply_preset"><input type="hidden" name="preset" value="' . esc_attr( $key ) . '">';
		echo '<strong>' . esc_html( $p['label'] ) . '</strong>' . ( $active ? ' <span class="jinv-preset-on">nastavené</span>' : '' );
		if ( ! empty( $p['desc'] ) ) {
			echo '<p>' . esc_html( $p['desc'] ) . '</p>';
		}
		if ( $lines ) {
			echo '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		}
		echo '<button class="button" onclick="return confirm(\'' . esc_js( 'Nastaviť „' . $p['label'] . '“? Uvedené hodnoty sa prepíšu.' ) . '\');">Nastaviť</button></form>';
	}
	echo '</div>';
}
