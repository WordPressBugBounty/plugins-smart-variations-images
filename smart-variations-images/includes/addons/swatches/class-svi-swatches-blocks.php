<?php
/**
 * Catalog swatches inside block themes.
 *
 * Classic themes print the shop card swatches from the WooCommerce loop hook.
 * Block themes render the loop through the Product Collection block instead,
 * which never fires that hook, so the swatches were missing on Twenty
 * Twenty-Four, Twenty Twenty-Five and every other block theme.
 *
 * The card markup is built by SVI_Swatches_Frontend::catalog_swatches_html(),
 * the same function the classic loop uses, so both paths stay identical.
 *
 * @package Smart_Variations_Images\Addons\Swatches
 * @since   5.3.16
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('SVI_Swatches_Blocks')) {
	/**
	 * Appends the card swatches to the Product Collection items.
	 */
	final class SVI_Swatches_Blocks
	{
		/**
		 * Block that holds one item per product.
		 */
		const PRODUCT_TEMPLATE = 'woocommerce/product-template';

		/**
		 * Render filter state, so a nested list is only touched once.
		 *
		 * @var bool
		 */
		private static bool $running = false;

		/**
		 * Hook the renderer.
		 */
		public static function init(): void
		{
			add_filter('render_block', array(__CLASS__, 'append_to_product_template'), 20, 2);
		}

		/**
		 * Add the swatches to every item of a Product Collection list.
		 *
		 * @param string $html  Rendered block.
		 * @param array  $block Block data.
		 * @return string
		 */
		public static function append_to_product_template($html, $block)
		{
			if (
				self::$running
				|| !is_string($html)
				|| '' === $html
				|| !is_array($block)
				|| self::PRODUCT_TEMPLATE !== ($block['blockName'] ?? '')
			) {
				return $html;
			}

			if (!function_exists('svi_get_option') || !svi_get_option('show_in_catalog', false)) {
				return $html;
			}

			self::$running = true;

			$offset = 0;

			// Walk the items from the start so an insertion never shifts the
			// offsets of the items still to visit.
			while (preg_match('#<li\b[^>]*data-wp-key="product-item-(\d+)"[^>]*>#i', $html, $open, PREG_OFFSET_CAPTURE, $offset)) {
				$product_id = (int) $open[1][0];
				$item_start = (int) $open[0][1];
				$close      = self::item_end($html, $item_start + strlen($open[0][0]));

				if (false === $close) {
					break;
				}

				$item = substr($html, $item_start, $close - $item_start);

				// WooCommerce can hand the same list through render_block more
				// than once (initial render and interactivity pass); never stack
				// two swatch blocks on one card.
				if (false !== strpos($item, 'svi-catalog-swatches')) {
					$offset = $close;
					continue;
				}

				$product  = $product_id > 0 ? wc_get_product($product_id) : false;
				$swatches = $product instanceof WC_Product ? SVI_Swatches_Frontend::catalog_swatches_html($product) : '';

				if ('' !== $swatches) {
					$html   = substr_replace($html, $swatches, $close, 0);
					$offset = $close + strlen($swatches);
					continue;
				}

				$offset = $close;
			}

			self::$running = false;

			return $html;
		}

		/**
		 * Position of the `</li>` that closes the item starting at `$from`.
		 *
		 * Product cards can hold their own lists (ratings, specs), so the first
		 * `</li>` after the opening tag is not always the card's. Counting the
		 * nesting keeps the swatches at the end of the card instead of inside
		 * one of those inner lists.
		 *
		 * @param string $html Rendered list.
		 * @param int    $from Offset just after the item's opening tag.
		 * @return int|false
		 */
		private static function item_end(string $html, int $from)
		{
			$depth = 1;
			$pos   = $from;

			while (true) {
				$open  = preg_match('#<li\b#i', $html, $m, PREG_OFFSET_CAPTURE, $pos) ? (int) $m[0][1] : false;
				$close = stripos($html, '</li>', $pos);

				if (false === $close) {
					return false;
				}

				if (false !== $open && $open < $close) {
					$depth++;
					$pos = $open + 3;
					continue;
				}

				$depth--;

				if (0 === $depth) {
					return $close;
				}

				$pos = $close + 5;
			}
		}
	}
}
