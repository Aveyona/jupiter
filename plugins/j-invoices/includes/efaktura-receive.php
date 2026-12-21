<?php
/**
 * E-faktúra – príjem (etapa 2, 0.14).
 *
 * Prijaté e-faktúry (Peppol BIS 3.0, UBL Invoice / CreditNote) sa stiahnu od digitálneho poštára cez SAPI-SK
 * a zapíšu do Prijatých faktúr: dodávateľ (spárovaný alebo nový v adresári), číslo, VS, dátumy, suma, IBAN, položky.
 * K faktúre sa uloží originál XML (archív – účtovný doklad) a PDF (originál dodávateľa alebo zobrazenie z XML).
 *
 * Postup podľa SAPI-SK: GET /sapi/document/receive?status=received&cursor= → uložiť doklad → POST …/acknowledge.
 * Spúšťa sa: každých 30 minút (cron), okamžite webhookom od poskytovateľa (len podnet – obsah sa vždy načíta cez API)
 * a tlačidlom Prijať teraz. Ten istý doklad sa nezapíše dvakrát (odkaz peppol:<documentId>).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------- Čítanie UBL */

/**
 * Údaje z e-faktúry (UBL 2.1). Vráti pole alebo WP_Error.
 * [ type invoice|creditnote, type_code, number, issue_date, due_date, supply_date, currency, total, tax, base, vs, iban,
 *   supplier[name, ico, dic, icdph, peppol, street, city, zip, country, email], order_ref, note, lines[ … ], attachments[ name, mime, data ] ]
 */
function jinv_efa_parse_ubl( $xml ) {
	$xml = (string) $xml;
	if ( '' === trim( $xml ) || false !== stripos( $xml, '<!DOCTYPE' ) || false !== stripos( $xml, '<!ENTITY' ) ) {
		return new WP_Error( 'jinv_efa_xml', 'Doklad nie je platné XML (alebo obsahuje nepovolenú deklaráciu DOCTYPE).' );
	}
	$prev = libxml_use_internal_errors( true );
	$dom  = new DOMDocument();
	$ok   = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_PARSEHUGE );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( ! $ok || ! $dom->documentElement ) {
		return new WP_Error( 'jinv_efa_xml', 'Doklad sa nepodarilo prečítať (chybné XML).' );
	}
	$root = $dom->documentElement->localName;
	if ( ! in_array( $root, array( 'Invoice', 'CreditNote' ), true ) ) {
		return new WP_Error( 'jinv_efa_xml', 'Nepodporovaný druh dokladu: ' . $root . '.' );
	}
	$xp = new DOMXPath( $dom );
	$xp->registerNamespace( 'cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2' );
	$xp->registerNamespace( 'cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2' );
	$doc = $dom->documentElement;
	$v   = function ( $path, $ctx = null ) use ( $xp, $doc ) {
		$n = $xp->query( $path, $ctx ? $ctx : $doc );
		return $n && $n->length ? trim( (string) $n->item( 0 )->textContent ) : '';
	};
	$num  = function ( $s ) {
		return round( (float) str_replace( ',', '.', (string) $s ), 2 );
	};
	$date = function ( $s ) {
		return preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $s ) ? substr( $s, 0, 10 ) : '';
	};
	$cn = 'CreditNote' === $root;

	// Dodávateľ.
	$sp     = $xp->query( 'cac:AccountingSupplierParty/cac:Party', $doc )->item( 0 );
	$name   = $sp ? ( $v( 'cac:PartyLegalEntity/cbc:RegistrationName', $sp ) ?: $v( 'cac:PartyName/cbc:Name', $sp ) ) : '';
	$taxid  = $sp ? strtoupper( preg_replace( '/\s+/', '', $v( 'cac:PartyTaxScheme/cbc:CompanyID', $sp ) ) ) : '';
	$endp   = $sp ? $v( 'cbc:EndpointID', $sp ) : '';
	$escheme = $sp && ( $e = $xp->query( 'cbc:EndpointID', $sp )->item( 0 ) ) ? $e->getAttribute( 'schemeID' ) : '';
	$legal  = $sp ? preg_replace( '/\s+/', '', $v( 'cac:PartyLegalEntity/cbc:CompanyID', $sp ) ) : '';
	$dic    = '';
	if ( '0245' === $escheme && preg_match( '/^\d{10}$/', $endp ) ) {
		$dic = $endp;
	} elseif ( preg_match( '/^SK(\d{10})$/', $taxid, $m ) ) {
		$dic = $m[1];
	}
	$supplier = array(
		'name'    => $name,
		'ico'     => preg_match( '/^\d{6,8}$/', $legal ) ? $legal : '',
		'dic'     => $dic,
		'icdph'   => preg_match( '/^[A-Z]{2}[0-9A-Z]{2,13}$/', $taxid ) ? $taxid : '',
		'peppol'  => $escheme && $endp ? $escheme . ':' . $endp : '',
		'street'  => $sp ? trim( $v( 'cac:PostalAddress/cbc:StreetName', $sp ) . ' ' . $v( 'cac:PostalAddress/cbc:AdditionalStreetName', $sp ) ) : '',
		'city'    => $sp ? $v( 'cac:PostalAddress/cbc:CityName', $sp ) : '',
		'zip'     => $sp ? $v( 'cac:PostalAddress/cbc:PostalZone', $sp ) : '',
		'country' => $sp ? $v( 'cac:PostalAddress/cac:Country/cbc:IdentificationCode', $sp ) : '',
		'email'   => $sp ? $v( 'cac:Contact/cbc:ElectronicMail', $sp ) : '',
	);

	// Platba: VS (číslice z PaymentID), IBAN, splatnosť.
	$pid  = $v( 'cac:PaymentMeans/cbc:PaymentID' );
	$vs   = preg_replace( '/\D/', '', $pid );
	$vs   = strlen( $vs ) > 10 ? substr( $vs, -10 ) : $vs; // VS má najviac 10 číslic
	$iban = strtoupper( preg_replace( '/\s+/', '', $v( 'cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID' ) ) );
	$due  = $date( $v( 'cbc:DueDate' ) ) ?: $date( $v( 'cac:PaymentMeans/cbc:PaymentDueDate' ) );
	if ( ! $due ) {
		$due = $date( $v( 'cac:PaymentTerms/cbc:PaymentDueDate' ) );
	}

	// Položky.
	$lines = array();
	foreach ( $xp->query( $cn ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', $doc ) as $ln ) {
		$qn      = $xp->query( $cn ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', $ln )->item( 0 );
		$lines[] = array(
			'name'   => $v( 'cac:Item/cbc:Name', $ln ),
			'qty'    => $qn ? (float) $qn->textContent : 1.0,
			'unit'   => $qn ? $qn->getAttribute( 'unitCode' ) : '',
			'price'  => $num( $v( 'cac:Price/cbc:PriceAmount', $ln ) ),
			'amount' => $num( $v( 'cbc:LineExtensionAmount', $ln ) ),
			'vat'    => $v( 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $ln ),
			'code'   => $v( 'cac:Item/cac:SellersItemIdentification/cbc:ID', $ln ),
		);
	}

	// Vložené prílohy (len PDF a obrázky; CSV a iné sa len spomenú v poznámke).
	$att = array();
	foreach ( $xp->query( 'cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject', $doc ) as $bo ) {
		$att[] = array(
			'name' => sanitize_file_name( $bo->getAttribute( 'filename' ) ?: 'priloha' ),
			'mime' => $bo->getAttribute( 'mimeCode' ),
			'data' => base64_decode( preg_replace( '/\s+/', '', (string) $bo->textContent ), true ),
		);
	}

	$payable = $v( 'cac:LegalMonetaryTotal/cbc:PayableAmount' );
	$total   = '' !== $payable ? $num( $payable ) : $num( $v( 'cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount' ) );
	$notes   = array();
	foreach ( $xp->query( 'cbc:Note', $doc ) as $n ) {
		$notes[] = trim( (string) $n->textContent );
	}
	return array(
		'type'        => $cn ? 'creditnote' : 'invoice',
		'type_code'   => $v( $cn ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode' ),
		'number'      => $v( 'cbc:ID' ),
		'issue_date'  => $date( $v( 'cbc:IssueDate' ) ),
		'due_date'    => $due,
		'supply_date' => $date( $v( 'cac:Delivery/cbc:ActualDeliveryDate' ) ) ?: $date( $v( 'cbc:TaxPointDate' ) ),
		'currency'    => strtoupper( $v( 'cbc:DocumentCurrencyCode' ) ) ?: 'EUR',
		'total'       => $total,
		'tax'         => $num( $v( 'cac:TaxTotal/cbc:TaxAmount' ) ),
		'base'        => $num( $v( 'cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount' ) ),
		'vs'          => $vs,
		'iban'        => $iban,
		'supplier'    => $supplier,
		'order_ref'   => $v( 'cac:OrderReference/cbc:ID' ),
		'invoice_ref' => $v( 'cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID' ),
		'note'        => implode( "\n", array_filter( $notes ) ),
		'lines'       => $lines,
		'attachments' => $att,
	);
}

/* ---------------------------------------------------------------- Príjem */

/** Uloží súbor k prijatej faktúre (XML/PDF od poštára – vlastný obsah, nie upload používateľa). */
function jinv_efa_store_file( $data, $name, $year ) {
	return jinv_received_store( $data, $name, $year );
}

/**
 * Prijme jeden doklad (metadáta zo zoznamu SAPI). Vráti [ 'new'|'dup'|'skip', id ] alebo WP_Error.
 * Po úspechu (aj pri už prevzatom doklade) doklad u poskytovateľa potvrdí (acknowledge).
 */
function jinv_efa_receive_one( array $meta ) {
	$doc_id = (string) ( $meta['documentId'] ?? '' );
	if ( ! preg_match( '/^[A-Za-z0-9\-]{8,64}$/', $doc_id ) ) {
		return new WP_Error( 'jinv_efa_meta', 'Neplatný identifikátor dokladu.' );
	}
	$x = jinv_efa_http( 'GET', '/sapi/document/receive/' . $doc_id . '/xml', array( 'headers' => array( 'Accept' => 'application/xml' ) ) );
	if ( is_wp_error( $x ) ) {
		return $x;
	}
	if ( 200 !== $x['code'] || ! is_string( $x['body'] ) ) {
		return new WP_Error( 'jinv_efa_get', 'Doklad ' . ( $meta['invoiceNumber'] ?? $doc_id ) . ': ' . jinv_efa_error( $x ) );
	}
	$xml = $x['body'];
	$u   = jinv_efa_parse_ubl( $xml );
	if ( is_wp_error( $u ) ) {
		// Iný druh dokladu (napr. obchodná odpoveď) – nič nezapisujeme, ale ani ho nepotvrdíme, nech ostane viditeľný u poskytovateľa.
		return array( 'skip', 0, $u->get_error_message() );
	}
	$ref  = 'peppol:' . $doc_id;
	$year = substr( $u['issue_date'] ?: current_time( 'Y-m-d' ), 0, 4 );

	// PDF: originál dodávateľa z XML, inak zobrazenie od poskytovateľa.
	$pdf      = '';
	$pdf_name = sanitize_file_name( 'efaktura-' . ( $u['number'] ?: $doc_id ) . '.pdf' );
	foreach ( $u['attachments'] as $a ) {
		if ( is_string( $a['data'] ) && 0 === strpos( $a['data'], '%PDF' ) ) {
			$pdf      = $a['data'];
			$pdf_name = preg_match( '/\.pdf$/i', (string) $a['name'] ) ? $a['name'] : $pdf_name;
			break;
		}
	}
	if ( '' === $pdf ) {
		$p = jinv_efa_http( 'GET', '/sapi/document/receive/' . $doc_id . '/pdf', array( 'headers' => array( 'Accept' => 'application/pdf' ) ) );
		if ( ! is_wp_error( $p ) && 200 === $p['code'] && is_string( $p['body'] ) && 0 === strpos( $p['body'], '%PDF' ) ) {
			$pdf = $p['body'];
		}
	}

	$cn    = 'creditnote' === $u['type'];
	$note  = array( ( $cn ? 'Dobropis' : 'Faktúra' ) . ' prijatá ako e-faktúra (Peppol) ' . current_time( 'j. n. Y H:i' ) . '.' );
	if ( $u['invoice_ref'] ) {
		$note[] = 'K faktúre ' . $u['invoice_ref'] . '.';
	}
	if ( $u['order_ref'] ) {
		$note[] = 'Objednávka ' . $u['order_ref'] . '.';
	}
	$other = array_filter( $u['attachments'], fn( $a ) => ! ( is_string( $a['data'] ) && 0 === strpos( $a['data'], '%PDF' ) ) );
	if ( $other ) {
		$note[] = 'Ďalšie prílohy v XML: ' . implode( ', ', array_map( fn( $a ) => $a['name'], $other ) ) . '.';
	}
	if ( $u['note'] ) {
		$note[] = $u['note'];
	}

	$id = jinv_received_create( array(
		'ref'         => $ref,
		'number'      => $u['number'],
		'issue_date'  => $u['issue_date'],
		'supply_date' => $u['supply_date'] ?: $u['issue_date'],
		'due_date'    => $u['due_date'] ?: $u['issue_date'],
		'vs'          => $u['vs'],
		'total'       => $cn ? -abs( $u['total'] ) : $u['total'],
		'currency'    => $u['currency'],
		'supplier'    => array( 'name' => $u['supplier']['name'], 'ico' => $u['supplier']['ico'], 'dic' => $u['supplier']['dic'] ),
		'iban'        => $u['iban'],
		'note'        => implode( "\n", $note ),
		'file_data'   => $pdf,
		'file_name'   => $pdf_name,
		'source'      => 'efaktura',
	) );
	if ( is_wp_error( $id ) ) {
		if ( 'jinv_dup' === $id->get_error_code() ) {
			jinv_efa_http( 'POST', '/sapi/document/receive/' . $doc_id . '/acknowledge' );
			return array( 'dup', (int) $id->get_error_data(), $id->get_error_message() );
		}
		return $id;
	}

	// Doplnenie: originál XML, položky, údaje Peppol; nový dodávateľ v adresári.
	$r    = jinv_get( $id );
	$data = $r ? (array) $r['data'] : array();
	$path = jinv_efa_store_file( $xml, 'efaktura-' . ( $u['number'] ?: $doc_id ) . '.xml', $year );
	$data['efaktura'] = array(
		'document_id' => $doc_id,
		'type'        => $u['type'],
		'sender'      => (string) ( $meta['senderParticipantId'] ?? $u['supplier']['peppol'] ),
		'received_at' => (string) ( $meta['receivedAt'] ?? '' ),
		'xml'         => $path,
		'xml_sha256'  => hash( 'sha256', $xml ),
		'base'        => $u['base'],
		'tax'         => $u['tax'],
		'icdph'       => $u['supplier']['icdph'],
	);
	$data['items'] = array_slice( $u['lines'], 0, 500 );
	$upd           = array( 'data' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) );
	if ( $r && ! (int) $r['partner_id'] && function_exists( 'jinv_partner_save' ) ) {
		$pin = array(
			'type'    => 'supplier',
			'name'    => $u['supplier']['name'],
			'ico'     => $u['supplier']['ico'],
			'dic'     => $u['supplier']['dic'],
			'icdph'   => $u['supplier']['icdph'],
			'iban'    => $u['iban'],
			'email'   => $u['supplier']['email'],
			'street'  => $u['supplier']['street'],
			'city'    => $u['supplier']['city'],
			'zip'     => $u['supplier']['zip'],
			'country' => $u['supplier']['country'],
			'note'    => 'Založený z e-faktúry (Peppol ' . $u['supplier']['peppol'] . ').',
		);
		$pid = jinv_partner_save( $pin );
		if ( is_wp_error( $pid ) ) {
			unset( $pin['iban'] ); // neplatný IBAN v e-faktúre nesmie zabrániť založeniu dodávateľa
			$pid = jinv_partner_save( $pin );
		}
		if ( ! is_wp_error( $pid ) && $pid ) {
			$upd['partner_id'] = (int) $pid;
		}
	}
	jinv_update( $id, $upd );
	do_action( 'jinv_efa_received', $id, $u, $meta );

	jinv_efa_http( 'POST', '/sapi/document/receive/' . $doc_id . '/acknowledge' );
	return array( 'new', $id, '' );
}

/**
 * Prijme všetky nové (nepotvrdené) doklady. Vráti [ new, dup, skip, errors[] ] alebo WP_Error.
 * Súbežné spustenie (cron + webhook) zabráni zámok na 5 minút.
 */
function jinv_efa_receive_all( $max_pages = 10 ) {
	if ( ! jinv_efa_ready() ) {
		return new WP_Error( 'jinv_efa_cfg', 'E-faktúra nie je nastavená.' );
	}
	$lock = 'jinv_efa_lock' . ( 1 === jinv_company() ? '' : '_c' . jinv_company() );
	if ( get_transient( $lock ) ) {
		return new WP_Error( 'jinv_efa_lock', 'Príjem práve beží, skúste o chvíľu.' );
	}
	set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );
	$res    = array( 'new' => 0, 'dup' => 0, 'skip' => 0, 'errors' => array(), 'ids' => array() );
	$cursor = '';
	for ( $page = 0; $page < $max_pages; $page++ ) {
		$l = jinv_efa_http( 'GET', '/sapi/document/receive', array( 'query' => array( 'status' => 'received', 'cursor' => $cursor, 'limit' => '50' ) ) );
		if ( is_wp_error( $l ) || 200 !== $l['code'] || ! is_array( $l['body'] ) ) {
			$res['errors'][] = 'Zoznam dokladov: ' . jinv_efa_error( $l );
			break;
		}
		foreach ( (array) ( $l['body']['documents'] ?? array() ) as $meta ) {
			$one = jinv_efa_receive_one( (array) $meta );
			if ( is_wp_error( $one ) ) {
				$res['errors'][] = $one->get_error_message();
				continue;
			}
			$res[ $one[0] ]++;
			if ( 'new' === $one[0] ) {
				$res['ids'][] = $one[1];
			}
		}
		$cursor = (string) ( $l['body']['nextCursor'] ?? '' );
		if ( empty( $l['body']['hasMore'] ) || '' === $cursor ) {
			break;
		}
	}
	delete_transient( $lock );

	$c                 = jinv_efa_cfg();
	$c['last_receive'] = current_time( 'mysql' );
	$c['receive_err']  = $res['errors'] ? 1 : 0;
	$c['receive_msg']  = sprintf( 'Nových: %d, už prevzatých: %d, iných dokladov: %d.', $res['new'], $res['dup'], $res['skip'] ) . ( $res['errors'] ? ' Chyby: ' . implode( ' | ', array_slice( $res['errors'], 0, 3 ) ) : '' );
	jinv_efa_save( $c );
	return $res;
}

/* ---------------------------------------------------------------- Automatika: cron a webhook */

/** Firmy s pripojeným poštárom a automatickým príjmom. */
function jinv_efa_auto_companies() {
	$out = array();
	foreach ( array_keys( jinv_companies( true ) ) as $cid ) {
		if ( jinv_company_run( $cid, fn() => jinv_efa_ready() && ! empty( jinv_efa_cfg()['receive_auto'] ) ) ) {
			$out[] = (int) $cid;
		}
	}
	return $out;
}

add_action( 'init', function () {
	$want = (bool) jinv_efa_auto_companies();
	$next = wp_next_scheduled( 'jinv_efa_cron' );
	if ( $want && ! $next ) {
		wp_schedule_event( time() + 180, 'jinv_30min', 'jinv_efa_cron' );
	} elseif ( ! $want && $next ) {
		wp_clear_scheduled_hook( 'jinv_efa_cron' );
	}
} );
add_action( 'jinv_efa_cron', function () {
	foreach ( jinv_efa_auto_companies() as $cid ) {
		jinv_company_run( $cid, 'jinv_efa_receive_all' );
	}
} );

function jinv_efa_webhook_url() {
	return rest_url( 'j-fakturacia/v1/efaktura' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'j-fakturacia/v1', '/efaktura', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // overuje sa podpis HMAC
		'callback'            => 'jinv_efa_webhook',
	) );
} );

/**
 * Webhook od poskytovateľa: overí podpis (X-Verteco-Signature: sha256=HMAC-SHA256(secret, telo)) a naplánuje príjem.
 * Obsah udalosti sa nepoužíva – doklady sa vždy načítajú cez API (podvrhnutá udalosť nič nezapíše).
 */
function jinv_efa_webhook( WP_REST_Request $req ) {
	$sig  = (string) $req->get_header( 'x_verteco_signature' );
	$body = (string) $req->get_body();
	$cid  = 0;
	// Jedna adresa pre všetky firmy – firmu určí podpisový kľúč, ktorým je udalosť podpísaná.
	if ( preg_match( '/^sha256=([0-9a-f]{64})$/i', $sig, $m ) ) {
		foreach ( array_keys( jinv_companies( true ) ) as $id ) {
			$secret = jinv_decrypt( (string) ( get_option( jinv_efa_key( $id ), array() )['wh_secret'] ?? '' ) );
			if ( '' !== $secret && hash_equals( hash_hmac( 'sha256', $body, $secret ), strtolower( $m[1] ) ) ) {
				$cid = (int) $id;
				break;
			}
		}
	}
	if ( ! $cid ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid signature' ), 401 );
	}
	$ev = json_decode( $body, true );
	$ts = is_array( $ev ) && ! empty( $ev['occurredAt'] ) ? strtotime( (string) $ev['occurredAt'] ) : time();
	if ( $ts && $ts < time() - 7 * DAY_IN_SECONDS ) {
		return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'old' ), 200 );
	}
	if ( is_array( $ev ) && 'invoice.received' === ( $ev['event'] ?? $req->get_header( 'x_verteco_event' ) ) ) {
		if ( ! wp_next_scheduled( 'jinv_efa_cron_now', array( $cid ) ) ) {
			wp_schedule_single_event( time(), 'jinv_efa_cron_now', array( $cid ) );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}
add_action( 'jinv_efa_cron_now', function ( $cid = 1 ) {
	jinv_company_run( (int) $cid ?: 1, 'jinv_efa_receive_all' );
} );

/** Zapne okamžité doručovanie: nastaví webhook u poskytovateľa a nový podpisový kľúč. Vráti true alebo WP_Error. */
function jinv_efa_webhook_enable() {
	$c = jinv_efa_cfg();
	if ( 'verteco' !== $c['provider'] ) {
		return new WP_Error( 'jinv_efa_wh', 'Webhook vie Jupiter nastaviť len pri poskytovateľovi Verteco. Pri inom ho nastavte v jeho portáli; príjem každých 30 minút funguje aj bez neho.' );
	}
	if ( '' === $c['company_id'] ) {
		jinv_efa_test(); // zistí ID firmy u poskytovateľa
		$c = jinv_efa_cfg();
	}
	if ( '' === $c['company_id'] ) {
		return new WP_Error( 'jinv_efa_wh', 'Najprv otestujte spojenie (zistí sa ID firmy u poskytovateľa).' );
	}
	$url = jinv_efa_webhook_url();
	if ( 'live' === $c['mode'] && 0 !== strpos( $url, 'https://' ) ) {
		return new WP_Error( 'jinv_efa_wh', 'Ostrý webhook vyžaduje web na https.' );
	}
	$cid = rawurlencode( $c['company_id'] );
	$r   = jinv_efa_http( 'PUT', '/api/v1/companies/' . $cid . '/webhook', array( 'json' => array( 'url' => $url ) ), 'key' );
	if ( is_wp_error( $r ) || 200 !== $r['code'] ) {
		return new WP_Error( 'jinv_efa_wh', 'Nastavenie webhooku: ' . jinv_efa_error( $r ) );
	}
	$s = jinv_efa_http( 'POST', '/api/v1/companies/' . $cid . '/webhook/secret', array(), 'key' );
	if ( is_wp_error( $s ) || 200 !== $s['code'] || empty( $s['body']['secret'] ) ) {
		return new WP_Error( 'jinv_efa_wh', 'Podpisový kľúč webhooku: ' . jinv_efa_error( $s ) );
	}
	$c              = jinv_efa_cfg();
	$c['wh_secret'] = jinv_encrypt( (string) $s['body']['secret'] );
	$c['wh_url']    = $url;
	jinv_efa_save( $c );
	return true;
}

function jinv_efa_webhook_disable() {
	$c = jinv_efa_cfg();
	if ( 'verteco' === $c['provider'] && '' !== $c['company_id'] ) {
		jinv_efa_http( 'DELETE', '/api/v1/companies/' . rawurlencode( $c['company_id'] ) . '/webhook', array(), 'key' );
	}
	$c['wh_secret'] = '';
	$c['wh_url']    = '';
	jinv_efa_save( $c );
}

/* ---------------------------------------------------------------- Akcie a zobrazenie */

add_action( 'admin_post_jinv_efa_receive', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	check_admin_referer( 'jinv_efa_receive' );
	$in  = wp_unslash( $_POST );
	$msg = 'efarcv';
	if ( isset( $in['do'] ) && 'settings' === $in['do'] ) {
		$c                 = jinv_efa_cfg();
		$c['receive_auto'] = ! empty( $in['receive_auto'] ) ? 1 : 0;
		jinv_efa_save( $c );
		$msg = 'efasaved';
	} elseif ( isset( $in['do'] ) && 'wh_on' === $in['do'] ) {
		$r = jinv_efa_webhook_enable();
		set_transient( 'jinv_efa_rcv_' . get_current_user_id(), is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '✅ Okamžité doručovanie je zapnuté – nová e-faktúra sa prevezme do niekoľkých sekúnd.', 300 );
	} elseif ( isset( $in['do'] ) && 'wh_off' === $in['do'] ) {
		jinv_efa_webhook_disable();
		set_transient( 'jinv_efa_rcv_' . get_current_user_id(), 'Okamžité doručovanie je vypnuté (príjem ostáva každých 30 minút).', 300 );
	} else {
		$r = jinv_efa_receive_all();
		set_transient( 'jinv_efa_rcv_' . get_current_user_id(), is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : ( $r['errors'] ? '⚠️ ' : '✅ ' ) . jinv_efa_cfg()['receive_msg'], 300 );
	}
	wp_safe_redirect( jinv_admin_url( array( 'tab' => 'efaktura', 'jinv_msg' => $msg ) ) );
	exit;
} );

/** Stiahnutie originálu XML prijatej e-faktúry. */
add_action( 'admin_post_jinv_efa_xml', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nemáte oprávnenie.' );
	}
	$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore
	check_admin_referer( 'jinv_efa_xml_' . $id );
	$r    = jinv_get( $id );
	$rel  = $r ? (string) ( $r['data']['efaktura']['xml'] ?? '' ) : '';
	$path = $rel ? jinv_received_dir() . '/' . $rel : '';
	if ( ! $path || ! is_file( $path ) || 0 !== strpos( (string) realpath( $path ), (string) realpath( jinv_received_dir() ) ) ) {
		wp_die( 'XML neexistuje.' );
	}
	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Type: application/xml; charset=utf-8' );
	header( "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode( sanitize_file_name( 'efaktura-' . $r['number'] . '.xml' ) ) );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path ); // phpcs:ignore
	exit;
} );

/** Box „E-faktúra“ v detaile prijatej faktúry: zdroj, položky, originál XML. */
function jinv_render_efa_received_box( array $r ) {
	$e = (array) ( $r['data']['efaktura'] ?? array() );
	if ( ! $e ) {
		return;
	}
	$items = (array) ( $r['data']['items'] ?? array() );
	$url   = wp_nonce_url( admin_url( 'admin-post.php?action=jinv_efa_xml&id=' . (int) $r['id'] ), 'jinv_efa_xml_' . (int) $r['id'] );
	?>
	<div class="jinv-panel">
		<h2><?php echo 'creditnote' === ( $e['type'] ?? '' ) ? 'Dobropis' : 'Faktúra'; ?> prijatá ako e-faktúra (Peppol)</h2>
		<p>
			Odosielateľ <code><?php echo esc_html( (string) ( $e['sender'] ?? '' ) ); ?></code>
			<?php if ( ! empty( $e['received_at'] ) ) : ?> · prijatá <?php echo esc_html( wp_date( 'j. n. Y H:i', strtotime( (string) $e['received_at'] ) ) ); ?><?php endif; ?>
			<?php if ( ! empty( $e['icdph'] ) ) : ?> · IČ DPH dodávateľa <?php echo esc_html( (string) $e['icdph'] ); ?><?php endif; ?>
			<?php if ( ! empty( $e['xml'] ) ) : ?> · <a class="button button-small" href="<?php echo esc_url( $url ); ?>">Stiahnuť originál XML</a><?php endif; ?>
		</p>
		<?php if ( $items ) : ?>
			<table class="widefat striped jinv-table">
				<thead><tr><th>Položka</th><th class="n">Množstvo</th><th class="n">Cena/MJ</th><th class="n">DPH %</th><th class="n">Spolu bez DPH</th></tr></thead>
				<tbody>
				<?php foreach ( $items as $it ) : ?>
					<tr>
						<td><?php echo esc_html( (string) ( $it['name'] ?? '' ) ); ?><?php echo ! empty( $it['code'] ) ? ' <span class="description">(' . esc_html( (string) $it['code'] ) . ')</span>' : ''; ?></td>
						<td class="n"><?php echo esc_html( rtrim( rtrim( number_format( (float) ( $it['qty'] ?? 0 ), 3, ',', ' ' ), '0' ), ',' ) . ( ! empty( $it['unit'] ) && 'C62' !== $it['unit'] ? ' ' . $it['unit'] : '' ) ); ?></td>
						<td class="n"><?php echo esc_html( number_format( (float) ( $it['price'] ?? 0 ), 2, ',', ' ' ) ); ?></td>
						<td class="n"><?php echo esc_html( (string) ( $it['vat'] ?? '' ) ); ?></td>
						<td class="n"><?php echo esc_html( number_format( (float) ( $it['amount'] ?? 0 ), 2, ',', ' ' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( isset( $e['base'], $e['tax'] ) ) : ?><p class="description">Základ <?php echo esc_html( number_format( (float) $e['base'], 2, ',', ' ' ) ); ?> · DPH <?php echo esc_html( number_format( (float) $e['tax'], 2, ',', ' ' ) ); ?> <?php echo esc_html( (string) $r['currency'] ); ?></p><?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

/** Časť „Príjem e-faktúr“ na stránke E-faktúra. */
function jinv_render_efa_receive() {
	if ( ! jinv_efa_ready() ) {
		return;
	}
	$c   = jinv_efa_cfg();
	$uid = get_current_user_id();
	$msg = get_transient( 'jinv_efa_rcv_' . $uid );
	delete_transient( 'jinv_efa_rcv_' . $uid );
	global $wpdb;
	$cnt  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . jinv_table() . " WHERE kind = 'received' AND source = 'efaktura'" . jinv_company_sql() ); // phpcs:ignore
	$next = wp_next_scheduled( 'jinv_efa_cron' );
	?>
	<div class="jinv-panel">
		<h2>Príjem e-faktúr</h2>
		<?php if ( $msg ) : ?><p><strong><?php echo esc_html( $msg ); ?></strong></p><?php endif; ?>
		<p>
			Prijaté e-faktúry sa zapisujú do <a href="<?php echo esc_url( jinv_admin_url( array( 'tab' => 'received' ) ) ); ?>">Prijatých faktúr</a> s dodávateľom, VS, sumou, položkami, PDF a originálom XML. Doteraz prevzatých: <strong><?php echo (int) $cnt; ?></strong>.
			<?php if ( $c['last_receive'] ) : ?><br><span class="description">Posledný príjem <?php echo esc_html( mysql2date( 'j. n. Y H:i', $c['last_receive'] ) ); ?>: <?php echo esc_html( $c['receive_msg'] ); ?></span><?php endif; ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
			<?php wp_nonce_field( 'jinv_efa_receive' ); ?><input type="hidden" name="action" value="jinv_efa_receive">
			<button class="button button-primary">Prijať e-faktúry teraz</button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
			<?php wp_nonce_field( 'jinv_efa_receive' ); ?><input type="hidden" name="action" value="jinv_efa_receive"><input type="hidden" name="do" value="settings">
			<label><input type="checkbox" name="receive_auto" value="1" <?php checked( ! empty( $c['receive_auto'] ) ); ?> onchange="this.form.submit()"> automaticky prijímať každých 30 minút</label>
			<?php if ( $next ) : ?><span class="description"> · ďalší príjem <?php echo esc_html( wp_date( 'H:i', $next ) ); ?></span><?php endif; ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
			<?php wp_nonce_field( 'jinv_efa_receive' ); ?><input type="hidden" name="action" value="jinv_efa_receive">
			<?php if ( $c['wh_secret'] ) : ?>
				✅ Okamžité doručovanie (webhook) je zapnuté – <code><?php echo esc_html( $c['wh_url'] ); ?></code>
				<button class="button button-small" name="do" value="wh_off">Vypnúť</button>
			<?php else : ?>
				<button class="button" name="do" value="wh_on">Zapnúť okamžité doručovanie (webhook)</button>
				<span class="description">poskytovateľ dá webu vedieť hneď, ako e-faktúra príde; inak sa prevezme najneskôr do 30 minút</span>
			<?php endif; ?>
		</form>
	</div>
	<?php
}
