<?php
/**
 * Campaign model.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * A single campaign.
 */
final class Campaign {

	const TYPES  = array( 'bxgy', 'cheapest', 'spend', 'payment', 'fixed' );
	const SCOPES = array( 'all', 'categories', 'brands', 'products' );

	/**
	 * Campaign ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Internal name.
	 *
	 * @var string
	 */
	public $name = '';

	/**
	 * One of TYPES.
	 *
	 * @var string
	 */
	public $type = 'bxgy';

	/**
	 * Either active or passive.
	 *
	 * @var string
	 */
	public $status = 'active';

	/**
	 * One of SCOPES.
	 *
	 * @var string
	 */
	public $scope = 'all';

	/**
	 * Term or product IDs, depending on the scope.
	 *
	 * @var int[]
	 */
	public $scope_ids = array();

	/**
	 * Type specific rules.
	 *
	 * @var array
	 */
	public $rules = array();

	/**
	 * Presentation and combination options.
	 *
	 * @var array
	 */
	public $options = array();

	/**
	 * Start, as a UTC MySQL datetime.
	 *
	 * @var string|null
	 */
	public $start_at = null;

	/**
	 * End, as a UTC MySQL datetime.
	 *
	 * @var string|null
	 */
	public $end_at = null;

	/**
	 * Creation, as a UTC MySQL datetime.
	 *
	 * @var string
	 */
	public $created_at = '';

	/**
	 * Scope IDs as a lookup table, with child terms included.
	 *
	 * @var array|null
	 */
	private $lookup = null;

	/**
	 * Default options.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'badge_text'   => '',
			'badge_color'  => '',
			'show_badge'   => true,
			'exclude_sale' => false,
			'stackable'    => true,
		);
	}

	/**
	 * Build from a database row.
	 *
	 * @param array $row Row.
	 * @return Campaign
	 */
	public static function from_row( $row ) {
		$campaign             = new self();
		$campaign->id         = (int) $row['id'];
		$campaign->name       = (string) $row['name'];
		$campaign->type       = (string) $row['type'];
		$campaign->status     = (string) $row['status'];
		$campaign->scope      = (string) $row['scope'];
		$campaign->scope_ids  = array_map( 'absint', (array) json_decode( (string) $row['scope_ids'], true ) );
		$campaign->rules      = (array) json_decode( (string) $row['rules'], true );
		$campaign->options    = array_merge( self::default_options(), (array) json_decode( (string) $row['options'], true ) );
		$campaign->start_at   = $row['start_at'] ? $row['start_at'] : null;
		$campaign->end_at     = $row['end_at'] ? $row['end_at'] : null;
		$campaign->created_at = (string) $row['created_at'];
		return $campaign;
	}

	/**
	 * Build from user input.
	 *
	 * @param array $input Raw input.
	 * @return Campaign|\WP_Error Error data holds a field => message map.
	 */
	public static function from_input( $input ) {
		$campaign = new self();
		$errors   = array();

		$campaign->name = isset( $input['name'] ) ? Format::clean( $input['name'], 190 ) : '';
		if ( '' === $campaign->name ) {
			$errors['name'] = __( 'Give the campaign a name.', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}

		$campaign->type = isset( $input['type'] ) && in_array( $input['type'], self::TYPES, true ) ? $input['type'] : '';
		if ( '' === $campaign->type ) {
			$errors['type'] = __( 'Choose a campaign type.', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}

		$campaign->status = isset( $input['status'] ) && 'passive' === $input['status'] ? 'passive' : 'active';
		$campaign->scope  = isset( $input['scope'] ) && in_array( $input['scope'], self::SCOPES, true ) ? $input['scope'] : 'all';

		if ( 'all' !== $campaign->scope ) {
			$ids                 = isset( $input['scope_ids'] ) && is_array( $input['scope_ids'] ) ? $input['scope_ids'] : array();
			$campaign->scope_ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
			if ( ! $campaign->scope_ids ) {
				$errors['scope_ids'] = __( 'Select at least one item.', 'campaignsmith-discount-campaigns-for-woocommerce' );
			}
		}

		$rules           = isset( $input['rules'] ) && is_array( $input['rules'] ) ? $input['rules'] : array();
		$campaign->rules = self::sanitize_rules( $campaign->type, $rules, $errors );

		$options           = isset( $input['options'] ) && is_array( $input['options'] ) ? $input['options'] : array();
		$options           = array_merge( self::default_options(), array_intersect_key( $options, self::default_options() ) );
		$color             = sanitize_hex_color( (string) $options['badge_color'] );
		$campaign->options = array(
			'badge_text'   => Format::clean( $options['badge_text'], 60 ),
			'badge_color'  => $color ? $color : '',
			'show_badge'   => rest_sanitize_boolean( $options['show_badge'] ),
			'exclude_sale' => rest_sanitize_boolean( $options['exclude_sale'] ),
			'stackable'    => rest_sanitize_boolean( $options['stackable'] ),
		);

		foreach ( array( 'start_at', 'end_at' ) as $field ) {
			$value = isset( $input[ $field ] ) ? trim( (string) $input[ $field ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			$date = self::local_to_utc( $value );
			if ( null === $date ) {
				$errors[ $field ] = __( 'Enter a valid date.', 'campaignsmith-discount-campaigns-for-woocommerce' );
			}
			$campaign->$field = $date;
		}
		if ( $campaign->start_at && $campaign->end_at && $campaign->end_at <= $campaign->start_at ) {
			$errors['end_at'] = __( 'The end date must be after the start date.', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}

		if ( $errors ) {
			return new \WP_Error(
				'campaignsmith_invalid',
				__( 'Please check the highlighted fields.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}

		return $campaign;
	}

	/**
	 * Sanitize the rules of a type.
	 *
	 * @param string $type   Campaign type.
	 * @param array  $rules  Raw rules.
	 * @param array  $errors Errors, by reference.
	 * @return array
	 */
	private static function sanitize_rules( $type, $rules, &$errors ) {
		$repeat = isset( $rules['repeat'] ) && 'once' === $rules['repeat'] ? 'once' : 'repeat';
		$buy    = isset( $rules['buy'] ) && is_numeric( $rules['buy'] ) ? (int) $rules['buy'] : 0;

		switch ( $type ) {
			case 'bxgy':
				$pay = isset( $rules['pay'] ) && is_numeric( $rules['pay'] ) ? (int) $rules['pay'] : 0;
				if ( $buy < 2 || $buy > 999 ) {
					$errors['buy'] = __( 'Enter a number between 2 and 999.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				if ( $pay < 1 ) {
					$errors['pay'] = __( 'Enter 1 or more.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				} elseif ( $pay >= $buy ) {
					$errors['pay'] = __( 'The paid quantity must be smaller than the bought quantity.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				return array(
					'buy'    => $buy,
					'pay'    => $pay,
					'repeat' => $repeat,
				);

			case 'cheapest':
				if ( $buy < 2 || $buy > 999 ) {
					$errors['buy'] = __( 'Enter a number between 2 and 999.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				return array(
					'buy'     => $buy,
					'percent' => self::sanitize_value( isset( $rules['percent'] ) ? $rules['percent'] : '', 'percent', 'percent', $errors ),
					'repeat'  => $repeat,
				);

			case 'spend':
				$threshold = self::sanitize_value( isset( $rules['threshold'] ) ? $rules['threshold'] : '', 'amount', 'threshold', $errors );
				$amount    = self::sanitize_value( isset( $rules['amount'] ) ? $rules['amount'] : '', 'amount', 'amount', $errors );
				$max       = isset( $rules['max'] ) && '' !== trim( (string) $rules['max'] ) ? self::sanitize_value( $rules['max'], 'amount', 'max', $errors ) : 0.0;
				if ( ! isset( $errors['amount'] ) && ! isset( $errors['threshold'] ) && $amount >= $threshold ) {
					$errors['amount'] = __( 'The discount must be smaller than the amount spent.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				if ( $max > 0 && ! isset( $errors['max'] ) && ! isset( $errors['amount'] ) && $max < $amount ) {
					$errors['max'] = __( 'The maximum cannot be smaller than one discount step.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				return array(
					'threshold' => $threshold,
					'amount'    => $amount,
					'max'       => $max,
					'repeat'    => $repeat,
				);

			case 'fixed':
				$kind = isset( $rules['kind'] ) && 'amount' === $rules['kind'] ? 'amount' : 'percent';
				return array(
					'kind'  => $kind,
					'value' => self::sanitize_value( isset( $rules['value'] ) ? $rules['value'] : '', $kind, 'value', $errors ),
				);

			case 'payment':
				$methods = array();
				$rows    = isset( $rules['methods'] ) && is_array( $rules['methods'] ) ? $rules['methods'] : array();
				foreach ( $rows as $row ) {
					$method = isset( $row['method'] ) && is_string( $row['method'] ) ? sanitize_text_field( $row['method'] ) : '';
					if ( '' === $method ) {
						$errors['methods'] = __( 'Choose a payment method on every row.', 'campaignsmith-discount-campaigns-for-woocommerce' );
						continue;
					}
					if ( isset( $methods[ $method ] ) ) {
						$errors['methods'] = __( 'Each payment method can be added only once.', 'campaignsmith-discount-campaigns-for-woocommerce' );
						continue;
					}
					$kind               = isset( $row['kind'] ) && 'amount' === $row['kind'] ? 'amount' : 'percent';
					$methods[ $method ] = array(
						'method' => $method,
						'kind'   => $kind,
						'value'  => self::sanitize_value( isset( $row['value'] ) ? $row['value'] : '', $kind, 'methods', $errors ),
					);
				}
				if ( ! $methods && ! isset( $errors['methods'] ) ) {
					$errors['methods'] = __( 'Add at least one payment method.', 'campaignsmith-discount-campaigns-for-woocommerce' );
				}
				return array( 'methods' => array_values( $methods ) );
		}

		return array();
	}

	/**
	 * Sanitize a discount value.
	 *
	 * @param mixed  $value  Raw value.
	 * @param string $kind   percent or amount.
	 * @param string $field  Field the error belongs to.
	 * @param array  $errors Errors, by reference.
	 * @return float
	 */
	private static function sanitize_value( $value, $kind, $field, &$errors ) {
		$value = is_scalar( $value ) ? str_replace( ',', '.', trim( (string) $value ) ) : '';
		$value = is_numeric( $value ) ? (float) wc_format_decimal( $value, max( 2, wc_get_price_decimals() ) ) : 0.0;

		if ( $value <= 0 ) {
			$errors[ $field ] = __( 'Enter a value greater than zero.', 'campaignsmith-discount-campaigns-for-woocommerce' );
		} elseif ( 'percent' === $kind && $value > 100 ) {
			$errors[ $field ] = __( 'A percentage cannot exceed 100.', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}
		return $value;
	}

	/**
	 * Convert a site-time input to UTC.
	 *
	 * @param string $value Local date, e.g. 2026-11-25T10:00.
	 * @return string|null
	 */
	private static function local_to_utc( $value ) {
		foreach ( array( '!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i:s', '!Y-m-d' ) as $format ) {
			$date = \DateTimeImmutable::createFromFormat( $format, $value, wp_timezone() );
			// Comparing the formatted value rejects overflowing dates such as 2026-02-31.
			if ( $date && $date->format( ltrim( $format, '!' ) ) === $value ) {
				return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}
		return null;
	}

	/**
	 * Current state, derived from the switch and the dates.
	 *
	 * @return string active, scheduled, passive or ended.
	 */
	public function state() {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( $this->end_at && $this->end_at <= $now ) {
			return 'ended';
		}
		if ( 'active' !== $this->status ) {
			return 'passive';
		}
		if ( $this->start_at && $this->start_at > $now ) {
			return 'scheduled';
		}
		return 'active';
	}

	/**
	 * Whether the campaign covers a product.
	 *
	 * @param int $product_id Parent product ID.
	 * @return bool
	 */
	public function covers( $product_id ) {
		if ( 'all' === $this->scope ) {
			return true;
		}

		$taxonomy = $this->taxonomy();

		if ( null === $this->lookup ) {
			$ids    = self::with_translations( $this->scope_ids, 'products' === $this->scope ? 'product' : $taxonomy );
			$chosen = $ids;
			if ( $taxonomy && is_taxonomy_hierarchical( $taxonomy ) ) {
				foreach ( $chosen as $term_id ) {
					$children = get_term_children( $term_id, $taxonomy );
					if ( is_array( $children ) ) {
						$ids = array_merge( $ids, array_map( 'absint', $children ) );
					}
				}
			}
			$this->lookup = array_fill_keys( $ids, true );
		}

		if ( 'products' === $this->scope ) {
			return isset( $this->lookup[ $product_id ] );
		}

		if ( ! $taxonomy ) {
			return false;
		}

		$terms = get_the_terms( $product_id, $taxonomy );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( isset( $this->lookup[ (int) $term->term_id ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Taxonomy behind the scope.
	 *
	 * @return string
	 */
	public function taxonomy() {
		if ( 'categories' === $this->scope ) {
			return 'product_cat';
		}
		return 'brands' === $this->scope ? Settings::brand_taxonomy() : '';
	}

	/**
	 * Rule of a payment method.
	 *
	 * @param string $method Gateway ID.
	 * @return array|null
	 */
	public function payment_rule( $method ) {
		if ( 'payment' === $this->type && '' !== $method ) {
			foreach ( $this->rules['methods'] as $row ) {
				if ( $row['method'] === $method ) {
					return $row;
				}
			}
		}
		return null;
	}

	/**
	 * Discount of a spend campaign for a given total.
	 *
	 * @param float $total Total of the campaign products.
	 * @return float
	 */
	public function spend_discount( $total ) {
		$steps = (int) floor( ( $total + 1e-6 ) / $this->rules['threshold'] );
		if ( 'once' === $this->rules['repeat'] ) {
			$steps = min( 1, $steps );
		}
		$discount = $steps * $this->rules['amount'];
		if ( $this->rules['max'] > 0 ) {
			$discount = min( $discount, $this->rules['max'] );
		}
		return min( $discount, $total );
	}

	/**
	 * Short text shown to shoppers: the custom badge text or a generated one.
	 *
	 * @return string
	 */
	public function label() {
		$label = $this->options['badge_text'];
		if ( '' === $label ) {
			$label = $this->auto_label();
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Translation API of WPML, also provided by Polylang.
			$label = (string) apply_filters( 'wpml_translate_single_string', $label, 'campaignsmith-discount-campaigns-for-woocommerce', self::string_name( $this->id ) );
		}

		/**
		 * Filters the campaign text shown to shoppers.
		 *
		 * @since 1.0.0
		 * @param string   $label    Text in the current language.
		 * @param Campaign $campaign Campaign.
		 */
		return (string) apply_filters( 'campaignsmith_campaign_label', $label, $this );
	}

	/**
	 * Name under which translation plugins know the badge text.
	 *
	 * @param int $id Campaign ID.
	 * @return string
	 */
	public static function string_name( $id ) {
		return 'Badge text of campaign ' . $id;
	}

	/**
	 * Scope IDs together with their translations, on stores that run WPML or Polylang.
	 *
	 * @param int[]  $ids  Term or product IDs.
	 * @param string $type Post type or taxonomy.
	 * @return int[]
	 */
	private static function with_translations( $ids, $type ) {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Translation API of WPML, also provided by Polylang.
		if ( ! has_filter( 'wpml_object_id' ) ) {
			return $ids;
		}
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$all       = $ids;
		foreach ( is_array( $languages ) ? array_keys( $languages ) : array() as $language ) {
			foreach ( $ids as $id ) {
				$translated = apply_filters( 'wpml_object_id', $id, $type, false, $language );
				if ( $translated ) {
					$all[] = (int) $translated;
				}
			}
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return array_values( array_unique( $all ) );
	}

	/**
	 * Generated badge text.
	 *
	 * @return string
	 */
	public function auto_label() {
		switch ( $this->type ) {
			case 'bxgy':
				/* translators: 1: quantity to buy, 2: quantity to pay for. */
				return sprintf( __( 'Buy %1$d Pay %2$d', 'campaignsmith-discount-campaigns-for-woocommerce' ), $this->rules['buy'], $this->rules['pay'] );

			case 'cheapest':
				/* translators: 1: quantity to buy, 2: discount such as 50%. */
				return sprintf( __( 'Buy %1$d, %2$s off the cheapest', 'campaignsmith-discount-campaigns-for-woocommerce' ), $this->rules['buy'], Format::percent( $this->rules['percent'] ) );

			case 'spend':
				return sprintf(
					'once' === $this->rules['repeat']
						/* translators: 1: discount such as 500 TL, 2: amount to spend such as 3,000 TL. */
						? __( '%1$s off orders of %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' )
						/* translators: 1: discount such as 500 TL, 2: amount to spend such as 3,000 TL. */
						: __( '%1$s off every %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),
					Format::amount( $this->rules['amount'] ),
					Format::amount( $this->rules['threshold'] )
				);

			case 'fixed':
				/* translators: %s: discount such as 30% or 100 TL. */
				return sprintf( __( '%s off', 'campaignsmith-discount-campaigns-for-woocommerce' ), Format::discount( $this->rules['kind'], $this->rules['value'] ) );

			case 'payment':
				if ( 1 === count( $this->rules['methods'] ) ) {
					$row = $this->rules['methods'][0];
					/* translators: 1: discount such as 5%, 2: payment method name. */
					return sprintf( __( '%1$s off with %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ), Format::discount( $row['kind'], $row['value'] ), Payment::title( $row['method'] ) );
				}
				return __( 'Payment method discount', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}
		return $this->name;
	}

	/**
	 * Sentences explaining the campaign to shoppers.
	 *
	 * @return string[]
	 */
	public function explain() {
		switch ( $this->type ) {
			case 'bxgy':
				return array(
					sprintf(
						'once' === $this->rules['repeat']
							/* translators: 1: quantity to buy, 2: free quantity. */
							? _n( 'Put %1$d campaign products in your cart and the cheapest %2$d is free. Valid once per order.', 'Put %1$d campaign products in your cart and the cheapest %2$d are free. Valid once per order.', $this->rules['buy'] - $this->rules['pay'], 'campaignsmith-discount-campaigns-for-woocommerce' )
							/* translators: 1: quantity to buy, 2: free quantity. */
							: _n( 'For every %1$d campaign products in your cart, the cheapest %2$d is free.', 'For every %1$d campaign products in your cart, the cheapest %2$d are free.', $this->rules['buy'] - $this->rules['pay'], 'campaignsmith-discount-campaigns-for-woocommerce' ),
						$this->rules['buy'],
						$this->rules['buy'] - $this->rules['pay']
					),
				);

			case 'cheapest':
				return array(
					sprintf(
						'once' === $this->rules['repeat']
							/* translators: 1: quantity to buy, 2: discount such as 50%. */
							? __( 'Put %1$d campaign products in your cart and get %2$s off the cheapest one. Valid once per order.', 'campaignsmith-discount-campaigns-for-woocommerce' )
							/* translators: 1: quantity to buy, 2: discount such as 50%. */
							: __( 'For every %1$d campaign products in your cart, get %2$s off the cheapest one.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
						$this->rules['buy'],
						Format::percent( $this->rules['percent'] )
					),
				);

			case 'spend':
				$lines = array(
					sprintf(
						'once' === $this->rules['repeat']
							/* translators: 1: amount to spend, 2: discount. */
							? __( 'Spend %1$s or more on campaign products and get %2$s off.', 'campaignsmith-discount-campaigns-for-woocommerce' )
							/* translators: 1: amount to spend, 2: discount. */
							: __( 'For every %1$s you spend on campaign products, get %2$s off.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
						Format::amount( $this->rules['threshold'] ),
						Format::amount( $this->rules['amount'] )
					),
				);
				if ( 'repeat' === $this->rules['repeat'] ) {
					/* translators: 1: example cart total, 2: discount for it. */
					$lines[] = sprintf( __( 'E.g. %1$s in the cart: %2$s off.', 'campaignsmith-discount-campaigns-for-woocommerce' ), Format::amount( 3 * $this->rules['threshold'] ), Format::amount( $this->spend_discount( 3 * $this->rules['threshold'] ) ) );
				}
				if ( $this->rules['max'] > 0 ) {
					/* translators: %s: maximum discount. */
					$lines[] = sprintf( __( 'Up to %s off per order.', 'campaignsmith-discount-campaigns-for-woocommerce' ), Format::amount( $this->rules['max'] ) );
				}
				return $lines;

			case 'payment':
				$lines = array();
				foreach ( $this->rules['methods'] as $row ) {
					/* translators: 1: payment method name, 2: discount such as 5%. */
					$lines[] = sprintf( __( '%1$s: %2$s off at checkout', 'campaignsmith-discount-campaigns-for-woocommerce' ), Payment::title( $row['method'] ), Format::discount( $row['kind'], $row['value'] ) );
				}
				return $lines;

			case 'fixed':
				return array( __( 'The discount is already included in the price.', 'campaignsmith-discount-campaigns-for-woocommerce' ) );
		}
		return array();
	}

	/**
	 * Representation used by the REST API.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'id'         => $this->id,
			'name'       => $this->name,
			'type'       => $this->type,
			'status'     => $this->status,
			'state'      => $this->state(),
			'scope'      => $this->scope,
			'scope_ids'  => $this->scope_ids,
			'rules'      => $this->rules,
			'options'    => $this->options,
			'label'      => $this->label(),
			'start_at'   => $this->start_at ? get_date_from_gmt( $this->start_at, 'Y-m-d\TH:i' ) : '',
			'end_at'     => $this->end_at ? get_date_from_gmt( $this->end_at, 'Y-m-d\TH:i' ) : '',
			'start_text' => Format::date( $this->start_at ),
			'end_text'   => Format::date( $this->end_at ),
			'created'    => Format::date( $this->created_at ),
		);
	}
}
