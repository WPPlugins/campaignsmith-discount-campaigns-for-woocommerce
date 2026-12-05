<?php
/**
 * Cart discount calculation.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Pure calculation: lines and campaigns in, discounts out. Knows nothing about the cart.
 */
final class Engine {

	/**
	 * Calculate the discounts of a cart.
	 *
	 * Every line is an array with:
	 * - unit      float           Unit price, after any fixed discount.
	 * - qty       float           Quantity.
	 * - on_sale   bool            Whether the store owner put the product on sale.
	 * - campaigns Campaign[]      Running campaigns covering the product.
	 * - fixed     Campaign|null   Fixed discount already included in the unit price.
	 *
	 * @param array  $lines    Lines by key.
	 * @param string $method   Chosen payment method.
	 * @param int    $decimals Price decimals.
	 * @return array Campaign ID => line key => array( qty, discount ).
	 */
	public static function calculate( $lines, $method, $decimals ) {
		$state = array();
		foreach ( $lines as $key => $line ) {
			if ( $line['unit'] > 0 && $line['qty'] > 0 ) {
				$state[ $key ] = array(
					'left'     => (int) floor( $line['qty'] ),
					'discount' => 0.0,
					'touched'  => array(),
				);
			}
		}

		$result  = self::group_discounts( $lines, $state, $decimals );
		$result += self::amount_discounts( $lines, $state, self::pick( $lines, array( 'spend' ) ), $decimals );

		$payment = array();
		foreach ( self::pick( $lines, array( 'payment' ) ) as $campaign ) {
			if ( $campaign->payment_rule( $method ) ) {
				$payment[ $campaign->id ] = $campaign;
			}
		}
		return $result + self::amount_discounts( $lines, $state, $payment, $decimals, $method );
	}

	/**
	 * Whether a campaign may touch a line.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param array    $line     Line.
	 * @return bool
	 */
	private static function allowed( $campaign, $line ) {
		if ( ! isset( $line['campaigns'][ $campaign->id ] ) ) {
			return false;
		}
		if ( $campaign->options['exclude_sale'] && $line['on_sale'] ) {
			return false;
		}
		return null === $line['fixed'] || ( $line['fixed']->options['stackable'] && $campaign->options['stackable'] );
	}

	/**
	 * Campaigns of the given types found on the lines.
	 *
	 * @param array    $lines Lines.
	 * @param string[] $types Types.
	 * @return Campaign[]
	 */
	private static function pick( $lines, $types ) {
		$campaigns = array();
		foreach ( $lines as $line ) {
			foreach ( $line['campaigns'] as $campaign ) {
				if ( in_array( $campaign->type, $types, true ) ) {
					$campaigns[ $campaign->id ] = $campaign;
				}
			}
		}
		ksort( $campaigns );
		return $campaigns;
	}

	/**
	 * Buy N pay M and cheapest item campaigns.
	 *
	 * A unit counts towards one such campaign only. The campaign that saves the shopper the most
	 * goes first, then the rest compete for the remaining units.
	 *
	 * @param array $lines    Lines.
	 * @param array $state    Remaining quantities, by reference.
	 * @param int   $decimals Price decimals.
	 * @return array
	 */
	private static function group_discounts( $lines, &$state, $decimals ) {
		$campaigns = self::pick( $lines, array( 'bxgy', 'cheapest' ) );
		$result    = array();

		while ( $campaigns ) {
			$best = null;
			foreach ( $campaigns as $campaign ) {
				$offer = self::group_offer( $campaign, $lines, $state, $decimals );
				if ( $offer && ( null === $best || $offer['saving'] > $best['saving'] ) ) {
					$best = $offer;
				}
			}
			if ( null === $best ) {
				break;
			}

			$campaign = $best['campaign'];
			unset( $campaigns[ $campaign->id ] );

			foreach ( $best['lines'] as $key => $used ) {
				$state[ $key ]['left']     -= $used['qty'];
				$state[ $key ]['discount'] += $used['discount'];
				$state[ $key ]['touched'][] = $campaign;
			}
			$result[ $campaign->id ] = $best['lines'];
		}

		return $result;
	}

	/**
	 * What one group campaign would give on the remaining units.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param array    $lines    Lines.
	 * @param array    $state    Remaining quantities.
	 * @param int      $decimals Price decimals.
	 * @return array|null
	 */
	private static function group_offer( $campaign, $lines, $state, $decimals ) {
		$units = array();
		$total = 0;
		foreach ( $state as $key => $left ) {
			if ( $left['left'] > 0 && self::allowed( $campaign, $lines[ $key ] ) ) {
				$units[ $key ] = $lines[ $key ]['unit'];
				$total        += $left['left'];
			}
		}

		$buy  = $campaign->rules['buy'];
		$sets = (int) floor( $total / $buy );
		if ( 'once' === $campaign->rules['repeat'] ) {
			$sets = min( 1, $sets );
		}
		if ( $sets < 1 ) {
			return null;
		}

		if ( 'bxgy' === $campaign->type ) {
			$rate       = 1;
			$discounted = $sets * ( $buy - $campaign->rules['pay'] );
		} else {
			$rate       = $campaign->rules['percent'] / 100;
			$discounted = $sets;
		}
		$consumed = $sets * $buy;

		// Cheapest first: discounted units come from the cheap end. asort() is stable only since PHP 8.
		uksort(
			$units,
			static function ( $a, $b ) use ( $units ) {
				return $units[ $a ] === $units[ $b ] ? strcmp( (string) $a, (string) $b ) : $units[ $a ] <=> $units[ $b ];
			}
		);

		$used   = array();
		$saving = 0.0;
		foreach ( $units as $key => $unit ) {
			if ( $consumed < 1 ) {
				break;
			}
			$take        = min( $consumed, $state[ $key ]['left'] );
			$free        = min( $discounted, $take );
			$consumed   -= $take;
			$discounted -= $free;

			$discount     = round( $unit * $free * $rate, $decimals );
			$saving      += $discount;
			$used[ $key ] = array(
				'qty'      => $take,
				'discount' => $discount,
			);
		}

		if ( $saving <= 0 ) {
			return null;
		}
		return array(
			'campaign' => $campaign,
			'saving'   => $saving,
			'lines'    => $used,
		);
	}

	/**
	 * Campaigns that take an amount off the campaign products: spend and payment method campaigns.
	 *
	 * Each line gets one campaign of the kind, the one saving the most. Spend campaigns run first,
	 * so a payment discount is worked out on what is left to pay.
	 *
	 * @param array      $lines     Lines.
	 * @param array      $state     Line state, by reference.
	 * @param Campaign[] $campaigns Candidate campaigns.
	 * @param int        $decimals  Price decimals.
	 * @param string     $method    Chosen payment method, for payment campaigns.
	 * @return array
	 */
	private static function amount_discounts( $lines, &$state, $campaigns, $decimals, $method = '' ) {
		$result = array();
		$free   = $state;

		while ( $campaigns ) {
			$best = null;
			foreach ( $campaigns as $campaign ) {
				$offer = self::amount_offer( $campaign, $method, $lines, $free, $decimals );
				if ( $offer && ( null === $best || $offer['saving'] > $best['saving'] ) ) {
					$best = $offer;
				}
			}
			if ( null === $best ) {
				break;
			}
			$campaign = $best['campaign'];
			unset( $campaigns[ $campaign->id ] );
			$free = array_diff_key( $free, $best['lines'] );
			foreach ( $best['lines'] as $key => $used ) {
				$state[ $key ]['discount'] += $used['discount'];
				$state[ $key ]['touched'][] = $campaign;
			}
			$result[ $campaign->id ] = $best['lines'];
		}

		return $result;
	}

	/**
	 * What one spend or payment campaign would give on the remaining lines.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param string   $method   Chosen payment method.
	 * @param array    $lines    Lines.
	 * @param array    $state    Line state.
	 * @param int      $decimals Price decimals.
	 * @return array|null
	 */
	private static function amount_offer( $campaign, $method, $lines, $state, $decimals ) {
		$bases = array();
		foreach ( $state as $key => $line_state ) {
			if ( ! self::allowed( $campaign, $lines[ $key ] ) ) {
				continue;
			}
			foreach ( $line_state['touched'] as $other ) {
				if ( ! $other->options['stackable'] || ! $campaign->options['stackable'] ) {
					continue 2;
				}
			}
			$base = round( $lines[ $key ]['unit'] * $lines[ $key ]['qty'] - $line_state['discount'], $decimals );
			if ( $base > 0 ) {
				$bases[ $key ] = $base;
			}
		}

		$total = array_sum( $bases );
		if ( $total <= 0 ) {
			return null;
		}

		if ( 'spend' === $campaign->type ) {
			$target = $campaign->spend_discount( $total );
		} else {
			$rule   = $campaign->payment_rule( $method );
			$target = 'amount' === $rule['kind'] ? min( $rule['value'], $total ) : $total * $rule['value'] / 100;
		}
		$target = round( $target, $decimals );
		$used   = array();
		$given  = 0.0;
		$seen   = 0.0;

		// Cumulative rounding: the parts always add up to the target exactly.
		foreach ( $bases as $key => $base ) {
			$seen        += $base;
			$part         = round( min( $base, round( $target * $seen / $total, $decimals ) - $given ), $decimals );
			$given       += $part;
			$used[ $key ] = array(
				'qty'      => $lines[ $key ]['qty'],
				'discount' => $part,
			);
		}

		if ( $given <= 0 ) {
			return null;
		}
		return array(
			'campaign' => $campaign,
			'saving'   => $given,
			'lines'    => $used,
		);
	}
}
