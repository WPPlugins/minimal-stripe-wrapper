<?php
/*
 * The admin settings page
 */
 
namespace Webworkz\MSWR\Admin;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

if ( !defined( 'MSWR_MASK' ) )	define ( 'MSWR_MASK', ' **** ' );


class MSWR_Settings {
	
	// WordPress 'options' saved to the options table
	// use non-obvious id for secret keys.. every little helps, right?
	private static $stripe_live_secret_option							= MSWR_ADMIN_PREFIX . 'smurf';
	private static $stripe_test_secret_option							= MSWR_ADMIN_PREFIX . 'smelter';
	private static $stripe_live_public_option							= MSWR_ADMIN_PREFIX . 'stripe-public-key';
	private static $stripe_test_public_option							= MSWR_ADMIN_PREFIX . 'stripe-public-key-test';
	private static $stripe_live_webhook_option						= MSWR_ADMIN_PREFIX . 'hooker';
	private static $stripe_test_webhook_option						= MSWR_ADMIN_PREFIX . 'snooker';
	private static $stripe_live_mode_option								= MSWR_ADMIN_PREFIX . 'live-mode';
	private static $debug_mode_option											= MSWR_ADMIN_PREFIX . 'debug-mode';
	private static $logging_option												= MSWR_ADMIN_PREFIX . 'logging';
	private static $log_retention_option									= MSWR_ADMIN_PREFIX . 'log-retention';
	private static $rate_limit_option											= MSWR_ADMIN_PREFIX . 'rate_limit';
	private static $stripe_redirect_url_success_option		= MSWR_ADMIN_PREFIX . 'stripe-success-redirect';
	private static $stripe_redirect_url_cancelled_option	= MSWR_ADMIN_PREFIX . 'stripe-cancelled-redirect';
	private static $stripe_surcharge_amount_option				= MSWR_ADMIN_PREFIX . 'stripe-surcharge-amount';
	private static $stripe_surcharge_type_option					= MSWR_ADMIN_PREFIX . 'stripe-surcharge-type';
	
	private $transactions_table;
	private $logs_table;

	
	/*
	 *
	 */
	public function __construct() {
		
		// Add the settings page to the admin menu
		add_action( 'admin_menu', [ $this, 'add_settings_page' ] );

		add_action( 'admin_post_save_mswr_options', [ $this, 'handle_save_form' ] );
		
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
//		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_stripe_payment_block_assets' ] );

		// add a permalink warning on MSWR pages only		
		add_action( 'admin_notices', function() {
			
			$screen = get_current_screen();
	    if ( $screen && strpos( $screen->id, 'mswr') !== false ) { 
			
				if ( get_option( 'permalink_structure' ) === '' ) {

					echo '<div class="notice notice-warning is-dismissible">';
					echo '<p><strong>Warning:</strong> Your permalinks are set to "Plain". The Minimal Stripe Wrapper plugin may not receive webhook notifications from Stripe. Please update to a "Pretty" permalink structure for full functionality.</p>';
					echo '</div>';
				}
			}
			
			// Issue a warning if the required Stripe API keys are missing
			// test the API keys for the current live/test setting. ie. if you are using test mode, there is no need to enter 'live' keys'
			if ( empty( self::get_stripe_public_key() ) || empty( self::get_stripe_public_key() ) || empty( self::get_stripe_webhook_secret_key() ) ) {
				
				echo '<div class="notice notice-error is-dismissible">';
				echo '<p><strong>Error:</strong> Stripe payments are disabled because the Minimal Stripe Wrapper Stripe API keys are not set.</p>';
				echo '</div>';
			}
			
			// test that redirect URLs are not empty
//			if ( empty( self::get_stripe_success_url() ) || empty( self::get_stripe_cancelled_url() ) ) {
				
//				echo '<div class="notice notice-warning is-dismissible">';
//				echo '<p><strong>Warning:</strong>Stripe redirect URLs are not set up.</p>';
//				echo '</div>';
//			}
			
		});
	}
	
	public function admin_enqueue_scripts() {
		
		// some style for the Log Table tooltip
		wp_enqueue_style(
			'mswr-admin-style', 
			plugin_dir_url( __FILE__ ) . 'css/mswr-admin-style.css', 
			array(), 
			mswr_get_file_ver( plugin_dir_path( __FILE__ ) . 'css/mswr-admin-style.css' ), 	// cache busting
		);

		// modal script
		wp_enqueue_script(
			'mswr-admin-script', 
			plugin_dir_url( __FILE__ ) . 'js/mswr-admin.js', 
			array(), 
			mswr_get_file_ver( plugin_dir_path( __FILE__ ) . 'js/mswr-admin.js' ), 	// cache busting
			true				// load in footer
		);
	}
	
	

	public function add_settings_page() {

		// cannot instantiate MSWR_Transactions_Table in __construct because it's too early, admin/template.php hasn't loaded yet and the WP_List_Table constructor fails
		// must instantiate before 'render_transactions_page' because MSWR_Transactions_Table wants to add a hook for 'admin_head' which must happen before we render the table.
		$this->transactions_table = new MSWR_Transactions_Table();
		$this->logs_table = new MSWR_Logs_Table();

		add_menu_page(
			'Minimal Stripe Wrapper Options', // Page title
			'Minimal Stripe',                 // Menu title
			'manage_options',                 // Capability
			'mswr-settings',									// Menu slug
			[ $this, 'render_settings_page' ],// Callback function
			'dashicons-money-alt'        			// Icon
		);

		// Submenu: Setup (Same as the top-level page)
		add_submenu_page(
			'mswr-settings', 										// Parent slug (same as the top menu)
			'Settings',                         // Page title
			'Settings',                         // Menu title
			'manage_options',                 	// Capability
			'mswr-settings',										// Slug (same as top-level to keep it default)
			[ $this, 'render_settings_page' ] 	// Callback function
		);

		// Submenu: Transactions
		add_submenu_page(
			'mswr-settings',	// parent slug
			'Transactions',												// Page title
			'Transactions',												// Menu Title
			'manage_options',											// Capability
			'mswr-transactions',									// Slug 
		[ $this, 'render_transactions_page' ]
		);

		if( self::is_logging() ) {
			// Submenu: Logs
			add_submenu_page(
				'mswr-settings',	// parent slug
				'Logs',												// Page title
				'Logs',												// Menu Title
				'manage_options',							// Capability
				'mswr-logs',									// Slug 
			[ $this, 'render_logs_page' ]
			);
		}
	}
	
	public function render_logs_page() {

		// doing it this way makes sure that the default ordering arrows on the column header are correct when the page is loaded with no specific ordering
		// nonce not required on properties that don't modify data
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( empty( $_GET[ 'orderby' ] ) && empty( $_GET[ 'order' ] ) ) {
        $_GET[ 'orderby' ] = 'created_at';
        $_GET[ 'order' ] = 'desc';
    }

		$this->logs_table->prepare_items();
		$this->logs_table->display();
	}

	public function render_transactions_page() {

		// doing it this way makes sure that the default ordering arrows on the column header are correct when the page is loaded with no specific ordering
		// nonce not required on properties that don't modify data
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( empty( $_GET[ 'orderby' ] ) && empty( $_GET[ 'order' ] ) ) {
        $_GET['orderby'] = 'created_at';
        $_GET['order'] = 'desc';
    }

		$this->transactions_table->prepare_items();
		$this->transactions_table->display();
	}

	public function render_settings_page() {

		?>
			<div class="wrap">
				<h1 class="wp-heading-inline">Settings for Minimal Stripe Wrapper</h1>
				<form method="post" action="admin-post.php">
     			<input type="hidden" name="action" value="save_mswr_options">

      		<?php
            // Add nonce field for security
            wp_nonce_field( 'save_mswr_options', 'mswr_nonce' );
					?>			      

					<h2>Stripe Sandbox</h2>
					<p>If unchecked, Stripe is in 'test mode' and no transactions are processed.</p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="live_mode">Live Mode</label></th>
							<td><input type="checkbox" id="live_mode" name="live_mode" <?php checked( get_option( self::$stripe_live_mode_option ) ); ?> /></td>
						</tr>
					</table>
					<hr>
					
					<h2>Stripe Surcharge</h2>
					<p>The amount to be added to each transaction using this gateway to cover the gateway charge.</p>
					<table class="form-table">
						<tr>
							<th>
								<label for="surcharge_amount">Surcharge</label>
							</th>
							<td style="width: 100px">
							<input type="number" name="surcharge_amount" id="surcharge_amount" min="0" max="99" step="0.01" size="5" value="<?php echo esc_attr( get_option( self::$stripe_surcharge_amount_option, '0' ) ); ?>"></input>
							</td>
							<td>
								<select name="surcharge_type" id="surcharge_type">
									<?php $surcharge_type = get_option( self::$stripe_surcharge_type_option, 'fixed' ); ?>
									<option value="fixed" <?php selected( $surcharge_type, 'fixed' ); ?>>Fixed</option>
									<option value="percent" <?php selected( $surcharge_type, 'percent' ); ?>>Percent</option>
								</select>
							</td>
						</tr>
					</table>
					<hr>					
					
					<h2>Stripe Webhook Endpoint</h2>
					<p>Copy this to create endpoints in your Stripe dashboard:</p>
					<div class="mswr-copy-container">
				    <span class="mswr-copy-text"><?php echo esc_url( home_url( '/wp-json/minimal-stripe-wrapper/v1/stripe-webhook' ) ); ?></span>
				    <span class="mswr-copy-tooltip">Click to copy</span>
					</div>					
					<hr>					

					<h2>Stripe Live Keys</h2>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="stripe_live_public_key">Public Key*</label></th>
							<td><input type="text" id="stripe_live_public_key" name="stripe_live_public_key" value="<?php echo esc_attr( self::get_stripe_public_key( false ) ); ?>" size="120" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="stripe_live_secret_key">Secret Key*</label></th>
							<td><input type="text" id="stripe_live_secret_key" name="stripe_live_secret_key" value="<?php echo esc_attr( $this->mask_secret_key( self::get_stripe_secret_key( false ) ) ); ?>"  size="120" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="stripe_live_webhook_key">Webhook Secret Key</label></th>
							<td><input type="text" id="stripe_live_webhook_key" name="stripe_live_webhook_key" value="<?php echo esc_attr( $this->mask_secret_key( self::get_stripe_webhook_secret_key( false ) ) ); ?>" size="40"/></td>
						</tr>
					</table>
					<hr>
					
					<h2>Stripe Test Keys</h2>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="stripe_test_public_key">Public Key*</label></th>
							<td><input type="text" id="stripe_test_public_key" name="stripe_test_public_key" value="<?php echo esc_attr( self::get_stripe_public_key( true ) ); ?>"  size="120" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="stripe_test_secret_key">Secret Key*</label></th>
							<td><input type="text" id="stripe_test_secret_key" name="stripe_test_secret_key" value="<?php echo esc_attr( $this->mask_secret_key( self::get_stripe_secret_key( true ) ) ); ?>"  size="120" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="stripe_test_webhook_key">Webhook Secret Test Key</label></th>
							<td><input type="text" id="stripe_test_webhook_key" name="stripe_test_webhook_key" value="<?php echo esc_attr( $this->mask_secret_key( self::get_stripe_webhook_secret_key( true ) ) ); ?>" size="40"/></td>
						</tr>
					</table>
					<hr>
					
					<h2>Stripe Redirection</h2>
					<p>The default pages that Stripe redirects to after Stripe Checkout completion. May be overwritten in shortcode or API hooks</p>
					<p>If blank, will use site home URL</p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="payment_success_url">Payment Success URL*</label></th>
							<td><input type="text" id="payment_success_url" name="payment_success_url" value="<?php echo esc_attr( self::get_stripe_success_url() ); ?>" size="40" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="payment_cancelled_url">Payment Cancelled URL*</label></th>
							<td><input type="text" id="payment_cancelled_url" name="payment_cancelled_url" value="<?php echo esc_attr( self::get_stripe_cancelled_url() ); ?>" size="40" /></td>
						</tr>
					</table>

					<hr>
					<h2>Rate Limiting</h2>
					<p>Mitigate the risk of Card Testing - see documentation</p>
					<p>Enter zero to turn off rate limiting</p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="payment_success_url">Transactions per hour per IP*</label></th>
							<td><input type="text" id="rate_limit" name="rate_limit" value="<?php echo esc_attr( self::get_rate_limit() ); ?>" size="10" required/></td>
						</tr>
					</table>

					<hr>
					<h2>Logging</h2>
					<p>Enables logging of local Stripe events</p>
					<p>Stripe logging is also available via your Stripe Dashboard</p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="logging">Enable Logging</label></th>
							<td><input type="checkbox" id="logging" name="logging" <?php checked( get_option( self::$logging_option ) ); ?> /></td>
						</tr>
						<tr id="log_retention_row" style="display: none;">
							<th scope="row">
								<label for="log_retention">Delete Logs older than</label>
								<span title="Enter '0' to retain all logs" style="cursor: help;">&#9432;</span>
							</th>
							<td>
							<input type="number" id="log_retention" name="log_retention" min="1" value="<?php echo esc_attr( get_option( self::$log_retention_option, 30 ) ); ?>" />
							Days
							</td>
						</tr>
					</table>

					<hr>
					<h2>Debugging</h2>
					<p>Write debugging information to debug.log (debugging must also be enabled in config.php)</p>
					<p><strong>Debugging should be disabled in production</strong></p>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="debug_mode">Enable Debugging</label></th>
							<td><input type="checkbox" id="debug_mode" name="debug_mode" <?php checked( get_option( self::$debug_mode_option ) ); ?> /></td>
						</tr>
					</table>

					<p class="submit">
						<button type="submit" class="button button-primary">Save Options</button>
					</p>
				</form>
			</div>
			<script>
				document.addEventListener( 'DOMContentLoaded', function() {
	
					var loggingCheckbox = document.getElementById( 'logging' );
					var logRetentionRow = document.getElementById( 'log_retention_row' );

					function toggleLogRetention() {
						logRetentionRow.style.display = loggingCheckbox.checked ? 'table-row' : 'none';
					}

					// Initial check on page load
					toggleLogRetention();

					// Add event listener to toggle visibility
					loggingCheckbox.addEventListener( 'change', toggleLogRetention );
				});
			</script>			
		<?php
	}

	public function handle_save_form() {
		
		if ( !current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to perform this action.' );
		}

		check_admin_referer( 'save_mswr_options', 'mswr_nonce' );
		
//		error_log( 'handle for post = '. print_r( $_POST, true ) );
		
		// save options
		
		if ( isset( $_POST[ 'stripe_live_public_key' ] ) )
			$this->maybe_save_key( self::$stripe_live_public_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_live_public_key' ] ) ) );
			
		if ( isset( $_POST[ 'stripe_live_secret_key' ] ) )
			$this->maybe_save_key( self::$stripe_live_secret_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_live_secret_key' ] ) ) );

		if ( isset( $_POST[ 'stripe_live_webhook_key' ] ) )
			$this->maybe_save_key( self::$stripe_live_webhook_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_live_webhook_key' ] ) ) );

		if ( isset( $_POST[ 'stripe_test_public_key' ] ) )
			$this->maybe_save_key( self::$stripe_test_public_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_test_public_key' ] ) ) );

		if ( isset( $_POST[ 'stripe_test_secret_key' ] ) )
			$this->maybe_save_key( self::$stripe_test_secret_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_test_secret_key' ] ) ) );

		if ( isset( $_POST[ 'stripe_test_webhook_key' ] ) )
			$this->maybe_save_key( self::$stripe_test_webhook_option, sanitize_text_field( wp_unslash( $_POST[ 'stripe_test_webhook_key' ] ) ) );
			
		if ( isset( $_POST[ 'payment_success_url' ] ) )
			update_option( self::$stripe_redirect_url_success_option, sanitize_text_field( wp_unslash( $_POST[ 'payment_success_url' ] ) ) );

		if ( isset( $_POST[ 'payment_cancelled_url' ] ) )
			update_option( self::$stripe_redirect_url_cancelled_option, sanitize_text_field( wp_unslash( $_POST[ 'payment_cancelled_url' ] ) ) );

		update_option( self::$stripe_live_mode_option, isset( $_POST[ 'live_mode' ] ) );

		update_option( self::$logging_option, isset( $_POST[ 'logging' ] ) );

		if ( isset( $_POST[ 'log_retention' ] ) )
			update_option( self::$log_retention_option, absint( empty( $_POST[ 'log_retention' ] ) ? 0 : $_POST[ 'log_retention' ] ) );

		update_option( self::$debug_mode_option, isset( $_POST[ 'debug_mode' ] ) );

		if ( isset( $_POST[ 'rate_limit' ] ) )
			update_option( self::$rate_limit_option, sanitize_text_field( wp_unslash( $_POST[ 'rate_limit' ] ) ) );
		
		if ( isset( $_POST[ 'surcharge_amount' ] ) )
			update_option( self::$stripe_surcharge_amount_option, sanitize_text_field( wp_unslash( $_POST[ 'surcharge_amount' ] ) ) );

		if ( isset( $_POST[ 'surcharge_type' ] ) )
			update_option( self::$stripe_surcharge_type_option, sanitize_text_field( wp_unslash( $_POST[ 'surcharge_type' ] ) ) );
		
		wp_redirect( remove_query_arg( [ 'action' ], wp_get_referer() ) );
		exit;
	}
	
	/* ------------------- Public Static Accessors	------------------- */
	
	/*
	 * Get the surcharge which is either a fixed amount or a percentage of the specified $amount
	 *
	 * If $amount is in cents, then the return value is also in cents (obviously)
	 *
	 * @returns an integer
	 */
	public static function get_stripe_surcharge( $amount = '0' ) {
		
		$surcharge_type = get_option( self::$stripe_surcharge_type_option, 'fixed' );
		$surcharge_amount = get_option( self::$stripe_surcharge_amount_option, '0' );

		if ( !is_numeric( $surcharge_amount ) || !is_numeric( $amount ) )
			return 0;

		if ( $surcharge_type === 'fixed' )
			return (int)$surcharge_amount;

		return (int)round( (int)$amount * (int)$surcharge_amount / 100 );
	}
	
	public static function get_stripe_surcharge_amount() {
		
		return get_option( self::$stripe_surcharge_amount_option, '0' );
	}

	/*
	 * [ 'fixed' | 'percent' ]
	 */
	public static function get_stripe_surcharge_type() {
		
		return get_option( self::$stripe_surcharge_type_option, 'fixed' );
	}	
	
	/*
	 * $3 or 3%
	 */
	public static function get_stripe_surcharge_description() {

		$surcharge = self::get_stripe_surcharge_amount();
		$surcharge_type = self::get_stripe_surcharge_type();
		
		if ( $surcharge_type === 'fixed' )
			return '$' . $surcharge;								// TODO get localized currency prefix
		else if ( $surcharge_type === 'percent' )
			return $surcharge . '%';

		mswr_error_log( 'Unknown surcharge amount type: "' . $surcharge_type . '"' );
		return '';
	}
	
	public static function is_gateway_live() {
		
		return get_option( self::$stripe_live_mode_option, false );
	}
	
	/*
	 * Returns the correct API key depending on the test-mode option
	 * private helper
	 */
	private static function get_stripe_key( $key_options, $test = null ) {
	
		// if null, check the 'test' option
		if ( is_null( $test ) )
			$type = self::is_gateway_live() ? 'live' : 'test';

		else 
			$type = $test ? 'test' : 'live';

//error_log( 'get_stripe_key $test = ' . (is_null( $test ) ? 'null' : ( $test ? 'true' : 'false ' ) ) . ', options = ' . print_r( $key_options, true ) );
		return ( isset( $key_options[ $type ] ) ) ? self::decrypt_key( get_option( $key_options[ $type ] ) ) : '';
	}
	
	/*
	 * Returns Stripe key; live or test
	 * @param $test true: return test key, false: return live key, null: return key depends on test_mode_option
	 */
	public static function get_stripe_public_key( $test = null ) {
		
		return self::get_stripe_key( 
			[ 
				'test' => self::$stripe_test_public_option, 
				'live' => self::$stripe_live_public_option 
			],
			$test
		);
	}
	
	/*
	 * If $test is null (not set), returns the key depending on the 'test' option
	 * if $test is true, returns the test key
	 * if $test is false, returns the live key
	 */
	public static function get_stripe_secret_key( $test = null ) {
		
		return self::get_stripe_key( 
			[ 
				'test' => self::$stripe_test_secret_option, 
				'live' => self::$stripe_live_secret_option 
			],
			$test
		);
	}
	
	public static function get_stripe_webhook_secret_key( $test = null ) {
		
		return $encrypted_key = self::get_stripe_key( 
			[ 
				'test' => self::$stripe_test_webhook_option, 
				'live' => self::$stripe_live_webhook_option 
			],
			$test
		);
	}
	
	/*
	 */
	public static function get_stripe_success_url() {

		return get_option( self::$stripe_redirect_url_success_option, '/payment-success' );	
	}
	
	/*
	 */
	public static function get_stripe_cancelled_url() {

		return get_option( self::$stripe_redirect_url_cancelled_option, '/payment-cancelled' );
	}
	
	public static function get_rate_limit() {
		
		return (int)get_option( self::$rate_limit_option, 10 );
	}
	
	public static function is_debug() {
		
		return get_option( self::$debug_mode_option, false );
	}
	
	public static function is_logging() {
		
		return get_option( self::$logging_option, false );
	}
	
	public static function get_log_retention() {
		
		return get_option( self::$log_retention_option, 30 );
	}

	
	/* ------------------- Key Encryption and Masking	------------------- */
	
	
	private function maybe_save_key( $option, $key ) {
		
		// if key has been masked, don't save it
		if ( strpos( $key, MSWR_MASK ) === false ) {
			update_option( $option, self::encrypt_key( $key ) );
		}
	}

	// Mask secret keys for display purposes
	private function mask_secret_key( $key ) {

		if ( empty( $key ) ) {
			return '';
		}
		
		// show the first 7 and last 5 characters
		if ( is_string( $key ) && strlen( $key ) > 12 )
			$key = substr( $key, 0, 7 ) . MSWR_MASK . substr( $key, -5 ); 
	
		return $key;
	}

	/* 
	 * Encrypt keys for storage in the DB
	 * relies on the SALT keys as a seed. If no SALT Keys defined, then no encryption is performed
	 */
	public static function encrypt_key( $key_value ) {
		
		$encryption_key = self::get_encryption_key();
		$initialisation_vector = self::get_initialization_vector();
		
		if ( $encryption_key && $initialisation_vector )
			$key_value = openssl_encrypt( $key_value, 'aes-256-cbc', $encryption_key, 0, $initialisation_vector );
			
		return $key_value;
	}

	public static function decrypt_key( $key_value ) {

		$encryption_key = self::get_encryption_key();
		$initialisation_vector = self::get_initialization_vector();
		
		if ( $encryption_key && $initialisation_vector )
			$key_value = openssl_decrypt( $key_value, 'aes-256-cbc', $encryption_key, 0, $initialisation_vector );
			
		return $key_value;
	}
	
	private static function get_encryption_key() {
		
		if ( empty( SECURE_AUTH_KEY ) || empty( AUTH_KEY ) || empty( LOGGED_IN_KEY ) )
			return false;
			
		return SECURE_AUTH_KEY . AUTH_KEY . LOGGED_IN_KEY;
	}
	
	private static function get_initialization_vector() {
		
		if ( empty( SECURE_AUTH_KEY ) )
			return false;
			
		return substr( hash( 'sha256', SECURE_AUTH_KEY ), 0, 16 );
	}
} // class MSWR_Settings ...
