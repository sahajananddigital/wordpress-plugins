<?php
/**
 * Menu REST controller (reads directly from WooCommerce products & categories).
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes GET /menu plus CRUD routes for menu categories and simple products.
 */
final class MenuController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/menu',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_menu' ),
					'permission_callback' => $this->require_cap( 'rf_access_pos' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/menu/categories',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_category' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/menu/categories/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_category' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/menu/items',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_menu_item' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/menu/items/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH,PUT',
					'callback'            => array( $this, 'update_menu_item' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_menu_item' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);
	}

	/**
	 * Return menu categories and products (including variations/modifiers).
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function get_menu( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return new WP_REST_Response(
				array(
					'categories' => array(),
					'items'      => array(),
				),
				200
			);
		}

		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$category = sanitize_text_field( (string) $request->get_param( 'category' ) );

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);

		$categories = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( 'uncategorized' === $term->slug ) {
					continue;
				}
				$categories[] = array(
					'id'    => (int) $term->term_id,
					'slug'  => $term->slug,
					'name'  => $term->name,
					'count' => (int) $term->count,
				);
			}
		}

		$query_args = array(
			'status'  => 'publish',
			'limit'   => 200,
			'orderby' => 'menu_order title',
			'order'   => 'ASC',
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}
		if ( '' !== $category && 'all' !== $category ) {
			$query_args['category'] = array( $category );
		}

		$products = wc_get_products( $query_args );
		$items    = array();

		foreach ( $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$dietary   = (string) $product->get_meta( '_rf_dietary' );
			$raw_stn   = (string) $product->get_meta( '_rf_station' );
			$station   = '' !== $raw_stn ? $raw_stn : 'main';
			$cat_slugs = array();
			$cat_ids   = $product->get_category_ids();
			foreach ( $cat_ids as $cat_id ) {
				$term = get_term( $cat_id, 'product_cat' );
				if ( $term instanceof \WP_Term ) {
					$cat_slugs[] = $term->slug;
				}
			}

			$variations = array();
			if ( $product->is_type( 'variable' ) && $product instanceof \WC_Product_Variable ) {
				foreach ( $product->get_available_variations() as $variation_data ) {
					$label_parts = array();
					if ( isset( $variation_data['attributes'] ) && is_array( $variation_data['attributes'] ) ) {
						foreach ( $variation_data['attributes'] as $val ) {
							if ( '' !== (string) $val ) {
								$label_parts[] = ucfirst( str_replace( '-', ' ', (string) $val ) );
							}
						}
					}
					$variations[] = array(
						'id'    => (int) $variation_data['variation_id'],
						'label' => ! empty( $label_parts ) ? implode( ' / ', $label_parts ) : 'Variant',
						'price' => (float) $variation_data['display_price'],
					);
				}
			}

			$items[] = array(
				'id'         => $product->get_id(),
				'name'       => $product->get_name(),
				'price'      => (float) $product->get_price(),
				'sku'        => $product->get_sku(),
				'dietary'    => '' !== $dietary ? $dietary : 'veg',
				'station'    => $station,
				'categories' => $cat_slugs,
				'in_stock'   => $product->is_in_stock(),
				'variations' => $variations,
			);
		}

		return new WP_REST_Response(
			array(
				'categories' => $categories,
				'items'      => $items,
			),
			200
		);
	}

	/**
	 * Create a new WooCommerce product_cat category.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function create_category( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'restroflow_invalid_category', __( 'Category name is required.', 'restroflow' ), array( 'status' => 400 ) );
		}

		$result = wp_insert_term( $name, 'product_cat' );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'restroflow_category_error', $result->get_error_message(), array( 'status' => 400 ) );
		}

		$term = get_term( (int) $result['term_id'], 'product_cat' );
		if ( ! $term instanceof \WP_Term ) {
			return new WP_Error( 'restroflow_category_error', __( 'Unable to load created category.', 'restroflow' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'id'    => (int) $term->term_id,
				'slug'  => $term->slug,
				'name'  => $term->name,
				'count' => (int) $term->count,
			),
			201
		);
	}

	/**
	 * Delete a WooCommerce product_cat category.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function delete_category( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$term_id = absint( $request->get_param( 'id' ) );
		$deleted = wp_delete_term( $term_id, 'product_cat' );
		if ( is_wp_error( $deleted ) || ! $deleted ) {
			return new WP_Error( 'restroflow_delete_failed', __( 'Could not delete category.', 'restroflow' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $term_id,
			),
			200
		);
	}

	/**
	 * Create a new WooCommerce simple menu item product.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function create_menu_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! class_exists( \WC_Product_Simple::class ) ) {
			return new WP_Error( 'restroflow_wc_missing', __( 'WooCommerce is required to manage menu items.', 'restroflow' ), array( 'status' => 500 ) );
		}

		$name  = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$price = (float) $request->get_param( 'price' );
		if ( '' === $name || $price < 0 ) {
			return new WP_Error( 'restroflow_invalid_item', __( 'Item name and non-negative price are required.', 'restroflow' ), array( 'status' => 400 ) );
		}

		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( number_format( $price, 2, '.', '' ) );
		$product->set_price( number_format( $price, 2, '.', '' ) );
		$this->apply_item_fields( $product, $request );
		$product->save();

		return new WP_REST_Response( $this->format_item( $product ), 201 );
	}

	/**
	 * Update an existing WooCommerce menu item product.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function update_menu_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'restroflow_wc_missing', __( 'WooCommerce is required.', 'restroflow' ), array( 'status' => 500 ) );
		}

		$product = wc_get_product( absint( $request->get_param( 'id' ) ) );
		if ( ! $product instanceof \WC_Product ) {
			return new WP_Error( 'restroflow_item_not_found', __( 'Menu item not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		if ( null !== $request->get_param( 'name' ) ) {
			$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
			if ( '' !== $name ) {
				$product->set_name( $name );
			}
		}

		if ( null !== $request->get_param( 'price' ) ) {
			$price = max( 0.0, (float) $request->get_param( 'price' ) );
			$product->set_regular_price( number_format( $price, 2, '.', '' ) );
			$product->set_price( number_format( $price, 2, '.', '' ) );
		}

		$this->apply_item_fields( $product, $request );
		$product->save();

		return new WP_REST_Response( $this->format_item( $product ), 200 );
	}

	/**
	 * Trash a WooCommerce menu item product.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function delete_menu_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'restroflow_wc_missing', __( 'WooCommerce is required.', 'restroflow' ), array( 'status' => 500 ) );
		}

		$product = wc_get_product( absint( $request->get_param( 'id' ) ) );
		if ( ! $product instanceof \WC_Product ) {
			return new WP_Error( 'restroflow_item_not_found', __( 'Menu item not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		$product_id = $product->get_id();
		$product->delete( false );

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $product_id,
			),
			200
		);
	}

	/**
	 * Apply category, dietary, station, and stock fields onto a WooCommerce product.
	 *
	 * @param \WC_Product     $product Product instance.
	 * @param WP_REST_Request $request Request object.
	 */
	private function apply_item_fields( \WC_Product $product, WP_REST_Request $request ): void {
		if ( null !== $request->get_param( 'category_id' ) ) {
			$cat_id = absint( $request->get_param( 'category_id' ) );
			$product->set_category_ids( $cat_id > 0 ? array( $cat_id ) : array() );
		}

		if ( null !== $request->get_param( 'dietary' ) ) {
			$dietary = sanitize_key( (string) $request->get_param( 'dietary' ) );
			$product->update_meta_data( '_rf_dietary', in_array( $dietary, array( 'veg', 'non-veg' ), true ) ? $dietary : 'veg' );
		}

		if ( null !== $request->get_param( 'station' ) ) {
			$raw_station = sanitize_key( (string) $request->get_param( 'station' ) );
			$product->update_meta_data( '_rf_station', '' !== $raw_station ? $raw_station : 'main' );
		}

		if ( null !== $request->get_param( 'in_stock' ) ) {
			$product->set_stock_status( (bool) $request->get_param( 'in_stock' ) ? 'instock' : 'outofstock' );
		}
	}

	/**
	 * Format a WooCommerce product for API responses.
	 *
	 * @param \WC_Product $product Product instance.
	 * @return array<string, mixed>
	 */
	private function format_item( \WC_Product $product ): array {
		$dietary   = (string) $product->get_meta( '_rf_dietary' );
		$raw_stn   = (string) $product->get_meta( '_rf_station' );
		$cat_slugs = array();
		foreach ( $product->get_category_ids() as $cat_id ) {
			$term = get_term( $cat_id, 'product_cat' );
			if ( $term instanceof \WP_Term ) {
				$cat_slugs[] = $term->slug;
			}
		}

		return array(
			'id'         => $product->get_id(),
			'name'       => $product->get_name(),
			'price'      => (float) $product->get_price(),
			'sku'        => $product->get_sku(),
			'dietary'    => '' !== $dietary ? $dietary : 'veg',
			'station'    => '' !== $raw_stn ? $raw_stn : 'main',
			'categories' => $cat_slugs,
			'in_stock'   => $product->is_in_stock(),
			'variations' => array(),
		);
	}
}
