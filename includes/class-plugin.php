<?php
/**
 * Plugin bootstrap / singleton.
 *
 * @package WooQuickOrderEditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WQOE_Plugin
 *
 * Singleton that wires together the Admin and Ajax components.
 */
class WQOE_Plugin {

	/**
	 * Single instance of this class.
	 *
	 * @var WQOE_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Admin component.
	 *
	 * @var WQOE_Admin
	 */
	public $admin;

	/**
	 * Ajax component.
	 *
	 * @var WQOE_Ajax
	 */
	public $ajax;

	/**
	 * Return (or create) the single instance.
	 *
	 * @return WQOE_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — private so only instance() can create objects.
	 */
	private function __construct() {
		$this->admin = new WQOE_Admin();
		$this->ajax  = new WQOE_Ajax();
	}

	/**
	 * Prevent cloning the singleton.
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing the singleton.
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cannot unserialize singleton.', 'quick-order-editor-for-woo' ), '1.0.0' );
	}
}
