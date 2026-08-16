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
 * Class WQOE_Admin
 *
 * Handles:
 *  - Enqueueing CSS/JS only on WooCommerce order screens.
 *  - Injecting the Quick Edit button into the order row actions.
 *  - Rendering the modal HTML shell into the footer.
 */
class WQOE_Admin {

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
			'wqoe-admin',
			WQOE_URL . 'assets/css/admin.css',
			array(),
			WQOE_VERSION
		);

		wp_enqueue_script(
			'wqoe-admin',
			WQOE_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			WQOE_VERSION,
			true
		);

		wp_localize_script(
			'wqoe-admin',
			'wqoeData',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'wqoe_order_editor' ),
				'statuses'       => wc_get_order_statuses(),
				'countries'      => WC()->countries->get_countries(),
				'states'         => WC()->countries->get_states(),
				'billingFields'  => $this->get_custom_checkout_fields( 'billing' ),
				'shippingFields' => $this->get_custom_checkout_fields( 'shipping' ),
				'i18n'           => array(
					'loading'          => __( 'Loading order…', 'quick-order-editor-for-woo' ),
					'saving'           => __( 'Saving…', 'quick-order-editor-for-woo' ),
					'saveChanges'      => __( 'Save Changes', 'quick-order-editor-for-woo' ),
					'errorLoad'        => __( 'Failed to load order. Please try again.', 'quick-order-editor-for-woo' ),
					'errorSave'        => __( 'Failed to save order. Please try again.', 'quick-order-editor-for-woo' ),
					'successSave'      => __( 'Order updated successfully.', 'quick-order-editor-for-woo' ),
					'confirmClose'     => __( 'You have unsaved changes. Are you sure you want to close?', 'quick-order-editor-for-woo' ),
					'selectState'      => __( '— Select a state —', 'quick-order-editor-for-woo' ),
					'selectCountry'    => __( '— Select a country —', 'quick-order-editor-for-woo' ),
					'copyToShipping'   => __( 'Copy to Shipping', 'quick-order-editor-for-woo' ),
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

		$actions['wqoe_quick_edit'] = array(
			'url'    => '#wqoe-order-' . absint( $order->get_id() ),
			'name'   => __( 'Quick Edit', 'quick-order-editor-for-woo' ),
			'action' => 'wqoe-quick-edit',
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
		<!-- WQOE Quick Edit Modal -->
		<div id="wqoe-modal-overlay" class="wqoe-overlay" role="dialog" aria-modal="true" aria-labelledby="wqoe-modal-title" style="display:none;">
			<div class="wqoe-modal" role="document">

				<!-- Modal Header -->
				<div class="wqoe-modal-header">
					<h2 id="wqoe-modal-title" class="wqoe-modal-title">
						<?php esc_html_e( 'Quick Edit Order', 'quick-order-editor-for-woo' ); ?>
						<span id="wqoe-order-number" class="wqoe-order-number"></span>
					</h2>
					<button type="button" id="wqoe-modal-close" class="wqoe-close-btn" aria-label="<?php esc_attr_e( 'Close', 'quick-order-editor-for-woo' ); ?>">
						<span aria-hidden="true">&#x2715;</span>
					</button>
				</div>

				<!-- Loading State -->
				<div id="wqoe-loading" class="wqoe-loading" style="display:none;">
					<span class="wqoe-spinner"></span>
					<span><?php esc_html_e( 'Loading order…', 'quick-order-editor-for-woo' ); ?></span>
				</div>

				<!-- Notice Area -->
				<div id="wqoe-notice" class="wqoe-notice" style="display:none;" role="alert"></div>

				<!-- Form -->
				<form id="wqoe-form" class="wqoe-form" style="display:none;" novalidate>
					<input type="hidden" id="wqoe-order-id" name="order_id" value="">

					<!-- ── Order Status ─────────────────────────── -->
					<div class="wqoe-status-bar">
						<div class="wqoe-field-group">
							<label for="wqoe-status"><?php esc_html_e( 'Order Status', 'quick-order-editor-for-woo' ); ?></label>
							<select id="wqoe-status" name="status" class="wqoe-select"></select>
						</div>
					</div>

					<!-- ── Billing & Shipping columns ───────────── -->
					<div class="wqoe-address-grid">

						<!-- BILLING -->
						<div class="wqoe-address-col">
							<div class="wqoe-section-header">
								<h3 class="wqoe-section-title"><?php esc_html_e( 'Billing Details', 'quick-order-editor-for-woo' ); ?></h3>
								<button type="button" id="wqoe-copy-billing" class="wqoe-copy-btn" title="<?php esc_attr_e( 'Copy billing address to shipping', 'quick-order-editor-for-woo' ); ?>">
									<?php esc_html_e( 'Copy to Shipping ↓', 'quick-order-editor-for-woo' ); ?>
								</button>
							</div>

							<!-- First Name + Last Name -->
							<div class="wqoe-inner-row">
								<div class="wqoe-field-group">
									<label for="wqoe-billing-first-name"><?php esc_html_e( 'First Name', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-billing-first-name" name="billing_first_name" class="wqoe-input">
								</div>
								<div class="wqoe-field-group">
									<label for="wqoe-billing-last-name"><?php esc_html_e( 'Last Name', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-billing-last-name" name="billing_last_name" class="wqoe-input">
								</div>
							</div>

							<!-- Company -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-company"><?php esc_html_e( 'Company', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-billing-company" name="billing_company" class="wqoe-input">
							</div>

							<!-- Country -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-country"><?php esc_html_e( 'Country / Region', 'quick-order-editor-for-woo' ); ?></label>
								<select id="wqoe-billing-country" name="billing_country" class="wqoe-select" data-type="billing"></select>
							</div>

							<!-- Address 1 -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-address-1"><?php esc_html_e( 'Street Address', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-billing-address-1" name="billing_address_1" class="wqoe-input" placeholder="<?php esc_attr_e( 'House number and street name', 'quick-order-editor-for-woo' ); ?>">
							</div>

							<!-- Address 2 -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-address-2"><?php esc_html_e( 'Apartment, suite, etc.', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-billing-address-2" name="billing_address_2" class="wqoe-input" placeholder="<?php esc_attr_e( 'Optional', 'quick-order-editor-for-woo' ); ?>">
							</div>

							<!-- City + Postcode -->
							<div class="wqoe-inner-row">
								<div class="wqoe-field-group">
									<label for="wqoe-billing-city"><?php esc_html_e( 'Town / City', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-billing-city" name="billing_city" class="wqoe-input">
								</div>
								<div class="wqoe-field-group">
									<label for="wqoe-billing-postcode"><?php esc_html_e( 'Postcode / ZIP', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-billing-postcode" name="billing_postcode" class="wqoe-input">
								</div>
							</div>

							<!-- State — JS replaces with select when country has states -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-state" id="wqoe-billing-state-label"><?php esc_html_e( 'State / County', 'quick-order-editor-for-woo' ); ?></label>
								<div id="wqoe-billing-state-wrapper">
									<input type="text" id="wqoe-billing-state" name="billing_state" class="wqoe-input">
								</div>
							</div>

							<!-- Phone -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-phone"><?php esc_html_e( 'Phone', 'quick-order-editor-for-woo' ); ?></label>
								<input type="tel" id="wqoe-billing-phone" name="billing_phone" class="wqoe-input">
							</div>

							<!-- Email -->
							<div class="wqoe-field-group">
								<label for="wqoe-billing-email"><?php esc_html_e( 'Email Address', 'quick-order-editor-for-woo' ); ?></label>
								<input type="email" id="wqoe-billing-email" name="billing_email" class="wqoe-input">
							</div>

							<!-- Custom billing fields (injected by JS) -->
							<div id="wqoe-billing-custom-fields"></div>
						</div><!-- .wqoe-address-col (billing) -->

						<!-- SHIPPING -->
						<div class="wqoe-address-col">
							<div class="wqoe-section-header">
								<h3 class="wqoe-section-title"><?php esc_html_e( 'Shipping Details', 'quick-order-editor-for-woo' ); ?></h3>
							</div>

							<!-- First Name + Last Name -->
							<div class="wqoe-inner-row">
								<div class="wqoe-field-group">
									<label for="wqoe-shipping-first-name"><?php esc_html_e( 'First Name', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-shipping-first-name" name="shipping_first_name" class="wqoe-input">
								</div>
								<div class="wqoe-field-group">
									<label for="wqoe-shipping-last-name"><?php esc_html_e( 'Last Name', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-shipping-last-name" name="shipping_last_name" class="wqoe-input">
								</div>
							</div>

							<!-- Company -->
							<div class="wqoe-field-group">
								<label for="wqoe-shipping-company"><?php esc_html_e( 'Company', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-shipping-company" name="shipping_company" class="wqoe-input">
							</div>

							<!-- Country -->
							<div class="wqoe-field-group">
								<label for="wqoe-shipping-country"><?php esc_html_e( 'Country / Region', 'quick-order-editor-for-woo' ); ?></label>
								<select id="wqoe-shipping-country" name="shipping_country" class="wqoe-select" data-type="shipping"></select>
							</div>

							<!-- Address 1 -->
							<div class="wqoe-field-group">
								<label for="wqoe-shipping-address-1"><?php esc_html_e( 'Street Address', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-shipping-address-1" name="shipping_address_1" class="wqoe-input" placeholder="<?php esc_attr_e( 'House number and street name', 'quick-order-editor-for-woo' ); ?>">
							</div>

							<!-- Address 2 -->
							<div class="wqoe-field-group">
								<label for="wqoe-shipping-address-2"><?php esc_html_e( 'Apartment, suite, etc.', 'quick-order-editor-for-woo' ); ?></label>
								<input type="text" id="wqoe-shipping-address-2" name="shipping_address_2" class="wqoe-input" placeholder="<?php esc_attr_e( 'Optional', 'quick-order-editor-for-woo' ); ?>">
							</div>

							<!-- City + Postcode -->
							<div class="wqoe-inner-row">
								<div class="wqoe-field-group">
									<label for="wqoe-shipping-city"><?php esc_html_e( 'Town / City', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-shipping-city" name="shipping_city" class="wqoe-input">
								</div>
								<div class="wqoe-field-group">
									<label for="wqoe-shipping-postcode"><?php esc_html_e( 'Postcode / ZIP', 'quick-order-editor-for-woo' ); ?></label>
									<input type="text" id="wqoe-shipping-postcode" name="shipping_postcode" class="wqoe-input">
								</div>
							</div>

							<!-- State — JS replaces with select when country has states -->
							<div class="wqoe-field-group">
								<label for="wqoe-shipping-state" id="wqoe-shipping-state-label"><?php esc_html_e( 'State / County', 'quick-order-editor-for-woo' ); ?></label>
								<div id="wqoe-shipping-state-wrapper">
									<input type="text" id="wqoe-shipping-state" name="shipping_state" class="wqoe-input">
								</div>
							</div>

							<!-- Custom shipping fields (injected by JS) -->
							<div id="wqoe-shipping-custom-fields"></div>
						</div><!-- .wqoe-address-col (shipping) -->

					</div><!-- .wqoe-address-grid -->

					<!-- ── Order Note ────────────────────────────── -->
					<div class="wqoe-note-section">
						<div class="wqoe-field-group">
							<label for="wqoe-order-note"><?php esc_html_e( 'Customer Note', 'quick-order-editor-for-woo' ); ?></label>
							<textarea id="wqoe-order-note" name="note" class="wqoe-textarea" rows="3"></textarea>
						</div>
					</div>

					<!-- ── Modal Footer ──────────────────────────── -->
					<div class="wqoe-modal-footer">
						<button type="button" id="wqoe-cancel-btn" class="button wqoe-btn-cancel">
							<?php esc_html_e( 'Cancel', 'quick-order-editor-for-woo' ); ?>
						</button>
						<button type="submit" id="wqoe-save-btn" class="button button-primary wqoe-btn-save">
							<?php esc_html_e( 'Save Changes', 'quick-order-editor-for-woo' ); ?>
						</button>
					</div>

				</form><!-- #wqoe-form -->

			</div><!-- .wqoe-modal -->
		</div><!-- #wqoe-modal-overlay -->
		<?php
	}
}
