<?php
/**
 * E-faktúra (Peppol) – spojenie s digitálnym poštárom cez SAPI-SK.
 *
 * Etapa 1 (0.13): nastavenia, prihlásenie (OAuth2 client credentials), test spojenia, overenie príjemcu v sieti Peppol.
 * Ďalšie etapy: príjem e-faktúr do prijatých faktúr (webhook + zoznam zmien), odosielanie faktúr a dobropisov (UBL Peppol BIS 3.0).
 *
 * Predvolený poskytovateľ je Verteco (certifikovaný poskytovateľ EFSK000031); rozhranie SAPI-SK je jednotné,
 * preto sa dá zadať aj iný poskytovateľ (adresa API). Kľúč sa ukladá zašifrovaný (jinv_encrypt, AES-256-GCM).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'j-invoices', 'E-faktúra', 'E-faktúra', 'manage_woocommerce', 'j-invoices-efaktura', function () {
		jinv_render_admin( 'efaktura' );
	}, 4 );
}, 12 );

/* ---------------------------------------------------------------- Nastavenia */

/** Známi poskytovatelia: adresy testovacieho a ostrého prostredia (cesty /sapi a /api/v1 sú rovnaké). */
function jinv_efa_providers() {
	return apply_filters( 'jinv_efa_providers', array(
		'verteco' => array(
			'name' => 'Verteco Peppol',
			'test' => 'https://test.peppol.verteco.digital',
			'live' => 'https://peppol.verteco.digital',
			'keys' => 'API tokeny',
			'help' => 'V portáli Verteco → <strong>API tokeny</strong> → nový kľúč. Client ID je UUID kľúča, tajný kľúč začína na <code>vpt_</code> (zobrazí sa len raz).',
		),
		'custom'  => array(
			'name' => 'Iný poskytovateľ (SAPI-SK)',
			'test' => '',
			'live' => '',
			'keys' => '',
			'help' => 'Adresu API, Client ID a tajný kľúč dostanete od svojho digitálneho poštára. Rozhranie musí byť SAPI-SK (/sapi/auth/token, /sapi/document/…).',
		),
	) );
}

/** Kľúč voľby e-faktúry: firma 1 = jinv_efa, ďalšie jinv_efa_c{N}. */
function jinv_efa_key( $id = null ) {
	$id = null === $id ? ( function_exists( 'jinv_company' ) ? jinv_company() : 1 ) : (int) $id;
	return 1 === $id ? 'jinv_efa' : 'jinv_efa_c' . $id;
}

function jinv_efa_cfg() {
	$c = get_option( jinv_efa_key(), array() );
	return array_merge( array(
		'provider'    => 'verteco',
		'mode'        => 'test',   // test = testovacie prostredie (sandbox), live = ostrá sieť Peppol
		'base_custom' => '',
		'client_id'   => '',
		'secret'      => '',       // zašifrovaný
		'secret_tail' => '',
		'participant' => '',       // Peppol ID firmy, napr. 0245:2121039162
		'last_test'   => '',
		'last_ok'     => 0,
		'last_msg'    => '',
		'company'     => '',       // názov firmy u poskytovateľa (z posledného testu)
		'company_id'  => '',       // ID firmy u poskytovateľa (portálové API – webhook)
		'receive_auto' => 1,       // automatický príjem e-faktúr (každých 30 minút + webhook)
		'last_receive' => '',
		'receive_msg'  => '',
		'receive_err'  => 0,
		'wh_secret'    => '',      // podpisový kľúč webhooku (zašifrovaný)
		'wh_url'       => '',
	), is_array( $c ) ? $c : array() );
}

function jinv_efa_save( array $c ) {
	update_option( jinv_efa_key(), $c, false );
}

/** Je e-faktúra nastavená (kľúč aj Peppol ID)? */
function jinv_efa_ready() {
	$c = jinv_efa_cfg();
	return '' !== $c['client_id'] && '' !== $c['secret'] && '' !== $c['participant'] && '' !== jinv_efa_base( $c );
}

/** Adresa API poskytovateľa (bez lomky na konci). */
function jinv_efa_base( $c = null ) {
	$c = $c ?: jinv_efa_cfg();
	if ( 'custom' === $c['provider'] ) {
		return untrailingslashit( (string) $c['base_custom'] );
	}
	$p = jinv_efa_providers()[ $c['provider'] ] ?? null;
	return $p ? untrailingslashit( (string) $p[ 'live' === $c['mode'] ? 'live' : 'test' ] ) : '';
}

/** Navrhnuté Peppol ID z DIČ v nastaveniach dodávateľa (slovenská schéma 0245 = DIČ). */
function jinv_efa_suggest_participant() {
	$dic = preg_replace( '/\D+/', '', (string) jinv_opt( 'dic' ) );
	return 10 === strlen( $dic ) ? '0245:' . $dic : '';
}

/** Normalizuje identifikátor príjemcu: DIČ (10 číslic) → 0245:DIČ, IČ DPH SK… → 0245:DIČ, inak ponechá schéma:hodnota. */
function jinv_efa_normalize_id( $id ) {
	$id = strtoupper( preg_replace( '/\s+/', '', (string) $id ) );
	if ( preg_match( '/^(?:SK)?(\d{10})$/', $id, $m ) ) {
		return '0245:' . $m[1];
	}
	if ( preg_match( '/^(\d{4}):(.+)$/', $id, $m ) ) {
		return $m[1] . ':' . ( '0245' === $m[1] ? preg_replace( '/^SK/', '', $m[2] ) : $m[2] );
	}
	return $id;
}

/* ---------------------------------------------------------------- Komunikácia */

/**
 * HTTP požiadavka na poskytovateľa. $auth = 'key' (portálové API, Bearer vpt_…) alebo 'sapi' (Bearer access token + firma).
 * Vráti [ 'code' => int, 'body' => array|string, 'headers' => array ] alebo WP_Error.
 */
function jinv_efa_http( $method, $path, $args = array(), $auth = 'sapi', $retry = true ) {
	$c    = jinv_efa_cfg();
	$base = jinv_efa_base( $c );
	if ( '' === $base ) {
		return new WP_Error( 'jinv_efa_cfg', 'Chýba adresa API poskytovateľa.' );
	}
	$headers = array( 'Accept' => 'application/json' );
	if ( 'key' === $auth ) {
		$secret = jinv_decrypt( $c['secret'] );
		if ( '' === $secret ) {
			return new WP_Error( 'jinv_efa_cfg', 'Chýba tajný kľúč API.' );
		}
		$headers['Authorization'] = 'Bearer ' . $secret;
	} elseif ( 'sapi' === $auth ) {
		$tok = jinv_efa_token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$headers['Authorization'] = 'Bearer ' . $tok;
		if ( '' !== $c['participant'] ) {
			$headers['X-Peppol-Participant-Id'] = $c['participant'];
		}
	}
	$req = array(
		'method'  => $method,
		'timeout' => 30,
		'headers' => array_merge( $headers, (array) ( $args['headers'] ?? array() ) ),
	);
	if ( isset( $args['json'] ) ) {
		$req['headers']['Content-Type'] = 'application/json';
		$req['body']                    = wp_json_encode( $args['json'] );
	} elseif ( isset( $args['body'] ) ) {
		$req['body'] = $args['body'];
	}
	$url = $base . $path;
	if ( ! empty( $args['query'] ) ) {
		$url = add_query_arg( array_map( 'rawurlencode', $args['query'] ), $url );
	}
	$res = wp_remote_request( $url, $req );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'jinv_efa_net', 'Poskytovateľ neodpovedá: ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$raw  = (string) wp_remote_retrieve_body( $res );
	$body = json_decode( $raw, true );
	// Vypršaný alebo odmietnutý token – raz skúsiť nový.
	if ( 401 === $code && 'sapi' === $auth && $retry ) {
		jinv_efa_forget_token();
		return jinv_efa_http( $method, $path, $args, $auth, false );
	}
	return array(
		'code'    => $code,
		'body'    => is_array( $body ) ? $body : $raw,
		'headers' => wp_remote_retrieve_headers( $res ),
	);
}

/** Zrozumiteľná chyba z odpovede (SAPI: error.code + message; portál: error + message; inak HTML/text). */
function jinv_efa_error( $r ) {
	if ( is_wp_error( $r ) ) {
		return $r->get_error_message();
	}
	$b    = $r['body'];
	$code = '';
	$msg  = '';
	if ( is_array( $b ) ) {
		if ( isset( $b['error'] ) && is_array( $b['error'] ) ) {
			$code = (string) ( $b['error']['code'] ?? '' );
			$msg  = (string) ( $b['error']['message'] ?? '' );
		} else {
			$code = is_string( $b['error'] ?? null ) ? $b['error'] : '';
			$msg  = (string) ( $b['message'] ?? $b['error_description'] ?? '' );
		}
	}
	$hint = array(
		401 => 'neplatné prihlasovacie údaje',
		403 => 'kľúč nemá oprávnenie pre túto firmu',
		404 => 'nenájdené',
		429 => 'príliš veľa požiadaviek – skúste o chvíľu',
	);
	$out = 'HTTP ' . $r['code'];
	if ( $code ) {
		$out .= ' ' . $code;
	}
	$out .= ': ' . ( $msg ?: ( $hint[ $r['code'] ] ?? ( is_array( $b ) ? 'neznáma chyba' : 'odpoveď nie je z API poskytovateľa' ) ) );
	return $out;
}

function jinv_efa_token_key() {
	$c = jinv_efa_cfg();
	return 'jinv_efa_tok_' . md5( jinv_efa_base( $c ) . '|' . $c['client_id'] );
}

function jinv_efa_forget_token() {
	delete_transient( jinv_efa_token_key() );
}

/** Prístupový token SAPI-SK (OAuth2 client credentials, platí 60 min). Uložený zašifrovaný v transiente. */
function jinv_efa_token() {
	$key    = jinv_efa_token_key();
	$cached = get_transient( $key );
	if ( $cached ) {
		$t = jinv_decrypt( $cached );
		if ( '' !== $t ) {
			return $t;
		}
	}
	$c      = jinv_efa_cfg();
	$secret = jinv_decrypt( $c['secret'] );
	if ( '' === $c['client_id'] || '' === $secret ) {
		return new WP_Error( 'jinv_efa_cfg', 'Chýba Client ID alebo tajný kľúč API.' );
	}
	$r = jinv_efa_http( 'POST', '/sapi/auth/token', array(
		'json' => array(
			'grant_type'    => 'client_credentials',
			'client_id'     => $c['client_id'],
			'client_secret' => $secret,
		),
	), 'none' );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( 200 !== $r['code'] || empty( $r['body']['access_token'] ) ) {
		return new WP_Error( 'jinv_efa_auth', 'Prihlásenie k poskytovateľovi zlyhalo – ' . jinv_efa_error( $r ) );
	}
	$ttl = max( 60, (int) ( $r['body']['expires_in'] ?? 3600 ) - 120 );
	set_transient( $key, jinv_encrypt( (string) $r['body']['access_token'] ), $ttl );
	return (string) $r['body']['access_token'];
}

/**
 * Test spojenia: prihlásenie SAPI-SK, overenie kľúča v portálovom API a nájdenie firmy podľa Peppol ID.
 * Vráti [ ok => bool, lines => [ [ ok|warn|err, text ], … ] ] a zapíše výsledok do nastavení.
 */
function jinv_efa_test() {
	$c     = jinv_efa_cfg();
	$lines = array();
	$ok    = true;

	jinv_efa_forget_token();
	$tok = jinv_efa_token();
	if ( is_wp_error( $tok ) ) {
		$lines[] = array( 'err', $tok->get_error_message() );
		$ok      = false;
	} else {
		$lines[] = array( 'ok', 'Prihlásenie SAPI-SK v poriadku (prístupový token získaný).' );
	}

	if ( 'verteco' === $c['provider'] ) {
		$me = jinv_efa_http( 'GET', '/api/v1/auth/me', array(), 'key' );
		if ( ! is_wp_error( $me ) && 200 === $me['code'] && is_array( $me['body'] ) ) {
			$lines[] = array( 'ok', 'Kľúč patrí účtu ' . sanitize_text_field( (string) ( $me['body']['email'] ?? $me['body']['user']['email'] ?? '?' ) ) . '.' );
		} else {
			$lines[] = array( 'warn', 'Overenie kľúča v portáli: ' . jinv_efa_error( $me ) );
		}
		$co = jinv_efa_http( 'GET', '/api/v1/companies', array(), 'key' );
		if ( ! is_wp_error( $co ) && 200 === $co['code'] && is_array( $co['body'] ) ) {
			$list  = isset( $co['body']['data'] ) && is_array( $co['body']['data'] ) ? $co['body']['data'] : ( isset( $co['body']['companies'] ) ? $co['body']['companies'] : $co['body'] );
			$found = null;
			$ids   = array();
			foreach ( (array) $list as $comp ) {
				if ( ! is_array( $comp ) ) {
					continue;
				}
				$pid   = (string) ( $comp['peppolParticipantId'] ?? $comp['peppolId'] ?? '' );
				$ids[] = $pid;
				$dic   = preg_replace( '/\D+/', '', (string) ( $comp['dic'] ?? '' ) );
				if ( ( $pid && jinv_efa_normalize_id( $pid ) === jinv_efa_normalize_id( $c['participant'] ) ) || ( $dic && '0245:' . $dic === jinv_efa_normalize_id( $c['participant'] ) ) ) {
					$found = $comp;
				}
			}
			if ( $found ) {
				$c['company']    = sanitize_text_field( (string) ( $found['legalName'] ?? $found['name'] ?? '' ) );
				$c['company_id'] = sanitize_text_field( (string) ( $found['id'] ?? '' ) );
				$lines[]      = array( 'ok', 'Firma ' . ( $c['company'] ?: $c['participant'] ) . ' je u poskytovateľa aktívna' . ( isset( $found['status'] ) ? ' (stav: ' . sanitize_text_field( (string) $found['status'] ) . ')' : '' ) . '.' );
			} elseif ( '' === $c['participant'] ) {
				$lines[] = array( 'warn', 'Nie je zadané Peppol ID firmy.' );
				$ok      = false;
			} else {
				$lines[] = array( 'err', 'Firma s Peppol ID ' . $c['participant'] . ' sa pod týmto kľúčom nenašla' . ( $ids ? ' (dostupné: ' . implode( ', ', array_filter( $ids ) ) . ')' : '' ) . '.' );
				$ok      = false;
			}
		} else {
			$lines[] = array( 'warn', 'Zoznam firiem: ' . jinv_efa_error( $co ) );
		}
	}

	if ( $ok && '' !== $c['participant'] ) {
		$d = jinv_efa_discovery( $c['participant'] );
		if ( is_wp_error( $d ) ) {
			$lines[] = array( 'warn', 'Overenie v sieti Peppol: ' . $d->get_error_message() );
		} else {
			$lines[] = $d['found'] ? array( 'ok', 'Firma je v sieti Peppol dohľadateľná – e-faktúry k nej môžu prichádzať.' ) : array( 'warn', 'Firma zatiaľ nie je v sieti Peppol dohľadateľná (registrácia môže chvíľu trvať; v ostrej prevádzke treba vybrať poskytovateľa aj na portáli Finančnej správy).' );
		}
	}

	$c['last_test'] = current_time( 'mysql' );
	$c['last_ok']   = $ok ? 1 : 0;
	$c['last_msg']  = implode( ' ', array_map( fn( $l ) => $l[1], $lines ) );
	jinv_efa_save( $c );
	return array( 'ok' => $ok, 'lines' => $lines );
}

/**
 * Je príjemca v sieti Peppol? $id = Peppol ID, DIČ alebo IČ DPH.
 * Vráti [ found => bool, id => string, data => array ] alebo WP_Error.
 */
function jinv_efa_discovery( $id ) {
	$pid = jinv_efa_normalize_id( $id );
	if ( ! preg_match( '/^\d{4}:\S+$/', $pid ) ) {
		return new WP_Error( 'jinv_efa_id', 'Zadajte Peppol ID (napr. 0245:2121039162), DIČ alebo IČ DPH.' );
	}
	$r = jinv_efa_http( 'GET', '/sapi/discovery', array( 'query' => array( 'receiverId' => $pid ) ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( 404 === $r['code'] ) {
		return array( 'found' => false, 'id' => $pid, 'data' => is_array( $r['body'] ) ? $r['body'] : array() );
	}
	if ( 200 !== $r['code'] || ! is_array( $r['body'] ) ) {
		return new WP_Error( 'jinv_efa_disc', jinv_efa_error( $r ) );
	}
	$b     = $r['body'];
	$found = isset( $b['found'] ) ? (bool) $b['found'] : ( isset( $b['registered'] ) ? (bool) $b['registered'] : ! empty( $b ) );
	return array( 'found' => $found, 'id' => $pid, 'data' => $b );
}

/* ---------------------------------------------------------------- Akcie */

add_action( 'admin_post_jinv_efa_save', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	check_admin_referer( 'jinv_efa_save' );
	$in  = wp_unslash( $_POST );
	$c   = jinv_efa_cfg();
	$old = jinv_efa_base( $c ) . '|' . $c['client_id'];

	if ( ! empty( $in['disconnect'] ) ) {
		jinv_efa_forget_token();
		$c['secret']      = '';
		$c['secret_tail'] = '';
		$c['last_ok']     = 0;
		$c['last_msg']    = '';
		jinv_efa_save( $c );
		wp_safe_redirect( jinv_admin_url( array( 'tab' => 'efaktura', 'jinv_msg' => 'efaoff' ) ) );
		exit;
	}

	$prov            = sanitize_key( $in['provider'] ?? 'verteco' );
	$c['provider']   = isset( jinv_efa_providers()[ $prov ] ) ? $prov : 'verteco';
	$c['mode']       = 'live' === ( $in['mode'] ?? '' ) ? 'live' : 'test';
	$base            = esc_url_raw( trim( (string) ( $in['base_custom'] ?? '' ) ), array( 'https' ) );
	$c['base_custom'] = $base ? untrailingslashit( $base ) : '';
	$c['client_id']  = preg_replace( '/[^A-Za-z0-9_\-:.]/', '', (string) ( $in['client_id'] ?? '' ) );
	$c['participant'] = jinv_efa_normalize_id( (string) ( $in['participant'] ?? '' ) );
	// Kľúč: bez medzier a neviditeľných znakov (pri kopírovaní z prehliadača).
	$sec = preg_replace( '/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', (string) ( $in['secret'] ?? '' ) );
	if ( '' !== $sec ) {
		$c['secret']      = jinv_encrypt( $sec );
		$c['secret_tail'] = substr( $sec, -4 );
	}
	if ( $old !== jinv_efa_base( $c ) . '|' . $c['client_id'] || '' !== $sec ) {
		jinv_efa_forget_token();
		$c['last_ok']  = 0;
		$c['last_msg'] = '';
	}
	jinv_efa_save( $c );

	$msg = 'efasaved';
	if ( ! empty( $in['test'] ) || '' !== $sec ) {
		$t = jinv_efa_test();
		set_transient( 'jinv_efa_test_' . get_current_user_id(), $t, 300 );
		$msg = $t['ok'] ? 'efaok' : 'efaerr';
	}
	wp_safe_redirect( jinv_admin_url( array( 'tab' => 'efaktura', 'jinv_msg' => $msg ) ) );
	exit;
} );

add_action( 'admin_post_jinv_efa_lookup', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	check_admin_referer( 'jinv_efa_lookup' );
	$id = sanitize_text_field( wp_unslash( $_POST['receiver'] ?? '' ) );
	$r  = jinv_efa_discovery( $id );
	set_transient( 'jinv_efa_lookup_' . get_current_user_id(), array( 'q' => $id, 'r' => is_wp_error( $r ) ? $r->get_error_message() : $r ), 300 );
	wp_safe_redirect( jinv_admin_url( array( 'tab' => 'efaktura', 'lookup' => 1 ) ) );
	exit;
} );

/* ---------------------------------------------------------------- Stránka */

function jinv_render_efaktura() {
	$c     = jinv_efa_cfg();
	$provs = jinv_efa_providers();
	$uid   = get_current_user_id();
	$test  = get_transient( 'jinv_efa_test_' . $uid );
	delete_transient( 'jinv_efa_test_' . $uid );
	$look  = isset( $_GET['lookup'] ) ? get_transient( 'jinv_efa_lookup_' . $uid ) : null; // phpcs:ignore
	delete_transient( 'jinv_efa_lookup_' . $uid );
	$sugg  = jinv_efa_suggest_participant();
	$part  = $c['participant'] ?: $sugg;
	$icons = array( 'ok' => '✅', 'warn' => '⚠️', 'err' => '❌' );
	?>
	<div class="jinv-panel">
		<h2>Stav</h2>
		<p>
			<?php if ( ! jinv_efa_ready() ) : ?>
				<span class="jinv-st">nenastavené</span> Zadajte údaje digitálneho poštára nižšie.
			<?php elseif ( $c['last_ok'] ) : ?>
				<span class="jinv-st jinv-st-paid">spojenie v poriadku</span>
			<?php else : ?>
				<span class="jinv-st jinv-st-overdue">neoverené</span>
			<?php endif; ?>
			<?php if ( jinv_efa_ready() ) : ?>
				<?php echo esc_html( $provs[ $c['provider'] ]['name'] ?? $c['provider'] ); ?> ·
				<strong><?php echo 'live' === $c['mode'] ? 'ostrá prevádzka' : 'testovacie prostredie'; ?></strong> ·
				Peppol ID <code><?php echo esc_html( $c['participant'] ); ?></code><?php echo $c['company'] ? ' · ' . esc_html( $c['company'] ) : ''; ?>
				<?php if ( $c['last_test'] ) : ?><br><span class="description">Posledný test <?php echo esc_html( mysql2date( 'j. n. Y H:i', $c['last_test'] ) ); ?></span><?php endif; ?>
			<?php endif; ?>
		</p>
		<?php if ( is_array( $test ) && ! empty( $test['lines'] ) ) : ?>
			<ul class="jinv-efa-test">
				<?php foreach ( $test['lines'] as $l ) : ?><li><?php echo esc_html( ( $icons[ $l[0] ] ?? '' ) . ' ' . $l[1] ); ?></li><?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="description">E-faktúry od 1. 1. 2027: <strong>prijímať</strong> ich musí každá firma; <strong>vystavovať a posielať</strong> len platiteľ DPH (faktúry firmám na Slovensku). Faktúry spotrebiteľom a zálohové faktúry ostávajú v PDF.</p>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-panel jinv-rform" autocomplete="off">
		<?php wp_nonce_field( 'jinv_efa_save' ); ?>
		<input type="hidden" name="action" value="jinv_efa_save">
		<h2>Digitálny poštár</h2>
		<table class="form-table" role="presentation">
			<tr><th><label for="efa-prov">Poskytovateľ</label></th><td>
				<select id="efa-prov" name="provider">
					<?php foreach ( $provs as $k => $p ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['provider'], $k ); ?>><?php echo esc_html( $p['name'] ); ?></option><?php endforeach; ?>
				</select>
				<p class="description"><?php echo wp_kses_post( $provs[ $c['provider'] ]['help'] ?? '' ); ?></p>
			</td></tr>
			<tr><th>Prostredie</th><td>
				<label><input type="radio" name="mode" value="test" <?php checked( 'live' !== $c['mode'] ); ?>> testovacie (sandbox) – nič sa nedoručuje skutočným firmám ani Finančnej správe</label><br>
				<label><input type="radio" name="mode" value="live" <?php checked( 'live' === $c['mode'] ); ?>> ostrá prevádzka</label>
				<p class="description">Testovacie a ostré prostredie majú samostatné účty aj kľúče. Pri prepnutí vložte kľúč z daného prostredia.</p>
			</td></tr>
			<tr class="efa-custom"><th><label for="efa-base">Adresa API</label></th><td><input id="efa-base" name="base_custom" class="regular-text" type="url" placeholder="https://…" value="<?php echo esc_attr( $c['base_custom'] ); ?>"> <span class="description">len pri inom poskytovateľovi</span></td></tr>
			<tr><th><label for="efa-cid">Client ID</label></th><td><input id="efa-cid" name="client_id" class="regular-text" spellcheck="false" value="<?php echo esc_attr( $c['client_id'] ); ?>" placeholder="UUID kľúča"></td></tr>
			<tr><th><label for="efa-sec">Tajný kľúč</label></th><td>
				<input id="efa-sec" type="password" name="secret" class="large-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $c['secret'] ? 'uložený (…' . esc_attr( $c['secret_tail'] ) . ') – nový kľúč ho nahradí' : 'vpt_…'; ?>">
				<p class="description">Ukladá sa zašifrovaný, v administrácii sa už nezobrazí.</p>
			</td></tr>
			<tr><th><label for="efa-pid">Peppol ID firmy</label></th><td>
				<input id="efa-pid" name="participant" class="regular-text" spellcheck="false" value="<?php echo esc_attr( $part ); ?>" placeholder="0245:DIČ">
				<p class="description">Na Slovensku <code>0245:</code> + DIČ<?php echo $sugg ? ' (podľa nastavení dodávateľa: <code>' . esc_html( $sugg ) . '</code>)' : ''; ?>. Môžete zadať aj samotné DIČ.</p>
			</td></tr>
		</table>
		<p>
			<button class="button button-primary" name="test" value="1">Uložiť a otestovať spojenie</button>
			<button class="button">Len uložiť</button>
			<?php if ( $c['secret'] ) : ?><button class="button jinv-danger" name="disconnect" value="1" style="float:right" onclick="return confirm('Odpojiť digitálneho poštára? Tajný kľúč sa zmaže.');">Odpojiť</button><?php endif; ?>
		</p>
	</form>

	<?php if ( jinv_efa_ready() ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jinv-panel">
			<?php wp_nonce_field( 'jinv_efa_lookup' ); ?>
			<input type="hidden" name="action" value="jinv_efa_lookup">
			<h2>Overiť príjemcu v sieti Peppol</h2>
			<p>Prijíma firma e-faktúry? <input name="receiver" class="regular-text" placeholder="DIČ, IČ DPH alebo Peppol ID" value="<?php echo esc_attr( is_array( $look ) ? $look['q'] : '' ); ?>"> <button class="button">Overiť</button></p>
			<?php if ( is_array( $look ) ) : ?>
				<p>
					<?php if ( is_string( $look['r'] ) ) : ?>
						❌ <?php echo esc_html( $look['r'] ); ?>
					<?php elseif ( $look['r']['found'] ) : ?>
						✅ <code><?php echo esc_html( $look['r']['id'] ); ?></code> je v sieti Peppol – e-faktúru jej môžete poslať.
					<?php else : ?>
						⚠️ <code><?php echo esc_html( $look['r']['id'] ); ?></code> v sieti Peppol nie je – faktúru treba poslať ako doteraz (PDF).
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</form>
	<?php endif; ?>

	<?php if ( function_exists( 'jinv_render_efa_receive' ) ) { jinv_render_efa_receive(); } ?>

	<div class="jinv-panel">
		<h2>Čo sa pripravuje</h2>
		<ul style="list-style:disc;padding-left:20px">
			<li><strong>Odosielanie</strong> – faktúry a dobropisy firmám ako e-faktúra (Peppol BIS 3.0) s potvrdením o doručení; pre platiteľov DPH.</li>
		</ul>
	</div>
	<script>
	( function () {
		var s = document.getElementById( 'efa-prov' ), r = document.querySelector( '.efa-custom' );
		function t() { r.style.display = 'custom' === s.value ? '' : 'none'; }
		if ( s && r ) { s.addEventListener( 'change', t ); t(); }
	} )();
	</script>
	<?php
}
