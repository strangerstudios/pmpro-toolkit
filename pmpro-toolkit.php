<?php
/**
 * Plugin Name: Paid Memberships Pro - Developer's Toolkit Add On
 * Plugin URI: https://www.paidmembershipspro.com/add-ons/pmpro-toolkit/
 * Description: Various tools to test and debug Paid Memberships Pro enabled websites.
 * Version: 1.1.4
 * Author: Paid Memberships Pro
 * Author URI: https://www.paidmembershipspro.com
 * Text Domain: pmpro-toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'PMPRO_TOOLKIT_VERSION', '1.1.4' );

/*
* Globals
*/
global $pmprodev_options, $gateway;
$default_options = array(
	'expire_memberships' => '',
	'expiration_warnings' => '',
	'payment_reminders' => '',
	'ipn_debug' => '',
	'authnet_silent_post_debug' => '',
	'stripe_webhook_debug'      => '',
	'ins_debug'                 => '',
	'redirect_email'            => '',
	'checkout_debug_email'      => '',
	'checkout_debug_when'       => '',
	'generate_info'             => false,
	'performance_endpoints'     => 'no',
	'ip_throttling'             => false,
	'enable_cli_commands'       => false,
);

$pmprodev_options = get_option( 'pmprodev_options' );

if ( empty( $pmprodev_options ) ) {
	$pmprodev_options = $default_options;
} else {
	$pmprodev_options = array_merge( $default_options, $pmprodev_options );
}

// intialize options in the DB
function pmprodev_init_options() {
	global $pmprodev_options, $default_options;
	if ( ! $pmprodev_options || empty( $pmprodev_options ) ) {
		$pmprodev_options = $default_options;
		update_option( 'pmprodev_options', $pmprodev_options );
	}
}

add_action( 'admin_init', 'pmprodev_init_options' );

/*
* Gateway Debug Constants
*/
define( 'PMPRODEV_DIR', __DIR__ );
require_once PMPRODEV_DIR . '/classes/class-pmprodev-migration-assistant.php';

/**
 * API LOADER
 * Load the API Loader and any API endpoint files if performance tracking is enabled.
 * 
 * @return void
 * @since 1.1
 */
if ( ! empty( $pmprodev_options['performance_endpoints'] ) && $pmprodev_options['performance_endpoints'] !== 'no' && function_exists( 'pmpro_getOption' ) ) {
	// Explicitly load the API Loader class.
	require_once plugin_dir_path( __FILE__ ) . 'classes/class-api-loader.php';
	// Load the API Performance Tracking Trait.
	require_once plugin_dir_path( __FILE__ ) . 'classes/traits/Performance_Tracking_Trait.php';

	// Autoload API endpoint files in /classes/api/.
	$api_dir = plugin_dir_path( __FILE__ ) . 'classes/api/';
	foreach ( glob( $api_dir . '*.php' ) as $api_file ) {
		require_once $api_file;
	}

	// Initialize the namespaced API Loader.
	new PMPro_Toolkit\API_Loader();
}

/**
 * Register WP-CLI commands for Toolkit scripts.
 *
 * @return void
 * @since 1.1
 */
if ( defined( 'WP_CLI' ) && WP_CLI && ! empty( $pmprodev_options['enable_cli_commands'] ) && function_exists( 'pmpro_getOption' ) ) {
	// Load CLI command class only if enabled via Toolkit setting.
	require_once plugin_dir_path( __FILE__ ) . 'cli/Toolkit_Commands.php';
	\WP_CLI::add_command( 'pmpro-toolkit', 'PMPro_Toolkit\\Toolkit_Commands' );

	// Test data commands (one class per command).
	foreach ( glob( plugin_dir_path( __FILE__ ) . 'cli/commands/*_Command.php' ) as $pmprodev_cli_command_file ) {
		require_once $pmprodev_cli_command_file;
	}
	\WP_CLI::add_command( 'pmpro-toolkit bulk-add-users', 'PMPro_Toolkit\\Bulk_Add_Users_Command' );
	\WP_CLI::add_command( 'pmpro-toolkit bulk-checkout-users', 'PMPro_Toolkit\\Bulk_Checkout_Users_Command' );
	\WP_CLI::add_command( 'pmpro-toolkit expire-memberships', 'PMPro_Toolkit\\Expire_Memberships_Command' );
	\WP_CLI::add_command( 'pmpro-toolkit payment-reminders', 'PMPro_Toolkit\\Payment_Reminders_Command' );
	\WP_CLI::add_command( 'pmpro-toolkit cleanup-actions', 'PMPro_Toolkit\\Cleanup_Actions_Command' );
}

/**
 * Remove the cron jobs/action schedules for expiration warnings and expiring credit cards if the options are set.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_gateway_debug_setup() {

	global $pmprodev_options;

	// define IPN/webhook debug emails
	if ( ! empty( $pmprodev_options['ipn_debug'] ) && ! defined( 'PMPRO_IPN_DEBUG' ) ) {
		define( 'PMPRO_IPN_DEBUG', $pmprodev_options['ipn_debug'] );
	}

	if ( ! empty( $pmprodev_options['ipn_debug'] ) && ! defined( 'PMPRO_AUTHNET_SILENT_POST_DEBUG' ) ) {
		define( 'PMPRO_AUTHNET_SILENT_POST_DEBUG', $pmprodev_options['ipn_debug'] );
	}

	if ( ! empty( $pmprodev_options['ipn_debug'] ) && ! defined( 'PMPRO_STRIPE_WEBHOOK_DEBUG' ) ) {
		define( 'PMPRO_STRIPE_WEBHOOK_DEBUG', $pmprodev_options['ipn_debug'] );
	}

	if ( ! empty( $pmprodev_options['ipn_debug'] ) && ! defined( 'PMPRO_INS_DEBUG' ) ) {
		define( 'PMPRO_INS_DEBUG', $pmprodev_options['ipn_debug'] );
	}

	// Unhook crons or Action Scheduler actions
	if( !empty( $pmprodev_options['expire_memberships'] ) ) {
		if ( class_exists( 'PMPro_Recurring_Actions' ) ) {
			remove_action( 'pmpro_schedule_daily', array( PMPro_Recurring_Actions::instance(), 'check_for_expired_memberships' ) );
		} else {
			remove_action( "pmpro_cron_expire_memberships", "pmpro_cron_expire_memberships" );
		}
	}

	if( !empty( $pmprodev_options['expiration_warnings'] ) ){
		if ( class_exists( 'PMPro_Recurring_Actions' ) ) {
			remove_action( 'pmpro_schedule_daily', array( PMPro_Recurring_Actions::instance(), 'membership_expiration_reminders' ), 99 );
		} else {
			remove_action( "pmpro_cron_expiration_warnings", "pmpro_cron_expiration_warnings" );
		}
	}

	if( !empty( $pmprodev_options['payment_reminders'] ) ){
		if ( class_exists( 'PMPro_Recurring_Actions' ) ) {
			remove_action( 'pmpro_schedule_daily', array( PMPro_Recurring_Actions::instance(), 'recurring_payment_reminders' ) );
		} else {
			remove_action( "pmpro_cron_recurring_payment_reminders", "pmpro_cron_recurring_payment_reminders" );
		}
	}

}
add_action( 'init', 'pmprodev_gateway_debug_setup' );

/**
 * If there is a redirect email set, redirect all PMPro emails to that email.
 *
 * @param string $recipient the email recipient
 * @param object $email the email object
 * 
 * @return string $recipient the email recipient
 * @since 1.0
 */
function pmprodev_redirect_emails( $recipient, $email ) {

	global $pmprodev_options;

	if ( ! empty( $pmprodev_options['redirect_email'] ) ) {
		$recipient = $pmprodev_options['redirect_email'];
	}

	return $recipient;
}
add_filter( 'pmpro_email_recipient', 'pmprodev_redirect_emails', 10, 2 );

/**
 * Send debug email every time checkout page is hit.
 *
 * @param mixed $filter_contents to not break the wp_redirect filter.
 * 
 * @return mixed $filter_contents to not break the wp_redirect filter.
 * @since 1.0
 */
function pmprodev_checkout_debug_email( $filter_contents = null ) {

	global $pmprodev_options, $current_user, $wpdb, $pmpro_msg, $pmpro_msgt;

	// Ignore the dashboard and AJAX.
	if ( is_admin() || defined( 'DOING_AJAX' ) ) {
		return $filter_contents;
	}

	// Avoid issues if we're redirecting too early before pmpro_is_checkout will work.
	if ( ! did_action( 'wp' ) ) {
		return $filter_contents;
	}

	// Make sure this is the checkout page.
	if ( ! function_exists( 'pmpro_is_checkout' ) || ! pmpro_is_checkout() ) {
		return $filter_contents;
	}

	// Make sure they have turned this on.
	if ( empty( $pmprodev_options['checkout_debug_when'] ) ) {
		return $filter_contents;
	}

	// Make sure we have an email to use.
	if ( empty( $pmprodev_options['checkout_debug_email'] ) ) {
		return $filter_contents;
	}

	// Make sure the checkout form was submitted if using that option.
	if ( $pmprodev_options['checkout_debug_when'] === 'on_submit' && empty( $_REQUEST['submit-checkout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for debug logging; PMPro checkout verifies its own nonce.
		return $filter_contents;
	}

	// Make sure there is an error if using that option.
	if ( $pmprodev_options['checkout_debug_when'] === 'on_error' && ( empty( $pmpro_msgt ) || $pmpro_msgt != 'pmpro_error' ) ) {
		return $filter_contents;
	}

	// Send at most one email per hour for submissions that fail the JavaScript check, which are usually spam bots.
	if ( ! empty( $_REQUEST['checkjavascript'] ) && empty( $_REQUEST['javascriptok'] ) ) {
		if ( get_transient( 'pmprodev_checkout_debug_js_sent' ) ) {
			return $filter_contents;
		}
		set_transient( 'pmprodev_checkout_debug_js_sent', 1, apply_filters( 'pmprodev_checkout_debug_js_throttle', HOUR_IN_SECONDS ) );
	}

	// We're going to send an email. Make sure we don't send more than one.
	$pmprodev_options['checkout_debug_when'] = false;

	// Get some values.
	$level = pmpro_getLevelAtCheckout();
	$email = new PMProEmail();
	if ( isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] == 'on' ) {
		$http = 'https://';
	} else {
		$http = 'http://';
	}

	// Remove password data.
	$user_pass_bu            = $current_user->user_pass;
	$current_user->user_pass = '';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords are only backed up and blanked so they are not included in the debug email, then restored unchanged below.
	if ( isset( $_REQUEST['password'] ) ) {
		$password_bu          = $_REQUEST['password'];
		$_REQUEST['password'] = '';
	}
	if ( isset( $_REQUEST['password2'] ) ) {
		$password2_bu          = $_REQUEST['password2'];
		$_REQUEST['password2'] = '';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	// Set up the email.
	$email->subject  = sprintf( '%s Checkout Page Debug Log', get_bloginfo( 'name' ) );
	$email->email    = $pmprodev_options['checkout_debug_email'];
	$email->template = 'checkout_debug';
	$email->body     = file_get_contents( plugin_dir_path( __FILE__ ) . '/email/checkout_debug.html' );
	$email->data     = array(
		'sitename'     => get_bloginfo( 'sitename' ),
		'checkout_url' => esc_html( $http . ( isset( $_SERVER['HTTP_HOST'] ) ? wp_unslash( $_SERVER['HTTP_HOST'] ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ) ),
		'submit'       => ( empty( $_REQUEST['submit-checkout'] ) ? 'no' : 'yes' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, used in the debug email.
		'level'        => esc_html( wp_check_invalid_utf8( print_r( $level, true ), true ) ),
		'user'         => esc_html( wp_check_invalid_utf8( print_r( $current_user->data, true ), true ) ),
		'request'      => esc_html( wp_check_invalid_utf8( print_r( $_REQUEST, true ), true ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, used in the debug email.
		'message_type' => ( empty( $pmpro_msgt ) ? 'N/A' : esc_html( $pmpro_msgt ) . '|' ),
		'message'      => esc_html( $pmpro_msg ),
	);

	// Add passwords back, just in case.
	if ( isset( $user_pass_bu ) ) {
		$current_user->user_pass = $user_pass_bu;
	}
	if ( isset( $password_bu ) ) {
		$_REQUEST['password'] = $password_bu;
	}
	if ( isset( $user_pass_bu ) && isset( $password2_bu ) ) {
		$_REQUEST['password2'] = $password2_bu;
	}

	$order = new MemberOrder();
	$order->getLastMemberOrder( $current_user->user_id );

	if ( ! empty( $order ) ) {
		$email->data['order'] = esc_html( wp_check_invalid_utf8( print_r( $order, true ), true ) );
	}

	$email->sendEmail();

	return $filter_contents;
}
add_action( 'template_redirect', 'pmprodev_checkout_debug_email', 2 );
add_filter( 'wp_redirect', 'pmprodev_checkout_debug_email', 100 );
add_action( 'pmpro_membership_post_membership_expiry', 'pmprodev_checkout_debug_email' );
add_action( 'shutdown', 'pmprodev_checkout_debug_email' );

/**
 * Add settings page to the PMPro admin menu.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_admin_menu() {
	$pmprodev_menu_text = esc_html__( 'Toolkit', 'pmpro-toolkit' );
	add_submenu_page(
		'pmpro-dashboard',
		$pmprodev_menu_text,
		$pmprodev_menu_text,
		'manage_options',
		'pmpro-toolkit',
		'pmprodev_settings_page'
	);
}

add_action( 'admin_menu', 'pmprodev_admin_menu' );
add_action( 'admin_bar_menu', 'pmprodev_admin_menu_bar', 2000 );

/**
 * Add a menu item to the PMPro admin bar menu.
 *
 * @param WP_Admin_Bar $wp_admin_bar the WP_Admin_Bar object.
 * 
 * @return void
 * @since 1.0
 */
function pmprodev_admin_menu_bar( $wp_admin_bar ) {
	$wp_admin_bar->add_menu(
		array(
			'id'     => 'pmprodev',
			'title'  => esc_html__( 'Toolkit', 'pmpro-toolkit' ),
			'href'   => admin_url( 'admin.php?page=pmpro-toolkit' ),
			'parent' => 'paid-memberships-pro',
			'meta'   => array( 'class' => 'pmpro-dev' ),
		)
	);
}

/**
 * Catch request and call export function.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_process_migration_export() {
	if ( ! function_exists( 'pmpro_getAllLevels' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only export download; PMProDev_Migration_Assistant::export() checks manage_options.
	if ( ! empty( $_REQUEST['page'] ) && 'pmpro-toolkit' === $_REQUEST['page'] && ! empty( $_REQUEST['section'] )
	&& 'migration' === $_REQUEST['section'] && ! empty( $_REQUEST['pmprodev_export_options'] ) ) {
		PMProDev_Migration_Assistant::export( $_REQUEST['pmprodev_export_options'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values are only used to match allowlisted build_export_data_* methods via method_exists().
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action( 'admin_init', 'pmprodev_process_migration_export' );

/**
 * Load the settings page.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_settings_page() {
	if ( ! function_exists( 'pmpro_getParam' ) ) {
		return;
	}
	require_once plugin_dir_path( __FILE__ ) . '/adminpages/toolkit.php';
}

/**
 * Load the text domain for translation.
 *
 * @return void
 * @since 1.0
 */
function pmpro_toolkit_load_textdomain() {
	// get the locale
	$locale = apply_filters( 'plugin_locale', get_locale(), 'pmpro-toolkit' );
	$mofile = 'pmpro-toolkit-' . $locale . '.mo';

	// paths to local (plugin) and global (WP) language files
	$mofile_local  = plugin_dir_path( __FILE__ ) . '/languages/' . $mofile;
	$mofile_global = WP_LANG_DIR . '/pmpro/' . $mofile;

	// load global first
	load_textdomain( 'pmpro-toolkit', $mofile_global );

	// load local second
	load_textdomain( 'pmpro-toolkit', $mofile_local );
}
add_action( 'init', 'pmpro_toolkit_load_textdomain', 1 );

/**
 * Add links to the plugin row meta.
 *
 * @param array  $links the links array
 * @param string $file the file name
 * @return array $links the links array
 * @since 1.0
 */
function pmprodev_plugin_row_meta( $links, $file ) {
	if ( strpos( $file, 'pmpro-toolkit.php' ) !== false ) {
		$new_links = array(
			'<a href="' . esc_url( 'https://www.paidmembershipspro.com/add-ons/pmpro-toolkit/' ) . '" title="' . esc_attr__( 'View Documentation', 'pmpro-toolkit' ) . '">' . esc_html__( 'Docs', 'pmpro-toolkit' ) . '</a>',
			'<a href="' . esc_url( 'https://www.paidmembershipspro.com/support/' ) . '" title="' . esc_attr__( 'Visit Customer Support Forum', 'pmpro-toolkit' ) . '">' . esc_html__( 'Support', 'pmpro-toolkit' ) . '</a>',
		);
		$links     = array_merge( $links, $new_links );
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'pmprodev_plugin_row_meta', 10, 2 );

/**
 * Enqueue scripts/styles on the frontend.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_enqueue_scripts() {
	wp_register_script( 'pmprodev-generate-checkout-info', plugins_url( 'js/pmprodev-generate-checkout-info.js', __FILE__ ), array( 'jquery' ), PMPRO_TOOLKIT_VERSION );
	wp_enqueue_script( 'pmprodev-generate-checkout-info' );
	// add css for the button
	wp_register_style( 'pmprodev', plugins_url( 'css/pmprodev.css', __FILE__ ), array(), PMPRO_TOOLKIT_VERSION );
	wp_enqueue_style( 'pmprodev' );
}

add_action( 'wp_enqueue_scripts', 'pmprodev_enqueue_scripts' );

/**
 * Enqueue scripts/styles on the admin side.
 *
 * @return void
 * @since 1.1
 */
function pmprodev_enqueue_admin_scripts(){
	// if we're on a toolkit admin page
	if ( isset( $_GET['page'] ) && 'pmpro-toolkit' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check for enqueueing styles.
		// Add css for the admin
		wp_register_style( 'pmprodev-admin', plugins_url( 'css/pmpro-toolkit-admin.css', __FILE__ ) );
		wp_enqueue_style( 'pmprodev-admin' );
	}
}

add_action( 'admin_enqueue_scripts', 'pmprodev_enqueue_admin_scripts' );

/**
 * Add a button to the checkout page to fill in the user data form.
 *
 * @return void
 * @since 1.0
 */
function pmprodev_create_button() {
	?>
	<div class="pmpro_card">
		<h2 class="pmpro_card_title pmpro_font-large"><?php esc_html_e( 'Base Email for Generating New User', 'pmpro-toolkit' ); ?></h2>
		<div class="pmpro_card_content">
			<input type="text" id="pmprodev-base-email" value="<?php echo esc_attr( get_option('admin_email') ) ?>">
			<button id='pmprodev-generate' type="button"><?php esc_html_e( 'Generate New User', 'pmpro-toolkit' ); ?></button>
			<button id='pmprodev-generate-submit' type="button"><?php esc_html_e( 'Generate New User and Submit', 'pmpro-toolkit' ); ?></button>
		</div>
	</div>
	<?php
}

// check if the generate_info option is set
if ( ! empty( $pmprodev_options['generate_info'] && $pmprodev_options['generate_info'] ) ) {
	add_action( 'pmpro_checkout_after_pricing_fields', 'pmprodev_create_button' );
}
