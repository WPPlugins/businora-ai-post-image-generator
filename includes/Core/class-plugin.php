<?php
/**
 * Plugin core bootstrap: singleton container, dependency wiring, hook registration.
 *
 * @package Businora\ImageGenerator\Core
 */

namespace Businora\ImageGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 *
 * Responsible for loading all dependencies, defining the locale, and
 * registering all hooks with WordPress.
 */
final class Plugin {

	/**
	 * Single instance of this class.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * The hook loader that registers all WordPress hooks.
	 *
	 * @var Loader
	 */
	private Loader $loader;

	private function __construct() {
		$this->loader = new Loader();
		$this->define_admin_hooks();
	}

	/**
	 * Returns the single instance of this class, creating it if necessary.
	 *
	 * @return Plugin
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->run();
		}

		return self::$instance;
	}

	/**
	 * Registers all admin-facing hooks.
	 */
	private function define_admin_hooks(): void {
		if ( ! is_admin() ) {
			return;
		}

		$admin = new \Businora\ImageGenerator\Admin\Admin();

		$this->loader->add_action( 'admin_menu', $admin, 'register_menus' );
		$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
		$this->loader->add_action( 'admin_init', $admin, 'handle_connect_callback' );

		// AJAX handlers — registered on admin_init so they are always available
		// during admin AJAX requests regardless of the current page.
		$ajax_license = new \Businora\ImageGenerator\AJAX\AjaxLicense();
		$this->loader->add_action( 'admin_init', $ajax_license, 'register' );

		$ajax_generator = new \Businora\ImageGenerator\AJAX\AjaxGenerator();
		$this->loader->add_action( 'admin_init', $ajax_generator, 'register' );

		$ajax_settings = new \Businora\ImageGenerator\AJAX\AjaxSettings();
		$this->loader->add_action( 'admin_init', $ajax_settings, 'register' );

		$ajax_account = new \Businora\ImageGenerator\AJAX\AjaxAccount();
		$this->loader->add_action( 'admin_init', $ajax_account, 'register' );

		$brand_kit = new \Businora\ImageGenerator\Admin\BrandKit();
		$this->loader->add_action( 'admin_init', $brand_kit, 'register' );

		$history = new \Businora\ImageGenerator\Admin\History();
		$this->loader->add_action( 'admin_init', $history, 'register' );

		$privacy_policy = new \Businora\ImageGenerator\Admin\PrivacyPolicy();
		$this->loader->add_action( 'admin_init', $privacy_policy, 'register' );
	}

	/**
	 * Executes the plugin by running all registered hooks.
	 */
	private function run(): void {
		$this->loader->run();
	}

	/**
	 * Prevent cloning of the singleton.
	 */
	private function __clone() {}
}
