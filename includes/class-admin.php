<?php
/**
 * Admin-side functionality: asset enqueuing and Quick Edit button.
 *
 * @package WooQuickOrderEditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OCLXOEW_Admin
 *
 * Handles:
 *  - Enqueueing CSS/JS only on WooCommerce order screens.
 *  - Injecting the Quick Edit button into the order row actions.
 *  - Rendering the modal HTML shell into the footer.
 */
class OCLXOEW_Admin {

	/**
	 * Constructor — register hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_quick_edit_action' ), 10, 2 );
		add_action( 'admin_footer', array( $this, 'render_modal' ) );
	}

	/**
	 * Determine whether we are on a WooCommerce orders screen.
	 * Supports both the legacy CPT screen and HPOS screen.
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	private function is_orders_screen( $hook ) {
		if ( 'woocommerce_page_wc-orders' === $hook ) {
			return true;
		}
		if ( 'edit.php' === $hook && isset( $_GET['post_type'] ) && 'shop_order' === $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		return false;
	}

	/**
	 * Get custom checkout fields (non-standard) for a given type.
	 *
	 * Standard fields that we handle explicitly are excluded so only
	 * third-party / plugin-added fields are returned.
	 *
	 * @param string $type 'billing' or 'shipping'.
	 * @return array Key => field definition.
	 */
	private function get_custom_checkout_fields( $type ) {
		if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			return array();
		}

		$standard = array(
			'first_name', 'last_name', 'company',
			'address_1',  'address_2', 'city',
			'state',      'postcode',  'country',
			'phone',      'email',
		);

		$all_fields = WC()->checkout()->get_checkout_fields( $type );
		$custom     = array();

		foreach ( $all_fields as $key => $field ) {
			$bare = str_replace( $type . '_', '', $key );
			if ( ! in_array( $bare, $standard, true ) ) {
				// Only pass what JS needs: label, type, options.
				$custom[ $key ] = array(
					'label'    => isset( $field['label'] ) ? $field['label'] : $key,
					'type'     => isset( $field['type'] ) ? $field['type'] : 'text',
					'options'  => isset( $field['options'] ) ? $field['options'] : array(),
					'required' => ! empty( $field['required'] ),
				);
			}
		}

		return $custom;
	}

	/**
	 * Enqueue admin CSS and JS only on order list screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->is_orders_screen( $hook ) ) {
			return;
		}

		wp_enqueue_style(
			'oclxoew-admin',
			OCLXOEW_URL . 'assets/css/admin.css',
			array(),
			OCLXOEW_VERSION
		);

		wp_enqueue_script(
			'oclxoew-admin',
			OCLXOEW_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			OCLXOEW_VERSION,
			true
		);

		wp_localize_script(
			'oclxoew-admin',
			'oclxoewData',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'oclxoew_order_editor' ),
				'statuses'       => wc_get_order_statuses(),
				'countries'      => WC()->countries->get_countries(),
				'states'         => WC()->countries->get_states(),
				'billingFields'  => $this->get_custom_checkout_fields( 'billing' ),
				'shippingFields' => $this->get_custom_checkout_fields( 'shipping' ),
				'i18n'           => array(
					'loading'          => __( 'Loading order…', 'orderclix' ),
					'saving'           => __( 'Saving…', 'orderclix' ),
					'saveChanges'      => __( 'Save Changes', 'orderclix' ),
					'errorLoad'        => __( 'Failed to load order. Please try again.', 'orderclix' ),
					'errorSave'        => __( 'Failed to save order. Please try again.', 'orderclix' ),
					'successSave'      => __( 'Order updated successfully.', 'orderclix' ),
					'confirmClose'     => __( 'You have unsaved changes. Are you sure you want to close?', 'orderclix' ),
					'selectState'      => __( '— Select a state —', 'orderclix' ),
					'selectCountry'    => __( '— Select a country —', 'orderclix' ),
					'copyToShipping'   => __( 'Copy to Shipping', 'orderclix' ),
				),
			)
		);
	}

	/**
	 * Add a Quick Edit action button to each order row.
	 *
	 * @param array    $actions Existing order actions.
	 * @param WC_Order $order   The order object.
	 * @return array
	 */
	public function add_quick_edit_action( $actions, $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		$actions['oclxoew_quick_edit'] = array(
			'url'    => '#oclxoew-order-' . absint( $order->get_id() ),
			'name'   => __( 'Quick Edit', 'orderclix' ),
			'action' => 'oclxoew-quick-edit',
			'target' => '_self',
		);

		return $actions;
	}

	/**
	 * Render the modal HTML shell once in the admin footer.
	 * Only output on order list screens.
	 */
	public function render_modal() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_orders = ( 'woocommerce_page_wc-orders' === $screen->id )
			|| ( 'edit-shop_order' === $screen->id );

		if ( ! $is_orders ) {
			return;
		}

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		?>
		<!-- OCLXOEW Quick Edit Modal -->
		<div id="oclxoew-modal-overlay" class="oclxoew-overlay" role="dialog" aria-modal="true" aria-labelledby="oclxoew-modal-title" style="display:none;">
			<div class="oclxoew-modal" role="document">

				<!-- Modal Header -->
				<div class="oclxoew-modal-header">
					<h2 id="oclxoew-modal-title" class="oclxoew-modal-title">
						<?php esc_html_e( 'Quick Edit Order', 'orderclix' ); ?>
						<span id="oclxoew-order-number" class="oclxoew-order-number"></span>
					</h2>
					<button type="button" id="oclxoew-modal-close" class="oclxoew-close-btn" aria-label="<?php esc_attr_e( 'Close', 'orderclix' ); ?>">
						<span aria-hidden="true">&#x2715;</span>
					</button>
				</div>

				<!-- Loading State -->
				<div id="oclxoew-loading" class="oclxoew-loading" style="display:none;">
					<span class="oclxoew-spinner"></span>
					<span><?php esc_html_e( 'Loading order…', 'orderclix' ); ?></span>
				</div>

				<!-- Notice Area -->
				<div id="oclxoew-notice" class="oclxoew-notice" style="display:none;" role="alert"></div>

				<!-- Form -->
				<form id="oclxoew-form" class="oclxoew-form" style="display:none;" novalidate>
					<input type="hidden" id="oclxoew-order-id" name="order_id" value="">

					<!-- ── Order Status ─────────────────────────── -->
					<div class="oclxoew-status-bar">
						<div class="oclxoew-field-group">
							<label for="oclxoew-status"><?php esc_html_e( 'Order Status', 'orderclix' ); ?></label>
							<select id="oclxoew-status" name="status" class="oclxoew-select"></select>
						</div>
					</div>

					<!-- ── Billing & Shipping columns ───────────── -->
					<div class="oclxoew-address-grid">

						<!-- BILLING -->
						<div class="oclxoew-address-col">
							<div class="oclxoew-section-header">
								<h3 class="oclxoew-section-title"><?php esc_html_e( 'Billing Details', 'orderclix' ); ?></h3>
								<button type="button" id="oclxoew-copy-billing" class="oclxoew-copy-btn" title="<?php esc_attr_e( 'Copy billing address to shipping', 'orderclix' ); ?>">
									<?php esc_html_e( 'Copy to Shipping ↓', 'orderclix' ); ?>
								</button>
							</div>

							<!-- First Name + Last Name -->
							<div class="oclxoew-inner-row">
								<div class="oclxoew-field-group">
									<label for="oclxoew-billing-first-name"><?php esc_html_e( 'First Name', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-billing-first-name" name="billing_first_name" class="oclxoew-input">
								</div>
								<div class="oclxoew-field-group">
									<label for="oclxoew-billing-last-name"><?php esc_html_e( 'Last Name', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-billing-last-name" name="billing_last_name" class="oclxoew-input">
								</div>
							</div>

							<!-- Company -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-company"><?php esc_html_e( 'Company', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-billing-company" name="billing_company" class="oclxoew-input">
							</div>

							<!-- Country -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-country"><?php esc_html_e( 'Country / Region', 'orderclix' ); ?></label>
								<select id="oclxoew-billing-country" name="billing_country" class="oclxoew-select" data-type="billing"></select>
							</div>

							<!-- Address 1 -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-address-1"><?php esc_html_e( 'Street Address', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-billing-address-1" name="billing_address_1" class="oclxoew-input" placeholder="<?php esc_attr_e( 'House number and street name', 'orderclix' ); ?>">
							</div>

							<!-- Address 2 -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-address-2"><?php esc_html_e( 'Apartment, suite, etc.', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-billing-address-2" name="billing_address_2" class="oclxoew-input" placeholder="<?php esc_attr_e( 'Optional', 'orderclix' ); ?>">
							</div>

							<!-- City + Postcode -->
							<div class="oclxoew-inner-row">
								<div class="oclxoew-field-group">
									<label for="oclxoew-billing-city"><?php esc_html_e( 'Town / City', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-billing-city" name="billing_city" class="oclxoew-input">
								</div>
								<div class="oclxoew-field-group">
									<label for="oclxoew-billing-postcode"><?php esc_html_e( 'Postcode / ZIP', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-billing-postcode" name="billing_postcode" class="oclxoew-input">
								</div>
							</div>

							<!-- State — JS replaces with select when country has states -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-state" id="oclxoew-billing-state-label"><?php esc_html_e( 'State / County', 'orderclix' ); ?></label>
								<div id="oclxoew-billing-state-wrapper">
									<input type="text" id="oclxoew-billing-state" name="billing_state" class="oclxoew-input">
								</div>
							</div>

							<!-- Phone -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-phone"><?php esc_html_e( 'Phone', 'orderclix' ); ?></label>
								<input type="tel" id="oclxoew-billing-phone" name="billing_phone" class="oclxoew-input">
							</div>

							<!-- Email -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-billing-email"><?php esc_html_e( 'Email Address', 'orderclix' ); ?></label>
								<input type="email" id="oclxoew-billing-email" name="billing_email" class="oclxoew-input">
							</div>

							<!-- Custom billing fields (injected by JS) -->
							<div id="oclxoew-billing-custom-fields"></div>
						</div><!-- .oclxoew-address-col (billing) -->

						<!-- SHIPPING -->
						<div class="oclxoew-address-col">
							<div class="oclxoew-section-header">
								<h3 class="oclxoew-section-title"><?php esc_html_e( 'Shipping Details', 'orderclix' ); ?></h3>
							</div>

							<!-- First Name + Last Name -->
							<div class="oclxoew-inner-row">
								<div class="oclxoew-field-group">
									<label for="oclxoew-shipping-first-name"><?php esc_html_e( 'First Name', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-shipping-first-name" name="shipping_first_name" class="oclxoew-input">
								</div>
								<div class="oclxoew-field-group">
									<label for="oclxoew-shipping-last-name"><?php esc_html_e( 'Last Name', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-shipping-last-name" name="shipping_last_name" class="oclxoew-input">
								</div>
							</div>

							<!-- Company -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-shipping-company"><?php esc_html_e( 'Company', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-shipping-company" name="shipping_company" class="oclxoew-input">
							</div>

							<!-- Country -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-shipping-country"><?php esc_html_e( 'Country / Region', 'orderclix' ); ?></label>
								<select id="oclxoew-shipping-country" name="shipping_country" class="oclxoew-select" data-type="shipping"></select>
							</div>

							<!-- Address 1 -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-shipping-address-1"><?php esc_html_e( 'Street Address', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-shipping-address-1" name="shipping_address_1" class="oclxoew-input" placeholder="<?php esc_attr_e( 'House number and street name', 'orderclix' ); ?>">
							</div>

							<!-- Address 2 -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-shipping-address-2"><?php esc_html_e( 'Apartment, suite, etc.', 'orderclix' ); ?></label>
								<input type="text" id="oclxoew-shipping-address-2" name="shipping_address_2" class="oclxoew-input" placeholder="<?php esc_attr_e( 'Optional', 'orderclix' ); ?>">
							</div>

							<!-- City + Postcode -->
							<div class="oclxoew-inner-row">
								<div class="oclxoew-field-group">
									<label for="oclxoew-shipping-city"><?php esc_html_e( 'Town / City', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-shipping-city" name="shipping_city" class="oclxoew-input">
								</div>
								<div class="oclxoew-field-group">
									<label for="oclxoew-shipping-postcode"><?php esc_html_e( 'Postcode / ZIP', 'orderclix' ); ?></label>
									<input type="text" id="oclxoew-shipping-postcode" name="shipping_postcode" class="oclxoew-input">
								</div>
							</div>

							<!-- State — JS replaces with select when country has states -->
							<div class="oclxoew-field-group">
								<label for="oclxoew-shipping-state" id="oclxoew-shipping-state-label"><?php esc_html_e( 'State / County', 'orderclix' ); ?></label>
								<div id="oclxoew-shipping-state-wrapper">
									<input type="text" id="oclxoew-shipping-state" name="shipping_state" class="oclxoew-input">
								</div>
							</div>

							<!-- Custom shipping fields (injected by JS) -->
							<div id="oclxoew-shipping-custom-fields"></div>
						</div><!-- .oclxoew-address-col (shipping) -->

					</div><!-- .oclxoew-address-grid -->

					<!-- ── Order Note ────────────────────────────── -->
					<div class="oclxoew-note-section">
						<div class="oclxoew-field-group">
							<label for="oclxoew-order-note"><?php esc_html_e( 'Customer Note', 'orderclix' ); ?></label>
							<textarea id="oclxoew-order-note" name="note" class="oclxoew-textarea" rows="3"></textarea>
						</div>
					</div>

					<!-- ── Modal Footer ──────────────────────────── -->
					<div class="oclxoew-modal-footer">
						<button type="button" id="oclxoew-cancel-btn" class="button oclxoew-btn-cancel">
							<?php esc_html_e( 'Cancel', 'orderclix' ); ?>
						</button>
						<button type="submit" id="oclxoew-save-btn" class="button button-primary oclxoew-btn-save">
							<?php esc_html_e( 'Save Changes', 'orderclix' ); ?>
						</button>
					</div>

				</form><!-- #oclxoew-form -->

			</div><!-- .oclxoew-modal -->
		</div><!-- #oclxoew-modal-overlay -->
		<?php
	}
}
