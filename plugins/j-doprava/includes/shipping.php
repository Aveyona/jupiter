<?php
/**
 * Spôsoby dopravy WooCommerce: Packeta – výdajné miesto / Z-BOX (jdp_packeta_pp) a Packeta – doručenie na adresu (jdp_packeta_hd).
 * Nastavenie v zóne dopravy: názov, cena, doprava zadarmo od sumy, maximálna hmotnosť.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hmotnosť košíka / objednávky v kg (+ obal, najmenej minimálna hmotnosť). */
function jdp_weight_kg( $raw ) {
	$kg = (float) wc_get_weight( (float) $raw, 'kg' ) + (float) jdp_opt( 'weight_add' );
	return round( max( (float) jdp_opt( 'weight_min' ), $kg ), 3 );
}

add_action( 'woocommerce_shipping_init', function () {

	abstract class JDP_Packeta_Method extends WC_Shipping_Method {
		/** Predvolená maximálna hmotnosť (kg). */
		protected $max_kg = 10;

		public function __construct( $instance_id = 0 ) {
			$this->instance_id = absint( $instance_id );
			$this->supports    = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
			$this->init_form_fields();
			$this->init_settings();
			$this->title = $this->get_option( 'title', $this->method_title );
			add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
		}

		public function init_form_fields() {
			$this->instance_form_fields = array(
				'title'     => array( 'title' => 'Názov v košíku', 'type' => 'text', 'default' => $this->method_title ),
				'cost'      => array( 'title' => 'Cena (€)', 'type' => 'price', 'default' => $this->default_cost(), 'placeholder' => '0,00' ),
				'free_from' => array( 'title' => 'Zadarmo od sumy objednávky (€)', 'type' => 'price', 'default' => '', 'placeholder' => 'nikdy', 'description' => 'Suma tovaru v košíku (po zľavách) – prázdne = doprava sa vždy platí.', 'desc_tip' => true ),
				'cost_parcel'  => array( 'title' => 'Cena pre balík (€)', 'type' => 'price', 'default' => '', 'placeholder' => 'ako Cena', 'description' => 'Použije sa, keď je v košíku aspoň jeden produkt s triedou dopravy nižšie (napr. veľké albumy). Prázdne = vždy platí Cena.', 'desc_tip' => true ),
				'parcel_class' => array( 'title' => 'Trieda dopravy pre balík', 'type' => 'select', 'default' => '', 'options' => $this->class_options() ),
				'cod_fee'      => array( 'title' => 'Poplatok za dobierku (€)', 'type' => 'price', 'default' => '', 'placeholder' => 'podľa obchodu', 'description' => 'Pri platbe na dobierku s týmto spôsobom dopravy nahradí poplatok za dobierku v košíku. Prázdne = poplatok podľa nastavenia obchodu.', 'desc_tip' => true ),
				'max_kg'    => array( 'title' => 'Maximálna hmotnosť (kg)', 'type' => 'number', 'default' => $this->max_kg, 'custom_attributes' => array( 'step' => '0.1', 'min' => '0' ) ),
				'admin_only' => array( 'title' => 'Len pre správcu (skúška)', 'type' => 'checkbox', 'label' => 'Zobraziť v pokladni len prihlásenému správcovi obchodu – zákazníci tento spôsob dopravy neuvidia', 'default' => 'no' ),
			);
		}

		protected function default_cost() {
			return '';
		}

		/** Triedy dopravy WooCommerce pre výber balíka. */
		protected function class_options() {
			$o = array( '' => '— žiadna (bez ceny pre balík) —' );
			if ( function_exists( 'WC' ) && WC()->shipping() ) {
				foreach ( (array) WC()->shipping()->get_shipping_classes() as $c ) {
					$o[ $c->slug ] = $c->name;
				}
			}
			return $o;
		}

		/** Je v balíku zásielky produkt s triedou dopravy „balík“? (0.4.0) */
		protected function has_parcel_item( $package ) {
			$cls = (string) $this->get_option( 'parcel_class', '' );
			if ( '' === $cls ) {
				return false;
			}
			foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
				$p = $item['data'] ?? null;
				if ( $p instanceof WC_Product && $cls === $p->get_shipping_class() ) {
					return true;
				}
			}
			return false;
		}

		public function is_available( $package ) {
			if ( ! jdp_ready() ) {
				return false;
			}
			// Skúšobný režim: spôsob dopravy vidí len správca obchodu.
			if ( 'yes' === $this->get_option( 'admin_only', 'no' ) && ! current_user_can( 'manage_woocommerce' ) ) {
				return false;
			}
			$max = (float) $this->get_option( 'max_kg', $this->max_kg );
			if ( $max > 0 && WC()->cart && jdp_weight_kg( WC()->cart->get_cart_contents_weight() ) > $max ) {
				return false;
			}
			return parent::is_available( $package );
		}

		public function calculate_shipping( $package = array() ) {
			$cost   = (float) wc_format_decimal( $this->get_option( 'cost', 0 ) );
			$parcel = (string) $this->get_option( 'cost_parcel', '' );
			if ( '' !== $parcel && $this->has_parcel_item( $package ) ) {
				$cost = (float) wc_format_decimal( $parcel );
			}
			$free = $this->get_option( 'free_from', '' );
			if ( '' !== $free && null !== $free ) {
				$sum = 0.0;
				foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
					$sum += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
				}
				if ( $sum >= (float) wc_format_decimal( $free ) ) {
					$cost = 0.0;
				}
			}
			$this->add_rate( array( 'id' => $this->get_rate_id(), 'label' => $this->title, 'cost' => $cost, 'package' => $package ) );
		}
	}

	class JDP_Packeta_PP extends JDP_Packeta_Method {
		protected $max_kg = 10;

		public function __construct( $instance_id = 0 ) {
			$this->id                 = 'jdp_packeta_pp';
			$this->method_title       = 'Packeta – výdajné miesto / Z-BOX';
			$this->method_description = 'Zákazník si v košíku vyberie výdajné miesto alebo Z-BOX Packety na mape (J-Doprava).';
			parent::__construct( $instance_id );
		}

		protected function default_cost() {
			return '2.90';
		}
	}

	class JDP_Packeta_HD extends JDP_Packeta_Method {
		protected $max_kg = 5;

		public function __construct( $instance_id = 0 ) {
			$this->id                 = 'jdp_packeta_hd';
			$this->method_title       = 'Packeta – doručenie na adresu';
			$this->method_description = 'Kuriér Packeta doručí zásielku na adresu doručenia zákazníka (J-Doprava). Vyžaduje telefón.';
			parent::__construct( $instance_id );
		}

		protected function default_cost() {
			return '4.50';
		}
	}
} );

add_filter( 'woocommerce_shipping_methods', function ( $m ) {
	$m['jdp_packeta_pp'] = 'JDP_Packeta_PP';
	$m['jdp_packeta_hd'] = 'JDP_Packeta_HD';
	return $m;
} );

/** Druh dopravy Packeta v objednávke: 'pp', 'hd' alebo ''. */
function jdp_order_kind( $order ) {
	foreach ( $order->get_shipping_methods() as $m ) {
		if ( 'jdp_packeta_pp' === $m->get_method_id() ) {
			return 'pp';
		}
		if ( 'jdp_packeta_hd' === $m->get_method_id() ) {
			return 'hd';
		}
	}
	return '';
}

/** Je zvolená doprava Packeta – výdajné miesto (podľa vybraných metód v košíku)? */
function jdp_cart_needs_point() {
	$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
	foreach ( $chosen as $c ) {
		if ( 0 === strpos( (string) $c, 'jdp_packeta_pp' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Poplatok za dobierku podľa spôsobu dopravy Packeta (0.4.0): ak má vybraný spôsob vyplnený „Poplatok za dobierku“
 * a platba je dobierka (nastavenie Dobierka – platobné metódy), poplatok „Dobierka“ v košíku sa nastaví na túto sumu
 * (existujúci poplatok obchodu s názvom Dobierka sa nahradí, inak sa pridá).
 */
function jdp_cart_cod_fee() {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return null;
	}
	$pay = (string) WC()->session->get( 'chosen_payment_method' );
	if ( '' === $pay || ! in_array( $pay, array_map( 'trim', explode( ',', (string) jdp_opt( 'cod_methods' ) ) ), true ) ) {
		return null;
	}
	foreach ( (array) WC()->session->get( 'chosen_shipping_methods' ) as $rate_id ) {
		$parts = explode( ':', (string) $rate_id );
		if ( 2 !== count( $parts ) || 0 !== strpos( $parts[0], 'jdp_packeta_' ) ) {
			continue;
		}
		$m = WC_Shipping_Zones::get_shipping_method( (int) $parts[1] );
		if ( $m && '' !== (string) $m->get_option( 'cod_fee', '' ) ) {
			return (float) wc_format_decimal( $m->get_option( 'cod_fee' ) );
		}
	}
	return null;
}

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	$fee = jdp_cart_cod_fee();
	if ( null === $fee ) {
		return;
	}
	$api   = $cart->fees_api();
	$new   = array();
	$found = false;
	foreach ( $api->get_fees() as $id => $f ) {
		if ( 'dobierka' === $id || 'Dobierka' === $f->name ) {
			$found = true;
			if ( $fee > 0 ) {
				$new[] = array( 'id' => $f->id, 'name' => $f->name, 'amount' => $fee, 'taxable' => $f->taxable, 'tax_class' => $f->tax_class );
			}
			continue;
		}
		$new[] = (array) $f;
	}
	if ( ! $found && $fee > 0 ) {
		$new[] = array( 'name' => 'Dobierka', 'amount' => $fee, 'taxable' => false );
	}
	$api->set_fees( $new );
}, 50 );
